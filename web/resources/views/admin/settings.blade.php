@extends('layouts.admin')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><span class="eyebrow">Make it yours</span><h1>Settings & configuration</h1><p class="muted">The details behind a well-run boutique.</p></div></div>
<nav class="section-tabs" aria-label="Settings sections">
@if($canStore)<a href="#store-details">Store details</a><a href="#checkout">Checkout</a><a href="#tenders">Tender QR codes</a><a href="#accounting">Accounting period</a><a href="#catalogue">Catalogue lists</a>@endif
@if($canUsers)<a href="#user-types">User types</a><a href="#team">Staff accounts</a>@endif
@if($dataCounts)<a href="#delete-data">Delete data</a>@endif
</nav>
@if($canStore)
<section class="panel section-space" id="store-details">
<div class="section-heading"><div><span class="eyebrow">01 / Your boutique</span><h2>Store details</h2></div><span class="badge">Shared with registers</span></div>
<form method="post" action="{{ route('admin.settings.store') }}">@csrf @method('PUT')
<div class="form-grid">
@foreach(['StoreName'=>'Store name','Address'=>'Address','Phone'=>'Phone','TaxRatePercent'=>'Tax rate (%)','BarcodePrefix'=>'Barcode prefix'] as $key=>$label)
<div class="field"><label for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $settings[$key]) }}" @if($key==='StoreName') required maxlength="100" @elseif($key==='TaxRatePercent') type="number" min="0" max="30" step=".001" @elseif($key==='BarcodePrefix') maxlength="6" @endif></div>
@endforeach
<div class="field full"><label for="ReceiptFooter">Receipt footer</label><textarea id="ReceiptFooter" name="ReceiptFooter" rows="3" maxlength="1000">{{ old('ReceiptFooter', $settings['ReceiptFooter']) }}</textarea></div>
</div><button class="btn accent">Save store details</button>
</form></section>
<section id="checkout" class="section-space">
<div class="section-heading"><div><span class="eyebrow">Checkout</span><h2>Sales channels & payment tenders</h2></div><span class="badge">Shown in the web POS</span></div>
<p class="muted">One per line, in the order the POS shows them. The first line is selected by default (for tenders, Cash is selected if it is on the list). Past sales keep the channel and tender they were recorded with.</p>
<div class="two-col">
@foreach(['channels'=>['Sales channels','Where the customer bought: in store, online, Shopee, Lazada, TikTok Shop…'],'tenders'=>['Payment tenders','How they paid: cash, card, GCash, Maya, bank transfer… Change is worked out for "Cash".']] as $list=>[$label,$help])
<form class="panel" method="post" action="{{ route('admin.settings.checkout') }}">@csrf @method('PUT')
<input type="hidden" name="list" value="{{ $list }}">
<div class="field"><label for="checkout-{{ $list }}">{{ $label }}</label><textarea id="checkout-{{ $list }}" name="values" rows="6" maxlength="5000" required>{{ old('list')===$list ? old('values') : implode("\n", $checkout[$list]) }}</textarea><small class="muted">{{ $help }} Up to {{ \App\Services\Pos\CheckoutOptions::MAX_VALUES }} values, {{ \App\Services\Pos\CheckoutOptions::LIMITS[$list] }} characters each.@if($list==='tenders') The Windows registers keep offering Cash, Card and Other.@endif</small></div>
<button class="btn" type="submit">Save {{ strtolower($label) }}</button>
</form>
@endforeach
</div></section>
<section id="tenders" class="section-space">
<div class="section-heading"><div><span class="eyebrow">Payment tenders</span><h2>Tender details &amp; QR codes</h2></div><span class="badge">Shown at the web POS</span></div>
<p class="muted">For e-wallets and bank transfers, upload the QR code customers scan and the account details. The web POS shows them when that tender is chosen. Add or rename tenders in the list above.</p>
<div class="tender-grid">
@foreach($tenderDetails as $tname => $td)
<form class="panel tender-card" method="post" action="{{ route('admin.settings.tenders') }}" enctype="multipart/form-data">@csrf
<input type="hidden" name="tender" value="{{ $tname }}">
<div class="tender-card-head"><h3>{{ $tname }}</h3>@if($td['qr'])<span class="badge ok">QR saved</span>@endif</div>
<div class="tender-card-body">
<div class="tender-qr">@if($td['qr'])<img src="{{ route('media.tender', $td['qr']) }}" alt="{{ $tname }} QR code">@else<span>No QR code</span>@endif</div>
<div>
<div class="field"><label>QR code image</label><input type="file" name="qr" accept="image/png,image/jpeg,image/webp">@if($td['qr'])<label class="tb-toggle"><input type="checkbox" name="remove_qr" value="1"> Remove QR code</label>@endif</div>
<div class="field"><label>Account name</label><input name="account_name" value="{{ $td['account_name'] }}" maxlength="100"></div>
<div class="field"><label>Account / mobile number</label><input name="account_number" value="{{ $td['account_number'] }}" maxlength="60"></div>
<div class="field"><label>Instructions</label><input name="instructions" value="{{ $td['instructions'] }}" maxlength="300" placeholder="e.g. Send the screenshot to the cashier"></div>
</div></div>
<button class="btn" type="submit">Save {{ $tname }}</button>
</form>
@endforeach
</div></section>
<section id="accounting" class="section-space">
<div class="section-heading"><div><span class="eyebrow">Financials</span><h2>Accounting period (cut-off)</h2></div><span class="badge">Current: {{ $currentPeriod->label }}</span></div>
<form class="panel" method="post" action="{{ route('admin.settings.finance') }}">@csrf @method('PUT')
<div class="form-grid"><div class="field"><label for="period_start_day">Each period starts on day</label>
<select id="period_start_day" name="period_start_day">@for($d = 1; $d <= 28; $d++)<option value="{{ $d }}" @selected($periodStartDay === $d)>{{ $d }}{{ $d === 1 ? ' (calendar month)' : '' }}</option>@endfor</select>
<small class="muted">Financials, Performance and the Financial recap group money by this period. Day 1 = calendar months. Day 16 = the 16th to the 15th of the next month. Changing it regroups past figures too; no entries change.</small></div></div>
<button class="btn accent">Save accounting period</button>
</form></section>
<section id="catalogue" class="section-space">
<div class="section-heading"><div><span class="eyebrow">02 / Catalogue configuration</span><h2>A place for every piece</h2></div></div>
<p class="muted">One value per line. These lists suggest values in the inventory form; custom values from existing products remain available. Removing a suggestion does not rename or delete products.</p>
<div class="two-col">
@foreach(['category'=>'Category types','brand'=>'Brands','size'=>'Sizes','color'=>'Colors'] as $field=>$label)
<form class="panel" method="post" action="{{ route('admin.settings.references') }}">@csrf @method('PUT')
<input type="hidden" name="field" value="{{ $field }}">
<div class="field"><label for="reference-{{ $field }}">{{ $label }}</label><textarea id="reference-{{ $field }}" name="values" rows="6" maxlength="15000">{{ old('field')===$field ? old('values') : implode("\n", $references[$field]) }}</textarea><small class="muted">Up to 200 values, {{ \App\Services\Pos\ReferenceData::FIELDS[$field] }} characters each.</small></div>
<button class="btn" type="submit">Save {{ strtolower($label) }}</button>
</form>
@endforeach
</div>
@php($swatchNames = collect($references['color'] ?? [])->flatMap(fn ($c) => \App\Services\Pos\ColorPalette::split($c))->unique(fn ($c) => mb_strtolower($c))->values())
<form class="panel section-space" id="swatches" method="post" action="{{ route('admin.settings.colors') }}">@csrf @method('PUT')
<h3>Colour swatches</h3>
<p class="muted">The exact shade for each colour name. Inventory, reports and the online shop all use these swatches. Items with several colours ("Black, Red") show one slice per colour.</p>
@if ($swatchNames->isEmpty())<p class="empty-note">Add colours to the Colors list above first.</p>@else
<div class="swatch-grid">
@foreach ($swatchNames as $name)
@php($cur = \App\Support\Look::hex($name))
<label class="swatch-pick"><input type="color" name="hex[{{ $name }}]" value="{{ preg_match('/^#[0-9a-f]{6}$/i', $cur) ? $cur : '#888888' }}" aria-label="Shade for {{ $name }}"><span>{{ $name }}</span></label>
@endforeach
</div>
<button class="btn" type="submit">Save swatches</button>@endif
</form>
</section>
@endif
@if($canUsers)
<section id="user-types" class="section-space">
<div class="section-heading"><div><span class="eyebrow">03 / Access configuration</span><h2>User types & permissions</h2></div></div>
<p class="muted">User types are shared with the POS. Admin is protected and always has full access. Assigned types cannot be deleted.</p>
<div class="settings-stack">
@foreach($roles as $role)
@php($editingRole = old('_form') === 'role-'.$role->id)
<details class="panel disclosure" @if($editingRole) open @endif>
<summary><strong>{{ $role->name }}</strong><span class="muted">{{ $role->staff_count }} {{ Str::plural('account', $role->staff_count) }} · {{ $role->is_system ? 'Protected' : 'Edit access' }}</span></summary>
@if($role->is_system)<p>Full access to the boutique. This built-in type cannot be changed.</p>
@else
<form method="post" action="{{ route('admin.settings.roles.update', $role) }}">@csrf @method('PUT')
<input type="hidden" name="_form" value="role-{{ $role->id }}">
<div class="field"><label for="role-{{ $role->id }}">Type name</label><input id="role-{{ $role->id }}" name="name" value="{{ $editingRole ? old('name') : $role->name }}" required maxlength="64"></div>
<div class="permission-grid">@foreach($permissions as $key=>$label)<label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$editingRole ? old('permissions', []) : $role->permissionList()))>{{ $label }}</label>@endforeach</div>
<button class="btn accent">Save {{ $role->name }}</button>
</form>
@if($role->staff_count===0)<form method="post" class="delete-type" action="{{ route('admin.settings.roles.delete', $role) }}">@csrf @method('DELETE')<button class="btn small">Delete unused type</button></form>@endif
@endif
</details>
@endforeach
<details class="panel disclosure" @if(old('_form')==='new-role') open @endif><summary><strong>Add a user type</strong><span class="muted">Choose its permissions</span></summary>
<form method="post" action="{{ route('admin.settings.roles.create') }}">@csrf
<input type="hidden" name="_form" value="new-role">
<div class="field"><label for="new-role">Type name</label><input id="new-role" name="name" value="{{ old('_form')==='new-role' ? old('name') : '' }}" required maxlength="64" placeholder="e.g. Boutique supervisor"></div>
<div class="permission-grid">@foreach($permissions as $key=>$label)<label><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(old('_form')==='new-role' && in_array($key,old('permissions',[])))>{{ $label }}</label>@endforeach</div>
<button class="btn accent">Create user type</button></form>
</details>
</div></section>
<section id="team" class="section-space">
<div class="section-heading"><div><span class="eyebrow">04 / Your team</span><h2>Staff accounts</h2></div><span class="badge">{{ $users->count() }} accounts</span></div>
<div class="settings-stack">
@foreach($users->push(null) as $account)
@php($accountKey = 'staff-'.($account?->id ?? 'new'))
@php($editingAccount = old('_form') === $accountKey)
<details class="panel disclosure" @if($editingAccount) open @endif><summary><strong>{{ $account?->cashierName() ?? 'Add a staff account' }}</strong><span class="muted">{{ $account ? $account->role?->name.' · '.($account->active ? 'Active' : 'Inactive') : 'Set up your next team member' }}</span></summary>
<form method="post" action="{{ $account ? route('admin.settings.staff.update', $account) : route('admin.settings.staff.create') }}">@csrf @if($account) @method('PUT') @endif
<input type="hidden" name="_form" value="{{ $accountKey }}">
<div class="form-grid">
<div class="field"><label for="username-{{ $account?->id ?? 'new' }}">Username</label><input id="username-{{ $account?->id ?? 'new' }}" name="username" value="{{ $editingAccount ? old('username') : $account?->username }}" required minlength="3" maxlength="64" autocomplete="off"></div>
<div class="field"><label for="display-{{ $account?->id ?? 'new' }}">Display name</label><input id="display-{{ $account?->id ?? 'new' }}" name="display_name" value="{{ $editingAccount ? old('display_name') : $account?->display_name }}" maxlength="100"></div>
<div class="field"><label for="type-{{ $account?->id ?? 'new' }}">User type</label><select id="type-{{ $account?->id ?? 'new' }}" name="role_id" required>@foreach($roles as $role)<option value="{{ $role->id }}" @selected((int)($editingAccount ? old('role_id') : ($account?->role_id ?? 3))===$role->id)>{{ $role->name }}</option>@endforeach</select></div>
<div class="field"><label for="active-{{ $account?->id ?? 'new' }}">Status</label><select id="active-{{ $account?->id ?? 'new' }}" name="active"><option value="1" @selected($editingAccount ? old('active') : ($account?->active ?? true))>Active</option><option value="0" @selected($editingAccount ? !old('active') : ($account && !$account->active))>Inactive</option></select></div>
<div class="field full"><label for="password-{{ $account?->id ?? 'new' }}">{{ $account ? 'New password (leave blank to keep)' : 'Password' }}</label><input id="password-{{ $account?->id ?? 'new' }}" type="password" name="password" autocomplete="new-password" minlength="6" maxlength="200" @required(!$account)></div>
</div><button class="btn accent">{{ $account ? 'Save account' : 'Create account' }}</button>
</form></details>
@endforeach
</div></section>
@endif
@if($dataCounts)
@php($re = $errors->getBag('reset'))
<section class="panel section-space danger-zone" id="delete-data" aria-labelledby="delete-data-title">
<div class="section-heading"><div><span class="eyebrow">Admin only</span><h2 id="delete-data-title">Delete all data</h2></div><span class="badge bad">Cannot be undone</span></div>
<p>Start over with an empty shop. This permanently deletes:</p>
<ul class="dz-list">
<li><strong>{{ number_format($dataCounts['products']) }}</strong> items ({{ number_format($dataCounts['units']) }} units in stock) and {{ number_format($dataCounts['photos']) }} item photos</li>
<li><strong>{{ number_format($dataCounts['sales']) }}</strong> sales and receipts, including refunds</li>
<li><strong>{{ number_format($dataCounts['movements']) }}</strong> stock changes (stock in and out history)</li>
</ul>
<p class="muted">Kept: staff accounts, user types and sign-ins. Receipt and barcode numbers continue from where they are, so old receipts and labels never match new ones. Registers drop the deleted items the next time they sync.</p>
@if($lastReset)<p class="muted">Last deleted {{ \Illuminate\Support\Carbon::parse($lastReset['at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') }} by {{ $lastReset['by'] }}.</p>@endif
<p><a class="btn ghost" href="{{ route('admin.settings.data.backup') }}">Download a backup first</a> <small class="muted">A JSON file of items, sales, stock history and settings. Photo files are not included.</small></p>
<form method="post" action="{{ route('admin.settings.data.reset') }}" class="dz-form" id="reset-form" novalidate>
@csrf
<label class="dz-check"><input type="checkbox" name="reset_settings" value="1" @checked(old('reset_settings'))> Also reset store settings (store details, tax, receipt text, checkout and catalogue lists) to their defaults</label>
<div class="dz-grid">
<div class="field"><label for="reset-confirm">Type <strong>{{ \App\Http\Controllers\Web\SettingsController::RESET_PHRASE }}</strong> to confirm</label>
<input id="reset-confirm" name="confirm" autocomplete="off" autocapitalize="characters" spellcheck="false" required aria-describedby="reset-confirm-error" @if($re->has('confirm')) aria-invalid="true" @endif>
@if($re->has('confirm'))<small class="field-error" id="reset-confirm-error">{{ $re->first('confirm') }}</small>@endif</div>
<div class="field"><label for="reset-password">Your password</label>
<input id="reset-password" name="password" type="password" autocomplete="current-password" required aria-describedby="reset-password-error" @if($re->has('password')) aria-invalid="true" @endif>
@if($re->has('password'))<small class="field-error" id="reset-password-error">{{ $re->first('password') }}</small>@endif</div>
</div>
<button class="btn danger dz-button" type="submit" id="reset-submit" data-phrase="{{ \App\Http\Controllers\Web\SettingsController::RESET_PHRASE }}" aria-disabled="true">Delete all data</button>
</form>
</section>
@endif
<section class="panel section-space"><h3>Managed elsewhere</h3><p class="muted">Product prices, stock and reorder levels are managed in Inventory. Currency and timezone are deployment settings. Scanner and printer preferences stay on each register.</p></section>
@endsection
