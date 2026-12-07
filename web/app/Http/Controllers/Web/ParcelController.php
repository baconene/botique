<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Parcel;
use App\Models\Pos\Product;
use App\Models\Pos\Seller;
use App\Services\Pos\ParcelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Parcels: stock sent to external sellers on consignment. */
class ParcelController extends Controller
{
    public function __construct(private ParcelService $parcels) {}

    public function index(Request $request): View
    {
        $v = $request->validate([
            'seller' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Parcel::STATUSES))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = Parcel::with('seller')->withSum('lines as pieces', 'quantity')->withSum('lines as back', 'returned')
            ->orderByDesc('sent_on')->orderByDesc('id');
        if (! empty($v['seller'])) {
            $query->where('seller_id', $v['seller']);
        }
        if (! empty($v['status'])) {
            $query->where('status', $v['status']);
        }
        if (! empty($v['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $v['q']).'%';
            $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('tracking_no', 'like', $like)->orWhere('courier', 'like', $like));
        }

        return view('admin.parcels.index', [
            'parcels' => $query->paginate(30)->withQueryString(),
            'sellers' => Seller::orderBy('name')->get(['id', 'name']),
            'filters' => $v,
        ]);
    }

    public function create(Request $request): View
    {
        $sellers = Seller::where('active', true)->orderBy('name')->get();

        return view('admin.parcels.form', [
            'sellers' => $sellers,
            'selected' => (int) $request->query('seller', $sellers->count() === 1 ? $sellers->first()->id : 0),
            'products' => Product::where('quantity', '>', 0)->orderBy('category')->orderBy('name')->orderBy('color')->get()
                ->sortBy(fn ($p) => $p->category.'|'.$p->name.'|'.$p->color.'|'.str_pad((string) \App\Services\Pos\Reports\SellerInsights::sizeRank((string) $p->size), 3, '0', STR_PAD_LEFT))
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'seller_id' => ['required', 'integer', Rule::exists('pos_sellers', 'id')->where('active', true)],
            'sent_on' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'courier' => ['nullable', 'string', 'max:100'],
            'tracking_no' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [], ['seller_id' => 'seller', 'sent_on' => 'date sent']);

        $parcel = $this->parcels->send($v, $v['qty'] ?? [], $request->user('staff'));
        $pieces = $parcel->lines->sum('quantity');

        return redirect()->route('admin.parcels.show', $parcel)
            ->with('status', "Parcel {$parcel->code} recorded: {$pieces} ".($pieces === 1 ? 'piece' : 'pieces')." to {$parcel->seller->name}, taken out of stock.");
    }

    public function show(Parcel $parcel): View
    {
        $parcel->load('seller', 'lines');

        return view('admin.parcels.show', ['parcel' => $parcel]);
    }

    public function update(Request $request, Parcel $parcel): RedirectResponse
    {
        $v = $request->validate([
            'status' => ['nullable', Rule::in(['in_transit', 'delivered'])],
            'delivered_on' => ['nullable', 'date'],
            'courier' => ['nullable', 'string', 'max:100'],
            'tracking_no' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->parcels->update($parcel, $v);

        return redirect()->route('admin.parcels.show', $parcel)->with('status', 'Parcel updated.');
    }

    public function returns(Request $request, Parcel $parcel): RedirectResponse
    {
        $v = $request->validate(['returned' => ['required', 'array'], 'returned.*' => ['nullable', 'integer', 'min:0', 'max:100000']]);
        $n = $this->parcels->recordReturns($parcel, $v['returned']);

        return redirect()->route('admin.parcels.show', $parcel)->with('status', "{$n} returned ".($n === 1 ? 'piece' : 'pieces').' put back in stock.');
    }

    /** Deletes a parcel (pieces still with the seller go back into stock) after saving a copy in the change history. */
    public function destroy(Request $request, string $code): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the parcel is deleted. It is kept in the change history.']);
        $parcel = Parcel::where('code', $code)->first();
        $sellerId = $parcel?->seller_id;
        $back = $this->parcels->delete($code, trim($v['reason']), $request->user('staff'));
        if ($back === null) {
            return redirect()->route('admin.parcels.index')->with('status', "Parcel {$code} was already deleted.");
        }

        return redirect()->to($sellerId ? route('admin.sellers.show', $sellerId) : route('admin.parcels.index'))
            ->with('status', "Parcel {$code} deleted.".($back ? " {$back} ".($back === 1 ? 'piece' : 'pieces').' went back into stock.' : '').' A copy is kept in the change history.');
    }

    public function cancel(Parcel $parcel): RedirectResponse
    {
        $n = $this->parcels->cancel($parcel);

        return redirect()->route('admin.parcels.show', $parcel)->with('status', "Parcel cancelled. {$n} ".($n === 1 ? 'piece' : 'pieces').' put back in stock.');
    }
}
