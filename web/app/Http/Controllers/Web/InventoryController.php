<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Product;
use App\Models\Pos\Sale;
use App\Services\Pos\CheckoutOptions;
use App\Services\Pos\ProductImages;
use App\Services\Pos\ProductService;
use App\Services\Pos\ReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Online inventory: the same items, stock and rules as the Windows POS. */
class InventoryController extends Controller
{
    public function __construct(private ProductService $products, private ProductImages $images) {}

    public function index(Request $request): View
    {
        $v = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:100'],
            'low' => ['nullable', 'boolean'],
        ]);
        $query = Product::query()->with('image')->orderBy('name')->orderBy('color')->orderBy('size');
        foreach (preg_split('/\s+/', trim($v['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('barcode', 'like', $like)
                ->orWhere('brand', 'like', $like)->orWhere('category', 'like', $like)
                ->orWhere('size', 'like', $like)->orWhere('color', 'like', $like));
        }
        if (! empty($v['category'])) {
            $query->where('category', $v['category']);
        }
        if (! empty($v['low'])) {
            $query->whereColumn('quantity', '<=', 'reorder_level');
        }

        return view('admin.inventory.index', [
            'products' => $query->paginate(50)->withQueryString(),
            'categories' => Product::where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'filters' => $v,
            'totals' => [
                'items' => Product::count(),
                'units' => (int) Product::where('quantity', '>', 0)->sum('quantity'),
                'retail' => (float) Product::where('quantity', '>', 0)->selectRaw('SUM(quantity * price) as v')->value('v'),
                'low' => Product::whereColumn('quantity', '<=', 'reorder_level')->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        // "Add variant": prefill from an existing item (new size/color, new barcode).
        $template = $request->filled('from') ? Product::with('image')->find($request->query('from')) : null;

        return view('admin.inventory.form', ['product' => null, 'template' => $template, 'categories' => $this->categories()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(ProductService::rules(null) + ProductImages::rules());
        $p = $this->products->create(collect($v)->except(ProductImages::FIELDS)->all(), $request->user());
        $this->saveSwatches($request, $p->color);
        $photo = $this->images->applyForm($p, $v, $request->file('photo'));
        if (! $photo && $request->filled('copy_photo_from') && ($from = Product::with('image')->find($request->input('copy_photo_from'))) && $from->image) {
            $this->images->assign($p, $from->image->path);   // "Add variant" keeps the style's photo
        }

        return redirect()->route('admin.inventory.index', ['q' => $p->barcode])
            ->with('status', "Added {$p->name} ({$p->barcode})".($photo ? ", {$photo}" : '').'.');
    }

    public function edit(Product $product): View
    {
        $product->load('image');
        $siblings = Product::where('name', $product->name)->where('brand', $product->brand)->where('id', '!=', $product->id)->get(['id', 'color']);

        return view('admin.inventory.form', [
            'product' => $product, 'template' => null, 'categories' => $this->categories(),
            'sameColor' => $siblings->where('color', $product->color)->count(), 'sameStyle' => $siblings->count(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $v = $request->validate(ProductService::rules($product) + ProductImages::rules());
        $p = $this->products->update($product, collect($v)->except(ProductImages::FIELDS)->all(), $request->user());
        $this->saveSwatches($request, $p->color);
        $photo = $this->images->applyForm($p, $v, $request->file('photo'));

        return redirect()->route('admin.inventory.index', ['q' => $p->barcode])
            ->with('status', "Saved {$p->name}. On hand: {$p->quantity}".($photo ? ", {$photo}" : '').'.');
    }

    /** Shades picked with the colour picker, for the colour names this item uses. */
    private function saveSwatches(Request $request, ?string $color): void
    {
        $hex = $request->input('color_hex');
        if (! is_array($hex)) {
            return;
        }
        $names = array_map('mb_strtolower', \App\Services\Pos\ColorPalette::split($color));
        \App\Services\Pos\ColorPalette::set(array_filter($hex, fn ($h, $n) => in_array(mb_strtolower(trim((string) $n)), $names, true), ARRAY_FILTER_USE_BOTH));
    }

    /** Serves uploaded product photos (no storage:link needed on the server). */
    public function media(string $file)
    {
        $path = 'products/'.$file;
        abort_unless(Storage::disk(ProductImages::DISK)->exists($path), 404);

        return Storage::disk(ProductImages::DISK)->response($path, null, ['Cache-Control' => 'public, max-age=604800']);
    }

    public function adjust(Request $request, Product $product): RedirectResponse
    {
        $v = $request->validate(ProductService::adjustRules());
        $p = $this->products->adjust($product, (int) $v['delta'], $v['reason'] ?? null, $request->user());

        return back()->with('status', "{$p->name} ".($v['delta'] > 0 ? '+' : '').$v['delta'].". Now {$p->quantity} on hand.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $name = $product->name;
        $this->products->delete($product);

        return back()->with('status', "Deleted {$name}. Past sales keep their records.");
    }

    private function categories()
    {
        return app(ReferenceData::class)->options('category');
    }

    /** Movement reasons as staff read them. */
    public const REASONS = [
        'sale' => 'Sold', 'refund' => 'Refunded, back in stock', 'received' => 'Received', 'adjustment' => 'Adjusted',
        'web adjust' => 'Adjusted', 'edit' => 'Count edited', 'new item' => 'Opening stock', 'stock count' => 'Opening stock (count)',
        'parcel' => 'Sent to seller', 'parcel return' => 'Returned by seller', 'parcel cancelled' => 'Parcel cancelled, back in stock', 'parcel deleted' => 'Parcel deleted, back in stock',
    ];

    /** Product details for the inventory drawer: the item, its stock in / out history and where it sold. */
    public function details(Product $product): View
    {
        $product->load('image');
        $moves = DB::table('stock_movements')->where('product_id', $product->id);
        $history = (clone $moves)->orderByDesc('created')->orderByDesc('id')->limit(50)->get();
        $codes = $history->whereIn('reason', ['sale', 'refund'])->pluck('reference')->filter()->unique();
        $numbers = $codes->map(fn ($c) => Sale::numberFromCode($c))->filter()->values();
        $channelOf = $numbers->isEmpty() ? collect() : Sale::whereIn('number', $numbers->all())->pluck('channel', 'number');

        // Where it sold: units on receipts that were not refunded, by sales channel (blank = In store, the registers).
        $byChannel = DB::table('sale_lines')->join('sales', 'sales.number', '=', 'sale_lines.sale_number')
            ->where('sale_lines.product_id', $product->id)->where('sales.refunded', false)
            ->selectRaw('sales.channel as channel, SUM(sale_lines.quantity) as units, SUM(sale_lines.quantity * sale_lines.unit_price) as revenue, MAX(sales.sale_date) as last_sold')
            ->groupBy('sales.channel')->get()
            ->groupBy(fn ($r) => CheckoutOptions::label($r->channel))
            ->map(fn ($rows, $name) => (object) ['channel' => $name, 'units' => (int) $rows->sum('units'), 'revenue' => (float) $rows->sum('revenue'), 'last_sold' => $rows->max('last_sold')])
            ->sortByDesc('units')->values();

        return view('admin.inventory.details', [
            'product' => $product,
            'history' => $history->map(function ($m) use ($channelOf) {
                $n = in_array($m->reason, ['sale', 'refund'], true) ? Sale::numberFromCode((string) $m->reference) : null;
                $m->label = self::REASONS[$m->reason] ?? ucfirst((string) $m->reason);
                $m->sale_code = $n ? (string) $m->reference : null;
                $m->parcel_code = str_starts_with((string) $m->reason, 'parcel') && str_starts_with((string) $m->reference, 'PCL-') ? (string) $m->reference : null;
                $m->channel = $n !== null && $channelOf->has($n) ? CheckoutOptions::label($channelOf[$n]) : null;

                return $m;
            }),
            'moves' => (clone $moves)->count(),
            'stockIn' => (int) (clone $moves)->where('change_qty', '>', 0)->sum('change_qty'),
            'stockOut' => (int) -(clone $moves)->where('change_qty', '<', 0)->sum('change_qty'),
            'byChannel' => $byChannel,
        ]);
    }
}
