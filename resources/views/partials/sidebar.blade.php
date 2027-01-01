{{-- Main, collapsed and horizontal sidebars --}}
<div class="sidebar" id="sidebar">
	<div class="sidebar-inner slimscroll">
		<div id="sidebar-menu" class="sidebar-menu">
			<ul>
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Main') }}</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="grid"></i><span>{{ __('Dashboard') }}</span><span
									class="menu-arrow"></span></a>
							<ul>
								<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">{{ __('Admin Dashboard') }}</a></li>
							</ul>
						</li>
						<!-- <li class="submenu">
									<a href="javascript:void(0);"><i data-feather="smartphone"></i><span>Application</span><span class="menu-arrow"></span></a>
									<ul>
									</ul>
								</li> -->
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/brand-list', '/units', '/barcode', '/qrcode']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Inventory') }}</h6>
					<ul>
						@can('products.view')
						<li><a href="{{ url('/product-list') }}"
								class="{{ request()->is('product-list') ? 'active' : '' }}"><i
									data-feather="box"></i><span>{{ __('Products') }}</span></a></li>
						@endcan
						@can('products.manage')
						<li><a href="{{ url('/add-product') }}"
								class="{{ request()->is('add-product') ? 'active' : '' }}"><i
									data-feather="plus-square"></i><span>{{ __('Create Product') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/expired-products') }}"
								class="{{ request()->is('expired-products') ? 'active' : '' }}"><i
									data-feather="codesandbox"></i><span>{{ __('Expired Products') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/low-stocks') }}"
								class="{{ request()->is('low-stocks') ? 'active' : '' }}"><i
									data-feather="trending-down"></i><span>{{ __('Low Stocks') }}</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/category-list') }}"
								class="{{ request()->is('category-list') ? 'active' : '' }}"><i
									data-feather="codepen"></i><span>{{ __('Category') }}</span></a></li>
						<li><a href="{{ url('/sub-categories') }}"
								class="{{ request()->is('sub-categories') ? 'active' : '' }}"><i
									data-feather="git-branch"></i><span>{{ __('Sub Category') }}</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/brand-list') }}"
								class="{{ request()->is('brand-list') ? 'active' : '' }}"><i
									data-feather="tag"></i><span>{{ __('Brands') }}</span></a></li>
						@endcan
						@can('catalog.manage')
						<li><a href="{{ url('/units') }}" class="{{ request()->is('units') ? 'active' : '' }}"><i
									data-feather="speaker"></i><span>{{ __('Units') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/barcode') }}" class="{{ request()->is('barcode') ? 'active' : '' }}"><i
									data-feather="align-justify"></i><span>{{ __('Print Barcode') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><i
									data-feather="maximize"></i><span>{{ __('Print QR Code') }}</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/manage-stocks', '/stock-adjustment']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Stock') }}</h6>
					<ul>
						@can('inventory.view')
						<li><a href="{{ url('/manage-stocks') }}"
								class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><i
									data-feather="package"></i><span>{{ __('Manage Stock') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/stock-adjustment') }}"
								class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><i
									data-feather="clipboard"></i><span>{{ __('Stock Adjustment') }}</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/cash-drawer','/cash-history']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Sales') }}</h6>
					<ul>
						@can('sales.view')
						<li><a href="{{ url('/sales-list') }}"
								class="{{ request()->is('sales-list') ? 'active' : '' }}"><i
									data-feather="shopping-cart"></i><span>{{ __('Sales') }}</span></a></li>
						@endcan
						@can('held.view_all')
						<li><a href="{{ url('/held-bills') }}"
								class="{{ request()->is('held-bills') ? 'active' : '' }}"><i
									data-feather="pause-circle"></i><span>{{ __('Held Bills') }}</span></a></li>
						@endcan
						@if(auth()->user()->canAnyPath(['/invoice-report']))
						@can('reports.view')
						<li><a href="{{ url('/invoice-report') }}"
								class="{{ request()->is('invoice-report') ? 'active' : '' }}"><i
									data-feather="file-text"></i><span>{{ __('Invoices') }}</span></a></li>
						@endcan
						@endif
						@can('sales.return')
						<li><a href="{{ url('/sales-returns') }}"
								class="{{ request()->is('sales-returns') ? 'active' : '' }}"><i
									data-feather="copy"></i><span>{{ __('Sales Return') }}</span></a></li>
						@endcan
						@can('sales.view')
						<li><a href="{{ url('/quotation-list') }}"
								class="{{ request()->is('quotation-list') ? 'active' : '' }}"><i
									data-feather="save"></i><span>{{ __('Quotation') }}</span></a></li>
						@endcan
						@can('pos.use')
						<li><a href="{{ url('/pos') }}" class="{{ request()->is('pos') ? 'active' : '' }}"><i
									data-feather="hard-drive"></i><span>{{ __('POS') }}</span></a></li>
						@endcan
						@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <i data-feather="dollar-sign"></i>
        <span>{{ __('Cash Drawer') }}</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <i data-feather="clipboard"></i>
        <span>{{ __('Day Close History') }}</span>
    </a>
</li>
@endcan

@can('accounts.view')
<li>
    <a href="{{ url('/accounts') }}"
       class="{{ request()->is('accounts*') ? 'active' : '' }}">
        <span>{{ __('Accounts') }}</span>
    </a>
</li>
@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Purchases') }}</h6>
					<ul>
						@can('inventory.view')
						<li><a href="{{ url('/purchase-list') }}"
								class="{{ request()->is('purchase-list') ? 'active' : '' }}"><i
									data-feather="shopping-bag"></i><span>{{ __('Purchases') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/purchase-order-report') }}"
								class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><i
									data-feather="file-minus"></i><span>{{ __('Purchase Order') }}</span></a></li>
						@endcan
						@can('inventory.view')
						<li><a href="{{ url('/purchase-returns') }}"
								class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><i
									data-feather="refresh-cw"></i><span>{{ __('Purchase Return') }}</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Finance & Accounts') }}</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="file-text"></i><span>{{ __('Expenses') }}</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('expenses.view')
								<li><a href="{{ url('/expense-list') }}"
										class="{{ request()->is('expense-list') ? 'active' : '' }}">{{ __('Expenses') }}</a></li>
								@endcan
								@can('expenses.view')
								<li><a href="{{ url('/expense-category') }}"
										class="{{ request()->is('expense-category') ? 'active' : '' }}">{{ __('Expense Category') }}</a></li>
								@endcan
							</ul>
						</li>
					</ul>
				</li>
				@endif
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Peoples') }}</h6>
					<ul>
						@if(auth()->user()->canAnyPath(['/customers']))
						@can('customers.view')
						<li><a href="{{ url('/customers') }}"
								class="{{ request()->is('customers') ? 'active' : '' }}"><i
									data-feather="user"></i><span>{{ __('Customers') }}</span></a></li>
						@endcan
						@endif
						@if(auth()->user()->canAnyPath(['/suppliers']))
						@can('inventory.view')
						<li><a href="{{ url('/suppliers') }}"
								class="{{ request()->is('suppliers') ? 'active' : '' }}"><i
									data-feather="users"></i><span>{{ __('Suppliers') }}</span></a></li>
						@endcan
						@endif
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/tax-reports', '/profit-and-loss']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Reports') }}</h6>
					<ul>
						@can('reports.view')
						<li><a href="{{ url('/sales-report') }}"
								class="{{ request()->is('sales-report') ? 'active' : '' }}"><i
									data-feather="bar-chart-2"></i><span>{{ __('Sales Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/purchase-report') }}"
								class="{{ request()->is('purchase-report') ? 'active' : '' }}"><i
									data-feather="pie-chart"></i><span>{{ __('Purchase report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/inventory-report') }}"
								class="{{ request()->is('inventory-report') ? 'active' : '' }}"><i
									data-feather="inbox"></i><span>{{ __('Inventory Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/invoice-report') }}"
								class="{{ request()->is('invoice-report') ? 'active' : '' }}"><i
									data-feather="file"></i><span>{{ __('Invoice Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/supplier-report') }}"
								class="{{ request()->is('supplier-report') ? 'active' : '' }}"><i
									data-feather="user-check"></i><span>{{ __('Supplier Report') }}</span></a></li>
						@endcan
						@can('customers.reports')
						<li><a href="{{ url('/customer-report') }}"
								class="{{ request()->is('customer-report') ? 'active' : '' }}"><i
									data-feather="user"></i><span>{{ __('Customer Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/expense-report') }}"
								class="{{ request()->is('expense-report') ? 'active' : '' }}"><i
									data-feather="file"></i><span>{{ __('Expense Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/tax-reports') }}"
								class="{{ request()->is('tax-reports') ? 'active' : '' }}"><i
									data-feather="database"></i><span>{{ __('Tax Report') }}</span></a></li>
						@endcan
						@can('reports.view')
						<li><a href="{{ url('/profit-and-loss') }}"
								class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><i
									data-feather="pie-chart"></i><span>{{ __('Profit & Loss') }}</span></a></li>
						@endcan
					</ul>
				</li>
				@endif
				@if(auth()->user()->canAnyPath(['/users', '/roles-permissions','/shops']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('User Management') }}</h6>
					<ul>
						@can('users.manage')
						<li><a href="{{ url('/users') }}" class="{{ request()->is('users') ? 'active' : '' }}"><i
									data-feather="user-check"></i><span>{{ __('Users') }}</span></a></li>
						@endcan
						@can('roles.manage')
						<li><a href="{{ url('/roles-permissions') }}"
								class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><i
									data-feather="shield"></i><span>{{ __('Roles & Permissions') }}</span></a></li>
						@endcan
						@can('shops.manage')
<li><a href="{{ url('/shops') }}" class="{{ request()->is('shops*') ? 'active' : '' }}"><i
            data-feather="briefcase"></i><span>{{ __('Shops') }}</span></a></li>
@endcan
					</ul>
				</li>
				@endif

				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Account') }}</h6>
					<ul>
						<li><a href="{{ url('/profile') }}" class="{{ request()->is('profile') ? 'active' : '' }}"><i
									data-feather="user"></i><span>{{ __('Profile') }}</span></a></li>
					</ul>
				</li>
				@if(auth()->user()->canAnyPath(['/company-settings', '/invoice-settings', '/printer-settings', '/tax-rates', '/backup', '/sync', '/updates']))
				<li class="submenu-open">
					<h6 class="submenu-hdr">{{ __('Settings') }}</h6>
					<ul>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="globe"></i><span>{{ __('Website Settings') }}</span><span
									class="menu-arrow"></span></a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/company-settings') }}"
										class="{{ request()->is('company-settings') ? 'active' : '' }}">{{ __('Company Settings') }}
									</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="smartphone"></i>
								<span>{{ __('App Settings') }}</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/invoice-settings') }}"
										class="{{ request()->is('invoice-settings') ? 'active' : '' }}">{{ __('Invoice') }}</a></li>
								@endcan
								@can('settings.manage')
								<li><a href="{{ url('/printer-settings') }}"
										class="{{ request()->is('printer-settings') ? 'active' : '' }}">{{ __('Printer') }}</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="dollar-sign"></i>
								<span>{{ __('Settings') }}</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('settings.manage')
								<li><a href="{{ url('/tax-rates') }}"
										class="{{ request()->is('tax-rates') ? 'active' : '' }}">{{ __('Tax Rates') }}</a></li>
								@endcan
							</ul>
						</li>
						<li class="submenu">
							<a href="javascript:void(0);"><i data-feather="hexagon"></i>
								<span>{{ __('Other Settings') }}</span><span class="menu-arrow"></span>
							</a>
							<ul>
								@can('backup.manage')
								<li><a href="{{ url('/backup') }}" 
									class="{{ request()->is('backup') ? 'active' : '' }}">{{ __('Backup') }}</a></li>
								@endcan
									@can('sync.manage')
									<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">{{ __('Cloud Sync') }}</a></li>
									@endcan
									@can('updates.manage')
									<li><a href="{{ url('/updates') }}"
										class="{{ request()->is('updates') ? 'active' : '' }}">{{ __('Updates') }}</a></li>
									@endcan
							</ul>
						</li>
						<li>
							<a href="#"
								onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i
									data-feather="log-out"></i><span>{{ __('Logout') }}</span> </a>
						</li>
					</ul>
				</li>
				@endif
				<!-- <li class="submenu-open">
							<h6 class="submenu-hdr">UI Interface</h6>
							<ul>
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
					@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/brand-list', '/units', '/barcode', '/qrcode']))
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

					@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/expense-list', '/expense-category']))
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
					@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/tax-reports', '/profit-and-loss']))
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
					@if(auth()->user()->canAnyPath(['/company-settings', '/invoice-settings', '/printer-settings', '/tax-rates', '/backup', '/sync', '/updates', '/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/brand-list', '/units', '/barcode', '/qrcode', '/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/expense-list', '/expense-category', '/customers', '/suppliers', '/roles-permissions', '/sales-report', '/purchase-report', '/inventory-report', '/supplier-report', '/customer-report', '/expense-report', '/tax-reports', '/profit-and-loss']))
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
						<a href="javascript:void(0);"><span>{{ __('Dashboard') }}</span> <span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">{{ __('Admin Dashboard') }}</a></li>
						</ul>
					</li>
				</ul>
				@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/brand-list', '/units', '/barcode', '/qrcode']))
				<ul class="tab-pane" id="product" aria-labelledby="messages-tab">
					@can('products.view')
					<li><a href="{{ url('/product-list') }}"
							class="{{ request()->is('product-list') ? 'active' : '' }}"><span>{{ __('Products') }}</span></a></li>
					@endcan
					@can('products.manage')
					<li><a href="{{ url('/add-product') }}"
							class="{{ request()->is('add-product') ? 'active' : '' }}"><span>{{ __('Create Product') }}</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/expired-products') }}"
							class="{{ request()->is('expired-products') ? 'active' : '' }}"><span>{{ __('Expired Products') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/low-stocks') }}"
							class="{{ request()->is('low-stocks') ? 'active' : '' }}"><span>{{ __('Low Stocks') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/category-list') }}"
							class="{{ request()->is('category-list') ? 'active' : '' }}"><span>{{ __('Category') }}</span></a></li>
					<li><a href="{{ url('/sub-categories') }}"
							class="{{ request()->is('sub-categories') ? 'active' : '' }}"><span>{{ __('Sub Category') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/brand-list') }}"
							class="{{ request()->is('brand-list') ? 'active' : '' }}"><span>{{ __('Brands') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/units') }}"
							class="{{ request()->is('units') ? 'active' : '' }}"><span>{{ __('Units') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/barcode') }}"
							class="{{ request()->is('barcode') ? 'active' : '' }}"><span>{{ __('Print Barcode') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><span>{{ __('Print QR Code') }}</span></a></li>
					@endcan
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/cash-drawer','/cash-history']))
				<ul class="tab-pane" id="sales" aria-labelledby="profile-tab">
					@can('sales.view')
					<li><a href="{{ url('/sales-list') }}"
							class="{{ request()->is('sales-list') ? 'active' : '' }}"><span>{{ __('Sales') }}</span></a></li>
					@endcan
					@if(auth()->user()->canAnyPath(['/invoice-report']))
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>{{ __('Invoices') }}</span></a></li>
					@endcan
					@endif
					@can('sales.return')
					<li><a href="{{ url('/sales-returns') }}"
							class="{{ request()->is('sales-returns') ? 'active' : '' }}"><span>{{ __('Sales Return') }}</span></a>
					</li>
					@endcan
					@can('sales.view')
					<li><a href="{{ url('/quotation-list') }}"
							class="{{ request()->is('quotation-list') ? 'active' : '' }}"><span>{{ __('Quotation') }}</span></a>
					</li>
					@endcan
					@can('pos.use')
					<li><a href="{{ url('/pos') }}"
							class="{{ request()->is('pos') ? 'active' : '' }}"><span>{{ __('POS') }}</span></a></li>
					@endcan
					@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <span>{{ __('Cash Drawer') }}</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <span>{{ __('Day Close History') }}</span>
    </a>
</li>
@endcan
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/expense-list', '/expense-category']))
				<ul class="tab-pane" id="purchase" aria-labelledby="report-tab">
					@can('inventory.view')
					<li><a href="{{ url('/purchase-list') }}"
							class="{{ request()->is('purchase-list') ? 'active' : '' }}"><span>{{ __('Purchases') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-order-report') }}"
							class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><span>{{ __('Purchase Order') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/purchase-returns') }}"
							class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><span>{{ __('Purchase Return') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/manage-stocks') }}"
							class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><span>{{ __('Manage Stock') }}</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/stock-adjustment') }}"
							class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><span>{{ __('Stock Adjustment') }}</span></a></li>
					@endcan
					@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Expenses') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('expenses.view')
							<li><a href="{{ url('/expense-list') }}"
									class="{{ request()->is('expense-list') ? 'active' : '' }}">{{ __('Expenses') }}</a></li>
							@endcan
							@can('expenses.view')
							<li><a href="{{ url('/expense-category') }}"
									class="{{ request()->is('expense-category') ? 'active' : '' }}">{{ __('Expense Category') }}</a>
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
							class="{{ request()->is('customers') ? 'active' : '' }}"><span>{{ __('Customers') }}</span></a></li>
					@endcan
					@endif
					@if(auth()->user()->canAnyPath(['/suppliers']))
					@can('inventory.view')
					<li><a href="{{ url('/suppliers') }}"
							class="{{ request()->is('suppliers') ? 'active' : '' }}"><span>{{ __('Suppliers') }}</span></a></li>
					@endcan
					@endif

				</ul>
				@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/tax-reports', '/profit-and-loss']))
				<ul class="tab-pane" id="report" aria-labelledby="set-tab3">
					@can('reports.view')
					<li><a href="{{ url('/sales-report') }}"
							class="{{ request()->is('sales-report') ? 'active' : '' }}"><span>{{ __('Sales Report') }}</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-report') }}"
							class="{{ request()->is('purchase-report') ? 'active' : '' }}"><span>{{ __('Purchase report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/inventory-report') }}"
							class="{{ request()->is('inventory-report') ? 'active' : '' }}"><span>{{ __('Inventory Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>{{ __('Invoice Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/supplier-report') }}"
							class="{{ request()->is('supplier-report') ? 'active' : '' }}"><span>{{ __('Supplier Report') }}</span></a></li>
					@endcan
					@can('customers.reports')
					<li><a href="{{ url('/customer-report') }}"
							class="{{ request()->is('customer-report') ? 'active' : '' }}"><span>{{ __('Customer Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/expense-report') }}"
							class="{{ request()->is('expense-report') ? 'active' : '' }}"><span>{{ __('Expense Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/tax-reports') }}"
							class="{{ request()->is('tax-reports') ? 'active' : '' }}"><span>{{ __('Tax Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/profit-and-loss') }}"
							class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><span>{{ __('Profit & Loss') }}</span></a></li>
					@endcan
				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/users', '/roles-permissions']))
				<ul class="tab-pane" id="permission" aria-labelledby="set-tab4">
					@can('users.manage')
					<li><a href="{{ url('/users') }}"
							class="{{ request()->is('users') ? 'active' : '' }}"><span>{{ __('Users') }}</span></a></li>
					@endcan
					@can('roles.manage')
					<li><a href="{{ url('/roles-permissions') }}"
							class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><span>{{ __('Roles & Permissions') }}</span></a></li>
					@endcan

				</ul>
				@endif
				@if(auth()->user()->canAnyPath(['/company-settings', '/invoice-settings', '/printer-settings', '/tax-rates', '/backup', '/sync', '/updates']))
				<ul class="tab-pane" id="settings" aria-labelledby="set-tab6">
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Website Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/company-settings') }}"
									class="{{ request()->is('company-settings') ? 'active' : '' }}">{{ __('Company Settings') }}
								</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('App Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/invoice-settings') }}"
									class="{{ request()->is('invoice-settings') ? 'active' : '' }}">{{ __('Invoice') }}</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/printer-settings') }}"
									class="{{ request()->is('printer-settings') ? 'active' : '' }}">{{ __('Printer') }}</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Financial Settings') }}</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/tax-rates') }}"
									class="{{ request()->is('tax-rates') ? 'active' : '' }}">{{ __('Tax Rates') }}</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Other Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
									@can('backup.manage')
									<li><a href="{{ url('/backup') }}"
										class="{{ request()->is('backup') ? 'active' : '' }}">{{ __('Backup') }}</a></li>
									@endcan
										@can('sync.manage')
										<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">{{ __('Cloud Sync') }}</a></li>
										@endcan
										@can('updates.manage')
										<li><a href="{{ url('/updates') }}"
											class="{{ request()->is('updates') ? 'active' : '' }}">{{ __('Updates') }}</a></li>
										@endcan
						</ul>
					</li>
					<li><a href="javascript:void(0);"><span>{{ __('Documentation') }}</span></a></li>
					<li><a href="javascript:void(0);"><span>{{ __('Changelog v2.0.3') }}</span></a></li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Multi Level') }}</span><span class="menu-arrow"></span></a>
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
						data-feather="grid"></i><span> {{ __('Main Menu') }}</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Dashboard') }}</span> <span class="menu-arrow"></span></a>
						<ul>
							<li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}">{{ __('Admin Dashboard') }}</a></li>
						</ul>
					</li>
				</ul>
			</li>
			@if(auth()->user()->canAnyPath(['/product-list', '/add-product', '/expired-products', '/low-stocks', '/category-list', '/brand-list', '/units', '/barcode', '/qrcode']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/product.svg') }}" alt="img"><span>
						{{ __('Inventory') }}
					</span> <span class="menu-arrow"></span></a>
				<ul>
					@can('products.view')
					<li><a href="{{ url('/product-list') }}"
							class="{{ request()->is('product-list') ? 'active' : '' }}"><span>{{ __('Products') }}</span></a></li>
					@endcan
					@can('products.manage')
					<li><a href="{{ url('/add-product') }}"
							class="{{ request()->is('add-product') ? 'active' : '' }}"><span>{{ __('Create Product') }}</span></a>
					</li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/expired-products') }}"
							class="{{ request()->is('expired-products') ? 'active' : '' }}"><span>{{ __('Expired Products') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/low-stocks') }}"
							class="{{ request()->is('low-stocks') ? 'active' : '' }}"><span>{{ __('Low Stocks') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/category-list') }}"
							class="{{ request()->is('category-list') ? 'active' : '' }}"><span>{{ __('Category') }}</span></a></li>
					<li><a href="{{ url('/sub-categories') }}"
							class="{{ request()->is('sub-categories') ? 'active' : '' }}"><span>{{ __('Sub Category') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/brand-list') }}"
							class="{{ request()->is('brand-list') ? 'active' : '' }}"><span>{{ __('Brands') }}</span></a></li>
					@endcan
					@can('catalog.manage')
					<li><a href="{{ url('/units') }}"
							class="{{ request()->is('units') ? 'active' : '' }}"><span>{{ __('Units') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/barcode') }}"
							class="{{ request()->is('barcode') ? 'active' : '' }}"><span>{{ __('Print Barcode') }}</span></a></li>
					@endcan
					@can('inventory.view')
					<li><a href="{{ url('/qrcode') }}" class="{{ request()->is('qrcode') ? 'active' : '' }}"><span>{{ __('Print QR Code') }}</span></a></li>
					@endcan
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment', '/expense-list', '/expense-category','/cash-drawer','/cash-history']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/purchase1.svg') }}"
						alt="img"><span>{{ __('Sales & Purchase') }}</span> <span class="menu-arrow"></span></a>
				<ul>
					@if(auth()->user()->canAnyPath(['/sales-list', '/invoice-report', '/sales-returns', '/quotation-list', '/pos', '/cash-drawer', '/cash-history']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Sales') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('sales.view')
							<li><a href="{{ url('/sales-list') }}"
									class="{{ request()->is('sales-list') ? 'active' : '' }}"><span>{{ __('Sales') }}</span></a>
							</li>
							@endcan
							@if(auth()->user()->canAnyPath(['/invoice-report']))
							@can('reports.view')
							<li><a href="{{ url('/invoice-report') }}"
									class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>{{ __('Invoices') }}</span></a>
							</li>
							@endcan
							@endif
							@can('sales.return')
							<li><a href="{{ url('/sales-returns') }}"
									class="{{ request()->is('sales-returns') ? 'active' : '' }}"><span>{{ __('Sales Return') }}</span></a></li>
							@endcan
							@can('sales.view')
							<li><a href="{{ url('/quotation-list') }}"
									class="{{ request()->is('quotation-list') ? 'active' : '' }}"><span>{{ __('Quotation') }}</span></a>
							</li>
							@endcan
							@can('pos.use')
							<li><a href="{{ url('/pos') }}"
									class="{{ request()->is('pos') ? 'active' : '' }}"><span>{{ __('POS') }}</span></a></li>
							@endcan
							@can('cash.operate')
<li>
    <a href="{{ url('/cash-drawer') }}"
       class="{{ request()->is('cash-drawer') ? 'active' : '' }}">
        <span>{{ __('Cash Drawer') }}</span>
    </a>
</li>
@endcan

@can('cash.history')
<li>
    <a href="{{ url('/cash-history') }}"
       class="{{ request()->is('cash-history') ? 'active' : '' }}">
        <span>{{ __('Day Close History') }}</span>
    </a>
</li>
@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/purchase-list', '/purchase-order-report', '/purchase-returns', '/manage-stocks', '/stock-adjustment']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Purchase') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('inventory.view')
							<li><a href="{{ url('/purchase-list') }}"
									class="{{ request()->is('purchase-list') ? 'active' : '' }}"><span>{{ __('Purchases') }}</span></a>
							</li>
							@endcan
							@can('reports.view')
							<li><a href="{{ url('/purchase-order-report') }}"
									class="{{ request()->is('purchase-order-report') ? 'active' : '' }}"><span>{{ __('Purchase Order') }}</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/purchase-returns') }}"
									class="{{ request()->is('purchase-returns') ? 'active' : '' }}"><span>{{ __('Purchase Return') }}</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/manage-stocks') }}"
									class="{{ request()->is('manage-stocks') ? 'active' : '' }}"><span>{{ __('Manage Stock') }}</span></a></li>
							@endcan
							@can('inventory.view')
							<li><a href="{{ url('/stock-adjustment') }}"
									class="{{ request()->is('stock-adjustment') ? 'active' : '' }}"><span>{{ __('Stock Adjustment') }}</span></a></li>
							@endcan
						</ul>
					</li>
					@endif
					@if(auth()->user()->canAnyPath(['/expense-list', '/expense-category']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Expenses') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('expenses.view')
							<li><a href="{{ url('/expense-list') }}"
									class="{{ request()->is('expense-list') ? 'active' : '' }}">{{ __('Expenses') }}</a></li>
							@endcan
							@can('expenses.view')
							<li><a href="{{ url('/expense-category') }}"
									class="{{ request()->is('expense-category') ? 'active' : '' }}">{{ __('Expense Category') }}</a>
							</li>
							@endcan
						</ul>
					</li>
					@endif
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/customers', '/suppliers', '/roles-permissions']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/users1.svg') }}" alt="img"><span>{{ __('User Management') }}</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('People') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@if(auth()->user()->canAnyPath(['/customers']))
							@can('customers.view')
							<li><a href="{{ url('/customers') }}"
									class="{{ request()->is('customers') ? 'active' : '' }}"><span>{{ __('Customers') }}</span></a>
							</li>
							@endcan
							@endif
							@if(auth()->user()->canAnyPath(['/suppliers']))
							@can('inventory.view')
							<li><a href="{{ url('/suppliers') }}"
									class="{{ request()->is('suppliers') ? 'active' : '' }}"><span>{{ __('Suppliers') }}</span></a>
							</li>
							@endcan
							@endif
						</ul>
					</li>
					@if(auth()->user()->canAnyPath(['/roles-permissions']))
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Roles & Permissions') }}</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('roles.manage')
							<li><a href="{{ url('/roles-permissions') }}"
									class="{{ request()->is('roles-permissions') ? 'active' : '' }}"><span>{{ __('Roles & Permissions') }}</span></a></li>
							@endcan

						</ul>
					</li>
					@endif
				</ul>
			</li>
			@endif
			<li class="submenu">
				<a href="javascript:void(0);"><i data-feather="user"></i><span>{{ __('Profile') }}</span> <span
						class="menu-arrow"></span></a>
				<ul>
					<li><a href="{{ url('/profile') }}"
							class="{{ request()->is('profile') ? 'active' : '' }}"><span>{{ __('Profile') }}</span></a></li>
				</ul>
			</li>
			@if(auth()->user()->canAnyPath(['/sales-report', '/purchase-report', '/inventory-report', '/invoice-report', '/supplier-report', '/customer-report', '/expense-report', '/tax-reports', '/profit-and-loss']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/printer.svg') }}"
						alt="img"><span>{{ __('Reports') }}</span> <span class="menu-arrow"></span></a>
				<ul>
					@can('reports.view')
					<li><a href="{{ url('/sales-report') }}"
							class="{{ request()->is('sales-report') ? 'active' : '' }}"><span>{{ __('Sales Report') }}</span></a>
					</li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/purchase-report') }}"
							class="{{ request()->is('purchase-report') ? 'active' : '' }}"><span>{{ __('Purchase report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/inventory-report') }}"
							class="{{ request()->is('inventory-report') ? 'active' : '' }}"><span>{{ __('Inventory Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/invoice-report') }}"
							class="{{ request()->is('invoice-report') ? 'active' : '' }}"><span>{{ __('Invoice Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/supplier-report') }}"
							class="{{ request()->is('supplier-report') ? 'active' : '' }}"><span>{{ __('Supplier Report') }}</span></a></li>
					@endcan
					@can('customers.reports')
					<li><a href="{{ url('/customer-report') }}"
							class="{{ request()->is('customer-report') ? 'active' : '' }}"><span>{{ __('Customer Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/expense-report') }}"
							class="{{ request()->is('expense-report') ? 'active' : '' }}"><span>{{ __('Expense Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/tax-reports') }}"
							class="{{ request()->is('tax-reports') ? 'active' : '' }}"><span>{{ __('Tax Report') }}</span></a></li>
					@endcan
					@can('reports.view')
					<li><a href="{{ url('/profit-and-loss') }}"
							class="{{ request()->is('profit-and-loss') ? 'active' : '' }}"><span>{{ __('Profit & Loss') }}</span></a></li>
					@endcan
				</ul>
			</li>
			@endif
			@if(auth()->user()->canAnyPath(['/company-settings', '/invoice-settings', '/printer-settings', '/tax-rates', '/backup', '/sync', '/updates']))
			<li class="submenu">
				<a href="javascript:void(0);"><img src="{{ asset('assets/img/icons/settings.svg') }}" alt="img"><span>
						{{ __('Settings') }}</span> <span class="menu-arrow"></span></a>
				<ul>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Website Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/company-settings') }}"
									class="{{ request()->is('company-settings') ? 'active' : '' }}">{{ __('Company Settings') }}
								</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('App Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/invoice-settings') }}"
									class="{{ request()->is('invoice-settings') ? 'active' : '' }}">{{ __('Invoice') }}</a></li>
							@endcan
							@can('settings.manage')
							<li><a href="{{ url('/printer-settings') }}"
									class="{{ request()->is('printer-settings') ? 'active' : '' }}">{{ __('Printer') }}</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Financial Settings') }}</span><span
								class="menu-arrow"></span></a>
						<ul>
							@can('settings.manage')
							<li><a href="{{ url('/tax-rates') }}"
									class="{{ request()->is('tax-rates') ? 'active' : '' }}">{{ __('Tax Rates') }}</a></li>
							@endcan
						</ul>
					</li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Other Settings') }}</span><span class="menu-arrow"></span></a>
						<ul>
									@can('backup.manage')
									<li><a href="{{ url('/backup') }}"
										class="{{ request()->is('backup') ? 'active' : '' }}">{{ __('Backup') }}</a></li>
									@endcan
										@can('sync.manage')
										<li><a href="{{ url('/sync') }}"
    class="{{ request()->is('sync') ? 'active' : '' }}">{{ __('Cloud Sync') }}</a></li>
										@endcan
										@can('updates.manage')
										<li><a href="{{ url('/updates') }}"
											class="{{ request()->is('updates') ? 'active' : '' }}">{{ __('Updates') }}</a></li>
										@endcan
						</ul>
					</li>
					<li><a href="javascript:void(0);"><span>{{ __('Documentation') }}</span></a></li>
					<li><a href="javascript:void(0);"><span>{{ __('Changelog v2.0.3') }}</span></a></li>
					<li class="submenu">
						<a href="javascript:void(0);"><span>{{ __('Multi Level') }}</span><span class="menu-arrow"></span></a>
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