<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Product;
use App\Services\Pos\Reports\ProductInsights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Reports → Products: every item's sold / sent / held totals, and the full report of one item. */
class ProductReportController extends Controller
{
    public const SORTS = [
        'sold' => 'Best sellers', 'sent' => 'Most sent to sellers', 'held' => 'Most with sellers',
        'stock_low' => 'Lowest stock', 'name' => 'Name',
    ];

    public function __construct(private ProductInsights $insights) {}

    public function index(Request $request): View
    {
        $v = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:'.implode(',', array_keys(self::SORTS))],
        ]);
        $query = $this->insights->listQuery();
        foreach (preg_split('/\s+/', trim($v['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('barcode', 'like', $like)
                ->orWhere('size', 'like', $like)->orWhere('color', 'like', $like));
        }
        if (! empty($v['category'])) {
            $query->where('category', $v['category']);
        }
        match ($v['sort'] ?? 'sold') {
            'sent' => $query->orderByDesc('sent_units'),
            'held' => $query->orderByDesc('held_units'),
            'stock_low' => $query->orderBy('quantity'),
            'name' => $query->orderBy('name')->orderBy('color')->orderBy('size'),
            default => $query->orderByDesc('sold_units'),
        };
        $query->orderBy('name')->orderBy('color')->orderBy('size');

        return view('admin.reports.products', [
            'products' => $query->paginate(50)->withQueryString(),
            'categories' => DB::table('products')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
            'filters' => $v,
        ]);
    }

    public function show(Product $product): View
    {
        $history = DB::table('stock_movements')->where('product_id', $product->id)->orderByDesc('created')->orderByDesc('id')->paginate(25);

        return view('admin.reports.product', ['product' => $product->load('image'), 'history' => $history] + $this->insights->forProduct($product));
    }
}
