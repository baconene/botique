@extends('layouts.admin')
@section('title', $seller->exists ? 'Edit seller' : 'Add seller')
@section('content')
<div class="page-head">
    <div>
        <span class="eyebrow"><a href="{{ route('admin.sellers.index') }}">External sellers</a></span>
        <h1>{{ $seller->exists ? 'Edit '.$seller->name : 'Add an external seller' }}</h1>
        <p class="muted">Their details appear on their profile and on every parcel you send them.</p>
    </div>
</div>
<form class="panel form-panel" method="post" action="{{ $seller->exists ? route('admin.sellers.update', $seller) : route('admin.sellers.store') }}">
    @csrf
    @if ($seller->exists) @method('PUT') @endif
    <div class="form-grid">
        <div class="field full"><label for="name">Seller or shop name *</label><input id="name" name="name" value="{{ old('name', $seller->name) }}" required maxlength="150" autofocus></div>
        <div class="field"><label for="contact_person">Contact person</label><input id="contact_person" name="contact_person" value="{{ old('contact_person', $seller->contact_person) }}" maxlength="150"></div>
        <div class="field"><label for="platform">Where they sell</label><input id="platform" name="platform" value="{{ old('platform', $seller->platform) }}" maxlength="100" placeholder="e.g. their shop, Shopee, Instagram, bazaar" list="platforms">
            <datalist id="platforms"><option>Physical store</option><option>Shopee</option><option>Lazada</option><option>TikTok Shop</option><option>Facebook / Instagram</option><option>Bazaar / pop-up</option></datalist></div>
        <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" value="{{ old('phone', $seller->phone) }}" maxlength="60" inputmode="tel"></div>
        <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email', $seller->email) }}" maxlength="150"></div>
        <div class="field full"><label for="address">Delivery address</label><textarea id="address" name="address" rows="2" maxlength="500">{{ old('address', $seller->address) }}</textarea></div>
        <div class="field full"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="3" maxlength="2000" placeholder="Agreement, payout schedule, preferred courier…">{{ old('notes', $seller->notes) }}</textarea></div>
        <div class="field full"><label class="tb-toggle"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $seller->exists ? $seller->active : true))> Active (can receive new parcels)</label></div>
    </div>
    <div class="form-actions"><button class="btn accent" type="submit">{{ $seller->exists ? 'Save changes' : 'Add seller' }}</button><a class="btn ghost" href="{{ $seller->exists ? route('admin.sellers.show', $seller) : route('admin.sellers.index') }}">Cancel</a></div>
</form>
@endsection
