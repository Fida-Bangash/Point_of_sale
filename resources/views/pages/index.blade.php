@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="page-wrapper">
			<div class="content">
				@if($lowStock && (int) $lowStock->n > 0)
				<div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
					<span><i data-feather="alert-triangle" class="me-1"></i>
						<strong>{{ $lowStock->n }}</strong> {{ (int) $lowStock->n === 1 ? 'product is' : 'products are' }} low on stock{!! (int) $lowStock->out_of_stock > 0 ? ', <strong>' . (int) $lowStock->out_of_stock . '</strong> out of stock' : '' !!}.</span>
					<a href="{{ route('low-stocks') }}" class="btn btn-sm btn-warning">See the list</a>
				</div>
				@endif
				<div class="row">
					@can('reports.view')
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-widget w-100">
							<div class="dash-widgetimg">
								<span><img src="{{ asset('assets/img/icons/dash1.svg') }}" alt="img"></span>
							</div>
							<div class="dash-widgetcontent">
								<h5>{{ $shop->currency_symbol }} <span class="counters" data-count="{{ number_format($stats['net_profit'], 2, '.', '') }}">{{ number_format($stats['net_profit'], 2) }}</span></h5>
								<h6>Net Profit (this month)</h6>
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-widget dash1 w-100">
							<div class="dash-widgetimg">
								<span><img src="{{ asset('assets/img/icons/dash2.svg') }}" alt="img"></span>
							</div>
							<div class="dash-widgetcontent">
								<h5>{{ $shop->currency_symbol }} <span class="counters" data-count="{{ number_format($stats['expenses'], 2, '.', '') }}">{{ number_format($stats['expenses'], 2) }}</span></h5>
								<h6>Total Expense Amount (this month)</h6>
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-widget dash2 w-100">
							<div class="dash-widgetimg">
								<span><img src="{{ asset('assets/img/icons/dash3.svg') }}" alt="img"></span>
							</div>
							<div class="dash-widgetcontent">
								<h5>{{ $shop->currency_symbol }} <span class="counters" data-count="{{ number_format($stats['net_sales'], 2, '.', '') }}">{{ number_format($stats['net_sales'], 2) }}</span></h5>
								<h6>Net Sales (this month)</h6>
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-widget dash3 w-100">
							<div class="dash-widgetimg">
								<span><img src="{{ asset('assets/img/icons/dash4.svg') }}" alt="img"></span>
							</div>
							<div class="dash-widgetcontent">
								<h5>{{ $shop->currency_symbol }} <span class="counters" data-count="{{ number_format($stats['gross_profit'], 2, '.', '') }}">{{ number_format($stats['gross_profit'], 2) }}</span></h5>
								<h6>Gross Profit (this month)</h6>
							</div>
						</div>
					</div>
					@endcan
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-count">
							<div class="dash-counts">
								<h4>{{ number_format($stats['customers']) }}</h4>
								<h5>Customers</h5>
							</div>
							<div class="dash-imgs">
								<i data-feather="user"></i>
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-count das1">
							<div class="dash-counts">
								<h4>{{ number_format($stats['suppliers']) }}</h4>
								<h5>Suppliers</h5>
							</div>
							<div class="dash-imgs">
								<i data-feather="user-check"></i>
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-count das2">
							<div class="dash-counts">
								<h4>{{ number_format($stats['purchases']) }}</h4>
								<h5>Purchases (this month)</h5>
							</div>
							<div class="dash-imgs">
								<img src="{{ asset('assets/img/icons/file-text-icon-01.svg') }}" class="img-fluid" alt="icon">
							</div>
						</div>
					</div>
					<div class="col-xl-3 col-sm-6 col-12 d-flex">
						<div class="dash-count das3">
							<div class="dash-counts">
								<h4>{{ number_format($stats['invoices']) }}</h4>
								<h5>Sales Invoices (this month)</h5>
							</div>
							<div class="dash-imgs">
								<i data-feather="file"></i>
							</div>
						</div>
					</div>
				</div>
				<!-- Button trigger modal -->

				<div class="row">
					<div class="col-xl-7 col-sm-12 col-12 d-flex">
						<div class="card flex-fill">
							<div class="card-header d-flex justify-content-between align-items-center">
								<h5 class="card-title mb-0">Purchase &amp; Sales <small class="text-muted fw-normal">last 12 months</small></h5>
								@if($chart)
								<div class="text-end small">
									<div>Bought this month: <strong>{{ $shop->money($stats['purchased']) }}</strong></div>
									<div>You owe suppliers: <strong class="text-danger">{{ $shop->money($stats['owed']) }}</strong></div>
								</div>
								@endif
							</div>
							<div class="card-body">
								@if($chart)
								<div id="purchase_sales_chart"></div>
								@else
								<p class="text-muted mb-0">Only people who may see reports see sales and purchase figures.</p>
								@endif
							</div>
						</div>
					</div>
					<div class="col-xl-5 col-sm-12 col-12 d-flex">
						<div class="card flex-fill mb-4">
							<div class="card-header d-flex justify-content-between align-items-center">
								<h4 class="card-title mb-0">Top products this month</h4>
								@can('reports.view')<a href="{{ url('/sales-report') }}" class="small fw-semibold">Sales report →</a>@endcan
							</div>
							<div class="card-body">
								<table class="table table-sm">
									<thead><tr><th>#</th><th>Product</th><th class="text-end">Sold</th>@if($showMoney)<th class="text-end">Sales</th>@endif</tr></thead>
									<tbody>
									@forelse($topProducts as $i => $row)
										<tr>
											<td class="text-muted">{{ $i + 1 }}</td>
											<td class="fw-semibold">{{ $row->name }}</td>
											<td class="text-end">{{ \App\Models\Product::trimNumber($row->qty) }}</td>
											@if($showMoney)<td class="text-end">{{ $shop->money($row->value) }}</td>@endif
										</tr>
									@empty
										<tr><td colspan="4" class="text-center text-muted py-4">No sales yet this month.</td></tr>
									@endforelse
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
				@if($expiryLots !== null)
				<div class="card">
					<div class="card-header d-flex justify-content-between align-items-center">
						<h4 class="card-title mb-0">Expiry &amp; stuck stock</h4>
						<div class="d-flex gap-3 small fw-semibold">
							<a href="{{ url('/expiry') }}">Expiry list →</a>
							<a href="{{ url('/slow-stock') }}">Slow-moving stock →</a>
						</div>
					</div>
					<div class="card-body">
						<table class="table table-sm">
							<thead><tr><th>Product</th><th>Expiry</th><th class="text-end">On shelf</th><th>Bought from</th></tr></thead>
							<tbody>
							@forelse($expiryLots as $l)
								<tr>
									<td class="fw-semibold">{{ $l->product->name }}</td>
									<td class="{{ $l->days_left < 0 ? 'text-danger fw-semibold' : '' }}">{{ $l->expiry->format('d M Y') }}
										<span class="ex-sub">{{ $l->days_left < 0 ? 'expired' : ($l->days_left === 0 ? 'today' : 'in ' . $l->days_left . ' day(s)') }}</span></td>
									<td class="text-end">{{ \App\Models\Product::trimNumber($l->quantity) }}</td>
									<td>{{ $l->supplier ?? '-' }}</td>
								</tr>
							@empty
								<tr><td colspan="4" class="text-center text-muted py-4">Nothing expired or expiring in the next 30 days.</td></tr>
							@endforelse
							</tbody>
						</table>
					</div>
				</div>
				@endif
			</div>
		</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/plugins/apexchart/apexcharts.min.js') }}"></script>
<script src="{{ asset('assets/plugins/apexchart/chart-data.js') }}"></script>
@if($chart)
<script>
(function () {
	const data = @json($chart);
	const symbol = @json($shop->currency_symbol ?: 'Rs');
	const el = document.querySelector('#purchase_sales_chart');
	if (!el || typeof ApexCharts === 'undefined') return;
	new ApexCharts(el, {
		series: [{ name: 'Sales', data: data.sales }, { name: 'Purchases', data: data.purchases }],
		colors: [document.documentElement.dataset.uiMode === 'dark' ? '#7f93bd' : '#0e1628', '#d2a75a'],
		chart: { type: 'bar', height: 320, toolbar: { show: false } },
		plotOptions: { bar: { columnWidth: '45%', borderRadius: 3 } },
		dataLabels: { enabled: false },
		xaxis: { categories: data.labels },
		yaxis: { labels: { formatter: v => Math.round(v).toLocaleString('en-US') } },
		tooltip: { y: { formatter: v => symbol + ' ' + Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } },
		legend: { position: 'top' },
	}).render();
})();
</script>
@endif
<script src="{{ asset('assets/plugins/sweetalert/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('assets/plugins/sweetalert/sweetalerts.min.js') }}"></script>
@endpush
