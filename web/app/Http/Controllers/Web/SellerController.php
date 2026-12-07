<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Pos\Seller;
use App\Services\Pos\Reports\SellerInsights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** External sellers (consignment partners) and their dashboards. */
class SellerController extends Controller
{
    public function __construct(private SellerInsights $insights) {}

    public function index(Request $request): View
    {
        $v = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'show' => ['nullable', 'in:active,all']]);
        $query = Seller::query()->orderBy('name');
        if (($v['show'] ?? 'active') === 'active') {
            $query->where('active', true);
        }
        if (! empty($v['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $v['q']).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('contact_person', 'like', $like)
                ->orWhere('platform', 'like', $like)->orWhere('address', 'like', $like));
        }
        $totals = $this->insights->totalsBySeller();

        return view('admin.parcels.sellers', [
            'sellers' => $query->get(),
            'totals' => $totals,
            'filters' => $v,
            'overall' => (object) [
                'sellers' => Seller::where('active', true)->count(),
                'sent' => $totals->sum('sent'),
                'holding' => $totals->sum('holding'),
                'in_transit' => $totals->sum('in_transit'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.parcels.seller-form', ['seller' => new Seller]);
    }

    public function store(Request $request): RedirectResponse
    {
        $seller = Seller::create($this->validated($request));

        return redirect()->route('admin.sellers.show', $seller)->with('status', "{$seller->name} was added. Send them their first parcel when ready.");
    }

    public function show(Seller $seller): View
    {
        return view('admin.parcels.seller', ['seller' => $seller] + $this->insights->forSeller($seller));
    }

    public function edit(Seller $seller): View
    {
        return view('admin.parcels.seller-form', ['seller' => $seller]);
    }

    public function update(Request $request, Seller $seller): RedirectResponse
    {
        $seller->update($this->validated($request));

        return redirect()->route('admin.sellers.show', $seller)->with('status', 'Seller details saved.');
    }

    /** Deletes the seller and their parcels (pieces they still hold go back into stock), keeping copies in the change history. */
    public function destroy(Request $request, \App\Services\Pos\ParcelService $parcels, int $seller): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the seller is deleted. It is kept in the change history.']);
        $name = Seller::whereKey($seller)->value('name');
        $r = $parcels->deleteSeller($seller, trim($v['reason']), $request->user('staff'));
        if ($r === null) {
            return redirect()->route('admin.sellers.index')->with('status', 'That seller was already deleted.');
        }

        return redirect()->route('admin.sellers.index')->with('status', "{$name} deleted"
            .($r['parcels'] ? " with {$r['parcels']} ".($r['parcels'] === 1 ? 'parcel' : 'parcels') : '').'.'
            .($r['restocked'] ? " {$r['restocked']} ".($r['restocked'] === 1 ? 'piece' : 'pieces').' went back into stock.' : '')
            .' Copies are kept in the change history.');
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'platform' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['nullable', 'boolean'],
        ]);
        foreach (['contact_person', 'phone', 'email', 'address', 'platform'] as $f) {
            $v[$f] = trim((string) ($v[$f] ?? ''));
        }
        $v['name'] = trim($v['name']);
        $v['active'] = $request->boolean('active');

        return $v;
    }
}
