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

				@if($u->canAnyPath(['/pos', '/sales-list', '/sales-returns', '/exchanges', '/quotation-list', '/customers', '/customer-report']))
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
						@endcan
						@can('products.manage')
						<li><a href="{{ url('/add-product') }}" class="{{ request()->is('add-product') ? 'active' : '' }}"><i
									data-feather="plus-square"></i><span>Create Product</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/category-list') }}" class="{{ request()->is('category-list') ? 'active' : '' }}"><i
									data-feather="codepen"></i><span>Category</span></a></li>
						<li><a href="{{ url('/brand-list') }}" class="{{ request()->is('brand-list') ? 'active' : '' }}"><i
									data-feather="tag"></i><span>Brands</span></a></li>
						<li><a href="{{ url('/units') }}" class="{{ request()->is('units') ? 'active' : '' }}"><i
									data-feather="speaker"></i><span>Units</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@if($u->can('suppliers.view') || $u->can('purchases.view') || $u->can('reports.view'))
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

				@if($u->canAnyPath(['/manage-stocks', '/sales-report', '/expense-list', '/employees-list']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">More (sample pages)</h6>
					<ul>
						@can('inventory.view')
						<li><a href="{{ url('/manage-stocks') }}" class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><i
										data-feather="layers"></i><span>Manage Stock</span></a></li>
						<li><a href="{{ url('/low-stocks') }}" class="{{ request()->is('low-stocks') ? 'active' : '' }}"><i
										data-feather="alert-triangle"></i><span>Low Stocks</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/sales-report') }}" class="{{ request()->is('sales-report') ? 'active' : '' }}"><i
										data-feather="bar-chart-2"></i><span>Sales Report</span></a></li>
						<li><a href="{{ url('/inventory-report') }}" class="{{ request()->is('inventory-report') ? 'active' : '' }}"><i
										data-feather="pie-chart"></i><span>Inventory Report</span></a></li>
						<li><a href="{{ url('/profit-and-loss') }}" class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><i
										data-feather="trending-up"></i><span>Profit &amp; Loss</span></a></li>
						@endcan
						@can('expenses.view')
						<li><a href="{{ url('/expense-list') }}" class="{{ request()->is('expense-list') ? 'active' : '' }}"><i
										data-feather="credit-card"></i><span>Expenses</span></a></li>
						<li><a href="{{ url('/expense-category') }}" class="{{ request()->is('expense-category') ? 'active' : '' }}"><i
										data-feather="folder"></i><span>Expense Category</span></a></li>
						@endcan
						@can('hr.manage')
						<li><a href="{{ url('/employees-list') }}" class="{{ request()->is('employees-list') ? 'active' : '' }}"><i
										data-feather="users"></i><span>Employees</span></a></li>
						<li><a href="{{ url('/attendance-admin') }}" class="{{ request()->is('attendance-admin') ? 'active' : '' }}"><i
										data-feather="calendar"></i><span>Attendance</span></a></li>
						<li><a href="{{ url('/payroll-list') }}" class="{{ request()->is('payroll-list') ? 'active' : '' }}"><i
										data-feather="file-text"></i><span>Payroll</span></a></li>
						@endcan
					</ul>
				</li>
				@endif

				@if($u->canAnyPath(['/cash-drawer', '/cash-history', '/accounts']))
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
					</ul>
				</li>
				@endif

				@if($u->canAnyPath(['/users', '/roles-permissions', '/shops', '/company-settings', '/sync', '/backup', '/updates']))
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