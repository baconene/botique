@extends('layouts.admin')
@section('title', $side === 'income' ? 'Add income' : 'Add expense')
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.finance.ledger') }}">Financials</a></span>
        <h1>{{ $side === 'income' ? 'Add an income adjustment' : 'Add an expense adjustment' }}</h1>
        <p class="muted">{{ $side === 'income' ? 'Money that came in outside the POS: a consignment payout, wholesale order, pop-up sales, owner funds…' : 'Money paid out: production, packaging, shipping, rent, ads, fees…' }} It goes straight to the ledger. To undo it later, cancel it there; it is never deleted.</p>
    </div>
</div>
<form class="panel form-panel" method="post" action="{{ route('admin.finance.adjustments.store', $side) }}" data-once>
    @csrf
    <input type="hidden" name="client_ref" value="{{ old('client_ref', $clientRef) }}">
    <div class="form-grid">
        <div class="field"><label for="amount">Amount ({{ config('pos.currency_symbol') }}) *</label><input id="amount" name="amount" value="{{ old('amount') }}" required inputmode="decimal" placeholder="0.00" autofocus>@error('amount')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="entry_date">Date *</label><input id="entry_date" type="date" name="entry_date" value="{{ old('entry_date', now()->toDateString()) }}" required>@error('entry_date')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="category">Category *</label><input id="category" name="category" value="{{ old('category') }}" required maxlength="60" list="categories" placeholder="Choose or type">
            <datalist id="categories">@foreach ($categories as $c)<option>{{ $c }}</option>@endforeach</datalist>@error('category')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="tender">{{ $side === 'income' ? 'Received by' : 'Paid with' }}</label><select id="tender" name="tender"><option value="">Not set</option>@foreach ($tenders as $t)<option @selected(old('tender') === $t)>{{ $t }}</option>@endforeach</select></div>
        @if ($side === 'income')
            <div class="field"><label for="channel">Sales channel</label><select id="channel" name="channel"><option value="">None</option>@foreach ($channels as $c)<option @selected(old('channel') === $c)>{{ $c }}</option>@endforeach</select><small class="muted">Set it when the income came from a channel (e.g. a Shopee payout), so it counts in that channel.</small></div>
        @endif
        <div class="field full"><label for="description">Description</label><input id="description" name="description" value="{{ old('description') }}" maxlength="500" placeholder="{{ $side === 'income' ? 'e.g. Kultura Shop payout for November' : 'e.g. 200 mailer bags from supplier' }}"></div>
    </div>
    <div class="form-actions"><button class="btn accent" type="submit">Record {{ $side }}</button><a class="btn ghost" href="{{ route('admin.finance.ledger') }}">Cancel</a></div>
</form>
@push('scripts')
<script>
// One click, one entry: the button locks after the first submit (the server also ignores a repeated client_ref).
document.querySelectorAll('form[data-once]').forEach((f) => f.addEventListener('submit', () => { const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Saving…'; }));
</script>
@endpush
@endsection
