{{-- Main, collapsed and horizontal sidebars --}}
<div class="sidebar" id="sidebar">
	<div class="sidebar-inner slimscroll">
		<div id="sidebar-menu" class="sidebar-menu">
			<ul>
				<li class="submenu-open">
					<h6 class="submenu-hdr">Main</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="grid"></i><span>Dashboard</span><span
									class="menu-arrow"></span></a>
							<ul>
								<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">Admin
										Dashboard</a></li>
								@if(auth()->user()->canAnyPath(['/sales-dashboard']))
								@can('reports.view')
								<li><a href="{{ url('/sales-dashboard') }}"
										class="{{ request()->is('sales-dashboard') ? 'active' : '' }}">Sales
										Dashboard</a></li>
								@endcan
								@endif
							</ul>
						</li>
						<!-- <li class="submenu">
									<a href="javascript:void(0);"><i data-feather="smartphone"></i><span>Application</span><span class="menu-arrow"></span></a>
									<ul>
										<li class="submenu submenu-two"><a href="javascript:void(0);">Call<span class="menu-arrow inside-submenu"></span></a>
											<ul>
											</ul>
										</li>
										@can('settings.manage')
										<li><a href="{{ url('/email') }}" class="{{ request()->is('email') ? 'active' : '' }}">Email</a></li>
										@endcan
									</ul>
								</li> -->
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/sub-categories', '/brand-list', '/units', '/varriant-attributes', '/warranty', '/barcode', '/qrcode']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Inventory</h6>
					<ul>
						@can('products.view')
						<li><a href="{{ url('/product-list') }}"
								class="{{ request()->is('product-list') ? 'active' : '' }}"><i
									data-feather="box"></i><span>Products</span></a></li>
						@endcan
						@can('products.manage')
						<li><a href="{{ url('/add-product') }}"
								class="{{ request()->is('add-product') ? 'active' : '' }}"><i
									data-feather="plus-square"></i><span>Create Product</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/expired-products') }}"
								class="{{ request()->is('expired-products') ? 'active' : '' }}"><i
									data-feather="codesandbox"></i><span>Expired Products</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/low-stocks') }}"
								class="{{ request()->is('low-stocks') ? 'active' : '' }}"><i
									data-feather="trending-down"></i><span>Low Stocks</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/category-list') }}"
								class="{{ request()->is('category-list') ? 'active' : '' }}"><i
									data-feather="codepen"></i><span>Category</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/sub-categories') }}"
								class="{{ request()->is('sub-categories') ? 'active' : '' }}"><i
									data-feather="speaker"></i><span>Sub Category</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/brand-list') }}"
								class="{{ request()->is('brand-list') ? 'active' : '' }}"><i
									data-feather="tag"></i><span>Brands</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/units') }}" class="{{ request()->is('units') ? 'active' : '' }}"><i
									data-feather="speaker"></i><span>Units</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/varriant-attributes') }}"
								class="{{ request()->is('varriant-attributes') ? 'active' : '' }}"><i
									data-feather="layers"></i><span>Variant Attributes</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/warranty') }}" class="{{ request()->is('warranty') ? 'active' : '' }}"><i
									data-feather="bookmark"></i><span>Warranties</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/barcode') }}" class="{{ request()->is('barcode') ? 'active' : '' }}"><i
									data-feather="align-justify"></i><span>Print Barcode</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><i
									data-feather="maximize"></i><span>Print QR Code</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/manage-stocks', '/stock-adjustment', '/stock-transfer']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Stock</h6>
					<ul>
						@can('inventory.view')
						<li><a href="{{ url('/manage-stocks') }}"
								class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><i
									data-feather="package"></i><span>Manage Stock</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/stock-adjustment') }}"
								class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><i
									data-feather="clipboard"></i><span>Stock Adjustment</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/stock-transfer') }}"
								class="{{ request()->is('stock-transfer') ? 'active' : '' }}"><i
									data-feather="truck"></i><span>Stock Transfer</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/cash-drawer','/cash-history']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Sales</h6>
					<ul>
						@can('sales.view')
						<li><a href="{{ url('/sales-list') }}"
								class="{{ request()->is('sales-list') ? 'active' : '' }}"><i
									data-feather="shopping-cart"></i><span>Sales</span></a></li>
						@endcan
						@if(auth()->user()->canAnyPath(['/invoice-report']))
						@can('reports.view')
						<li><a href="{{ url('/invoice-report') }}"
								class="{{ request()->is('invoice-report') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>Invoices</span></a></li>
						@endcan
						@endif
						@can('sales.return')
						<li><a href="{{ url('/sales-returns') }}"
								class="{{ request()->is('sales-returns') ? 'active' : '' }}"><i
									data-feather="copy"></i><span>Sales Return</span></a></li>
						@endcan
						@can('sales.view')
						<li><a href="{{ url('/quotation-list') }}"
								class="{{ request()->is('quotation-list') ? 'active' : '' }}"><i
									data-feather="save"></i><span>Quotation</span></a></li>
						@endcan
						@can('pos.use')
						<li><a href="{{ url('/pos') }}" class="{{ request()->is('pos') ? 'active' : '' }}"><i
									data-feather="hard-drive"></i><span>POS</span></a></li>
						@endcan
						@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <i data-feather="dollar-sign"></i>
        <span>Cash Drawer</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <i data-feather="clipboard"></i>
        <span>Day Close History</span>
    </a>
</li>
@endcan

@can('accounts.view')
<li>
    <a href="{{ url('/accounts') }}"
       class="{{ request()->is('accounts*') ? 'active' : '' }}">
        <span>Accounts</span>
    </a>
</li>
@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/coupons']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Promo</h6>
					<ul>
						@if(auth()->user()->canAnyPath(['/coupons']))
						@can('expenses.view')
						<li><a href="{{ url('/coupons') }}" class="{{ request()->is('coupons') ? 'active' : '' }}"><i
									data-feather="shopping-cart"></i><span>Coupons</span></a></li>
						@endcan
						@endif
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Purchases</h6>
					<ul>
						@can('inventory.view')
						<li><a href="{{ url('/purchase-list') }}"
								class="{{ request()->is('purchase-list') ? 'active' : '' }}"><i
									data-feather="shopping-bag"></i><span>Purchases</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/purchase-order-report') }}"
								class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><i
									data-feather="file-minus"></i><span>Purchase Order</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/purchase-returns') }}"
								class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><i
									data-feather="refresh-cw"></i><span>Purchase Return</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Finance & Accounts</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="file-text"></i><span>Expenses</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('expenses.view')
								<li><a href="{{ url('/expense-list') }}"
										class="{{ request()->is('expense-list') ? 'active' : '' }}">Expenses</a></li>
								@endcan
								@can('expenses.view')
								<li><a href="{{ url('/expense-category') }}"
										class="{{ request()->is('expense-category') ? 'active' : '' }}">Expense
										Category</a></li>
								@endcan
							</ul>
						</li>
					</ul>
				</li>
				@endif
				<li class="submenu-open">
					<h6 class="submenu-hdr">Peoples</h6>
					<ul>
						@if(auth()->user()->canAnyPath(['/customers']))
						@can('customers.view')
						<li><a href="{{ url('/customers') }}"
								class="{{ request()->is('customers') ? 'active' : '' }}"><i
									data-feather="user"></i><span>Customers</span></a></li>
						@endcan
						@endif
						@if(auth()->user()->canAnyPath(['/suppliers']))
						@can('inventory.view')
						<li><a href="{{ url('/suppliers') }}"
								class="{{ request()->is('suppliers') ? 'active' : '' }}"><i
									data-feather="users"></i><span>Suppliers</span></a></li>
						@endcan
						@endif
						@if(auth()->user()->canAnyPath(['/store-list']))
						@can('settings.manage')
						<li><a href="{{ url('/store-list') }}"
								class="{{ request()->is('store-list') ? 'active' : '' }}"><i
									data-feather="home"></i><span>Stores</span></a></li>
						@endcan
						@endif
						@if(auth()->user()->canAnyPath(['/warehouse']))
						@can('inventory.view')
						<li><a href="{{ url('/warehouse') }}"
								class="{{ request()->is('warehouse') ? 'active' : '' }}"><i
									data-feather="archive"></i><span>Warehouses</span></a>
						</li>
						@endcan
						@endif
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/employees-grid', '/department-grid', '/designation', '/shift', '/attendance-employee', '/attendance-admin', '/leaves-admin', '/leaves-employee', '/leave-types', '/holidays', '/payroll-list', '/payslip']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">HRM</h6>
					<ul>
						@can('hr.manage')
						<li><a href="{{ url('/employees-grid') }}"
								class="{{ request()->is('employees-grid') ? 'active' : '' }}"><i
									data-feather="user"></i><span>Employees</span></a></li>
						@endcan
						@can('hr.manage')
						<li><a href="{{ url('/department-grid') }}"
								class="{{ request()->is('department-grid') ? 'active' : '' }}"><i
									data-feather="users"></i><span>Departments</span></a></li>
						@endcan
						@can('hr.manage')
						<li><a href="{{ url('/designation') }}"
								class="{{ request()->is('designation') ? 'active' : '' }}"><i
									data-feather="git-merge"></i><span>Designation</span></a></li>
						@endcan
						@can('hr.manage')
						<li><a href="{{ url('/shift') }}" class="{{ request()->is('shift') ? 'active' : '' }}"><i
									data-feather="shuffle"></i><span>Shifts</span></a></li>
						@endcan
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="book-open"></i><span>Attendence</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('hr.manage')
								<li><a href="{{ url('/attendance-employee') }}"
										class="{{ request()->is('attendance-employee') ? 'active' : '' }}">Employee</a>
								</li>
								@endcan
								@can('hr.manage')
								<li><a href="{{ url('/attendance-admin') }}"
										class="{{ request()->is('attendance-admin') ? 'active' : '' }}">Admin</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="calendar"></i><span>Leaves</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('hr.manage')
								<li><a href="{{ url('/leaves-admin') }}"
										class="{{ request()->is('leaves-admin') ? 'active' : '' }}">Admin Leaves</a>
								</li>
								@endcan
								@can('hr.manage')
								<li><a href="{{ url('/leaves-employee') }}"
										class="{{ request()->is('leaves-employee') ? 'active' : '' }}">Employee
										Leaves</a></li>
								@endcan
								@can('hr.manage')
								<li><a href="{{ url('/leave-types') }}"
										class="{{ request()->is('leave-types') ? 'active' : '' }}">Leave Types</a></li>
								@endcan
							</ul>
						</li>
						@can('hr.manage')
						<li><a href="{{ url('/holidays') }}" class="{{ request()->is('holidays') ? 'active' : '' }}"><i
									data-feather="credit-card"></i><span>Holidays</span></a>
						</li>
						@endcan
						@can('hr.manage')
						<li class="submenu">
							<a href="{{ url('/payroll-list') }}"
								class="{{ request()->is('payroll-list') ? 'active' : '' }}"><i
									data-feather="dollar-sign"></i><span>Payroll</span><span
									class="menu-arrow"></span></a>
							<ul>
								<li><a href="{{ url('/payroll-list') }}"
										class="{{ request()->is('payroll-list') ? 'active' : '' }}">Employee Salary</a>
								</li>
						@endcan
								@can('hr.manage')
								<li><a href="{{ url('/payslip') }}"
										class="{{ request()->is('payslip') ? 'active' : '' }}">Payslip</a></li>
								@endcan
							</ul>
						</li>
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/income-report', '/tax-reports', '/profit-and-loss']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Reports</h6>
					<ul>
						@can('reports.view')
						<li><a href="{{ url('/sales-report') }}"
								class="{{ request()->is('sales-report') ? 'active' : '' }}"><i
									data-feather="bar-chart-2"></i><span>Sales Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/purchase-report') }}"
								class="{{ request()->is('purchase-report') ? 'active' : '' }}"><i
									data-feather="pie-chart"></i><span>Purchase report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/inventory-report') }}"
								class="{{ request()->is('inventory-report') ? 'active' : '' }}"><i
									data-feather="inbox"></i><span>Inventory Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/invoice-report') }}"
								class="{{ request()->is('invoice-report') ? 'active' : '' }}"><i
									data-feather="file"></i><span>Invoice Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/supplier-report') }}"
								class="{{ request()->is('supplier-report') ? 'active' : '' }}"><i
									data-feather="user-check"></i><span>Supplier Report</span></a></li>
						@endcan
						@can('customers.reports')
						<li><a href="{{ url('/customer-report') }}"
								class="{{ request()->is('customer-report') ? 'active' : '' }}"><i
									data-feather="user"></i><span>Customer Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/expense-report') }}"
								class="{{ request()->is('expense-report') ? 'active' : '' }}"><i
									data-feather="file"></i><span>Expense Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/income-report') }}"
								class="{{ request()->is('income-report') ? 'active' : '' }}"><i
									data-feather="bar-chart"></i><span>Income Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/tax-reports') }}"
								class="{{ request()->is('tax-reports') ? 'active' : '' }}"><i
									data-feather="database"></i><span>Tax Report</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/profit-and-loss') }}"
								class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><i
									data-feather="pie-chart"></i><span>Profit & Loss</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/users', '/roles-permissions','/shops']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">User Management</h6>
					<ul>
						@can('users.manage')
						<li><a href="{{ url('/users') }}" class="{{ request()->is('users') ? 'active' : '' }}"><i
									data-feather="user-check"></i><span>Users</span></a></li>
						@endcan
						@can('roles.manage')
						<li><a href="{{ url('/roles-permissions') }}"
								class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><i
									data-feather="shield"></i><span>Roles & Permissions</span></a></li>
						@endcan
						@can('shops.manage')
<li><a href="{{ url('/shops') }}" class="{{ request()->is('shops') ? 'active' : '' }}"><i
            data-feather="briefcase"></i><span>Shops</span></a></li>
@endcan
					</ul>
				</li>
				@endif

				<li class="submenu-open">
					<h6 class="submenu-hdr">Account</h6>
					<ul>
						<li><a href="{{ url('/profile') }}" class="{{ request()->is('profile') ? 'active' : '' }}"><i
									data-feather="user"></i><span>Profile</span></a></li>
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/company-settings', '/prefixes', '/invoice-settings', '/printer-settings', '/pos-settings', '/tax-rates', '/currency-settings', '/backup', '/sync', '/updates']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">Settings</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="settings"></i><span>General
									Settings</span><span class="menu-arrow"></span></a>
							<ul>
								<li><a href="{{ url('/notification') }}"
										class="{{ request()->is('notification') ? 'active' : '' }}">Notifications</a>
								</li>
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="globe"></i><span>Website Settings</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/company-settings') }}"
										class="{{ request()->is('company-settings') ? 'active' : '' }}">Company Settings
									</a></li>
								@endcan
								@can('settings.manage')
								<li><a href="{{ url('/prefixes') }}"
										class="{{ request()->is('prefixes') ? 'active' : '' }}">Prefixes</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="smartphone"></i>
								<span>App Settings</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/invoice-settings') }}"
										class="{{ request()->is('invoice-settings') ? 'active' : '' }}">Invoice</a></li>
								@endcan
								@can('settings.manage')
								<li><a href="{{ url('/printer-settings') }}"
										class="{{ request()->is('printer-settings') ? 'active' : '' }}">Printer</a></li>
								@endcan
								@can('settings.manage')
								<li><a href="{{ url('/pos-settings') }}"
										class="{{ request()->is('pos-settings') ? 'active' : '' }}">POS</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="dollar-sign"></i>
								<span>Settings</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/tax-rates') }}"
										class="{{ request()->is('tax-rates') ? 'active' : '' }}">Tax Rates</a></li>
								@endcan
								@can('settings.manage')
								<li><a href="{{ url('/currency-settings') }}"
										class="{{ request()->is('currency-settings') ? 'active' : '' }}">Currencies</a>
								</li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="hexagon"></i>
								<span>Other Settings</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('backup.manage')
								<li><a href="{{ url('/backup') }}" 
									class="{{ request()->is('backup') ? 'active' : '' }}">Backup</a></li>
								@endcan
									@can('sync.manage')
									<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">Cloud Sync</a></li>
									@endcan
									@can('updates.manage')
									<li><a href="{{ url('/updates') }}"
										class="{{ request()->is('updates') ? 'active' : '' }}">Updates</a></li>
									@endcan
							</ul>
						</li>
						<li>
							<a href="#"
								onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i
									data-feather="log-out"></i><span>Logout</span> </a>
						</li>
					</ul>
				</li>
				@endif
				<!-- <li class="submenu-open">
							<h6 class="submenu-hdr">UI Interface</h6>
							<ul>
								<li class="submenu">
									<a href="javascript:void(0);">
										<i data-feather="layers"></i><span>Base UI</span><span class="menu-arrow"></span>
									</a>
									<ul>
									</ul>
								</li>
								<li class="submenu">
									<a href="javascript:void(0);">
										<i data-feather="layers"></i><span>Advanced UI</span><span class="menu-arrow"></span>
									</a>
									<ul>
									</ul>
								</li>
								<li class="submenu">
									<a href="javascript:void(0);"><i data-feather="bar-chart-2"></i>
										<span>Charts</span><span class="menu-arrow"></span>
									</a>
									<ul>
										<li><a href="{{ url('/chart-apex') }}" class="{{ request()->is('chart-apex') ? 'active' : '' }}">Apex Charts</a></li>
										<li><a href="{{ url('/chart-c3') }}" class="{{ request()->is('chart-c3') ? 'active' : '' }}">Chart C3</a></li>
										<li><a href="{{ url('/chart-js') }}" class="{{ request()->is('chart-js') ? 'active' : '' }}">Chart Js</a></li>
										<li><a href="{{ url('/chart-morris') }}" class="{{ request()->is('chart-morris') ? 'active' : '' }}">Morris Charts</a></li>
										<li><a href="{{ url('/chart-flot') }}" class="{{ request()->is('chart-flot') ? 'active' : '' }}">Flot Charts</a></li>
										<li><a href="{{ url('/chart-peity') }}" class="{{ request()->is('chart-peity') ? 'active' : '' }}">Peity Charts</a></li>
									</ul>
								</li>
								<li class="submenu">
									<a href="javascript:void(0);"><i data-feather="database"></i>
										<span>Icons</span><span class="menu-arrow"></span>
									</a>
									<ul>
										<li><a href="{{ url('/icon-fontawesome') }}" class="{{ request()->is('icon-fontawesome') ? 'active' : '' }}">Fontawesome Icons</a></li>
										<li><a href="{{ url('/icon-feather') }}" class="{{ request()->is('icon-feather') ? 'active' : '' }}">Feather Icons</a></li>
										<li><a href="{{ url('/icon-ionic') }}" class="{{ request()->is('icon-ionic') ? 'active' : '' }}">Ionic Icons</a></li>
										<li><a href="{{ url('/icon-material') }}" class="{{ request()->is('icon-material') ? 'active' : '' }}">Material Icons</a></li>
										<li><a href="{{ url('/icon-pe7') }}" class="{{ request()->is('icon-pe7') ? 'active' : '' }}">Pe7 Icons</a></li>
										<li><a href="{{ url('/icon-simpleline') }}" class="{{ request()->is('icon-simpleline') ? 'active' : '' }}">Simpleline Icons</a></li>
										<li><a href="{{ url('/icon-themify') }}" class="{{ request()->is('icon-themify') ? 'active' : '' }}">Themify Icons</a></li>
										<li><a href="{{ url('/icon-weather') }}" class="{{ request()->is('icon-weather') ? 'active' : '' }}">Weather Icons</a></li>
										<li><a href="{{ url('/icon-typicon') }}" class="{{ request()->is('icon-typicon') ? 'active' : '' }}">Typicon Icons</a></li>
										<li><a href="{{ url('/icon-flag') }}" class="{{ request()->is('icon-flag') ? 'active' : '' }}">Flag Icons</a></li>
									</ul>
								</li>
								<li class="submenu">
									<a href="javascript:void(0);">
										<i data-feather="edit"></i><span>Forms</span><span class="menu-arrow"></span>
									</a>
									<ul>
										<li class="submenu submenu-two">
											<a href="javascript:void(0);">Form Elements<span class="menu-arrow inside-submenu"></span></a>
											<ul>
												<li><a href="{{ url('/form-basic-inputs') }}" class="{{ request()->is('form-basic-inputs') ? 'active' : '' }}">Basic Inputs</a></li>
												<li><a href="{{ url('/form-checkbox-radios') }}" class="{{ request()->is('form-checkbox-radios') ? 'active' : '' }}">Checkbox & Radios</a></li>
												<li><a href="{{ url('/form-input-groups') }}" class="{{ request()->is('form-input-groups') ? 'active' : '' }}">Input Groups</a></li>
												<li><a href="{{ url('/form-grid-gutters') }}" class="{{ request()->is('form-grid-gutters') ? 'active' : '' }}">Grid & Gutters</a></li>
												<li><a href="{{ url('/form-select') }}" class="{{ request()->is('form-select') ? 'active' : '' }}">Form Select</a></li>
												<li><a href="{{ url('/form-mask') }}" class="{{ request()->is('form-mask') ? 'active' : '' }}">Input Masks</a></li>
												<li><a href="{{ url('/form-fileupload') }}" class="{{ request()->is('form-fileupload') ? 'active' : '' }}">File Uploads</a></li>
											</ul>
										</li>
										<li class="submenu submenu-two">
											<a href="javascript:void(0);">Layouts<span class="menu-arrow inside-submenu"></span></a>
											<ul>
												<li><a href="{{ url('/form-horizontal') }}" class="{{ request()->is('form-horizontal') ? 'active' : '' }}">Horizontal Form</a></li>
												<li><a href="{{ url('/form-vertical') }}" class="{{ request()->is('form-vertical') ? 'active' : '' }}">Vertical Form</a></li>
												<li><a href="{{ url('/form-floating-labels') }}" class="{{ request()->is('form-floating-labels') ? 'active' : '' }}">Floating Labels</a></li>
											</ul>
										</li>
										<li><a href="{{ url('/form-validation') }}" class="{{ request()->is('form-validation') ? 'active' : '' }}">Form Validation</a></li>
										<li><a href="{{ url('/form-select2') }}" class="{{ request()->is('form-select2') ? 'active' : '' }}">Select2</a></li>
										<li><a href="{{ url('/form-wizard') }}" class="{{ request()->is('form-wizard') ? 'active' : '' }}">Form Wizard</a></li>
									</ul>
								</li>
								<li class="submenu">
									<a href="javascript:void(0);"><i data-feather="columns"></i><span>Tables</span><span
											class="menu-arrow"></span></a>
									<ul>
										<li><a href="{{ url('/tables-basic') }}" class="{{ request()->is('tables-basic') ? 'active' : '' }}">Basic Tables </a></li>
										<li><a href="{{ url('/data-tables') }}" class="{{ request()->is('data-tables') ? 'active' : '' }}">Data Table </a></li>
									</ul>
								</li>
							</ul>
						</li> -->
			</ul>
		</div>
	</div>
</div>

<div class="sidebar collapsed-sidebar" id="collapsed-sidebar">
	<div class="sidebar-inner slimscroll">
		<div id="sidebar-menu-2" class="sidebar-menu sidebar-menu-three">
			<aside id="aside" class="ui-aside">
				<ul class="tab nav nav-tabs" id="myTab" role="tablist">
					<li class="nav-item" role="presentation">
						<a href="#home" id="home-tab" data-bs-toggle="tab" data-bs-target="#home" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/menu-icon.svg') }}" alt="">
						</a>
					</li>
					@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/sub-categories', '/brand-list', '/units', '/varriant-attributes', '/warranty', '/barcode', '/qrcode']))
					<li class="nav-item" role="presentation">
						<a href="#messages" id="messages-tab" data-bs-toggle="tab" data-bs-target="#product" role="tab"
							aria-selected="false" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/product.svg') }}" alt="">
						</a>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/coupons','/cash-drawer','/cash-history']))
					<li class="nav-item" role="presentation">
						<a href="#profile" id="profile-tab" data-bs-toggle="tab" data-bs-target="#sales" role="tab"
							aria-selected="false" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/sales1.svg') }}" alt="">
						</a>
					</li>
					@endif

					@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/stock-transfer', '/expense-list', '/expense-category']))
					<li class="nav-item" role="presentation">
						<a href="#report" id="report-tab" data-bs-toggle="tab" data-bs-target="#purchase" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/purchase1.svg') }}" alt="">
						</a>
					</li>
					@endif
					<li class="nav-item" role="presentation">
						<a href="#set" id="set-tab" data-bs-toggle="tab" data-bs-target="#user" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/users1.svg') }}" alt="">
						</a>
					</li>
					@if(auth()->user()->canAnyPath(['/employees-grid', '/department-grid', '/designation', '/shift', '/attendance-employee', '/attendance-admin', '/leaves-admin', '/leaves-employee', '/leave-types', '/holidays', '/payroll-list', '/payslip']))
					<li class="nav-item" role="presentation">
						<a href="#set2" id="set-tab2" data-bs-toggle="tab" data-bs-target="#employee" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/calendars.svg') }}" alt="">
						</a>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/income-report', '/tax-reports', '/profit-and-loss']))
					<li class="nav-item" role="presentation">
						<a href="#set3" id="set-tab3" data-bs-toggle="tab" data-bs-target="#report" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<img src="{{ asset('assets/img/icons/printer.svg') }}" alt="">
						</a>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/users', '/roles-permissions']))
					<li class="nav-item" role="presentation">
						<a href="#set5" id="set-tab6" data-bs-toggle="tab" data-bs-target="#permission" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<i data-feather="user"></i>
						</a>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/company-settings', '/prefixes', '/invoice-settings', '/printer-settings', '/pos-settings', '/tax-rates', '/currency-settings', '/backup', '/sync', '/updates', '/sales-dashboard', '/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/sub-categories', '/brand-list', '/units', '/varriant-attributes', '/warranty', '/barcode', '/qrcode', '/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/coupons', '/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/stock-transfer', '/expense-list', '/expense-category', '/customers', '/suppliers', '/store-list', '/warehouse', '/roles-permissions', '/employees-grid', '/department-grid', '/designation', '/shift', '/attendance-employee', '/attendance-admin', '/leaves-admin', '/leaves-employee', '/leave-types', '/holidays', '/payroll-list', '/payslip', '/sales-report', '/purchase-report', '/inventory-report', '/supplier-report', '/customer-report', '/expense-report', '/income-report', '/tax-reports', '/profit-and-loss']))
					<li class="nav-item" role="presentation">
						<a href="#set6" id="set-tab5" data-bs-toggle="tab" data-bs-target="#settings" role="tab"
							aria-selected="true" class="tablinks nav-link">
							<i data-feather="settings"></i>
						</a>
					</li>
					@endif
				</ul>
			</aside>
			<div class="tab-content tab-content-four pt-2">
				<ul class="tab-pane active" id="home" aria-labelledby="home-tab">
					<li class="submenu">
						<a href="javascript:void(0);"><span>Dashboard</span> <span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">Admin
									Dashboard</a></li>
							@if(auth()->user()->canAnyPath(['/sales-dashboard']))
							@can('reports.view')
							<li><a href="{{ url('/sales-dashboard') }}"
									class="{{ request()->is('sales-dashboard') ? 'active' : '' }}">Sales Dashboard</a>
							</li>
							@endcan
							@endif
						</ul>
					</li>
				</ul>
				@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/sub-categories', '/brand-list', '/units', '/varriant-attributes', '/warranty', '/barcode', '/qrcode']))
				<ul class="tab-pane" id="product" aria-labelledby="messages-tab">
					@can('products.view')
					<li><a href="{{ url('/product-list') }}"
							class="{{ request()->is('product-list') ? 'active' : '' }}"><span>Products</span></a></li>
					@endcan
					@can('products.manage')
					<li><a href="{{ url('/add-product') }}"
							class="{{ request()->is('add-product') ? 'active' : '' }}"><span>Create Product</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/expired-products') }}"
							class="{{ request()->is('expired-products') ? 'active' : '' }}"><span>Expired
								Products</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/low-stocks') }}"
							class="{{ request()->is('low-stocks') ? 'active' : '' }}"><span>Low Stocks</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/category-list') }}"
							class="{{ request()->is('category-list') ? 'active' : '' }}"><span>Category</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/sub-categories') }}"
							class="{{ request()->is('sub-categories') ? 'active' : '' }}"><span>Sub Category</span></a>
					</li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/brand-list') }}"
							class="{{ request()->is('brand-list') ? 'active' : '' }}"><span>Brands</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/units') }}"
							class="{{ request()->is('units') ? 'active' : '' }}"><span>Units</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/varriant-attributes') }}"
							class="{{ request()->is('varriant-attributes') ? 'active' : '' }}"><span>Variant
								Attributes</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/warranty') }}"
							class="{{ request()->is('warranty') ? 'active' : '' }}"><span>Warranties</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/barcode') }}"
							class="{{ request()->is('barcode') ? 'active' : '' }}"><span>Print Barcode</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><span>Print
								QR Code</span></a></li>
					@endcan
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/coupons', '/cash-drawer','/cash-history']))
				<ul class="tab-pane" id="sales" aria-labelledby="profile-tab">
					@can('sales.view')
					<li><a href="{{ url('/sales-list') }}"
							class="{{ request()->is('sales-list') ? 'active' : '' }}"><span>Sales</span></a></li>
					@endcan
					@if(auth()->user()->canAnyPath(['/invoice-report']))
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>Invoices</span></a></li>
					@endcan
					@endif
					@can('sales.return')
					<li><a href="{{ url('/sales-returns') }}"
							class="{{ request()->is('sales-returns') ? 'active' : '' }}"><span>Sales Return</span></a>
					</li>
					@endcan
					@can('sales.view')
					<li><a href="{{ url('/quotation-list') }}"
							class="{{ request()->is('quotation-list') ? 'active' : '' }}"><span>Quotation</span></a>
					</li>
					@endcan
					@can('pos.use')
					<li><a href="{{ url('/pos') }}"
							class="{{ request()->is('pos') ? 'active' : '' }}"><span>POS</span></a></li>
					@endcan
					@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <span>Cash Drawer</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <span>Day Close History</span>
    </a>
</li>
@endcan
					@if(auth()->user()->canAnyPath(['/coupons']))
					@can('expenses.view')
					<li><a href="{{ url('/coupons') }}"
							class="{{ request()->is('coupons') ? 'active' : '' }}"><span>Coupons</span></a></li>
					@endcan
					@endif
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/stock-transfer', '/expense-list', '/expense-category']))
				<ul class="tab-pane" id="purchase" aria-labelledby="report-tab">
					@can('inventory.view')
					<li><a href="{{ url('/purchase-list') }}"
							class="{{ request()->is('purchase-list') ? 'active' : '' }}"><span>Purchases</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-order-report') }}"
							class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><span>Purchase
								Order</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/purchase-returns') }}"
							class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><span>Purchase
								Return</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/manage-stocks') }}"
							class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><span>Manage Stock</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/stock-adjustment') }}"
							class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><span>Stock
								Adjustment</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/stock-transfer') }}"
							class="{{ request()->is('stock-transfer') ? 'active' : '' }}"><span>Stock
								Transfer</span></a></li>
					@endcan
					@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Expenses</span><span class="menu-arrow"></span></a>
						<ul>
							@can('expenses.view')
							<li><a href="{{ url('/expense-list') }}"
									class="{{ request()->is('expense-list') ? 'active' : '' }}">Expenses</a></li>
							@endcan
							@can('expenses.view')
							<li><a href="{{ url('/expense-category') }}"
									class="{{ request()->is('expense-category') ? 'active' : '' }}">Expense Category</a>
							</li>
							@endcan
						</ul>
					</li>
					@endif

				</ul>
				@endif
				<ul class="tab-pane" id="user" aria-labelledby="set-tab">

					@if(auth()->user()->canAnyPath(['/customers']))
					@can('customers.view')
					<li><a href="{{ url('/customers') }}"
							class="{{ request()->is('customers') ? 'active' : '' }}"><span>Customers</span></a></li>
					@endcan
					@endif
					@if(auth()->user()->canAnyPath(['/suppliers']))
					@can('inventory.view')
					<li><a href="{{ url('/suppliers') }}"
							class="{{ request()->is('suppliers') ? 'active' : '' }}"><span>Suppliers</span></a></li>
					@endcan
					@endif
					@if(auth()->user()->canAnyPath(['/store-list']))
					@can('settings.manage')
					<li><a href="{{ url('/store-list') }}"
							class="{{ request()->is('store-list') ? 'active' : '' }}"><span>Stores</span></a></li>
					@endcan
					@endif
					@if(auth()->user()->canAnyPath(['/warehouse']))
					@can('inventory.view')
					<li><a href="{{ url('/warehouse') }}"
							class="{{ request()->is('warehouse') ? 'active' : '' }}"><span>Warehouses</span></a></li>
					@endcan
					@endif

				</ul>
				@if(auth()->user()->canAnyPath(['/employees-grid', '/department-grid', '/designation', '/shift', '/attendance-employee', '/attendance-admin', '/leaves-admin', '/leaves-employee', '/leave-types', '/holidays', '/payroll-list', '/payslip']))
				<ul class="tab-pane" id="employee" aria-labelledby="set-tab2">
					@can('hr.manage')
					<li><a href="{{ url('/employees-grid') }}"
							class="{{ request()->is('employees-grid') ? 'active' : '' }}"><span>Employees</span></a>
					</li>
					@endcan
					@can('hr.manage')
					<li><a href="{{ url('/department-grid') }}"
							class="{{ request()->is('department-grid') ? 'active' : '' }}"><span>Departments</span></a>
					</li>
					@endcan
					@can('hr.manage')
					<li><a href="{{ url('/designation') }}"
							class="{{ request()->is('designation') ? 'active' : '' }}"><span>Designation</span></a></li>
					@endcan
					@can('hr.manage')
					<li><a href="{{ url('/shift') }}"
							class="{{ request()->is('shift') ? 'active' : '' }}"><span>Shifts</span></a></li>
					@endcan
					<li class="submenu">
						<a href="javascript:void(0);"><span>Attendence</span><span class="menu-arrow"></span></a>
						<ul>
							@can('hr.manage')
							<li><a href="{{ url('/attendance-employee') }}"
									class="{{ request()->is('attendance-employee') ? 'active' : '' }}">Employee
									Attendence</a></li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/attendance-admin') }}"
									class="{{ request()->is('attendance-admin') ? 'active' : '' }}">Admin Attendence</a>
							</li>
							@endcan
						</ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Leaves</span><span class="menu-arrow"></span></a>
						<ul>
							@can('hr.manage')
							<li><a href="{{ url('/leaves-admin') }}"
									class="{{ request()->is('leaves-admin') ? 'active' : '' }}">Admin Leaves</a></li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/leaves-employee') }}"
									class="{{ request()->is('leaves-employee') ? 'active' : '' }}">Employee Leaves</a>
							</li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/leave-types') }}"
									class="{{ request()->is('leave-types') ? 'active' : '' }}">Leave Types</a></li>
							@endcan
						</ul>
					</li>
					@can('hr.manage')
					<li><a href="{{ url('/holidays') }}"
							class="{{ request()->is('holidays') ? 'active' : '' }}"><span>Holidays</span></a></li>
					@endcan
					@can('hr.manage')
					<li class="submenu">
						<a href="{{ url('/payroll-list') }}"
							class="{{ request()->is('payroll-list') ? 'active' : '' }}"><span>Payroll</span><span
								class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/payroll-list') }}"
									class="{{ request()->is('payroll-list') ? 'active' : '' }}">Employee Salary</a></li>
					@endcan
							@can('hr.manage')
							<li><a href="{{ url('/payslip') }}"
									class="{{ request()->is('payslip') ? 'active' : '' }}">Payslip</a></li>
							@endcan
						</ul>
					</li>
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/income-report', '/tax-reports', '/profit-and-loss']))
				<ul class="tab-pane" id="report" aria-labelledby="set-tab3">
					@can('reports.view')
					<li><a href="{{ url('/sales-report') }}"
							class="{{ request()->is('sales-report') ? 'active' : '' }}"><span>Sales Report</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-report') }}"
							class="{{ request()->is('purchase-report') ? 'active' : '' }}"><span>Purchase
								report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/inventory-report') }}"
							class="{{ request()->is('inventory-report') ? 'active' : '' }}"><span>Inventory
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>Invoice
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/supplier-report') }}"
							class="{{ request()->is('supplier-report') ? 'active' : '' }}"><span>Supplier
								Report</span></a></li>
					@endcan
					@can('customers.reports')
					<li><a href="{{ url('/customer-report') }}"
							class="{{ request()->is('customer-report') ? 'active' : '' }}"><span>Customer
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/expense-report') }}"
							class="{{ request()->is('expense-report') ? 'active' : '' }}"><span>Expense
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/income-report') }}"
							class="{{ request()->is('income-report') ? 'active' : '' }}"><span>Income Report</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/tax-reports') }}"
							class="{{ request()->is('tax-reports') ? 'active' : '' }}"><span>Tax Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/profit-and-loss') }}"
							class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><span>Profit &
								Loss</span></a></li>
					@endcan
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/users', '/roles-permissions']))
				<ul class="tab-pane" id="permission" aria-labelledby="set-tab4">
					@can('users.manage')
					<li><a href="{{ url('/users') }}"
							class="{{ request()->is('users') ? 'active' : '' }}"><span>Users</span></a></li>
					@endcan
					@can('roles.manage')
					<li><a href="{{ url('/roles-permissions') }}"
							class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><span>Roles &
								Permissions</span></a></li>
					@endcan

				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/company-settings', '/prefixes', '/invoice-settings', '/printer-settings', '/pos-settings', '/tax-rates', '/currency-settings', '/backup', '/sync', '/updates']))
				<ul class="tab-pane" id="settings" aria-labelledby="set-tab6">
					<li class="submenu">
						<a href="javascript:void(0);"><span>General Settings</span><span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/notification') }}"
									class="{{ request()->is('notification') ? 'active' : '' }}">Notifications</a></li>
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Website Settings</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/company-settings') }}"
									class="{{ request()->is('company-settings') ? 'active' : '' }}">Company Settings
								</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/prefixes') }}"
									class="{{ request()->is('prefixes') ? 'active' : '' }}">Prefixes</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>App Settings</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/invoice-settings') }}"
									class="{{ request()->is('invoice-settings') ? 'active' : '' }}">Invoice</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/printer-settings') }}"
									class="{{ request()->is('printer-settings') ? 'active' : '' }}">Printer</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/pos-settings') }}"
									class="{{ request()->is('pos-settings') ? 'active' : '' }}">POS</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Financial Settings</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/tax-rates') }}"
									class="{{ request()->is('tax-rates') ? 'active' : '' }}">Tax Rates</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/currency-settings') }}"
									class="{{ request()->is('currency-settings') ? 'active' : '' }}">Currencies</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Other Settings</span><span class="menu-arrow"></span></a>
						<ul>
									@can('backup.manage')
									<li><a href="{{ url('/backup') }}"
										class="{{ request()->is('backup') ? 'active' : '' }}">Backup</a></li>
									@endcan
										@can('sync.manage')
										<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">Cloud Sync</a></li>
										@endcan
										@can('updates.manage')
										<li><a href="{{ url('/updates') }}"
											class="{{ request()->is('updates') ? 'active' : '' }}">Updates</a></li>
										@endcan
						</ul>
					</li>
					<li><a href="javascript:void(0);"><span>Documentation</span></a></li>
					<li><a href="javascript:void(0);"><span>Changelog v2.0.3</span></a></li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Multi Level</span><span class="menu-arrow"></span></a>
						<ul>
							<li><a href="javascript:void(0);">Level 1.1</a></li>
							<li class="submenu submenu-two"><a href="javascript:void(0);">Level 1.2<span
										class="menu-arrow inside-submenu"></span></a>
								<ul>
									<li><a href="javascript:void(0);">Level 2.1</a></li>
									<li class="submenu submenu-two submenu-three"><a href="javascript:void(0);">Level
											2.2<span class="menu-arrow inside-submenu inside-submenu-two"></span></a>
										<ul>
											<li><a href="javascript:void(0);">Level 3.1</a></li>
											<li><a href="javascript:void(0);">Level 3.2</a></li>
										</ul>
									</li>
								</ul>
							</li>
						</ul>
					</li>
				</ul>
				@endif
			</div>
		</div>
	</div>
</div>

<div class="sidebar horizontal-sidebar">
	<div id="sidebar-menu-3" class="sidebar-menu">
		<ul class="nav">
			<li class="submenu">
				<a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}"><i
						data-feather="grid"></i><span> Main Menu</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Dashboard</span> <span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">Admin
									Dashboard</a></li>
							@if(auth()->user()->canAnyPath(['/sales-dashboard']))
							@can('reports.view')
							<li><a href="{{ url('/sales-dashboard') }}"
									class="{{ request()->is('sales-dashboard') ? 'active' : '' }}">Sales Dashboard</a>
							</li>
							@endcan
							@endif
						</ul>
					</li>
				</ul>
			</li>
			@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/sub-categories', '/brand-list', '/units', '/varriant-attributes', '/warranty', '/barcode', '/qrcode']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/product.svg') }}" alt="img"><span>
						Inventory
					</span> <span class="menu-arrow"></span></a>
				<ul>
					@can('products.view')
					<li><a href="{{ url('/product-list') }}"
							class="{{ request()->is('product-list') ? 'active' : '' }}"><span>Products</span></a></li>
					@endcan
					@can('products.manage')
					<li><a href="{{ url('/add-product') }}"
							class="{{ request()->is('add-product') ? 'active' : '' }}"><span>Create Product</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/expired-products') }}"
							class="{{ request()->is('expired-products') ? 'active' : '' }}"><span>Expired
								Products</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/low-stocks') }}"
							class="{{ request()->is('low-stocks') ? 'active' : '' }}"><span>Low Stocks</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/category-list') }}"
							class="{{ request()->is('category-list') ? 'active' : '' }}"><span>Category</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/sub-categories') }}"
							class="{{ request()->is('sub-categories') ? 'active' : '' }}"><span>Sub Category</span></a>
					</li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/brand-list') }}"
							class="{{ request()->is('brand-list') ? 'active' : '' }}"><span>Brands</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/units') }}"
							class="{{ request()->is('units') ? 'active' : '' }}"><span>Units</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/varriant-attributes') }}"
							class="{{ request()->is('varriant-attributes') ? 'active' : '' }}"><span>Variant
								Attributes</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/warranty') }}"
							class="{{ request()->is('warranty') ? 'active' : '' }}"><span>Warranties</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/barcode') }}"
							class="{{ request()->is('barcode') ? 'active' : '' }}"><span>Print Barcode</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><span>Print
								QR Code</span></a></li>
					@endcan
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/coupons', '/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/stock-transfer', '/expense-list', '/expense-category','/cash-drawer','/cash-history']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/purchase1.svg') }}"
						alt="img"><span>Sales &amp; Purchase</span> <span class="menu-arrow"></span></a>
				<ul>
					@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/coupons', '/cash-drawer', '/cash-history']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Sales</span><span class="menu-arrow"></span></a>
						<ul>
							@can('sales.view')
							<li><a href="{{ url('/sales-list') }}"
									class="{{ request()->is('sales-list') ? 'active' : '' }}"><span>Sales</span></a>
							</li>
							@endcan
							@if(auth()->user()->canAnyPath(['/invoice-report']))
							@can('reports.view')
							<li><a href="{{ url('/invoice-report') }}"
									class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>Invoices</span></a>
							</li>
							@endcan
							@endif
							@can('sales.return')
							<li><a href="{{ url('/sales-returns') }}"
									class="{{ request()->is('sales-returns') ? 'active' : '' }}"><span>Sales
										Return</span></a></li>
							@endcan
							@can('sales.view')
							<li><a href="{{ url('/quotation-list') }}"
									class="{{ request()->is('quotation-list') ? 'active' : '' }}"><span>Quotation</span></a>
							</li>
							@endcan
							@can('pos.use')
							<li><a href="{{ url('/pos') }}"
									class="{{ request()->is('pos') ? 'active' : '' }}"><span>POS</span></a></li>
							@endcan
							@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <span>Cash Drawer</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <span>Day Close History</span>
    </a>
</li>
@endcan
							@if(auth()->user()->canAnyPath(['/coupons']))
							@can('expenses.view')
							<li><a href="{{ url('/coupons') }}"
									class="{{ request()->is('coupons') ? 'active' : '' }}"><span>Coupons</span></a></li>
							@endcan
							@endif
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/stock-transfer']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Purchase</span><span class="menu-arrow"></span></a>
						<ul>
							@can('inventory.view')
							<li><a href="{{ url('/purchase-list') }}"
									class="{{ request()->is('purchase-list') ? 'active' : '' }}"><span>Purchases</span></a>
							</li>
							@endcan
							@can('reports.view')
							<li><a href="{{ url('/purchase-order-report') }}"
									class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><span>Purchase
										Order</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/purchase-returns') }}"
									class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><span>Purchase
										Return</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/manage-stocks') }}"
									class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><span>Manage
										Stock</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/stock-adjustment') }}"
									class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><span>Stock
										Adjustment</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/stock-transfer') }}"
									class="{{ request()->is('stock-transfer') ? 'active' : '' }}"><span>Stock
										Transfer</span></a></li>
							@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Expenses</span><span class="menu-arrow"></span></a>
						<ul>
							@can('expenses.view')
							<li><a href="{{ url('/expense-list') }}"
									class="{{ request()->is('expense-list') ? 'active' : '' }}">Expenses</a></li>
							@endcan
							@can('expenses.view')
							<li><a href="{{ url('/expense-category') }}"
									class="{{ request()->is('expense-category') ? 'active' : '' }}">Expense Category</a>
							</li>
							@endcan
						</ul>
					</li>
					@endif
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/customers', '/suppliers', '/store-list', '/warehouse', '/roles-permissions']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/users1.svg') }}" alt="img"><span>User
						Management</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>People</span><span class="menu-arrow"></span></a>
						<ul>
							@if(auth()->user()->canAnyPath(['/customers']))
							@can('customers.view')
							<li><a href="{{ url('/customers') }}"
									class="{{ request()->is('customers') ? 'active' : '' }}"><span>Customers</span></a>
							</li>
							@endcan
							@endif
							@if(auth()->user()->canAnyPath(['/suppliers']))
							@can('inventory.view')
							<li><a href="{{ url('/suppliers') }}"
									class="{{ request()->is('suppliers') ? 'active' : '' }}"><span>Suppliers</span></a>
							</li>
							@endcan
							@endif
							@if(auth()->user()->canAnyPath(['/store-list']))
							@can('settings.manage')
							<li><a href="{{ url('/store-list') }}"
									class="{{ request()->is('store-list') ? 'active' : '' }}"><span>Stores</span></a>
							</li>
							@endcan
							@endif
							@if(auth()->user()->canAnyPath(['/warehouse']))
							@can('inventory.view')
							<li><a href="{{ url('/warehouse') }}"
									class="{{ request()->is('warehouse') ? 'active' : '' }}"><span>Warehouses</span></a>
							</li>
							@endcan
							@endif
						</ul>
					</li>
					@if(auth()->user()->canAnyPath(['/roles-permissions']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Roles &amp; Permissions</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('roles.manage')
							<li><a href="{{ url('/roles-permissions') }}"
									class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><span>Roles &
										Permissions</span></a></li>
							@endcan

						</ul>
					</li>
					@endif
				</ul>
			</li>
			@endif
			<li class="submenu">
				<a href="javascript:void(0);"><i data-feather="user"></i><span>Profile</span> <span
						class="menu-arrow"></span></a>
				<ul>
					<li><a href="{{ url('/profile') }}"
							class="{{ request()->is('profile') ? 'active' : '' }}"><span>Profile</span></a></li>
					@if(auth()->user()->canAnyPath(['/employees-grid', '/department-grid', '/designation', '/shift']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Employees</span><span class="menu-arrow"></span></a>
						<ul>
							@can('hr.manage')
							<li><a href="{{ url('/employees-grid') }}"
									class="{{ request()->is('employees-grid') ? 'active' : '' }}"><span>Employees</span></a>
							</li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/department-grid') }}"
									class="{{ request()->is('department-grid') ? 'active' : '' }}"><span>Departments</span></a>
							</li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/designation') }}"
									class="{{ request()->is('designation') ? 'active' : '' }}"><span>Designation</span></a>
							</li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/shift') }}"
									class="{{ request()->is('shift') ? 'active' : '' }}"><span>Shifts</span></a></li>
							@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/attendance-employee', '/attendance-admin']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Attendence</span><span class="menu-arrow"></span></a>
						<ul>
							@can('hr.manage')
							<li><a href="{{ url('/attendance-employee') }}"
									class="{{ request()->is('attendance-employee') ? 'active' : '' }}">Employee
									Attendence</a></li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/attendance-admin') }}"
									class="{{ request()->is('attendance-admin') ? 'active' : '' }}">Admin Attendence</a>
							</li>
							@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/leaves-admin', '/leaves-employee', '/leave-types', '/holidays']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>Leaves &amp; Holidays</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('hr.manage')
							<li><a href="{{ url('/leaves-admin') }}"
									class="{{ request()->is('leaves-admin') ? 'active' : '' }}">Admin Leaves</a></li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/leaves-employee') }}"
									class="{{ request()->is('leaves-employee') ? 'active' : '' }}">Employee Leaves</a>
							</li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/leave-types') }}"
									class="{{ request()->is('leave-types') ? 'active' : '' }}">Leave Types</a></li>
							@endcan
							@can('hr.manage')
							<li><a href="{{ url('/holidays') }}"
									class="{{ request()->is('holidays') ? 'active' : '' }}"><span>Holidays</span></a>
							</li>
							@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/payroll-list', '/payslip']))
					@can('hr.manage')
					<li class="submenu">
						<a href="{{ url('/payroll-list') }}"
							class="{{ request()->is('payroll-list') ? 'active' : '' }}"><span>Payroll</span><span
								class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/payroll-list') }}"
									class="{{ request()->is('payroll-list') ? 'active' : '' }}">Employee Salary</a></li>
					@endcan
							@can('hr.manage')
							<li><a href="{{ url('/payslip') }}"
									class="{{ request()->is('payslip') ? 'active' : '' }}">Payslip</a></li>
							@endcan
						</ul>
					</li>
					@endif
				</ul>
			</li>
			@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/income-report', '/tax-reports', '/profit-and-loss']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/printer.svg') }}"
						alt="img"><span>Reports</span> <span class="menu-arrow"></span></a>
				<ul>
					@can('reports.view')
					<li><a href="{{ url('/sales-report') }}"
							class="{{ request()->is('sales-report') ? 'active' : '' }}"><span>Sales Report</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-report') }}"
							class="{{ request()->is('purchase-report') ? 'active' : '' }}"><span>Purchase
								report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/inventory-report') }}"
							class="{{ request()->is('inventory-report') ? 'active' : '' }}"><span>Inventory
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>Invoice
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/supplier-report') }}"
							class="{{ request()->is('supplier-report') ? 'active' : '' }}"><span>Supplier
								Report</span></a></li>
					@endcan
					@can('customers.reports')
					<li><a href="{{ url('/customer-report') }}"
							class="{{ request()->is('customer-report') ? 'active' : '' }}"><span>Customer
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/expense-report') }}"
							class="{{ request()->is('expense-report') ? 'active' : '' }}"><span>Expense
								Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/income-report') }}"
							class="{{ request()->is('income-report') ? 'active' : '' }}"><span>Income Report</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/tax-reports') }}"
							class="{{ request()->is('tax-reports') ? 'active' : '' }}"><span>Tax Report</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/profit-and-loss') }}"
							class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><span>Profit &
								Loss</span></a></li>
					@endcan
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/company-settings', '/prefixes', '/invoice-settings', '/printer-settings', '/pos-settings', '/tax-rates', '/currency-settings', '/backup', '/sync', '/updates']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/settings.svg') }}" alt="img"><span>
						Settings</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>General Settings</span><span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/notification') }}"
									class="{{ request()->is('notification') ? 'active' : '' }}">Notifications</a></li>
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Website Settings</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/company-settings') }}"
									class="{{ request()->is('company-settings') ? 'active' : '' }}">Company Settings
								</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/prefixes') }}"
									class="{{ request()->is('prefixes') ? 'active' : '' }}">Prefixes</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>App Settings</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/invoice-settings') }}"
									class="{{ request()->is('invoice-settings') ? 'active' : '' }}">Invoice</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/printer-settings') }}"
									class="{{ request()->is('printer-settings') ? 'active' : '' }}">Printer</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/pos-settings') }}"
									class="{{ request()->is('pos-settings') ? 'active' : '' }}">POS</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Financial Settings</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/tax-rates') }}"
									class="{{ request()->is('tax-rates') ? 'active' : '' }}">Tax Rates</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/currency-settings') }}"
									class="{{ request()->is('currency-settings') ? 'active' : '' }}">Currencies</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Other Settings</span><span class="menu-arrow"></span></a>
						<ul>
									@can('backup.manage')
									<li><a href="{{ url('/backup') }}"
										class="{{ request()->is('backup') ? 'active' : '' }}">Backup</a></li>
									@endcan
										@can('sync.manage')
										<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">Cloud Sync</a></li>
										@endcan
										@can('updates.manage')
										<li><a href="{{ url('/updates') }}"
											class="{{ request()->is('updates') ? 'active' : '' }}">Updates</a></li>
										@endcan
						</ul>
					</li>
					<li><a href="javascript:void(0);"><span>Documentation</span></a></li>
					<li><a href="javascript:void(0);"><span>Changelog v2.0.3</span></a></li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>Multi Level</span><span class="menu-arrow"></span></a>
						<ul>
							<li><a href="javascript:void(0);">Level 1.1</a></li>
							<li class="submenu submenu-two"><a href="javascript:void(0);">Level 1.2<span
										class="menu-arrow inside-submenu"></span></a>
								<ul>
									<li><a href="javascript:void(0);">Level 2.1</a></li>
									<li class="submenu submenu-two submenu-three"><a href="javascript:void(0);">Level
											2.2<span class="menu-arrow inside-submenu inside-submenu-two"></span></a>
										<ul>
											<li><a href="javascript:void(0);">Level 3.1</a></li>
											<li><a href="javascript:void(0);">Level 3.2</a></li>
										</ul>
									</li>
								</ul>
							</li>
						</ul>
					</li>
				</ul>
			</li>
			@endif
		</ul>
	</div>
</div>