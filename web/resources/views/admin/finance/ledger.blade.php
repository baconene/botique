@extends('layouts.admin')
@section('title', 'Ledger')
@php
    $L = \App\Support\Look::class;
    $m = fn ($c) => $L::money($c / 100);
    $sm = fn ($c) => ($c < 0 ? '−' : '').$L::money(abs($c) / 100);
    $kinds = \App\Services\Pos\Finance\Ledger::KINDS;
    $tone = ['sale' => 'ok', 'cancellation' => 'bad', 'income' => 'ok', 'expense' => 'warn', 'reversal' => ''];
    $canCancelSale = auth('staff')->user()->hasPermission('refund');
@endphp
@section('content')
@include('admin.finance.head', ['title' => 'Ledger'])

<section class="metric-grid report-kpis kpi-4" aria-label="Balance">
    <div class="stat"><span>Opening balance</span><strong>{{ $sm($opening) }}</strong><small>Before {{ $f->range->from->format('M j, Y') }}</small></div>
    <div class="stat"><span>Money in</span><strong>+{{ $m($totals['in']) }}</strong><small>{{ $totals['count'] }} entries</small></div>
    <div class="stat"><span>Money out</span><strong>−{{ $m($totals['out']) }}</strong><small>Cancellations and expenses</small></div>
    <div class="stat featured"><span>Closing balance</span><strong>{{ $sm($closing) }}</strong><small>As of {{ ($f->range->to->lt(now()) ? $f->range->to : now())->format('M j, Y') }}</small></div>
</section>

<div class="ledger-tools">
    <nav class="chip-row" aria-label="Entry type">
        <a href="{{ route('admin.finance.ledger', array_merge($f->query(), ['q' => $ledgerFilters['q'] ?? null])) }}" @if (empty($ledgerFilters['kind'])) aria-current="true" @endif>All entries</a>
        @foreach ($kinds as $k => $label)<a href="{{ route('admin.finance.ledger', array_merge($f->query(), ['kind' => $k, 'q' => $ledgerFilters['q'] ?? null])) }}" @if (($ledgerFilters['kind'] ?? '') === $k) aria-current="true" @endif>{{ $label }}</a>@endforeach
    </nav>
    <form method="get" class="ledger-search">
        @foreach ($f->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @if (!empty($ledgerFilters['kind']))<input type="hidden" name="kind" value="{{ $ledgerFilters['kind'] }}">@endif
        <input type="search" name="q" value="{{ $ledgerFilters['q'] ?? '' }}" placeholder="Search reference, description, category" aria-label="Search the ledger">
        <a class="btn ghost small" href="{{ route('admin.finance.ledger.export', $f->query()) }}">Download CSV</a>
    </form>
</div>

<div class="panel table-panel ledger-panel" style="padding:0">
    <div class="table-scroll" role="region" aria-label="Ledger entries" tabindex="0"><table class="data ledger-table"><thead><tr><th>Date</th><th>Entry</th><th>Category</th><th>Tender · channel</th><th class="num">In</th><th class="num">Out</th><th class="num">Balance</th><th><span class="visually-hidden">Actions</span></th></tr></thead><tbody>
    @forelse ($entries as $e)
        <tr class="ledger-{{ $e->kind }} {{ $e->cancelled ? 'is-voided' : '' }}">
            <td class="ledger-date">{{ $e->at->format('M j, Y') }}<small class="cell-sub">{{ $e->at->format('g:i A') }}</small></td>
            <td>
                <span class="badge {{ $tone[$e->kind] }}">{{ $kinds[$e->kind] }}</span>
                @if ($e->sale_number)<a href="{{ route('admin.pos.receipt', $e->ref) }}" target="_blank" rel="noopener"><strong>{{ $e->ref }}</strong></a>@else<strong>{{ $e->ref }}</strong>@endif
                @if ($e->cancelled)<span class="badge">{{ $e->kind === 'sale' ? 'Cancelled later' : 'Cancelled' }}</span>@endif
                <small class="cell-sub">{{ $e->description }}@if ($e->staff && $e->kind !== 'sale') · {{ $e->staff }}@endif</small>
            </td>
            <td>{{ $e->category }}</td>
            <td>{{ $e->tender ?: '—' }}@if ($e->channel)<small class="cell-sub">{{ $e->channel }}</small>@endif</td>
            <td class="num amt-in">{{ $e->amount > 0 ? $m($e->amount) : '' }}</td>
            <td class="num amt-out">{{ $e->amount < 0 ? $m(-$e->amount) : '' }}</td>
            <td class="num ledger-balance">{{ $sm($e->balance) }}</td>
            <td class="num">
                @if ($canAdjust && $e->adjustment_id && $e->kind !== 'reversal' && ! $e->cancelled)
                    <details class="ledger-cancel">
                        <summary class="btn small ghost">Cancel</summary>
                        <form class="ledger-cancel-form" method="post" action="{{ route('admin.finance.adjustments.cancel', $e->adjustment_id) }}">
                            @csrf
                            <input type="hidden" name="client_ref" value="{{ \Illuminate\Support\Str::uuid() }}">
                            <label>Why cancel {{ $e->ref }}?<input name="reason" maxlength="500" placeholder="e.g. entered twice"></label>
                            <button class="btn small danger" type="submit">Add reversal</button>
                            <small class="muted">The entry stays; a reversal of {{ $sm(-$e->amount) }} is added today.</small>
                        </form>
                    </details>
                @elseif ($canCancelSale && $e->kind === 'sale' && ! $e->cancelled)
                    <details class="ledger-cancel">
                        <summary class="btn small ghost">Cancel order</summary>
                        <form class="ledger-cancel-form" method="post" action="{{ route('admin.sales.cancel', $e->ref) }}" onsubmit="return confirm('Cancel order {{ $e->ref }}? Its items go back into stock and {{ $m($e->amount) }} is taken off the ledger today.')">
                            @csrf
                            <input type="hidden" name="client_ref" value="{{ \Illuminate\Support\Str::uuid() }}">
                            <label>Reason<input name="reason" required maxlength="500" placeholder="e.g. customer changed their mind"></label>
                            <button class="btn small danger" type="submit">Cancel order</button>
                        </form>
                    </details>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty-note">No entries in this period.</td></tr>
    @endforelse
    @if (! $entries->hasMorePages())
        <tr class="ledger-opening"><td class="ledger-date">{{ $f->range->from->format('M j, Y') }}</td><td><strong>Opening balance</strong><small class="cell-sub">Everything recorded before this period</small></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="hide-narrow"></td><td class="num ledger-balance">{{ $sm($opening) }}</td><td class="hide-narrow"></td></tr>
    @endif
    </tbody></table></div>
</div>
@include('admin.reports.pagination', ['paginator' => $entries])
<p class="report-note">Newest first. Balance = opening balance + every entry up to that row, in date order. Records are never deleted: a cancelled order or adjustment keeps its row and gets an opposite entry dated when it was cancelled. Type and search filters only hide rows; balances always include every entry.</p>
@endsection
