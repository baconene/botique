{{-- Shared header for Financials: title, tabs (Summary | Ledger | Performance) and the collapsible filter. --}}
@php($q = $f->query())
<div class="page-head">
    <div>
        <span class="eyebrow">Financials · {{ $startDay === 1 ? 'Calendar-month periods' : 'Periods start on day '.$startDay }}</span>
        <h1>{{ $title }}</h1>
        <p class="muted">{{ $periodLabel }}@if ($f->tender) · {{ $f->tender }}@endif @if ($f->channel) · {{ $f->channel }}@endif</p>
    </div>
    <div class="report-actions">
        @if ($canAdjust)
            <a class="btn ghost" href="{{ route('admin.finance.adjustments.create', 'income') }}">+ Income</a>
            <a class="btn accent" href="{{ route('admin.finance.adjustments.create', 'expense') }}">+ Expense</a>
        @endif
        <button type="button" class="btn ghost print-report">Print</button>
    </div>
</div>
<nav class="section-tabs nycah-tabs fin-tabs" aria-label="Financials">
    <a href="{{ route('admin.finance.summary', $q) }}" @if(request()->routeIs('admin.finance.summary')) aria-current="page" @endif>Summary</a>
    <a href="{{ route('admin.finance.ledger', $q) }}" @if(request()->routeIs('admin.finance.ledger')) aria-current="page" @endif>Ledger</a>
    <a href="{{ route('admin.finance.performance', $q) }}" @if(request()->routeIs('admin.finance.performance')) aria-current="page" @endif>Performance</a>
    <a href="{{ route('admin.finance.history') }}">Change history</a>
</nav>
<details class="panel filter-fold" @if ($f->count()) open @endif>
    <summary><span>Filters</span>@if ($f->count())<span class="badge">{{ $f->count() }} on</span>@else<span class="muted">This period · all tenders · all channels</span>@endif</summary>
    <form class="fold-row fin-filter" method="get" data-fin-filter>
        <div class="field"><label for="period">Period</label><select id="period" name="period" data-fin-period>
            @foreach (\App\Services\Pos\Finance\Filters::PERIODS as $k => $label)<option value="{{ $k }}" @selected($f->period === $k)>{{ $label }}</option>@endforeach
        </select></div>
        <div class="field fin-custom" @if ($f->period !== 'custom') hidden @endif><label for="from">From</label><input id="from" type="date" name="from" value="{{ $f->range->from->toDateString() }}"></div>
        <div class="field fin-custom" @if ($f->period !== 'custom') hidden @endif><label for="to">To</label><input id="to" type="date" name="to" value="{{ $f->range->to->toDateString() }}"></div>
        <div class="field"><label for="tender">Payment tender</label><select id="tender" name="tender"><option value="">All tenders</option>@foreach ($tenders as $t)<option @selected($f->tender === $t)>{{ $t }}</option>@endforeach</select></div>
        <div class="field"><label for="channel">Sales channel</label><select id="channel" name="channel"><option value="">All channels</option>@foreach ($channels as $c)<option @selected($f->channel === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="fold-actions"><button class="btn accent">Show</button><a class="btn ghost" href="{{ url()->current() }}">Reset</a></div>
    </form>
</details>
@push('scripts')
<script>
document.querySelectorAll('[data-fin-period]').forEach((s) => s.addEventListener('change', () => {
    document.querySelectorAll('.fin-custom').forEach((el) => { el.hidden = s.value !== 'custom'; });
}));
</script>
@endpush
