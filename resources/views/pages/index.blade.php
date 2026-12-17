@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="page-wrapper">
			<div class="content">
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
						<div class="card flex-fill default-cover mb-4">
							<div class="card-header d-flex justify-content-between align-items-center">
								<h4 class="card-title mb-0">Recent Products</h4>
								<div class="view-all-link">
									<a href="javascript:void(0);" class="view-all d-flex align-items-center">
										View All<span class="ps-2 d-flex align-items-center"><i data-feather="arrow-right" class="feather-16"></i></span>
									</a>
								</div>
							</div>
							<div class="card-body">
								<div class="table-responsive dataview">
									<table class="table dashboard-recent-products">
										<thead>
											<tr>
												<th>#</th>
												<th>Products</th>
												<th>Price</th>
											</tr>
										</thead>
										<tbody>
											<tr>
												<td>1</td>
												<td class="productimgname">
													<a href="{{ url('/product-list') }}" class="product-img">
														<img src="{{ asset('assets/img/products/stock-img-01.png') }}" alt="product">
													</a>
													<a href="{{ url('/product-list') }}">Lenevo 3rd Generation</a>
												</td>
												<td>$12500</td>
											</tr>
											<tr>
												<td>2</td>
												<td class="productimgname">
													<a href="{{ url('/product-list') }}" class="product-img">
														<img src="{{ asset('assets/img/products/stock-img-06.png') }}" alt="product">
													</a>
													<a href="{{ url('/product-list') }}">Bold V3.2</a>
												</td>
												<td>$1600</td>
											</tr>
											<tr>
												<td>3</td>
												<td class="productimgname">
													<a href="{{ url('/product-list') }}" class="product-img">
														<img src="{{ asset('assets/img/products/stock-img-02.png') }}" alt="product">
													</a>
													<a href="{{ url('/product-list') }}">Nike Jordan</a>
												</td>
												<td>$2000</td>
											</tr>
											<tr>
												<td>4</td>
												<td class="productimgname">
													<a href="{{ url('/product-list') }}" class="product-img">
														<img src="{{ asset('assets/img/products/stock-img-03.png') }}" alt="product">
													</a>
													<a href="{{ url('/product-list') }}">Apple Series 5 Watch</a>
												</td>
												<td>$800</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</div>
					</div>
				</div>
				<div class="card">
					<div class="card-header">
						<h4 class="card-title">Expired Products</h4>
					</div>
					<div class="card-body">
						<div class="table-responsive dataview">
							<table class="table dashboard-expired-products">
								<thead>
									<tr>
										<th class="no-sort">
											<label class="checkboxs">
												<input type="checkbox" id="select-all">
												<span class="checkmarks"></span>
											</label>
										</th>
										<th>Product</th>
										<th>SKU</th>
										<th>Manufactured Date</th>
										<th>Expired Date</th>
										<th class="no-sort">Action</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td>
											<label class="checkboxs">
												<input type="checkbox">
												<span class="checkmarks"></span>
											</label>
										</td>
										<td>
											<div class="productimgname">
												<a href="javascript:void(0);" class="product-img stock-img">
													<img src="{{ asset('assets/img/products/expire-product-01.png') }}" alt="product">
												</a>
												<a href="javascript:void(0);">Red Premium Handy </a>
											</div>
										</td>
										<td><a href="javascript:void(0);">PT006</a></td>
										<td>17 Jan 2023</td>
										<td>29 Mar 2023</td>
										<td class="action-table-data">
											<div class="edit-delete-action">
												<a class="me-2 p-2" href="#">
													<i data-feather="edit" class="feather-edit"></i>
												</a>
												<a class=" confirm-text p-2" href="javascript:void(0);">
													<i data-feather="trash-2" class="feather-trash-2"></i>
												</a>
											</div>
										</td>
									</tr>
									<tr>
										<td>
											<label class="checkboxs">
												<input type="checkbox">
												<span class="checkmarks"></span>
											</label>
										</td>
										<td>
											<div class="productimgname">
												<a href="javascript:void(0);" class="product-img stock-img">
													<img src="{{ asset('assets/img/products/expire-product-02.png') }}" alt="product">
												</a>
												<a href="javascript:void(0);">Iphone 14 Pro</a>
											</div>
										</td>
										<td><a href="javascript:void(0);">PT007</a></td>
										<td>22 Feb 2023</td>
										<td>04 Apr 2023</td>
										<td class="action-table-data">
											<div class="edit-delete-action">
												<a class="me-2 p-2" href="#">
													<i data-feather="edit" class="feather-edit"></i>
												</a>
												<a class="confirm-text p-2" href="javascript:void(0);">
													<i data-feather="trash-2" class="feather-trash-2"></i>
												</a>
											</div>
										</td>
									</tr>
									<tr>
										<td>
											<label class="checkboxs">
												<input type="checkbox">
												<span class="checkmarks"></span>
											</label>
										</td>
										<td>
											<div class="productimgname">
												<a href="javascript:void(0);" class="product-img stock-img">
													<img src="{{ asset('assets/img/products/expire-product-03.png') }}" alt="product">
												</a>
												<a href="javascript:void(0);">Black Slim 200 </a>
											</div>
										</td>
										<td><a href="javascript:void(0);">PT008</a></td>
										<td>18 Mar 2023</td>
										<td>13 May 2023</td>
										<td class="action-table-data">
											<div class="edit-delete-action">
												<a class="me-2 p-2" href="#">
													<i data-feather="edit" class="feather-edit"></i>
												</a>
												<a class=" confirm-text p-2" href="javascript:void(0);">
													<i data-feather="trash-2" class="feather-trash-2"></i>
												</a>
											</div>
										</td>
									</tr>
									<tr>
										<td>
											<label class="checkboxs">
												<input type="checkbox">
												<span class="checkmarks"></span>
											</label>
										</td>
										<td>
											<div class="productimgname">
												<a href="javascript:void(0);" class="product-img stock-img">
													<img src="{{ asset('assets/img/products/expire-product-04.png') }}" alt="product">
												</a>
												<a href="javascript:void(0);">Woodcraft Sandal</a>
											</div>
										</td>
										<td><a href="javascript:void(0);">PT009</a></td>
										<td>29 Mar 2023</td>
										<td>27 May 2023</td>
										<td class="action-table-data">
											<div class="edit-delete-action">
												<a class="me-2 p-2" href="#">
													<i data-feather="edit" class="feather-edit"></i>
												</a>
												<a class=" confirm-text p-2" href="javascript:void(0);">
													<i data-feather="trash-2" class="feather-trash-2"></i>
												</a>
											</div>
										</td>
									</tr>
									<tr>
										<td>
											<label class="checkboxs">
												<input type="checkbox">
												<span class="checkmarks"></span>
											</label>
										</td>
										<td>
											<div class="productimgname">
												<a href="javascript:void(0);" class="product-img stock-img">
													<img src="{{ asset('assets/img/products/stock-img-03.png') }}" alt="product">
												</a>
												<a href="javascript:void(0);">Apple Series 5 Watch </a>
											</div>
										</td>
										<td><a href="javascript:void(0);">PT010</a></td>
										<td>24 Mar 2023</td>
										<td>26 May 2023</td>
										<td class="action-table-data">
											<div class="edit-delete-action">
												<a class="me-2 p-2" href="#" data-bs-toggle="modal" data-bs-target="#edit-units">
													<i data-feather="edit" class="feather-edit"></i>
												</a>
												<a class=" confirm-text p-2" href="javascript:void(0);">
													<i data-feather="trash-2" class="feather-trash-2"></i>
												</a>
											</div>
										</td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>
				</div>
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
		colors: ['#28C76F', '#EA5455'],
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
