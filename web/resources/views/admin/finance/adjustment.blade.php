@extends('layouts.admin')
@php($a = $adjustment ?? null)
@php($cs = config('pos.currency_symbol'))
@section('title', $a ? 'Edit '.$a->code : ($side === 'income' ? 'Add income' : 'Add expense'))
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.finance.ledger') }}">Financials</a></span>
        <h1>{{ $a ? 'Edit '.$a->code : ($side === 'income' ? 'Add an income adjustment' : 'Add an expense adjustment') }}</h1>
        <p class="muted">{{ $side === 'income' ? 'Money that came in outside the POS: a consignment payout, wholesale order, pop-up sales, owner funds…' : 'Money paid out: production, packaging, shipping, rent, ads, fees…' }} @if ($a) Saving keeps a copy of the current version in the change history. @else It goes straight to the ledger. You can edit, cancel or delete it later; every change is kept in the change history. @endif</p>
    </div>
</div>
@if ($a && ($a->is_reversal || $a->cancelled_at))
    <div class="flash bad" role="alert">{{ $a->code }} is cancelled, so it can no longer be edited. Delete it from the ledger, or add a new adjustment.</div>
@endif
<form class="panel form-panel" method="post" action="{{ $a ? route('admin.finance.adjustments.update', $a->id) : route('admin.finance.adjustments.store', $side) }}" data-once>
    @csrf
    @if ($a) @method('PUT') @endif
    <input type="hidden" name="client_ref" value="{{ old('client_ref', $clientRef) }}">
    <div class="form-grid">
        <div class="field"><label for="amount">Amount ({{ config('pos.currency_symbol') }}) *</label><input id="amount" name="amount" value="{{ old('amount', $a ? number_format(abs($a->amount_cents) / 100, 2, '.', '') : '') }}" required inputmode="decimal" placeholder="0.00" autofocus>@error('amount')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="entry_date">Date *</label><input id="entry_date" type="date" name="entry_date" value="{{ old('entry_date', $a ? substr((string) $a->entry_date, 0, 10) : now()->toDateString()) }}" required>@error('entry_date')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="category">Category *</label><input id="category" name="category" value="{{ old('category', $a->category ?? '') }}" required maxlength="60" list="categories" placeholder="Choose or type">
            <datalist id="categories">@foreach ($categories as $c)<option>{{ $c }}</option>@endforeach</datalist>@error('category')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="tender">{{ $side === 'income' ? 'Received by' : 'Paid with' }}</label><select id="tender" name="tender"><option value="">Not set</option>@foreach ($tenders as $t)<option @selected(old('tender', $a->tender ?? '') === $t)>{{ $t }}</option>@endforeach</select></div>
        @if ($side === 'income')
            <div class="field"><label for="channel">Sales channel</label><select id="channel" name="channel"><option value="">None</option>@foreach ($channels as $c)<option @selected(old('channel', $a->channel ?? '') === $c)>{{ $c }}</option>@endforeach</select><small class="muted">Set it when the income came from a channel (e.g. a Shopee payout), so it counts in that channel.</small></div>
        @endif
        @if ($a)<div class="field full"><label for="reason">Why are you changing it?</label><input id="reason" name="reason" maxlength="500" placeholder="e.g. wrong amount entered"><small class="muted">Saved with the snapshot in the change history.</small></div>@endif
        <div class="field full"><label for="description">Description</label><input id="description" name="description" value="{{ old('description', $a->description ?? '') }}" maxlength="500" placeholder="{{ $side === 'income' ? 'e.g. Kultura Shop payout for November' : 'e.g. 200 mailer bags from supplier' }}"></div>
    </div>
    <div class="form-actions"><button class="btn accent" type="submit" @disabled($a && ($a->is_reversal || $a->cancelled_at))>{{ $a ? 'Save changes' : 'Record '.$side }}</button><a class="btn ghost" href="{{ url()->previous() }}">Back</a></div>
</form>
@if ($a && isset($history) && $history->count())
    <section class="panel section-space">
        <div class="section-heading"><h2>Change history of {{ $a->code }}</h2><a class="text-link" href="{{ route('admin.finance.history', ['q' => $a->code]) }}">Open full history</a></div>
        <ol class="audit-mini">@foreach ($history as $h)<li><span class="badge audit-{{ $h->action }}">{{ ucfirst($h->action) }}</span> {{ \Illuminate\Support\Carbon::parse($h->created_at)->format('M j, Y · g:i A') }} · {{ $h->staff_name ?: 'staff' }}@if ($h->reason !== '') · “{{ $h->reason }}”@endif</li>@endforeach</ol>
    </section>
@endif
@push('scripts')
<script>
// One click, one entry: the button locks after the first submit (the server also ignores a repeated client_ref).
document.querySelectorAll('form[data-once]').forEach((f) => f.addEventListener('submit', () => { const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Saving…'; }));
</script>
@endpush
@endsection
