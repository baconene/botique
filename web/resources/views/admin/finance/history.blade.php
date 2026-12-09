@extends('layouts.admin')
@section('title', 'Change history')
@php($labels = ['created' => 'Added', 'edited' => 'Edited', 'cancelled' => 'Cancelled', 'deleted' => 'Deleted'])
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.finance.ledger') }}">Financials</a></span>
        <h1>Change history</h1>
        <p class="muted">Every income and expense adjustment that was added, edited, cancelled or deleted, and every deleted order, parcel and external seller, with a copy before and after. These records are never changed or removed.</p>
    </div>
</div>
<nav class="section-tabs nycah-tabs fin-tabs" aria-label="Financials">
    <a href="{{ route('admin.finance.summary') }}">Summary</a>
    <a href="{{ route('admin.finance.ledger') }}">Ledger</a>
    <a href="{{ route('admin.finance.performance') }}">Performance</a>
    <a href="{{ route('admin.finance.history') }}" aria-current="page">Change history</a>
</nav>

<div class="ledger-tools">
    <nav class="chip-row" aria-label="Type of change">
        <a href="{{ route('admin.finance.history', array_filter(['q' => $filters['q'] ?? null])) }}" @if (empty($filters['action']) && empty($filters['subject'])) aria-current="true" @endif>All changes</a>
        @foreach ($labels as $k => $label)<a href="{{ route('admin.finance.history', array_filter(['q' => $filters['q'] ?? null, 'action' => $k])) }}" @if (($filters['action'] ?? '') === $k && empty($filters['subject'])) aria-current="true" @endif>{{ $label }}</a>@endforeach
        @foreach (['sale' => 'Deleted orders', 'parcel' => 'Deleted parcels', 'seller' => 'Deleted sellers'] as $sk => $sl)<a href="{{ route('admin.finance.history', ['subject' => $sk]) }}" @if (($filters['subject'] ?? '') === $sk) aria-current="true" @endif>{{ $sl }}</a>@endforeach
    </nav>
    <form method="get" class="ledger-search">
        @if (!empty($filters['action']))<input type="hidden" name="action" value="{{ $filters['action'] }}">@endif
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Code, e.g. ADJ-00002, R001007, PCL-00001" aria-label="Find an adjustment">
        @if (!empty($filters['q']))<a class="btn ghost small" href="{{ route('admin.finance.history') }}">Show all</a>@endif
    </form>
</div>

@if ($rows->isEmpty())
    <div class="panel empty-state"><h2>No changes recorded{{ !empty($filters['q']) ? ' for '.$filters['q'] : '' }}</h2><p class="muted">Adding, editing, cancelling or deleting an adjustment is recorded here.</p></div>
@else
    <ol class="audit-list">
        @foreach ($rows as $r)
            <li class="panel audit-item audit-item-{{ $r->action }}">
                <div class="audit-head">
                    @php($subj = $r->subject ?? 'adjustment')
                    @php($isSale = $subj !== 'adjustment')
                    <span class="badge audit-{{ $r->action }}">{{ $labels[$r->action] ?? ucfirst($r->action) }}</span>
                    <strong>{{ $r->adjustment_code }}</strong>
                    <span class="muted">@if ($isSale){{ ['sale' => 'Cancelled order', 'parcel' => 'Parcel', 'seller' => 'External seller'][$subj] ?? ucfirst($subj) }}@else{{ ucfirst(($r->after['side'] ?? $r->before['side'] ?? '')) }}{{ ($r->after['is_reversal'] ?? $r->before['is_reversal'] ?? false) ? ' · reversal' : '' }}@endif</span>
                    <span class="audit-when">{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('M j, Y · g:i A') }} · {{ $r->staff_name ?: 'staff' }}</span>
                </div>
                @if ($r->reason !== '')<p class="audit-reason">“{{ $r->reason }}”</p>@endif
                @if ($r->changes)
                    <table class="data keep-table audit-diff">
                        <thead><tr><th>Field</th>@if ($r->action === 'edited' || $r->action === 'cancelled')<th>Before</th><th>After</th>@else<th>{{ $r->action === 'deleted' ? 'Deleted values' : 'Values' }}</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($r->changes as $field => [$b, $a])
                            <tr><th>{{ $field }}</th>
                                @if ($r->action === 'edited' || $r->action === 'cancelled')<td class="audit-old">{{ $b }}</td><td class="audit-new">{{ $a }}</td>
                                @else<td>{{ $a ?? $b }}</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                <details class="audit-raw"><summary>Full snapshot</summary>
                    <div class="audit-json">
                        @if ($r->before)<div><h4>Before</h4><pre>{{ json_encode($r->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                        @if ($r->after)<div><h4>After</h4><pre>{{ json_encode($r->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endif
                    </div>
                </details>
            </li>
        @endforeach
    </ol>
    @include('admin.reports.pagination', ['paginator' => $rows])
@endif
@endsection
