{{-- Quick links between the reports (each shown only to someone who may open it). --}}
@php
    $u = auth()->user();
    $tabs = [
        ['/company-report', __('Company Report'), 'company-report'],
        ['/sales-report', __('Sales'), 'sales-report'],
        ['/purchase-report', __('Purchases'), 'purchase-report'],
        ['/inventory-report', __('Stock'), 'inventory-report'],
        ['/profit-and-loss', __('Profit & Loss'), 'profit-and-loss'],
        ['/ledger', __('Ledger'), 'ledger'],
        ['/expense-report', __('Expenses'), 'expense-report'],
        ['/tax-reports', __('Tax'), 'tax-reports'],
        ['/purchase-order-report', __('Purchase Orders'), 'purchase-order-report'],
    ];
@endphp
<div class="rp-tabs d-print-none">
    @foreach($tabs as [$path, $label, $pattern])
        @if($u->canAnyPath([$path]))
        <a href="{{ url($path) }}" class="{{ request()->is($pattern) ? 'active' : '' }}">{{ $label }}</a>
        @endif
    @endforeach
</div>
