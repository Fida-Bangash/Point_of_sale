<div class="header">

	  <form id="logout-form" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>

			<!-- Logo -->
			<div class="header-left active">
				@php $shopName = $shop?->shop_name ?: config('pos.brand'); @endphp
				{{-- SmartBiz logo (orange bag + white wordmark on the navy logo area); the shop name shows as a tooltip --}}
				<a href="{{ url('/') }}" class="logo logo-normal pp-brand" title="{{ $shopName }}"><img src="{{ asset('assets/img/smartbiz/brand-logo-dark.svg') }}" alt="{{ config('pos.brand') }}" class="pp-lockup"></a>
				<a href="{{ url('/') }}" class="logo logo-white pp-brand" title="{{ $shopName }}"><img src="{{ asset('assets/img/smartbiz/brand-logo-dark.svg') }}" alt="{{ config('pos.brand') }}" class="pp-lockup"></a>
				<a href="{{ url('/') }}" class="logo-small pp-brand" title="{{ $shopName }}"><img src="{{ asset('assets/img/smartbiz/brand-mark.svg') }}" alt="{{ config('pos.brand') }}" class="pp-lockup-mark"></a>
				<a id="toggle_btn" href="javascript:void(0);">
					<i data-feather="chevrons-left" class="feather-16"></i>
				</a>
			</div>
			<!-- /Logo -->

			<a id="mobile_btn" class="mobile_btn" href="#sidebar">
				<span class="bar-icon">
					<span></span>
					<span></span>
					<span></span>
				</span>
			</a>

			{{-- On a narrow window the menu below is hidden, and Back with it --}}
			<button type="button" class="pp-back-small" data-back hidden title="Back to the page before" aria-label="Back"><i data-feather="arrow-left"></i></button>

			<!-- Header Menu -->
			<ul class="nav user-menu">

				@include('partials.back')

				<!-- Search -->
				<li class="nav-item nav-searchinputs">
					<div class="top-nav-search">
						<a href="javascript:void(0);" class="responsive-search">
							<i class="fa fa-search"></i>
						</a>
						<form action="#" class="dropdown">
							<div class="searchinputs dropdown-toggle" id="dropdownMenuClickable"
								data-bs-toggle="dropdown" data-bs-auto-close="false">
								<input type="text" placeholder="Search">
								<div class="search-addon">
									<span><i data-feather="x-circle" class="feather-14"></i></span>
								</div>
							</div>
							<div class="dropdown-menu search-dropdown" aria-labelledby="dropdownMenuClickable">
								<div class="search-info">
									<h6><span><i data-feather="search" class="feather-16"></i></span>Recent Searches
									</h6>
									<ul class="search-tags">
										<li><a href="javascript:void(0);">Products</a></li>
										<li><a href="javascript:void(0);">Sales</a></li>
										<li><a href="javascript:void(0);">Applications</a></li>
									</ul>
								</div>
								<div class="search-info">
									<h6><span><i data-feather="help-circle" class="feather-16"></i></span>Help</h6>
									<p>How to Change Product Volume from 0 to 200 on Inventory management</p>
									<p>Change Product Name</p>
								</div>
								<div class="search-info">
									<h6><span><i data-feather="user" class="feather-16"></i></span>Customers</h6>
									<ul class="customers">
										<li>
											<a href="javascript:void(0);">Aron Varu<img src="{{ asset('assets/img/profiles/avator1.jpg') }}" alt="" class="img-fluid"></a>
										</li>
										<li>
											<a href="javascript:void(0);">Jonita<img src="{{ asset('assets/img/profiles/avatar-01.jpg') }}" alt="" class="img-fluid"></a>
										</li>
										<li>
											<a href="javascript:void(0);">Aaron<img src="{{ asset('assets/img/profiles/avatar-10.jpg') }}" alt="" class="img-fluid"></a>
										</li>
									</ul>
								</div>
							</div>
						</form>
					</div>
				</li>
				<!-- /Search -->


				{{-- <!-- Select Store -->
				<li class="nav-item dropdown has-arrow main-drop select-store-dropdown">
					<a href="javascript:void(0);" class="dropdown-toggle nav-link select-store"
						data-bs-toggle="dropdown">
						<span class="user-info">
							<span class="user-letter">
								<img src="{{ asset('assets/img/store/store-01.png') }}" alt="Store Logo" class="img-fluid">
							</span>
							<span class="user-detail">
								<span class="user-name">Select Store</span>
							</span>
						</span>
					</a>
					<div class="dropdown-menu dropdown-menu-right">
						<a href="javascript:void(0);" class="dropdown-item">
							<img src="{{ asset('assets/img/store/store-01.png') }}" alt="Store Logo" class="img-fluid"> Grocery Alpha
						</a>
						<a href="javascript:void(0);" class="dropdown-item">
							<img src="{{ asset('assets/img/store/store-02.png') }}" alt="Store Logo" class="img-fluid"> Grocery Apex
						</a>
						<a href="javascript:void(0);" class="dropdown-item">
							<img src="{{ asset('assets/img/store/store-03.png') }}" alt="Store Logo" class="img-fluid"> Grocery Bevy
						</a>
						<a href="javascript:void(0);" class="dropdown-item">
							<img src="{{ asset('assets/img/store/store-04.png') }}" alt="Store Logo" class="img-fluid"> Grocery Eden
						</a>
					</div>
				</li>
				<!-- /Select Store --> --}}

				@include('partials.calculator')

				<li class="nav-item nav-item-box">
					<a href="javascript:void(0);" id="btnFullscreen">
						<i data-feather="maximize"></i>
					</a>
				</li>
				<!-- Messages -->
				<li class="nav-item nav-item-box">
					<a href="{{ route('messages') }}" title="Messages" aria-label="Messages">
						<i data-feather="mail"></i>
						<span class="badge rounded-pill" id="badge-messages" @if(! $unreadMessages) hidden @endif>{{ $unreadMessages > 99 ? '99+' : $unreadMessages }}</span>
					</a>
				</li>
				<!-- Notifications -->
				@php $unreadNotifications = count(array_filter($notifications, fn ($n) => $n['unread'])); @endphp
				<li class="nav-item dropdown nav-item-box">
					<a href="#" role="button" class="dropdown-toggle nav-link" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Notifications" aria-label="Notifications">
						<i data-feather="bell"></i>
						<span class="badge rounded-pill" id="badge-notifications" @if(! $unreadNotifications) hidden @endif>{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
					</a>
					<div class="dropdown-menu dropdown-menu-end notifications" id="noti-menu">
						<div class="topnav-dropdown-header">
							<span class="notification-title">Notifications</span>
							<button type="button" class="clear-noti" id="noti-read-all" @if(! $unreadNotifications) hidden @endif>Mark all as read</button>
						</div>
						<div class="noti-content"><ul class="notification-list" id="noti-list">@include('partials.notification-list', ['items' => array_slice($notifications, 0, 8)])</ul></div>
						<div class="topnav-dropdown-footer"><a href="{{ route('notifications') }}">View all notifications</a></div>
					</div>
				</li>
				<script>
				// Fresh numbers and list: called after every sync (layouts/app)
				window.refreshHeaderAlerts = async function () {
					function badge(id, n) { var b = document.getElementById(id); b.textContent = n > 99 ? '99+' : n; b.hidden = !n; }
					try {
						var res = await fetch('{{ route('notifications.header') }}', { headers: { Accept: 'application/json' } });
						if (!res.ok) return;
						var data = await res.json();
						badge('badge-messages', data.messages);
						badge('badge-notifications', data.notifications);
						document.getElementById('noti-read-all').hidden = !data.notifications;
						document.getElementById('noti-list').innerHTML = data.html;
						if (window.feather) feather.replace();
					} catch (e) {}
				};
				document.getElementById('noti-read-all').addEventListener('click', async function () {
					try {
						await fetch('{{ route('notifications.read') }}', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
					} catch (e) {}
					window.refreshHeaderAlerts();
				});
				</script>
				<!-- /Notifications -->

				@include('partials.theme-panel')
				<li class="nav-item nav-item-box">
					<a href="#" role="button" title="Lock screen" aria-label="Lock screen" onclick="event.preventDefault(); document.getElementById('pin-lock-form').submit();"><i data-feather="lock"></i></a>
				</li>
				<li class="nav-item nav-item-box">
					<a href="{{ url('/profile') }}"><i data-feather="settings"></i></a>
				</li>
				<li class="nav-item dropdown has-arrow main-drop">
					<a href="javascript:void(0);" class="dropdown-toggle nav-link userset" data-bs-toggle="dropdown">
						<span class="user-info">
							<span class="user-letter">
								<span class="user-initials" aria-hidden="true">{{ auth()->user()->initials() }}</span>
							</span>
							<span class="user-detail">
								<span class="user-name">{{ auth()->user()->name }}</span>
								<span class="user-role">{{ auth()->user()->roleLabel() }}</span>
							</span>
						</span>
					</a>
					<div class="dropdown-menu menu-drop-user">
						<div class="profilename">
							<div class="profileset">
								<span class="user-img"><span class="user-initials" aria-hidden="true">{{ auth()->user()->initials() }}</span>
									<span class="status online"></span></span>
								<div class="profilesets">
									<h6>{{ auth()->user()->name }}</h6>
									<h5> {{ auth()->user()->roleLabel() }}</h5>
								</div>
							</div>
							<hr class="m-0">
							<a class="dropdown-item" href="{{ url('/profile') }}"> <i class="me-2" data-feather="user"></i> My Profile</a>
							<a class="dropdown-item" href="{{ url('/profile') }}"><i class="me-2" data-feather="settings"></i>Settings</a>
							@if (auth()->user()->role !== 'super_admin')
							<a class="dropdown-item" href="{{ route('pin.manage') }}"><i class="me-2" data-feather="key"></i>PIN Settings</a>
							@endif
							<hr class="m-0">
							  <a class="dropdown-item logout pb-0" href="#"
     							onclick="event.preventDefault(); document.getElementById('logout-form').submit();">...Logout</a>
						</div>
					</div>
				</li>
			</ul>
			<!-- /Header Menu -->

			<!-- Mobile Menu -->
			<div class="dropdown mobile-user-menu">
				<a href="javascript:void(0);" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa fa-ellipsis-v"></i></a>
				<div class="dropdown-menu dropdown-menu-right">
					<a class="dropdown-item" href="{{ route('messages') }}">Messages</a>
					<a class="dropdown-item" href="{{ route('notifications') }}">Notifications</a>
					<a class="dropdown-item" href="{{ url('/profile') }}">My Profile</a>
					<a class="dropdown-item" href="{{ url('/profile') }}">Settings</a>
					@if (auth()->user()->role !== 'super_admin')
					<a class="dropdown-item" href="{{ route('pin.manage') }}">PIN Settings</a>
					@endif
					<a class="dropdown-item" href="#" onclick="event.preventDefault(); document.getElementById('pin-lock-form').submit();">Lock screen</a>
					<a class="dropdown-item logout pb-0" href="#"
     					onclick="event.preventDefault(); document.getElementById('logout-form').submit();">...Logout</a>
				</div>
			</div>
			<!-- /Mobile Menu -->
		</div>
