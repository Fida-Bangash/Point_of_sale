@extends('layouts.app')

@section('title', __('Cloud Sync'))

@push('styles')
<style>
	.sy { --o: var(--pp-gold-bg); --oh: var(--pp-gold-deep); --ol: var(--pp-gold-soft); --line: var(--pp-line); --mut: var(--pp-muted); --ink: var(--pp-ink); }

	.sy-card {
		background: #fff;
		border: 1px solid var(--line);
		border-radius: 16px;
		box-shadow: 0 2px 12px rgba(33, 43, 54, .05);
	}

	.sy-hero {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 24px;
		flex-wrap: wrap;
		padding: 28px 30px;
		border-left: 6px solid var(--o);
	}

	.sy-left { display: flex; align-items: center; gap: 20px; }

	.sy-cloud {
		width: 72px;
		height: 72px;
		border-radius: 50%;
		background: var(--ol);
		color: var(--oh);
		display: flex;
		align-items: center;
		justify-content: center;
		flex: 0 0 72px;
	}

	.sy-cloud svg { width: 34px; height: 34px; }
	.sy-cloud.sy-spin svg { animation: sy-rot 1.1s linear infinite; }
	.sy-cloud.sy-ok { background: #e8f8ee; color: #16a34a; }
	.sy-cloud.sy-bad { background: #fee2e2; color: #dc2626; }

	@keyframes sy-rot { to { transform: rotate(360deg); } }

	.sy-hero h4 { margin: 0 0 4px; font-weight: 800; color: var(--ink); }
	.sy-hero p { margin: 0; color: var(--mut); }

	.sy-pill {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		margin-top: 10px;
		padding: 4px 12px;
		border-radius: 999px;
		font-size: 12px;
		font-weight: 700;
		background: var(--ol);
		color: #92400e;
	}

	.sy-pill.sy-ok { background: #e8f8ee; color: #11632f; }
	.sy-pill.sy-bad { background: #fee2e2; color: #b91c1c; }
	.sy-dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }

	.sy-btn {
		border: 0;
		border-radius: 12px;
		padding: 14px 32px;
		font-size: 16px;
		font-weight: 800;
		color: #fff;
		background: var(--o);
		display: inline-flex;
		align-items: center;
		gap: 10px;
		box-shadow: 0 6px 16px rgba(179, 134, 58, .4);
		cursor: pointer;
		transition: background .15s, transform .15s;
	}

	.sy-btn:hover:not(:disabled) { background: var(--pp-gold-bg-2); transform: translateY(-1px); }
	.sy-btn:disabled { opacity: .7; cursor: not-allowed; }
	.sy-btn svg { width: 19px; height: 19px; }

	.sy-result { margin-top: 16px; }

	.sy-msg {
		border-radius: 12px;
		padding: 13px 18px;
		font-weight: 700;
		border: 1px solid;
	}

	.sy-msg.success { background: #e8f8ee; color: #11632f; border-color: #bbf0cf; }
	.sy-msg.info { background: var(--ol); color: #92400e; border-color: #ffd9a8; }
	.sy-msg.warning { background: #fff7e6; color: #92400e; border-color: #fde2a8; }
	.sy-msg.danger { background: #fee2e2; color: #b91c1c; border-color: #fecaca; }

	.sy-stats {
		display: grid;
		grid-template-columns: repeat(3, minmax(0, 1fr));
		gap: 16px;
		margin-top: 18px;
	}

	.sy-stat { padding: 20px; display: flex; align-items: center; gap: 16px; }

	.sy-ico {
		width: 50px;
		height: 50px;
		border-radius: 12px;
		display: flex;
		align-items: center;
		justify-content: center;
		flex: 0 0 50px;
	}

	.sy-ico svg { width: 24px; height: 24px; }
	.sy-ico.o { background: var(--ol); color: var(--oh); }
	.sy-ico.r { background: #fee2e2; color: #dc2626; }
	.sy-ico.g { background: #f1f3f5; color: #495057; }

	.sy-stat small { display: block; color: var(--mut); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
	.sy-stat b { display: block; font-size: 26px; line-height: 1.2; color: var(--ink); }
	.sy-stat b.sm { font-size: 16px; }
	.sy-stat b.bad { color: #dc2626; }

	.sy-note {
		margin-top: 18px;
		padding: 14px 18px;
		color: var(--mut);
		display: flex;
		gap: 12px;
		align-items: center;
	}

	.sy-note svg { width: 20px; height: 20px; color: var(--oh); flex: 0 0 20px; }

	@media (max-width: 800px) {
		.sy-stats { grid-template-columns: 1fr; }
	}
</style>
@endpush

@section('content')
@php
	$connected = (bool) ($url ?: config('sync.url'));
	$allSafe = $connected && $pending == 0 && $failed == 0;
	$state = ! $connected ? 'bad' : ($allSafe ? 'ok' : 'warn');
@endphp
<div class="page-wrapper">
	<div class="content sy">

		@if (session('status'))
			<div class="alert alert-success">{{ session('status') }}</div>
		@endif
		@if ($errors->any())
			<div class="alert alert-danger">{{ $errors->first() }}</div>
		@endif

		<div class="page-header">
			<div class="page-title">
				<h4>{{ __('Cloud Sync') }}</h4>
				<h6>{{ __('Back up your sales and products to the server') }}</h6>
			</div>
		</div>

		<div class="sy-card sy-hero">
			<div class="sy-left">
				<div class="sy-cloud {{ $state === 'ok' ? 'sy-ok' : ($state === 'bad' ? 'sy-bad' : '') }}" id="sy-cloud">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z" />
					</svg>
				</div>
				<div>
					<h4>
						@if (! $connected) {{ __('Not connected') }}
						@elseif ($allSafe) {{ __('All data is backed up') }}
						@else {{ __('Some data is waiting') }}
						@endif
					</h4>
					<p>
						@if (! $connected)
							{{ __('Cloud sync is not set up in this app.') }}
						@elseif ($allSafe)
							{{ __('Everything is safely stored on the server.') }}
						@else
							{{ __('It will upload automatically, or press Sync Now.') }}
						@endif
					</p>
					<span class="sy-pill {{ $state === 'ok' ? 'sy-ok' : ($state === 'bad' ? 'sy-bad' : '') }}">
						<i class="sy-dot"></i>
						{{ ! $connected ? __('Not connected') : ($allSafe ? __('Up to date') : __('Pending upload')) }}
					</span>
				</div>
			</div>

			@if ($connected)
				<button type="button" class="sy-btn" id="syncNow">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
						<polyline points="23 4 23 10 17 10" />
						<polyline points="1 20 1 14 7 14" />
						<path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
					</svg>
					<span id="sy-btn-text">{{ __('Sync Now') }}</span>
				</button>
			@endif
		</div>

		<div class="sy-result" id="syncResult"></div>

		@if ($connected && $role === 'office')
			<div class="sy-card" style="padding:14px 20px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
				<span style="font-size:13px">{{ __('Some products or categories are missing on the other computers? Upload the whole catalogue again.') }}</span>
				<button type="button" class="sy-btn" id="syncRequeue" style="padding:8px 20px;font-size:14px">{{ __('Re-upload products') }}</button>
			</div>
		@endif

		<div class="sy-stats">
			<div class="sy-card sy-stat">
				<div class="sy-ico o">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16" /><line x1="12" y1="12" x2="12" y2="21" /><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3" /></svg>
				</div>
				<div><small>{{ __('Waiting to upload') }}</small><b>{{ $pending }}</b></div>
			</div>
			<div class="sy-card sy-stat">
				<div class="sy-ico r">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="12" /><line x1="12" y1="16" x2="12.01" y2="16" /></svg>
				</div>
				<div><small>{{ __('Failed') }}</small><b class="{{ $failed > 0 ? 'bad' : '' }}">{{ $failed }}</b></div>
			</div>
			<div class="sy-card sy-stat">
				<div class="sy-ico g">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><polyline points="12 6 12 12 16 14" /></svg>
				</div>
				<div><small>{{ __('Last sync') }}</small><b class="sm">{{ $last ?? __('Never') }}</b></div>
			</div>
		</div>

		<div class="sy-stats">
			<div class="sy-card sy-stat">
				<div class="sy-ico o">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="13" rx="2" /><line x1="8" y1="21" x2="16" y2="21" /><line x1="12" y1="17" x2="12" y2="21" /></svg>
				</div>
				<div><small>{{ __('This computer') }}</small><b class="sm">{{ $role === 'counter' ? __('Counter (cashier)') : __('Office') }}{{ $code ? ' ' . __('/ PC :code', ['code' => $code]) : '' }}</b></div>
			</div>
			<div class="sy-card sy-stat">
				<div class="sy-ico g">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="8 17 12 21 16 17" /><line x1="12" y1="9" x2="12" y2="21" /><path d="M20.88 18.09A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.29" /></svg>
				</div>
				<div><small>{{ __('Last download') }}</small><b class="sm">{{ $pull['last_pull'] ?? __('Never') }}</b></div>
			</div>
			<div class="sy-card sy-stat">
				<div class="sy-ico r">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><polyline points="12 6 12 12 16 14" /></svg>
				</div>
				<div><small>{{ __('Waiting for other data') }}</small><b class="{{ $pull['stuck'] > 0 ? 'bad' : '' }}">{{ $pull['waiting'] + $pull['stuck'] }}</b></div>
			</div>
		</div>

		@if (! empty($pull['errors']))
			<div class="sy-card sy-note" style="display:block">
				<b style="color:#b91c1c">{{ __('Data from the shop that could not be saved on this computer') }}</b>
				<ul style="margin:8px 0 12px;padding-left:18px;font-size:13px">
					@foreach ($pull['errors'] as $e)
						<li>{!! __('<b>:value</b> (tried :value2x)', ['value' => e($e['table']), 'value2' => e($e['tries'])]) !!}: {{ \Illuminate\Support\Str::limit((string) $e['error'], 200) }}</li>
					@endforeach
				</ul>
				<button type="button" class="sy-btn" id="syncRetry" style="padding:8px 20px;font-size:14px">{{ __('Retry stuck items') }}</button>
			</div>
		@endif

		<div class="sy-card sy-note">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><line x1="12" y1="16" x2="12" y2="12" /><line x1="12" y1="8" x2="12.01" y2="8" /></svg>
			<span>{{ __('Sync runs by itself whenever the internet is on. If you are offline your sales are kept safely and uploaded later.') }}</span>
		</div>

	</div>
</div>
@endsection

@push('scripts_after')
<script>
	(function () {
		var again = document.getElementById('syncRequeue');
		if (!again) return;
		again.addEventListener('click', async function () {
			again.disabled = true;
			again.textContent = __('Uploading...');
			try {
				await window.runSync('{{ route('sync.requeue') }}');
			} catch (e) {}
			location.reload();
		});
	})();
	(function () {
		var retry = document.getElementById('syncRetry');
		if (retry) {
			retry.addEventListener('click', async function () {
				retry.disabled = true;
				retry.textContent = __('Retrying...');
				try {
					await window.runSync('{{ route('sync.retry') }}');
				} catch (e) {}
				location.reload();
			});
		}
	})();
	(function () {
		var btn = document.getElementById('syncNow');
		if (!btn) return;
		var out = document.getElementById('syncResult');
		var cloud = document.getElementById('sy-cloud');
		var label = document.getElementById('sy-btn-text');

		var MESSAGES = {
			ok: ['success', function (d) {
				if (d.pull_error) return __('Uploaded, but the latest changes from the shop could not be downloaded: :error', { error: d.pull_error });
				var parts = [];
				if (d.sent) parts.push(__(':count uploaded', { count: d.sent }));
				if (d.received) parts.push(__(':count received from the shop\'s other computers', { count: d.received }));
				var pictures = d.pictures ? ' ' + __(':count product picture(s) are still uploading in the background.', { count: d.pictures }) : '';
				return (parts.length ? __('Sync complete: :list.', { list: parts.join(', ') }) : __('Everything is already up to date.')) + pictures;
			}],
			started: ['info', function () { return __('Still syncing in the background. You can carry on working.'); }],
			busy: ['warning', function () { return __('A sync is already running. Please check again in a minute.'); }],
			offline: ['warning', function () { return __('No internet or the server is not reachable. Your data is safe and will upload later.'); }],
			not_approved: ['warning', function () { return __('This computer is waiting for approval from the administrator.'); }],
			not_configured: ['danger', function () { return __('Cloud sync is not set up in this app.'); }],
			error: ['danger', function (d) { return __('Sync failed: :error', { error: d.message || __('unknown error') }); }]
		};

		function show(kind, text) {
			out.innerHTML = '';
			var el = document.createElement('div');
			el.className = 'sy-msg ' + kind;
			el.textContent = text;
			out.appendChild(el);
		}

		btn.addEventListener('click', async function () {
			btn.disabled = true;
			label.textContent = __('Syncing...');
			cloud.classList.add('sy-spin');
			show('info', __('Syncing, please wait...'));
			try {
				var d = await window.runSync();
				var m = MESSAGES[d.status] || ['info', function () { return JSON.stringify(d); }];
				show(m[0], m[1](d));
				if (d.status === 'ok') setTimeout(function () { location.reload(); }, 1500);
			} catch (e) {
				show('danger', __('Error: :error', { error: e.message }));
			}
			cloud.classList.remove('sy-spin');
			label.textContent = __('Sync Now');
			btn.disabled = false;
		});
	})();
</script>
@endpush