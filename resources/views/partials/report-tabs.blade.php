{{-- Quick links between the reports (each shown only to someone who may open it). --}}
@php
    $u = auth()->user();
    $tabs = [
        ['/company-report', 'Company Report', 'company-report'],
        ['/sales-report', 'Sales', 'sales-report'],
        ['/purchase-report', 'Purchases', 'purchase-report'],
        ['/inventory-report', 'Stock', 'inventory-report'],
        ['/profit-and-loss', 'Profit & Loss', 'profit-and-loss'],
        ['/ledger', 'Khata (Ledger)', 'ledger'],
        ['/expense-report', 'Expenses', 'expense-report'],
        ['/tax-reports', 'Tax', 'tax-reports'],
        ['/purchase-order-report', 'Purchase Orders', 'purchase-order-report'],
    ];
@endphp
<div class="rp-tabs d-print-none">
    @foreach($tabs as [$path, $label, $pattern])
        @if($u->canAnyPath([$path]))
        <a href="{{ url($path) }}" class="{{ request()->is($pattern) ? 'active' : '' }}">{{ $label }}</a>
        @endif
    @endforeach
</div>
