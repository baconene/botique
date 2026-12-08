<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\PosSettings;
use App\Services\Pos\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Browser POS. Sales go through the same SaleService as the Windows registers: server-side
 * totals, stock decrement, retry protection and the "discount" permission rule.
 */
class PosController extends Controller
{
    public function __construct(private SaleService $sales, private PosSettings $settings, private CheckoutOptions $checkout) {}

    public function index(Request $request): View
    {
        $seed = random_int(1, 2_000_000_000); // keeps the random order stable while the grid pages in
        return view('admin.pos', [
            'store' => $this->settings->all(),
            'canDiscount' => $request->user()->hasPermission('discount'),
            'channels' => $this->checkout->channels(),
            'tenders' => $this->checkout->tenders(),
            'tenderDetails' => app(\App\Services\Pos\Finance\FinanceSettings::class)->tenderDetails(),
            'shelf' => $this->shelfOptions(),
            'picks' => $this->pickPage([], $seed, 1),
            'seed' => $seed,
        ]);
    }

    /** Tap-to-add grid, one page of 25 at a time (lazy loading), with the advanced filters. */
    public function items(Request $request): JsonResponse
    {
        $f = $request->validate([
            'seed' => ['required', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'category' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:100'],
            'min' => ['nullable', 'numeric', 'min:0'],
            'max' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORTS)],
        ]);
        $page = (int) ($f['page'] ?? 1);
        $picks = $this->pickPage($f, (int) $f['seed'], $page);

        return response()->json([
            'html' => view('partials.picks', ['items' => $picks['items']])->render(),
            'total' => $picks['total'],
            'next' => $picks['more'] ? $page + 1 : null,
        ]);
    }

    private const PAGE = 25;

    private const SORTS = ['random', 'newest', 'price_asc', 'price_desc', 'name'];

    /** In-stock items matching the filters. Category "Other" means no category. */
    private function pickQuery(array $f)
    {
        $q = Product::query()->where('quantity', '>', 0);
        if (($f['category'] ?? '') !== '') {
            $q->where('category', $f['category'] === 'Other' ? '' : $f['category']);
        }
        foreach (['size', 'color', 'brand'] as $col) {
            if (($f[$col] ?? '') !== '') {
                $q->where($col, $f[$col]);
            }
        }
        if (isset($f['min']) && $f['min'] !== '') {
            $q->where('price', '>=', $f['min']);
        }
        if (isset($f['max']) && $f['max'] !== '') {
            $q->where('price', '<=', $f['max']);
        }

        return $q;
    }

    /**
     * One page of the grid. "Random" shuffles the matching ids with a seeded generator, so every
     * page of one visit comes from the same order (no repeats, no gaps) on MySQL and SQLite alike.
     *
     * @return array{items: \Illuminate\Support\Collection<int, array>, total: int, more: bool}
     */
    private function pickPage(array $f, int $seed, int $page): array
    {
        $sort = $f['sort'] ?? 'random';
        $q = $this->pickQuery($f);
        if ($sort === 'random') {
            $ids = $q->pluck('id')->all();
            sort($ids);
            $ids = (new Randomizer(new Mt19937($seed)))->shuffleArray($ids);
            $total = count($ids);
            $slice = array_slice($ids, ($page - 1) * self::PAGE, self::PAGE);
            $rank = array_flip($slice);
            $products = Product::with('image')->whereIn('id', $slice)->get()
                ->sortBy(fn ($p) => $rank[$p->id])->values();
        } else {
            $total = (clone $q)->count();
            [$col, $dir] = match ($sort) {
                'newest' => ['created', 'desc'],
                'price_asc' => ['price', 'asc'],
                'price_desc' => ['price', 'desc'],
                default => ['name', 'asc'],
            };
            $products = $q->with('image')->orderBy($col, $dir)->orderBy('id')
                ->skip(($page - 1) * self::PAGE)->take(self::PAGE)->get();
        }

        return [
            'items' => $products->map(fn ($p) => $this->item($p) + [
                'category' => $p->category,
                'image' => $p->imageUrl(),
            ]),
            'total' => $total,
            'more' => $page * self::PAGE < $total,
        ];
    }

    /** Choices for the category chips and the advanced filter lists (in-stock items only). */
    private function shelfOptions(): array
    {
        $distinct = fn (string $col) => Product::where('quantity', '>', 0)->where($col, '<>', '')
            ->distinct()->orderBy($col)->pluck($col);
        $categories = $distinct('category');
        if (Product::where('quantity', '>', 0)->where('category', '')->exists()) {
            $categories->push('Other');
        }

        return [
            'categories' => $categories,
            'sizes' => $distinct('size'),
            'colors' => $distinct('color'),
            'brands' => $distinct('brand'),
        ];
    }

    /** Exact barcode first, otherwise a name/brand/color search. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['data' => []]);
        }
        $exact = Product::where('barcode', $q)->first();
        if ($exact) {
            return response()->json(['data' => [$this->item($exact)], 'exact' => true]);
        }
        $query = Product::query();
        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('barcode', 'like', $like)
                ->orWhere('brand', 'like', $like)->orWhere('size', 'like', $like)->orWhere('color', 'like', $like));
        }

        return response()->json(['data' => $query->orderBy('name')->limit(20)->get()->map(fn ($p) => $this->item($p)), 'exact' => false]);
    }

    public function sale(Request $request): JsonResponse
    {
        $v = $request->validate(SaleService::rules());
        $r = $this->sales->create($request->user(), $v);
        $sale = $r['sale'];

        return response()->json([
            'data' => $sale,
            'quantities' => (object) $r['quantities'],
            'receipt_url' => route('admin.pos.receipt', $sale->code),
            'replayed' => $r['replayed'],   // true: this sale was already saved by an earlier attempt, nothing charged twice
        ], $r['replayed'] ? 200 : 201);
    }

    /** "Did this sale go through?" — the POS asks after a reload or a lost connection, before ringing up again. */
    public function status(Request $request): JsonResponse
    {
        $ref = (string) $request->validate(['ref' => ['required', 'string', 'max:64']])['ref'];
        $sale = $this->sales->status($request->user(), $ref);

        return response()->json($sale
            ? ['recorded' => true, 'data' => $sale, 'receipt_url' => route('admin.pos.receipt', $sale->code)]
            : ['recorded' => false]);
    }

    public function receipt(string $code): View
    {
        $number = Sale::numberFromCode($code);
        abort_if($number === null, 404);

        return view('admin.receipt', [
            'sale' => Sale::with('lines')->findOrFail($number),
            'store' => $this->settings->all(),
            // Discount detail recorded by the web POS: list price per line, and the peso discount with its reason.
            'lineDiscounts' => \Illuminate\Support\Facades\DB::table('pos_sale_line_discounts')->where('sale_number', $number)->get()->keyBy('line_no'),
            'fixedDiscount' => \Illuminate\Support\Facades\DB::table('pos_sale_discounts')->where('sale_number', $number)->first(),
        ]);
    }

    private function item(Product $p): array
    {
        return [
            'id' => $p->id, 'barcode' => $p->barcode, 'name' => $p->name,
            'size' => $p->size, 'color' => $p->color, 'price' => $p->price, 'quantity' => $p->quantity,
        ];
    }
}
