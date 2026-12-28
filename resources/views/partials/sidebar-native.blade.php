{{-- Sidebar for the NativePHP desktop app: only what the owner / cashier uses every day.
     Everything else (reports, HRM, purchases, finance, ...) stays on the website.
     Every entry is shown only if the user's role holds its permission (config/permissions.php). --}}
@php $u = auth()->user(); @endphp
<div class="sidebar" id="sidebar">
	<div class="sidebar-inner slimscroll">
		<div id="sidebar-menu" class="sidebar-menu">
			<ul>
				<li class="submenu-open">
					<h6 class="submenu-hdr">Main</h6>
					<ul>
						<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}"><i
									data-feather="grid"></i><span>Dashboard</span></a></li>
					</ul>
				</li>

				@if($u->canAnyPath(['/pos', '/sales-list', '/held-bills', '/sales-returns', '/exchanges', '/quotation-list', '/customers', '/customer-report', '/discounts', '/schemes']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Sales</h6>
					<ul>
						
						@can('pos.use')
						<li><a href="{{ url('/pos') }}" class="{{ request()->is('pos') ? 'active' : '' }}"><i
									data-feather="hard-drive"></i><span>POS</span></a></li>
						@endcan
						@can('sales.view')
						<li><a href="{{ url('/sales-list') }}" class="{{ request()->is('sales-list') ? 'active' : '' }}"><i
									data-feather="shopping-cart"></i><span>Sales</span></a></li>
						<li><a href="{{ url('/invoice-report') }}" class="{{ request()->is('invoice-report') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>Invoices</span></a></li>
						@endcan
						@can('held.view_all')
						<li><a href="{{ url('/held-bills') }}" class="{{ request()->is('held-bills') ? 'active' : '' }}"><i
									data-feather="pause-circle"></i><span>Held Bills</span></a></li>
						@endcan
						@can('sales.return')
						<li><a href="{{ url('/sales-returns') }}" class="{{ request()->is('sales-returns*') ? 'active' : '' }}"><i
									data-feather="rotate-ccw"></i><span>Sales Returns</span></a></li>
						@endcan
						@can('quotations.view')
						<li><a href="{{ url('/quotation-list') }}" class="{{ request()->is('quotation-list') || request()->is('quotations*') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>Quotations</span></a></li>
						@endcan
						@can('sales.exchange')
						<li><a href="{{ url('/exchanges') }}" class="{{ request()->is('exchanges*') ? 'active' : '' }}"><i
									data-feather="repeat"></i><span>Exchanges</span></a></li>
						@endcan
						@can('customers.view')
						<li><a href="{{ url('/customers') }}" class="{{ request()->is('customers*') ? 'active' : '' }}"><i
									data-feather="users"></i><span>Customers</span></a></li>
						@endcan
						@can('customers.reports')
						<li><a href="{{ url('/customer-report') }}" class="{{ request()->is('customer-report*') ? 'active' : '' }}"><i
									data-feather="bar-chart-2"></i><span>Credit Reports</span></a></li>
						@endcan
						@can('discounts.manage')
						<li><a href="{{ url('/discounts') }}" class="{{ request()->is('discounts*') ? 'active' : '' }}"><i
									data-feather="percent"></i><span>Discounts</span></a></li>
						<li><a href="{{ url('/timed-prices') }}" class="{{ request()->is('timed-prices*') ? 'active' : '' }}"><i
									data-feather="clock"></i><span>Timed Prices</span></a></li>
						@endcan
						@can('schemes.manage')
						<li><a href="{{ url('/schemes') }}" class="{{ request()->is('schemes*') ? 'active' : '' }}"><i
									data-feather="gift"></i><span>Company Schemes</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@if($u->canAnyPath(['/product-list', '/add-product', '/category-list']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Inventory</h6>
					<ul>
						@can('products.view')
						<li><a href="{{ url('/product-list') }}" class="{{ request()->is('product-list') ? 'active' : '' }}"><i
									data-feather="box"></i><span>Products</span></a></li>
						<li><a href="{{ url('/rates') }}" class="{{ request()->is('rates*') ? 'active' : '' }}"><i
									data-feather="trending-up"></i><span>Today's Rates</span></a></li>
						<li><a href="{{ url('/labels') }}" class="{{ request()->is('labels*') ? 'active' : '' }}"><i
									data-feather="printer"></i><span>Print Labels</span></a></li>
						@endcan
						@can('products.manage')
						<li><a href="{{ url('/add-product') }}" class="{{ request()->is('add-product') ? 'active' : '' }}"><i
									data-feather="plus-square"></i><span>Create Product</span></a></li>
						<li><a href="{{ url('/products/import') }}" class="{{ request()->is('products/import*') ? 'active' : '' }}"><i
									data-feather="upload"></i><span>Import Products</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/category-list') }}" class="{{ request()->is('category-list') ? 'active' : '' }}"><i
									data-feather="codepen"></i><span>Category</span></a></li>
						<li><a href="{{ url('/sub-categories') }}" class="{{ request()->is('sub-categories') ? 'active' : '' }}"><i
									data-feather="git-branch"></i><span>Sub Category</span></a></li>
						<li><a href="{{ url('/brand-list') }}" class="{{ request()->is('brand-list') ? 'active' : '' }}"><i
									data-feather="tag"></i><span>Brands</span></a></li>
						<li><a href="{{ url('/units') }}" class="{{ request()->is('units') ? 'active' : '' }}"><i
									data-feather="speaker"></i><span>Units</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@can('inventory.view')
				@php
					$lowCount = \App\Http\Controllers\StockController::lowStockQuery()->count();
					$expiryCount = app(\App\Services\StockAgeService::class)->expiryCount(7);
				@endphp
				<li class="submenu-open">
					<h6 class="submenu-hdr">Stock</h6>
					<ul>
						<li><a href="{{ url('/inventory-report') }}" class="{{ request()->is('inventory-report') ? 'active' : '' }}"><i
									data-feather="package"></i><span>Stock Report</span></a></li>
						<li><a href="{{ url('/manage-stocks') }}" class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><i
									data-feather="layers"></i><span>Manage Stock</span></a></li>
						<li><a href="{{ url('/low-stocks') }}" class="{{ request()->is('low-stocks') ? 'active' : '' }}"><i
									data-feather="alert-triangle"></i><span>Low Stock</span>@if($lowCount)<span class="badge rounded-pill bg-danger ms-auto">{{ $lowCount }}</span>@endif</a></li>
						<li><a href="{{ url('/stock-adjustment') }}" class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><i
									data-feather="sliders"></i><span>Stock Adjustment</span></a></li>
						<li><a href="{{ url('/expiry') }}" class="{{ request()->is('expiry') ? 'active' : '' }}"><i
									data-feather="calendar"></i><span>Expiry</span>@if($expiryCount)<span class="badge rounded-pill bg-danger ms-auto">{{ $expiryCount }}</span>@endif</a></li>
						<li><a href="{{ url('/slow-stock') }}" class="{{ request()->is('slow-stock') ? 'active' : '' }}"><i
									data-feather="pause-circle"></i><span>Slow-moving Stock</span></a></li>
					</ul>
				</li>
				@endcan

				@if($u->can('suppliers.view') || $u->can('purchases.view') || $u->can('reports.view') || $u->can('purchases.request'))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Purchases</h6>
					<ul>
						@can('purchases.manage')
						@unless(\App\Support\DeviceIdentity::isCounter())
						<li><a href="{{ route('purchases.create') }}" class="{{ request()->is('purchases/create') ? 'active' : '' }}"><i
									data-feather="plus-circle"></i><span>New Purchase</span></a></li>
						@endunless
						@endcan
						@can('purchases.view')
						<li><a href="{{ url('/purchases') }}" class="{{ request()->is('purchases') || request()->is('purchases/[0-9]*') ? 'active' : '' }}"><i
									data-feather="shopping-bag"></i><span>Purchases</span></a></li>
						<li><a href="{{ url('/purchase-returns') }}" class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><i
									data-feather="corner-up-left"></i><span>Purchase Returns</span></a></li>
						<li><a href="{{ url('/purchase-orders') }}" class="{{ request()->is('purchase-orders*') ? 'active' : '' }}"><i
									data-feather="send"></i><span>Purchase Orders</span></a></li>
						<li><a href="{{ url('/reorder') }}" class="{{ request()->is('reorder') ? 'active' : '' }}"><i
									data-feather="alert-triangle"></i><span>What to Order</span></a></li>
						@endcan
						@can('purchases.request')
						<li><a href="{{ url('/purchase-requests') }}" class="{{ request()->is('purchase-requests') ? 'active' : '' }}"><i
									data-feather="inbox"></i><span>Purchase Requests</span>@if($u->can('purchases.manage') && ($n = \App\Models\PurchaseRequest::query()->where('status', 'pending')->count()))<span class="badge bg-danger ms-1">{{ $n }}</span>@endif</a></li>
						@endcan
						@can('suppliers.view')
						<li><a href="{{ url('/suppliers') }}" class="{{ request()->is('suppliers*') ? 'active' : '' }}"><i
									data-feather="truck"></i><span>Suppliers</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/purchase-report') }}" class="{{ request()->is('purchase-report') ? 'active' : '' }}"><i
									data-feather="bar-chart"></i><span>Purchase Report</span></a></li>
						<li><a href="{{ url('/supplier-report') }}" class="{{ request()->is('supplier-report') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>Supplier Report</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@can('reports.view')
				<li class="submenu-open">
					<h6 class="submenu-hdr">Reports</h6>
					<ul>
						<li><a href="{{ url('/company-report') }}" class="{{ request()->is('company-report') ? 'active' : '' }}"><i
									data-feather="briefcase"></i><span>Company Report</span></a></li>
						<li><a href="{{ url('/sales-report') }}" class="{{ request()->is('sales-report') ? 'active' : '' }}"><i
									data-feather="bar-chart-2"></i><span>Sales Report</span></a></li>
						<li><a href="{{ url('/profit-and-loss') }}" class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><i
									data-feather="trending-up"></i><span>Profit &amp; Loss</span></a></li>
						<li><a href="{{ url('/ledger') }}" class="{{ request()->is('ledger') ? 'active' : '' }}"><i
									data-feather="book"></i><span>Ledger</span></a></li>
						<li><a href="{{ url('/expense-report') }}" class="{{ request()->is('expense-report') ? 'active' : '' }}"><i
									data-feather="pie-chart"></i><span>Expense Report</span></a></li>
						<li><a href="{{ url('/tax-reports') }}" class="{{ request()->is('tax-reports') ? 'active' : '' }}"><i
									data-feather="percent"></i><span>Tax Report</span></a></li>
						<li><a href="{{ url('/purchase-order-report') }}" class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><i
									data-feather="clipboard"></i><span>Purchase Order Report</span></a></li>
					</ul>
				</li>
				@endcan

				@if($u->canAnyPath(['/expense-list']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Expenses</h6>
					<ul>
						@can('expenses.view')
						<li><a href="{{ url('/expense-list') }}" class="{{ request()->is('expense-list') ? 'active' : '' }}"><i
										data-feather="credit-card"></i><span>Expenses</span></a></li>
						<li><a href="{{ url('/expense-category') }}" class="{{ request()->is('expense-category') ? 'active' : '' }}"><i
										data-feather="folder"></i><span>Expense Category</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@if($u->canAnyPath(['/cash-drawer', '/cash-history', '/accounts', '/accounting', '/cheques', '/account-notes']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Money</h6>
					<ul>
						@can('cash.operate')
						<li><a href="{{ url('/cash-drawer') }}" class="{{ request()->is('cash-drawer') ? 'active' : '' }}"><i
									data-feather="dollar-sign"></i><span>Cash Drawer</span></a></li>
						@endcan
						@can('cash.history')
						<li><a href="{{ url('/cash-history') }}" class="{{ request()->is('cash-history') || request()->is('cash-sessions*') ? 'active' : '' }}"><i
									data-feather="clock"></i><span>Day Close History</span></a></li>
						@endcan
						@can('accounts.view')
						<li><a href="{{ url('/accounts') }}" class="{{ request()->is('accounts*') ? 'active' : '' }}"><i
									data-feather="credit-card"></i><span>Accounts</span></a></li>
						@endcan
						@can('cheques.manage')
						<li><a href="{{ url('/cheques') }}" class="{{ request()->is('cheques*') ? 'active' : '' }}"><i
									data-feather="file"></i><span>Cheque Register</span></a></li>
						@endcan
						@can('notes.manage')
						<li><a href="{{ url('/account-notes') }}" class="{{ request()->is('account-notes*') ? 'active' : '' }}"><i
									data-feather="file-minus"></i><span>Credit / Debit Notes</span></a></li>
						@endcan
						@can('accounting.manage')
						<li><a href="{{ url('/accounting') }}" class="{{ request()->is('accounting*') ? 'active' : '' }}"><i
									data-feather="book-open"></i><span>Accounting</span></a></li>
						<li><a href="{{ url('/balance-sheet') }}" class="{{ request()->is('balance-sheet') ? 'active' : '' }}"><i
									data-feather="layers"></i><span>Balance Sheet</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@if($u->canAnyPath(['/users', '/roles-permissions', '/shops', '/company-settings', '/sync', '/backup', '/updates', '/activity-log']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Manage</h6>
					<ul>
						@can('users.manage')
						<li><a href="{{ url('/users') }}" class="{{ request()->is('users') ? 'active' : '' }}"><i
									data-feather="user-check"></i><span>Users</span></a></li>
						@endcan
						@can('roles.manage')
						<li><a href="{{ url('/roles-permissions') }}" class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><i
									data-feather="shield"></i><span>Roles &amp; Permissions</span></a></li>
						@endcan
						@can('shops.manage')
						<li><a href="{{ url('/shops') }}" class="{{ request()->is('shops') ? 'active' : '' }}"><i
            					data-feather="briefcase"></i><span>Shops</span></a></li>
						@endcan
						@can('settings.manage')
						<li><a href="{{ url('/company-settings') }}" class="{{ request()->is('company-settings') ? 'active' : '' }}"><i
									data-feather="settings"></i><span>Company Settings</span></a></li>
						<li><a href="{{ url('/tax-rates') }}" class="{{ request()->is('tax-rates') ? 'active' : '' }}"><i
									data-feather="file-plus"></i><span>Tax</span></a></li>
						<li><a href="{{ url('/printer-settings') }}" class="{{ request()->is('printer-settings*') ? 'active' : '' }}"><i
									data-feather="printer"></i><span>Printer</span></a></li>
						<li><a href="{{ url('/receipt-design') }}" class="{{ request()->is('receipt-design*') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>Receipt Design</span></a></li>
						@endcan
						@can('activity.view')
						<li><a href="{{ url('/activity-log') }}" class="{{ request()->is('activity-log') ? 'active' : '' }}"><i
									data-feather="activity"></i><span>Activity Log</span></a></li>
						@endcan
						@can('sync.manage')
						<li><a href="{{ url('/sync') }}" class="{{ request()->is('sync') ? 'active' : '' }}"><i
									data-feather="refresh-cw"></i><span>Cloud Sync</span></a></li>
						@endcan
						@can('backup.manage')
						<li><a href="{{ url('/backup') }}" class="{{ request()->is('backup') ? 'active' : '' }}"><i
									data-feather="database"></i><span>Backup</span></a></li>
						@endcan
						@can('updates.manage')
						<li><a href="{{ url('/updates') }}" class="{{ request()->is('updates') ? 'active' : '' }}"><i
									data-feather="download"></i><span>Updates</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				<li class="submenu-open">
					<h6 class="submenu-hdr">Account</h6>
					<ul>
						<li><a href="{{ url('/profile') }}" class="{{ request()->is('profile') ? 'active' : '' }}"><i
									data-feather="user"></i><span>Profile</span></a></li>
						<li><a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i
									data-feather="log-out"></i><span>Logout</span></a></li>
					</ul>
				</li>
			</ul>
		</div>
	</div>
</div>