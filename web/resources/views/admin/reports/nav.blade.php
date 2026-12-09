<nav class="section-tabs report-tabs" aria-label="Report type">
@if(auth('staff')->user()->hasPermission('sales.view'))<a href="{{ route('admin.reports.sales') }}" @if(request()->routeIs('admin.reports.sales')) aria-current="page" @endif>Sales reports</a>@endif
@if(auth('staff')->user()->hasPermission('inventory.view') || auth('staff')->user()->hasPermission('inventory.edit') || auth('staff')->user()->hasPermission('stock.adjust'))<a href="{{ route('admin.reports.inventory') }}" @if(request()->routeIs('admin.reports.inventory')) aria-current="page" @endif>Inventory reports</a>@endif
@if(auth('staff')->user()->hasPermission('inventory.view') || auth('staff')->user()->hasPermission('inventory.edit') || auth('staff')->user()->hasPermission('stock.adjust') || auth('staff')->user()->hasPermission('sales.view'))<a href="{{ route('admin.reports.products') }}" @if(request()->routeIs('admin.reports.product*')) aria-current="page" @endif>Product reports</a>@endif
@if(auth('staff')->user()->hasPermission('sales.view'))<a href="{{ route('admin.reports.discounts') }}" @if(request()->routeIs('admin.reports.discounts')) aria-current="page" @endif>Discounts</a>@endif
@if(auth('staff')->user()->hasPermission('sales.view'))<a href="{{ route('admin.reports.financials') }}" @if(request()->routeIs('admin.reports.financials')) aria-current="page" @endif>Financial recap</a>@endif
</nav>
