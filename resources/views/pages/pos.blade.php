@extends('layouts.app')

@section('title', 'POS')

{{-- pos-screen: full-height POS page. mini-sidebar: gives the POS more room (remove it to keep the full sidebar) --}}
@section('body_class', 'pos-screen mini-sidebar')

@push('styles')
<style>
	html,
	body {
		height: 100%;
	}

	body.pos-screen {
		overflow: hidden;
	}

	body.pos-screen .main-wrapper {
		height: 100%;
	}

	body.pos-screen .page-wrapper {
		height: 100%;
		box-sizing: border-box;
	}

	/* Theme colors: primary orange #8a6420, secondary navy #092C4C (same as the rest of the app) */
	.pos-app,
	.pos-mask {
		--pg: #8a6420;
		--pgh: #f08a24;
		--pgd: #092c4c;
		--pgl: #fff1e0;
		--pgt: #d97706;
		--po: #b45309;
		--pbg: #f5f6f8;
		--pline: #e6e8ec;
		--pmuted: #6b7280;
		--pred: #dc2626;
		--pink: #1f2937;
	}

	.pos-app {
		height: 100%;
		display: grid;
		grid-template-columns: 190px minmax(0, 1fr) 370px;
		background: var(--pbg);
		color: var(--pink);
		font-size: 14px;
	}

	.pos-app *,
	.pos-mask * {
		box-sizing: border-box;
	}

	.pos-app button,
	.pos-mask button {
		font: inherit;
		cursor: pointer;
	}

	.pos-app svg,
	.pos-mask svg {
		display: block;
	}

	/* ---- Categories ---- */
	.pos-cats {
		padding: 0;   /* the theme pads every <aside>, which left the names no room */
		background: #fff;
		border-right: 1px solid var(--pline);
		display: flex;
		flex-direction: column;
		min-height: 0;
	}

	.pos-cats-title {
		padding: 14px 14px 8px;
		font-weight: 800;
		font-size: 13px;
		color: var(--pmuted);
		text-transform: uppercase;
		letter-spacing: .04em;
	}

	.pos-cat-list {
		overflow: auto;
		padding: 0 8px 8px;
		flex: 1;
	}

	.pos-cat {
		display: block;
		width: 100%;
		text-align: left;
		border: 0;
		background: transparent;
		padding: 10px 12px;
		border-radius: 10px;
		font-weight: 700;
		margin-bottom: 2px;
		color: var(--pink);
	}

	.pos-cat:hover {
		background: var(--pgl);
	}

	.pos-cat.pos-on {
		background: var(--pg);
		color: #fff;
	}

	/* Sub categories open under their category */
	.pos-subs { margin: 0 0 6px 6px; padding-left: 4px; border-left: 2px solid var(--pline); }
	.pos-sub { padding: 8px; font-size: 13px; font-weight: 600; overflow-wrap: anywhere; }
	.pos-cat.pos-open { background: var(--pgl); }

	/* ---- Catalog ---- */
	.pos-catalog {
		display: flex;
		flex-direction: column;
		min-width: 0;
		min-height: 0;
		padding: 12px 14px;
	}

	.pos-search-row {
		display: flex;
		gap: 10px;
		align-items: center;
	}

	.pos-search {
		flex: 1;
		display: flex;
		align-items: center;
		gap: 10px;
		background: #fff;
		border: 1.5px solid var(--pline);
		border-radius: 14px;
		padding: 0 14px;
		height: 48px;
		color: var(--pmuted);
		margin: 0;
	}

	.pos-search:focus-within {
		border-color: var(--pg);
	}

	.pos-search input {
		flex: 1;
		border: 0;
		outline: 0;
		box-shadow: none;
		background: transparent;
		font-size: 15px;
		height: 100%;
		color: var(--pink);
		padding: 0;
	}

	.pos-round {
		width: 46px;
		height: 46px;
		border-radius: 50%;
		border: 0;
		background: var(--pgl);
		color: var(--pgd);
		display: inline-flex;
		align-items: center;
		justify-content: center;
		text-decoration: none;
	}

	#pos-refresh.pos-busy svg { animation: pos-spin .8s linear infinite; }
	#pos-refresh:disabled { cursor: default; }
	@keyframes pos-spin { to { transform: rotate(360deg); } }
	#pos-refreshed { flex: 1; margin-left: 12px; color: var(--pp-muted, #5c6578); font-weight: 400; }

	.pos-round:hover {
		color: var(--pgd);
		background: #ffe1c2;
	}

	.pos-meta {
		display: flex;
		justify-content: space-between;
		align-items: center;
		margin: 10px 2px 8px;
		color: var(--pmuted);
		font-size: 13px;
	}

	.pos-seg button {
		border: 0;
		background: transparent;
		color: var(--pmuted);
		padding: 6px 8px;
		border-radius: 8px;
	}

	.pos-seg button.pos-on {
		background: var(--pgl);
		color: var(--pgd);
	}

	.pos-err {
		background: #fee2e2;
		color: #991b1b;
		border-radius: 10px;
		padding: 10px 14px;
		margin-top: 10px;
		font-weight: 700;
		display: none;
	}

	.pos-err.pos-on {
		display: block;
	}

	/* What a scan just did */
	.pos-okmsg {
		background: #dcfce7;
		color: #166534;
		border-radius: 10px;
		padding: 10px 14px;
		margin-top: 10px;
		font-weight: 700;
		display: none;
	}

	.pos-okmsg.pos-on {
		display: block;
	}

	.pos-sound {
		margin-left: auto;
		margin-right: 8px;
		border: 0;
		background: transparent;
		color: var(--pmuted);
		padding: 6px;
		border-radius: 8px;
	}

	.pos-sound:hover {
		background: var(--pgl);
		color: var(--pink);
	}

	.pos-line.pos-last {
		background: var(--pgl);
		border-radius: 10px;
	}

	.pos-scan-hits button {
		display: flex;
		justify-content: space-between;
		gap: 10px;
		width: 100%;
		text-align: left;
		border: 0;
		border-radius: 8px;
		background: transparent;
		color: inherit;
		padding: 8px 10px;
	}

	.pos-scan-hits button:hover:not(:disabled) {
		background: var(--pgl);
	}

	.pos-scan-hits button:disabled {
		opacity: .6;
		cursor: default;
	}

	.pos-scan-hits {
		max-height: 110px;
		overflow: auto;
	}

	.pos-or {
		font-weight: 700;
		color: var(--pmuted);
		border-top: 1px solid var(--pline);
		padding-top: 12px;
	}

	.pos-items {
		flex: 1;
		overflow: auto;
		min-height: 0;
		padding: 2px;
	}

	.pos-items.pos-grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
		gap: 12px;
		align-content: start;
	}

	.pos-items.pos-list {
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	.pos-card {
		position: relative;
		background: #fff;
		border: 1.5px solid var(--pline);
		border-radius: 14px;
		padding: 12px;
		cursor: pointer;
		display: flex;
		flex-direction: column;
		gap: 6px;
		min-height: 118px;
	}

	.pos-card:hover {
		border-color: #ffc88f;
	}

	.pos-card.pos-sel {
		border-color: var(--pg);
		box-shadow: 0 0 0 1px var(--pg);
	}

	.pos-card.pos-out {
		opacity: .95;
		cursor: not-allowed;
		background: #f8fafc;
	}

	.pos-top {
		display: flex;
		gap: 8px;
		align-items: flex-start;
		padding-right: 30px;
	}

	.pos-tile {
		width: 28px;
		height: 28px;
		border-radius: 8px;
		flex: 0 0 28px;
		display: flex;
		align-items: center;
		justify-content: center;
		font-weight: 700;
		font-size: 13px;
		overflow: hidden;
	}

	.pos-tile img {
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	.pos-name {
		font-weight: 800;
		font-size: 15px;
		line-height: 1.2;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
		color: var(--pink);
	}

	.pos-pcat {
		color: var(--pmuted);
		font-size: 12px;
	}

	.pos-row {
		display: flex;
		justify-content: space-between;
		align-items: baseline;
		gap: 6px;
		margin-top: auto;
	}

	.pos-price {
		color: var(--pgt);
		font-weight: 800;
		font-size: 15px;
	}

	.pos-price small {
		font-weight: 600;
		color: var(--pmuted);
	}

	.pos-stock {
		font-size: 12px;
		font-weight: 700;
		color: #475569;
	}

	.pos-stock.pos-low {
		color: var(--pred);
	}

	.pos-timed {
		font-size: 11px;
		color: #175cd3;
		font-weight: 600;
		margin-top: 2px;
	}

	.pos-soldout {
		color: #b42318;
		font-weight: 800;
		font-size: 12px;
	}

	.pos-margin {
		font-size: 11px;
		font-weight: 800;
		color: #15803d;
	}

	.pos-badge {
		position: absolute;
		top: 8px;
		right: 8px;
		background: var(--pgd);
		color: #fff;
		min-width: 28px;
		height: 28px;
		padding: 0 6px;
		border-radius: 14px;
		display: flex;
		align-items: center;
		justify-content: center;
		font-weight: 800;
	}

	.pos-minus {
		position: absolute;
		right: 8px;
		bottom: 8px;
		width: 34px;
		height: 34px;
		border-radius: 50%;
		border: 0;
		background: var(--pgl);
		color: var(--pgd);
		display: flex;
		align-items: center;
		justify-content: center;
	}

	.pos-items.pos-list .pos-card {
		flex-direction: row;
		align-items: center;
		min-height: 0;
		padding: 10px 14px;
	}

	.pos-items.pos-list .pos-top {
		flex: 1;
		padding-right: 0;
	}

	.pos-items.pos-list .pos-row {
		margin-top: 0;
		gap: 24px;
		min-width: 260px;
		justify-content: flex-end;
	}

	.pos-items.pos-list .pos-badge {
		position: static;
	}

	.pos-items.pos-list .pos-minus {
		position: static;
	}

	.pos-empty {
		color: var(--pmuted);
		text-align: center;
		margin-top: 40px;
	}

	/* ---- Cart ---- */
	.pos-cart {
		background: #fff;
		border-left: 1px solid var(--pline);
		display: flex;
		flex-direction: column;
		min-height: 0;
	}

	.pos-held {
		display: flex;
		align-items: center;
		gap: 8px;
		padding: 10px 12px;
		background: #fff8ee;
		border-bottom: 1px solid #ffd9a8;
		overflow-x: auto;
		min-height: 48px;
	}

	.pos-held .pos-lbl {
		color: var(--po);
		font-weight: 800;
		font-size: 13px;
		white-space: nowrap;
	}

	.pos-held .pos-none {
		color: var(--pmuted);
		font-size: 12px;
	}

	.pos-chip {
		border: 1.5px solid var(--pg);
		background: #fff;
		border-radius: 999px;
		padding: 5px 12px;
		font-size: 12px;
		font-weight: 700;
		white-space: nowrap;
		display: inline-flex;
		gap: 8px;
		align-items: center;
		color: var(--pink);
	}

	.pos-chip.pos-active {
		background: var(--pgl);
		border-color: var(--pgh);
	}

	.pos-chip i {
		font-style: normal;
		color: var(--pmuted);
	}

	.pos-lines {
		flex: 1;
		overflow: auto;
		min-height: 0;
		padding: 6px 14px;
	}

	.pos-line {
		display: grid;
		grid-template-columns: 1fr auto auto auto;
		gap: 10px;
		align-items: center;
		padding: 12px 0;
		border-bottom: 1px solid #f1f5f9;
	}

	.pos-ln-name {
		font-weight: 800;
		color: var(--pink);
	}

	.pos-ln-sub {
		color: var(--pmuted);
		font-size: 12px;
	}

	.pos-ln-offer {
		color: #067647;
		font-size: 12px;
		font-weight: 600;
	}

	.pos-stepper {
		display: flex;
		align-items: center;
		gap: 6px;
	}

	.pos-stepper button {
		width: 34px;
		height: 34px;
		border-radius: 50%;
		border: 0;
		background: var(--pgl);
		color: var(--pgd);
		display: flex;
		align-items: center;
		justify-content: center;
	}

	.pos-stepper input {
		width: 58px;
		text-align: center;
		border: 0;
		border-bottom: 2px solid var(--pgl);
		border-radius: 0;
		box-shadow: none;
		font-weight: 800;
		font-size: 16px;
		outline: 0;
		padding: 4px 0;
		background: transparent;
		color: var(--pink);
		height: auto;
	}

	.pos-stepper input:focus {
		border-bottom-color: var(--pg);
	}

	.pos-ln-total {
		font-weight: 800;
		min-width: 70px;
		text-align: right;
		color: var(--pink);
	}

	.pos-ln-x {
		border: 0;
		background: transparent;
		color: var(--pmuted);
	}

	.pos-foot {
		border-top: 1px solid var(--pline);
		padding: 12px 14px;
		display: flex;
		flex-direction: column;
		gap: 10px;
	}

	.pos-foot-top {
		display: flex;
		justify-content: space-between;
		align-items: center;
		color: var(--pmuted);
	}

	.pos-link {
		border: 0;
		background: transparent;
		font-weight: 800;
		display: inline-flex;
		gap: 6px;
		align-items: center;
		padding: 4px 6px;
	}

	.pos-link.pos-green {
		color: var(--pgt);
	}

	.pos-link.pos-red {
		color: var(--pred);
	}

	.pos-cust {
		display: none;
	}

	.pos-cust.pos-open {
		display: block;
	}

	.pos-cust input {
		width: 100%;
		border: 1.5px solid var(--pline);
		border-radius: 10px;
		padding: 9px 12px;
		font-size: 14px;
		height: auto;
	}

	/* ---- registered customer picker ---- */
	.pos-cust-chosen {
		display: none;
		align-items: center;
		justify-content: space-between;
		gap: 8px;
		background: var(--pgl);
		border-radius: 10px;
		padding: 8px 10px;
		font-size: 13px;
	}

	.pos-cust-chosen b {
		display: block;
		color: var(--pink);
	}

	.pos-cust-chosen small {
		color: var(--pmuted);
	}

	.pos-cust-chosen .pos-owes {
		color: var(--pred);
		font-weight: 800;
	}

	.pos-cust-chosen button {
		border: 0;
		background: transparent;
		color: var(--pred);
		font-weight: 800;
		font-size: 18px;
		line-height: 1;
	}

	.pos-cust-results {
		max-height: 190px;
		overflow-y: auto;
		margin: 6px 0;
		display: flex;
		flex-direction: column;
		gap: 4px;
	}

	.pos-cust-row {
		display: flex;
		justify-content: space-between;
		gap: 8px;
		text-align: left;
		border: 1px solid var(--pline);
		background: #fff;
		border-radius: 10px;
		padding: 8px 10px;
		font-size: 13px;
		color: var(--pink);
	}

	.pos-cust-row:hover {
		border-color: var(--pg);
		background: var(--pgl);
	}

	.pos-cust-row small {
		color: var(--pmuted);
		display: block;
	}

	.pos-cust-row .pos-owes {
		color: var(--pred);
		font-weight: 800;
		white-space: nowrap;
	}

	.pos-warn {
		display: none;
		background: #fee2e2;
		color: #991b1b;
		border-radius: 10px;
		padding: 8px 12px;
		font-size: 13px;
		font-weight: 700;
	}

	.pos-warn.pos-on {
		display: block;
	}

	.pos-disc-row {
		display: none;
		justify-content: space-between;
		font-size: 13px;
		color: var(--pmuted);
	}

	.pos-total {
		background: var(--pgd);
		color: #fff;
		border-radius: 12px;
		padding: 14px 16px;
		display: flex;
		justify-content: space-between;
		align-items: center;
	}

	.pos-total b {
		font-size: 22px;
	}

	.pos-paygrid {
		display: grid;
		grid-template-columns: repeat(4, 1fr);
		gap: 8px;
		position: relative;
	}

	.pos-pbtn {
		border: 1.5px solid #cbd2db;
		background: #fff;
		border-radius: 12px;
		padding: 12px 0;
		font-weight: 800;
		color: var(--pink);
	}

	.pos-pbtn:hover:not(:disabled) {
		border-color: var(--pg);
		background: var(--pgl);
	}

	.pos-pbtn:disabled {
		opacity: .45;
		cursor: not-allowed;
	}

	.pos-bigrow {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 8px;
	}

	.pos-big {
		border: 0;
		border-radius: 12px;
		padding: 16px 0;
		color: #fff;
		font-weight: 800;
		font-size: 16px;
		display: flex;
		gap: 8px;
		align-items: center;
		justify-content: center;
	}

	.pos-big.pos-cash {
		background: var(--pg);
	}

	.pos-big.pos-cash:hover:not(:disabled) {
		background: var(--pgh);
	}

	.pos-big.pos-print {
		background: var(--pgd);
	}

	.pos-big:disabled {
		opacity: .5;
		cursor: not-allowed;
	}

	.pos-wallet-pop {
		position: absolute;
		bottom: 52px;
		left: 25%;
		background: #fff;
		border: 1px solid var(--pline);
		border-radius: 12px;
		box-shadow: 0 8px 24px rgba(15, 23, 42, .18);
		padding: 6px;
		display: none;
		z-index: 5;
		min-width: 150px;
		max-width: 260px;
		max-height: 300px;
		overflow-y: auto;
	}

	.pos-wallet-pop.pos-open {
		display: block;
	}

	.pos-wallet-pop button {
		display: block;
		width: 100%;
		border: 0;
		background: transparent;
		padding: 10px 18px;
		text-align: left;
		font-weight: 700;
		border-radius: 8px;
		color: var(--pink);
	}

	.pos-wallet-pop button:hover {
		background: var(--pgl);
	}

	/* ---- "More" popup ---- */
	.pos-mask {
		position: fixed;
		inset: 0;
		background: rgba(9, 44, 76, .45);
		display: none;
		align-items: center;
		justify-content: center;
		z-index: 2000;
	}

	.pos-mask.pos-open {
		display: flex;
	}

	.pos-modal {
		background: #fff;
		border-radius: 16px;
		width: 420px;
		max-width: 92vw;
		padding: 20px;
		display: flex;
		flex-direction: column;
		gap: 12px;
		color: var(--pink);
	}

	.pos-modal h3 {
		margin: 0;
		font-size: 18px;
	}

	.pos-modal label {
		font-weight: 700;
		font-size: 13px;
		display: block;
		margin-bottom: 4px;
	}

	.pos-modal input,
	.pos-modal select {
		width: 100%;
		border: 1.5px solid var(--pline);
		border-radius: 10px;
		padding: 10px 12px;
		font-size: 15px;
		background: #fff;
		height: auto;
	}

	.pos-modal input:focus,
	.pos-modal select:focus {
		border-color: var(--pg);
		outline: 0;
	}

	.pos-two {
		display: grid;
		grid-template-columns: 1fr 1fr;
		gap: 10px;
	}

	.pos-sum {
		background: #f1f5f9;
		border-radius: 10px;
		padding: 10px 12px;
		display: flex;
		justify-content: space-between;
		font-weight: 800;
	}

	.pos-btns {
		display: flex;
		gap: 10px;
		justify-content: flex-end;
	}

	.pos-btns button {
		padding: 11px 18px;
		border-radius: 10px;
		border: 0;
		font-weight: 800;
	}

	.pos-btns .pos-ok {
		background: var(--pg);
		color: #fff;
	}

	.pos-btns .pos-ok:hover:not(:disabled) {
		background: var(--pgh);
	}

	.pos-btns .pos-no {
		background: #e2e8f0;
		color: var(--pink);
	}

	@media (max-width: 1500px) {
		.pos-app {
			grid-template-columns: 170px minmax(0, 1fr) 330px;
		}
	}

	@media (max-width: 1200px) {
		.pos-app {
			grid-template-columns: 140px minmax(0, 1fr) 300px;
		}
	}

	/* The product name gets a row of its own, so a scanned line can be read at a glance */
	@media (max-width: 1500px) {
		.pos-line {
			grid-template-columns: auto 1fr auto;
			gap: 4px 10px;
			padding: 8px 6px;
		}

		.pos-line > :first-child {
			grid-column: 1 / -1;
		}
	}

	/* Small laptop screens: less air around the buttons, more room for the bill */
	@media (max-height: 760px) {
		.pos-held { padding: 5px 12px; min-height: 36px; }
		.pos-foot { padding: 6px 12px 8px; gap: 6px; }
		.pos-total { padding: 6px 14px; }
		.pos-pbtn { padding: 7px 0; }
		.pos-big { padding: 9px 0; }
		.pos-stepper button { width: 28px; height: 28px; }
		.pos-stepper input { padding: 1px 0; }
		.pos-modal { gap: 8px; padding: 14px 18px; }
		.pos-modal input, .pos-modal select { padding: 7px 10px; }
	}

	.pos-modal { max-height: 96vh; overflow-y: auto; }
	#pos-nb-form { width: 560px; }
	#pos-nb-form .pos-two { grid-template-columns: repeat(3, 1fr); }
</style>
@endpush

@section('content')
<div class="page-wrapper">
	<div class="pos-app" id="pos">

		{{-- ===== Left: categories ===== --}}
		<aside class="pos-cats">
			<div class="pos-cats-title">{{ __('Categories') }}</div>
			<div class="pos-cat-list" id="pos-cat-list">
				<button type="button" class="pos-cat pos-on" data-id="">{{ __('All') }}</button>
				@foreach($categories as $c)
				<button type="button" class="pos-cat" data-id="{{ $c->id }}">{{ $c->name }}</button>
				@if($c->subcategories->isNotEmpty())
				<div class="pos-subs" data-parent="{{ $c->id }}" hidden>
					@foreach($c->subcategories as $s)
					<button type="button" class="pos-cat pos-sub" data-id="s{{ $s->id }}">{{ $s->name }}</button>
					@endforeach
				</div>
				@endif
				@endforeach
			</div>
		</aside>

		{{-- ===== Middle: products ===== --}}
		<main class="pos-catalog">
			<div class="pos-search-row">
				<label class="pos-search">
					<i data-icon="search"></i>
					<input type="text" id="pos-search" autocomplete="off" autofocus
						placeholder="{{ __('Scan a barcode or type a name (F2)') }}">
				</label>
				<a class="pos-round" href="{{ route('sales-list') }}" title="{{ __('Sales list') }}"><i data-icon="file"></i></a>
				<button type="button" class="pos-round" id="pos-refresh" title="{{ __('Refresh products') }}"><i
						data-icon="refresh"></i></button>
			</div>

			<div class="pos-err" id="pos-err" role="alert"></div>
			<div class="pos-okmsg" id="pos-okmsg" role="status"></div>

			<div class="pos-meta">
				<span id="pos-count">{{ __('0 items') }}</span>
				<span id="pos-refreshed" role="status"></span>
				<button type="button" class="pos-sound" id="pos-sound"></button>
				<span class="pos-seg">
					<button type="button" id="pos-v-grid" class="pos-on" title="{{ __('Grid') }}"><i data-icon="grid"></i></button>
					<button type="button" id="pos-v-list" title="{{ __('List') }}"><i data-icon="list"></i></button>
				</span>
			</div>

			<div class="pos-items pos-grid" id="pos-items"></div>
		</main>

		{{-- ===== Right: cart ===== --}}
		<section class="pos-cart">
			<div class="pos-held" id="pos-held"></div>
			<div class="pos-lines" id="pos-lines"></div>

			<div class="pos-foot">
				<div class="pos-foot-top">
					<span id="pos-summary">{{ __('0 items · 0 qty') }}</span>
					<span>
						<button type="button" class="pos-link pos-green" id="pos-hold"><i data-icon="pause"></i>
							{{ __('Hold') }}</button>
						<button type="button" class="pos-link pos-red" id="pos-cancel"><i data-icon="x"></i>
							{{ __('Cancel') }}</button>
					</span>
				</div>

				<button type="button" class="pos-link pos-green" id="pos-cust-toggle" style="align-self:flex-start"><i
						data-icon="user"></i> <span id="pos-cust-label">{{ __('Customer') }}</span></button>
				<div class="pos-cust-chosen" id="pos-cust-chosen"></div>
				<div class="pos-cust" id="pos-cust">
					<input type="text" id="pos-customer" maxlength="255" autocomplete="off"
						placeholder="{{ __('Search customer by name or phone') }}">
					<div class="pos-cust-results" id="pos-cust-results"></div>
					<button type="button" class="pos-link pos-green" id="pos-cust-new">+ {{ __('New customer') }}</button>
				</div>

				<div id="pos-adj"></div>
				<div class="pos-total"><span>{{ __('Total') }}</span><b id="pos-total"></b></div>

				<div class="pos-paygrid">
					<button type="button" class="pos-pbtn" id="pos-pay-card">{{ __('Card') }}</button>
					<button type="button" class="pos-pbtn" id="pos-pay-wallet"
						title="{{ __('Bank transfer or mobile wallet') }}">{{ __('Online') }}</button>
					<button type="button" class="pos-pbtn" id="pos-pay-more">{{ __('More') }}</button>
					<button type="button" class="pos-pbtn" id="pos-pay-credit"
						title="{{ __('Sell on credit to a registered customer') }}">{{ __('Credit') }}</button>
					<div class="pos-wallet-pop" id="pos-wallet-pop">
						@foreach (\Illuminate\Support\Arr::except($methods, ['cash', 'card', \App\Models\Sale::CREDIT_METHOD]) as $key => $label)
						<button type="button" data-m="{{ $key }}">{{ $label }}</button>
						@endforeach
					</div>
				</div>

				<div class="pos-bigrow">
					<button type="button" class="pos-big pos-cash" id="pos-pay-cash"><i data-icon="cash"></i>
						{{ __('Cash') }}</button>
					<button type="button" class="pos-big pos-print" id="pos-pay-print"><i data-icon="zap"></i> {{ __('Instant print') }}</button>
				</div>
			</div>
		</section>
	</div>
</div>

{{-- ===== "More" popup ===== --}}
<div class="pos-mask" id="pos-mask">
	<div class="pos-modal">
		<h3>{{ __('Payment details') }}</h3>
		<div class="pos-two">
			<div><label for="pos-m-method">{{ __('Payment method') }}</label><select id="pos-m-method"></select></div>
			<div><label for="pos-m-discount">{{ __('Extra discount') }}</label><input type="number" id="pos-m-discount" min="0"
					step="any"></div>
		</div>
		<div class="pos-two">
			<div><label for="pos-m-received">{{ __('Paid now') }}</label><input type="number" id="pos-m-received" min="0"
					step="any" placeholder="{{ __('Exact') }}"></div>
			<div id="pos-m-walkin"><label for="pos-m-customer">{{ __('Walk-in name (optional)') }}</label><input type="text"
					id="pos-m-customer" maxlength="255"></div>
		</div>
		<div id="pos-m-adj"></div>
		<div class="pos-sum"><span>{{ __('Total') }}</span><span id="pos-m-total"></span></div>
		<div class="pos-sum"><span>{{ __('Change (money back)') }}</span><span id="pos-m-change"></span></div>
		<div class="pos-sum" id="pos-m-credit-row" style="display:none"><span>{{ __('On credit') }}</span><span id="pos-m-credit"></span></div>
		<div class="pos-sum" id="pos-m-bal-row" style="display:none"><span>{{ __('Customer balance after') }}</span><span id="pos-m-bal"></span></div>
		<div class="pos-warn" id="pos-m-warn"></div>
		<div class="pos-btns">
			<button type="button" class="pos-no" id="pos-m-cancel">{{ __('Close') }}</button>
			<button type="button" class="pos-ok" id="pos-m-ok">{{ __('Complete sale') }}</button>
		</div>
	</div>
</div>

@if($scanAdd)
{{-- ===== Unknown barcode: give it to a product, or add a new one ===== --}}
<div class="pos-mask" id="pos-nb-mask">
	<form class="pos-modal" id="pos-nb-form" autocomplete="off">
		<h3>{{ __('New barcode') }} <span id="pos-nb-code"></span></h3>
		<div><label for="pos-nb-search">{{ __('Is the product already in your list? Give it this barcode') }}</label>
			<input type="text" id="pos-nb-search" maxlength="100" placeholder="{{ __('Search by name') }}">
			<div class="pos-scan-hits" id="pos-nb-hits"></div></div>
		<div class="pos-or">{{ __('Or add a new product') }}</div>
		<div class="pos-two">
			<div><label for="pos-nb-name">{{ __('Name') }}</label><input type="text" id="pos-nb-name" maxlength="255" required></div>
			<div><label for="pos-nb-cat">{{ __('Category') }}</label><select id="pos-nb-cat" required><option value="">{{ __('Choose') }}</option>
				@include('partials.category-options', ['categories' => $scanAdd['categories'], 'selected' => null])</select></div>
			<div><label for="pos-nb-unit">{{ __('Unit') }}</label><select id="pos-nb-unit" required>
				@foreach($scanAdd['units'] as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
		</div>
		<div class="pos-two">
			<div><label for="pos-nb-sell">{{ __('Selling price') }}</label><input type="number" id="pos-nb-sell" min="0.01" step="any" required></div>
			<div><label for="pos-nb-cost">{{ __('Cost price') }}</label><input type="number" id="pos-nb-cost" min="0" step="any"></div>
			<div><label for="pos-nb-qty">{{ __('In stock') }}</label><input type="number" id="pos-nb-qty" min="0" step="any" required></div>
		</div>
		<div class="pos-warn" id="pos-nb-err"></div>
		<div class="pos-btns">
			<button type="button" class="pos-no" id="pos-nb-cancel">{{ __('Close') }}</button>
			<button type="submit" class="pos-ok" id="pos-nb-ok">{{ __('Save and add to bill') }}</button>
		</div>
	</form>
</div>
@endif

{{-- ===== "New customer" popup ===== --}}
<div class="pos-mask" id="pos-nc-mask">
	<div class="pos-modal">
		<h3>{{ __('New customer') }}</h3>
		<div><label for="pos-nc-name">{{ __('Name') }}</label><input type="text" id="pos-nc-name" maxlength="255"></div>
		<div><label for="pos-nc-phone">{{ __('Phone') }}</label><input type="text" id="pos-nc-phone" maxlength="20"
				placeholder="03001234567" inputmode="tel"></div>
		<div class="pos-warn" id="pos-nc-err"></div>
		<div class="pos-btns">
			<button type="button" class="pos-no" id="pos-nc-cancel">{{ __('Close') }}</button>
			<button type="button" class="pos-ok" id="pos-nc-ok">{{ __('Save customer') }}</button>
		</div>
	</div>
</div>
@endsection

@push('scripts_after')
<script>
	(function () {
		const CSRF = document.querySelector('meta[name=csrf-token]').content;
		const CURRENCY = @json($shop->currency_symbol);
		const METHODS = @json($methods);
		const PRODUCTS_URL = @json(route('pos.products'));
		const SCAN_URL = @json(route('pos.scan'));
		const SCAN_ATTACH_URL = @json(route('pos.scan.attach'));
		const SCAN_PRODUCT_URL = @json(route('pos.scan.product'));
		const CHECKOUT_URL = @json(route('pos.checkout'));
		const CUSTOMERS_URL = @json(route('pos.customers'));
		const CAN_OVERRIDE_LIMIT = @json($canOverrideCreditLimit);
		const HELD_URL = @json(route('pos.held'));
		const HELD_BASE = @json(url('/pos/held'));
		const OFFERS = @json($offers);   // running discount rules
		const TAX = @json($tax);         // { name, rate, mode: off | exclusive | inclusive }
		const AUTO_PRINT = @json($autoPrint);

		const ICONS = {
			search: '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
			plus: '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
			minus: '<line x1="5" y1="12" x2="19" y2="12"/>',
			x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
			pause: '<circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/>',
			refresh: '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
			file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
			sound: '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/>',
			mute: '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/>',
			zap: '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
			grid: '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
			list: '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
			user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			cash: '<rect x="1" y="4" width="22" height="16" rx="2"/><circle cx="12" cy="12" r="3"/>',
		};
		const svg = (name, size) => '<svg viewBox="0 0 24 24" width="' + (size || 18) + '" height="' + (size || 18) +
			'" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + ICONS[name] + '</svg>';

		const TILE_COLORS = [['#fde8e8', '#b42318'], ['#e0f2e9', '#11632f'], ['#e0ecff', '#1d4ed8'], ['#fff1d6', '#92400e'], ['#efe6ff', '#6d28d9'], ['#e0f7fa', '#0e7490']];

		// $('search') -> element with id "pos-search" (all ids on this page start with "pos-")
		const $ = (id) => document.getElementById('pos-' + id);
		const h = (tag, cls, text) => {
			const e = document.createElement(tag);
			if (cls) e.className = cls;
			if (text != null) e.textContent = text;
			return e;
		};
		const round2 = (n) => Math.round(n * 100) / 100;
		const round3 = (n) => Math.round(n * 1000) / 1000;
		const qtyText = (n) => String(Math.round(n * 1000) / 1000);
		const money = (n) => CURRENCY + ' ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

		// ---- state ----
		let products = [];
		let category = '';
		let query = '';
		let view = 'grid';
		let cart = [];        // { id, name, price, stock, qty, cat }
		let customer = '';      // walk-in name, or the name of the selected customer
		let selected = null;    // registered customer: { id, name, phone, balance, credit_limit, discount_percent }
		let discount = 0;
		let held = [];          // held bills from the server
		let activeHeld = null;  // uuid of the held bill that is open in the cart
		let loadToken = 0;
		let lastAdded = null;   // product id of the last scan: its line in the bill is marked
		let paying = false;
		const known = new Map(); // barcode -> { p, at }: products this screen saw lately, so a scan adds at once

		document.querySelectorAll('#pos [data-icon]').forEach((el) => { el.innerHTML = svg(el.dataset.icon); });

		// ---- helpers ----
		function showErr(msg, id) {
			const box = $(id || 'err');
			box.textContent = msg || '';
			box.classList.toggle('pos-on', !!msg);
			// Gone by itself after 3 seconds; a new message starts its own 3 seconds
			clearTimeout(box.hideTimer);
			if (msg) box.hideTimer = setTimeout(() => showErr('', id), 3000);
		}

		// Small JSON helper: throws an Error with a readable message when the server says no
		async function api(method, url, body) {
			const res = await fetch(url, {
				method: method,
				headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
				body: body ? JSON.stringify(body) : undefined,
			});
			let data = null;
			try { data = await res.json(); } catch (e) { }
			if (!res.ok) {
				const msg = data && data.errors ? Object.values(data.errors)[0][0] : (data && data.message);
				throw new Error(msg || __('Request failed.'));
			}
			return data;
		}

		// The best running offer for one cart line, or null. Must match SaleService::price on the server.
		function lineOffer(l) {
			const lineTotal = round2(l.price * l.qty);
			let best = null;
			OFFERS.forEach((r) => {
				if (l.qty + 0.0005 < r.min_quantity) return;
				if (r.scope === 'category' && (r.category_id !== l.cat || (r.subcategory_id !== null && r.subcategory_id !== l.sub))) return;
				if (r.scope === 'product' && r.product_id !== l.id) return;
				let off = r.type === 'amount' ? round2(r.value * l.qty) : round2(lineTotal * r.value / 100);
				off = Math.min(Math.max(off, 0), lineTotal);
				if (off > 0 && (!best || off > best.off)) best = { off: off, name: r.name };
			});
			return best;
		}

		// Same order as the server: offers, the customer's own %, the extra discount, then tax
		function totals(manual) {
			const subtotal = round2(cart.reduce((s, l) => s + round2(l.price * l.qty), 0));
			const offers = round2(cart.reduce((s, l) => { const o = lineOffer(l); return s + (o ? o.off : 0); }, 0));
			let left = round2(subtotal - offers);
			const pct = selected ? (selected.discount_percent || 0) : 0;
			const cust = pct > 0 ? Math.min(round2(left * pct / 100), left) : 0;
			left = round2(left - cust);
			const extra = Math.min(Math.max(round2(manual != null ? manual : (discount || 0)), 0), left);
			const net = round2(left - extra);
			let tax = 0;
			if (TAX.mode === 'exclusive') tax = round2(net * TAX.rate / 100);
			if (TAX.mode === 'inclusive') tax = round2(net - net / (1 + TAX.rate / 100));
			return {
				subtotal: subtotal, offers: offers, customer: cust, customerPct: pct, extra: extra,
				discount: extra, tax: tax, total: TAX.mode === 'exclusive' ? round2(net + tax) : net,
			};
		}

		// Discount and tax lines under the cart (and in the "More" popup)
		function renderAdj(box, t) {
			box.innerHTML = '';
			const row = (label, value, cls) => {
				const r = h('div', 'pos-disc-row' + (cls ? ' ' + cls : ''));
				r.style.display = 'flex';
				r.append(h('span', null, label), h('span', null, value));
				box.appendChild(r);
			};
			if (t.offers > 0 || t.customer > 0 || t.extra > 0 || TAX.mode !== 'off') row(__('Subtotal'), money(t.subtotal));
			if (t.offers > 0) row(__('Offers'), '- ' + money(t.offers));
			if (t.customer > 0) row(__('Customer discount :percent%', { percent: t.customerPct }), '- ' + money(t.customer));
			if (t.extra > 0) row(__('Extra discount'), '- ' + money(t.extra));
			if (TAX.mode === 'exclusive') row(TAX.name + ' ' + TAX.rate + '%', '+ ' + money(t.tax));
			if (TAX.mode === 'inclusive') row(__('Includes :tax', { tax: TAX.name + ' ' + TAX.rate + '%' }), money(t.tax));
		}

		// ---- products ----
		async function load() {
			const token = ++loadToken;
			const params = {};
			if (query) params.q = query;
			if (category) params.category = category;
			try {
				const res = await fetch(PRODUCTS_URL + '?' + new URLSearchParams(params), { headers: { 'Accept': 'application/json' } });
				const data = await res.json();
				if (token !== loadToken) return;
				products = data;
				data.forEach(remember);
				// A timed price may have started or ended: lines in the cart follow the rate of now
				let changed = false;
				cart.forEach((l) => {
					const p = data.find((x) => x.id === l.id);
					if (p && Math.abs(p.price - l.price) > 0.001) { l.price = p.price; changed = true; }
				});
				renderProducts();
				if (changed) renderCart();
				return true;
			} catch (e) {
				showErr(__('Could not load products.'));
				return false;
			}
		}

		// The refresh button: the whole list again, with what the shop's other PCs changed. The cart stays as it is.
		async function refreshAll() {
			const btn = $('refresh'), note = $('refreshed');
			if (btn.disabled) return;
			btn.disabled = true;
			btn.classList.add('pos-busy');
			note.textContent = __('Refreshing...');
			showErr('');
			clearTimeout(timer);
			$('search').value = '';
			query = '';
			category = '';

			let status = 'offline';
			let ok = false;
			try {
				await loadCategories();
				ok = await load();          // this PC's list at once
				if (navigator.onLine) {
					try {
						try { localStorage.setItem('lastSyncAt', Date.now()); } catch (e) { }
						const data = await window.runSync(null, 30000);
						status = data.status || 'error';
						if (data.received > 0) { await loadCategories(); ok = await load(); }
					} catch (e) { status = 'error'; }
				}
				loadHeld();
			} finally {
				btn.disabled = false;
				btn.classList.remove('pos-busy');
			}
			const time = new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
			note.textContent = ok === false ? ''
				: status === 'offline' || status === 'error' ? __('Updated :time from this PC (server not reached)', { time: time })
				: __('Updated :time', { time: time });
			$('search').focus();
		}

		// New categories come with the page itself, so take the list from a fresh copy of it
		async function loadCategories() {
			try {
				const res = await fetch(location.pathname, { headers: { 'Accept': 'text/html' } });
				const list = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('pos-cat-list');
				if (list) $('cat-list').innerHTML = list.innerHTML;
			} catch (e) { }
			markCategory();
		}

		// The chosen button, and the sub categories of the chosen category
		function markCategory() {
			document.querySelectorAll('#pos .pos-cat').forEach((c) => c.classList.toggle('pos-on', c.dataset.id === category));
			document.querySelectorAll('#pos .pos-subs').forEach((box) => {
				const inside = !!box.querySelector('.pos-on');
				box.hidden = !inside && box.dataset.parent !== category;
				box.previousElementSibling.classList.toggle('pos-open', inside);
			});
		}

		function renderProducts() {
			const box = $('items');
			box.className = 'pos-items pos-' + view;
			box.innerHTML = '';
			$('count').textContent = __(':count items', { count: products.length });

			if (!products.length) {
				box.appendChild(h('div', 'pos-empty', __('No products found.')));
				return;
			}

			products.forEach((p) => {
				const line = cart.find((l) => l.id === p.id);
				const out = p.stock <= 0;
				const card = h('div', 'pos-card' + (out ? ' pos-out' : '') + (line ? ' pos-sel' : ''));

				const top = h('div', 'pos-top');
				const color = TILE_COLORS[(p.category || p.name).length % TILE_COLORS.length];
				const tile = h('div', 'pos-tile');
				tile.style.background = color[0];
				tile.style.color = color[1];
				if (p.image) {
					const img = document.createElement('img');
					img.src = p.image;
					img.alt = '';
					tile.appendChild(img);
				} else {
					tile.textContent = p.name.charAt(0).toUpperCase();
				}
				const names = h('div');
				names.appendChild(h('div', 'pos-name', p.name));
				if (p.category) names.appendChild(h('div', 'pos-pcat', p.category));
				top.append(tile, names);
				card.appendChild(top);

				const row = h('div', 'pos-row');
				const price = h('span', 'pos-price', money(p.price));
				if (p.unit) price.appendChild(h('small', null, ' / ' + p.unit));
				row.appendChild(price);
				if (p.timed) {
					const tag = h('div', 'pos-timed', '⏰ ' + p.timed + (p.base_price !== p.price ? ' ' + __('(was :price)', { price: money(p.base_price) }) : ''));
					card.appendChild(tag);
				}

				if (out) {
					row.appendChild(h('span', 'pos-soldout', __('Sold out')));
				} else {
					row.appendChild(h('span', 'pos-stock' + (p.stock <= p.alert ? ' pos-low' : ''), __(':count left', { count: qtyText(p.stock) })));
				}
				card.appendChild(row);

				if (p.profit !== undefined && !out) {
					card.appendChild(h('div', 'pos-margin', '+' + qtyText(p.profit) + ' · ' + p.margin_pct + '%'));
				}

				if (line) {
					card.appendChild(h('div', 'pos-badge', qtyText(line.qty)));
					const minus = h('button', 'pos-minus');
					minus.type = 'button';
					minus.innerHTML = svg('minus');
					minus.addEventListener('click', (e) => { e.stopPropagation(); changeQty(p.id, -1); });
					card.appendChild(minus);
				}

				if (!out) card.addEventListener('click', () => addToCart(p));
				box.appendChild(card);
			});
		}

		// ---- cart ----
		function addToCart(p, count) {
			showErr('');
			const line = cart.find((l) => l.id === p.id);
			const next = round3((line ? line.qty : 0) + (count || 1));
			if (next > p.stock) {
				showErr(__('Only :count of ":name" in stock.', { count: qtyText(p.stock), name: p.name }));
				return false;
			}
			if (line) {
				line.qty = next;
				line.stock = p.stock;
			} else {
				cart.push({ id: p.id, name: p.name, price: p.price, stock: p.stock, qty: 1, cat: p.category_id, sub: p.subcategory_id });
			}
			renderAll();
			return true;
		}

		function changeQty(id, delta) {
			const i = cart.findIndex((l) => l.id === id);
			if (i < 0) return;
			cart[i].qty = round2(cart[i].qty + delta);
			if (cart[i].qty <= 0) cart.splice(i, 1);
			renderAll();
		}

		function renderCart() {
			const box = $('lines');
			box.innerHTML = '';

			if (!cart.length) {
				box.appendChild(h('div', 'pos-empty', __('Cart is empty. Scan or tap a product.')));
			}

			cart.forEach((l, i) => {
				const row = h('div', 'pos-line' + (l.id === lastAdded ? ' pos-last' : ''));

				const info = h('div');
				info.appendChild(h('div', 'pos-ln-name', l.name));
				info.appendChild(h('div', 'pos-ln-sub', '× ' + money(l.price)));
				const offer = lineOffer(l);
				if (offer) info.appendChild(h('div', 'pos-ln-offer', offer.name + ': - ' + money(offer.off)));

				const stepper = h('div', 'pos-stepper');
				const dec = h('button');
				dec.type = 'button';
				dec.innerHTML = svg('minus');
				dec.addEventListener('click', () => changeQty(l.id, -1));
				const input = document.createElement('input');
				input.type = 'number';
				input.min = '0.001';
				input.step = 'any';
				input.value = l.qty;
				input.addEventListener('change', () => {
					let v = parseFloat(input.value);
					if (!(v > 0)) v = 1;
					if (v > l.stock) {
						showErr(__('Only :count of ":name" in stock.', { count: qtyText(l.stock), name: l.name }));
						v = l.stock;
					}
					l.qty = v;
					renderAll();
				});
				const inc = h('button');
				inc.type = 'button';
				inc.innerHTML = svg('plus');
				inc.addEventListener('click', () => {
					if (l.qty + 1 > l.stock) { showErr(__('Only :count of ":name" in stock.', { count: qtyText(l.stock), name: l.name })); return; }
					changeQty(l.id, 1);
				});
				stepper.append(dec, input, inc);

				const total = h('div', 'pos-ln-total', money(round2(l.price * l.qty)));

				const del = h('button', 'pos-ln-x');
				del.type = 'button';
				del.innerHTML = svg('x');
				del.addEventListener('click', () => { cart.splice(i, 1); renderAll(); });

				row.append(info, stepper, total, del);
				box.appendChild(row);
			});

			const t = totals();
			const qty = cart.reduce((s, l) => s + l.qty, 0);
			$('summary').textContent = __(':count items · :qty qty', { count: cart.length, qty: qtyText(qty) });
			$('total').textContent = money(t.total);
			renderAdj($('adj'), t);
		}

		// ---- registered customer ----
		function balanceText(c) {
			if (c.balance > 0) return __('Owes :amount', { amount: money(c.balance) });
			if (c.balance < 0) return __('Advance :amount', { amount: money(-c.balance) });
			return __('No balance');
		}

		function renderCustomer() {
			const box = $('cust-chosen');
			box.innerHTML = '';
			$('cust-label').textContent = selected ? __('Change customer') : __('Customer');
			box.style.display = selected ? 'flex' : 'none';
			if (!selected) return;

			const info = h('div');
			info.appendChild(h('b', null, selected.name));
			const sub = h('small', null, selected.phone + ' · ');
			sub.appendChild(h('span', selected.balance > 0 ? 'pos-owes' : null, balanceText(selected)));
			if (selected.credit_limit != null) sub.appendChild(document.createTextNode(' · ' + __('limit :amount', { amount: money(selected.credit_limit) })));
			if (selected.discount_percent > 0) sub.appendChild(h('span', 'pos-ln-offer', ' · ' + selected.discount_percent + '% discount'));
			info.appendChild(sub);

			const x = h('button', null, '×');
			x.type = 'button';
			x.title = __('Remove customer');
			x.addEventListener('click', clearCustomer);
			box.append(info, x);
		}

		function selectCustomer(c) {
			selected = c;
			customer = c.name;
			$('customer').value = '';
			$('cust').classList.remove('pos-open');
			showErr('');
			renderCustomer();
			renderCart();   // the customer's own discount changes the total
		}

		function clearCustomer() {
			selected = null;
			customer = '';
			renderCustomer();
			renderCart();
		}

		let custToken = 0;
		async function searchCustomers() {
			const token = ++custToken;
			const box = $('cust-results');
			let rows = [];
			try {
				rows = await api('GET', CUSTOMERS_URL + '?' + new URLSearchParams({ q: $('customer').value.trim() }));
			} catch (e) { rows = []; }
			if (token !== custToken) return; // a newer search is already running

			box.innerHTML = '';
			if (!rows.length) {
				box.appendChild(h('small', null, __('No customer found.')));
				return;
			}
			rows.forEach((c) => {
				const row = h('button', 'pos-cust-row');
				row.type = 'button';
				const left = h('span');
				left.appendChild(document.createTextNode(c.name));
				left.appendChild(h('small', null, c.phone));
				row.appendChild(left);
				if (c.balance !== 0) row.appendChild(h('span', c.balance > 0 ? 'pos-owes' : null, balanceText(c)));
				row.addEventListener('click', () => selectCustomer(c));
				box.appendChild(row);
			});
		}

		function openNewCustomer() {
			$('nc-name').value = $('customer').value.trim();
			$('nc-phone').value = '';
			showErr('', 'nc-err');
			$('nc-mask').classList.add('pos-open');
			$('nc-name').focus();
		}

		async function saveNewCustomer() {
			showErr('', 'nc-err');
			try {
				const c = await api('POST', CUSTOMERS_URL, { name: $('nc-name').value, phone: $('nc-phone').value });
				$('nc-mask').classList.remove('pos-open');
				selectCustomer(c);
			} catch (e) {
				showErr(e.message, 'nc-err');
			}
		}

		function renderHeld() {
			const box = $('held');
			box.innerHTML = '';
			box.appendChild(h('span', 'pos-lbl', __('Held bills') + (held.length ? ' (' + held.length + ')' : '')));
			if (!held.length) {
				box.appendChild(h('span', 'pos-none', __('none')));
				return;
			}
			held.forEach((b, i) => {
				const chip = h('button', 'pos-chip' + (b.uuid === activeHeld ? ' pos-active' : ''));
				chip.type = 'button';
				const time = new Date(b.held_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
				const name = b.customer_name ? b.customer_name : __('Bill :number', { number: i + 1 });
				const who = b.mine ? '' : ' · ' + (b.by || '');
				chip.appendChild(document.createTextNode(name + ' · ' + money(b.total) + ' · ' + time + who));
				const x = h('i', null, '×');
				x.addEventListener('click', async (e) => {
					e.stopPropagation();
					if (!(await posConfirm(__('Delete this held bill?')))) return;
					try {
						await api('DELETE', HELD_BASE + '/' + b.uuid);
						if (activeHeld === b.uuid) activeHeld = null;
					} catch (err) { showErr(err.message); }
					loadHeld();
				});
				chip.appendChild(x);
				chip.addEventListener('click', () => resumeBill(b.uuid));
				box.appendChild(chip);
			});
		}

		async function loadHeld() {
			try { held = await api('GET', HELD_URL); } catch (e) { held = []; }
			renderHeld();
		}

		function renderAll() {
			renderProducts();
			renderCart();
		}

		// Put the cart on hold. Returns true when it was saved (the cart is cleared only then).
		async function holdBill() {
			if (!cart.length) { showErr(__('The cart is empty.')); return false; }
			try {
				await api('POST', HELD_URL, {
					items: cart.map((l) => ({ product_id: l.id, quantity: l.qty })),
					discount: totals().discount,
					customer_id: selected ? selected.id : null,
					customer_name: customer || null,
					replace_uuid: activeHeld,
				});
			} catch (e) {
				showErr(e.message);
				return false;
			}
			resetSale();
			await loadHeld();
			return true;
		}

		// Open a held bill. The server re-checks price and stock for every line.
		async function resumeBill(uuid) {
			if (uuid === activeHeld) return;
			showErr('');
			if (cart.length) {
				if (!(await posConfirm(__('Put the current cart on hold and open this bill?'), { danger: false }))) return;
				if (!(await holdBill())) return;
			}
			try {
				const bill = await api('GET', HELD_BASE + '/' + uuid);
				cart = bill.items.map((l) => ({ id: l.id, name: l.name, price: l.price, stock: l.stock, qty: l.qty, cat: l.category_id, sub: l.subcategory_id }));
				selected = bill.customer || null;
				customer = bill.customer_name || '';
				discount = bill.discount || 0;
				activeHeld = bill.uuid;
				renderCustomer();
				renderHeld();
				renderAll();
				if (bill.warnings.length) showErr(__('Please check: :list', { list: bill.warnings.join(' ') }));
			} catch (e) {
				showErr(e.message);
				loadHeld();
			}
		}

		function resetSale() {
			cart = [];
			lastAdded = null;
			activeHeld = null;
			customer = '';
			selected = null;
			discount = 0;
			$('customer').value = '';
			renderCustomer();
			showErr('');
			renderAll();
		}

		// ---- payment ----
		function setBusy(on) {
			paying = on;
			['pay-card', 'pay-wallet', 'pay-more', 'pay-credit', 'pay-cash', 'pay-print', 'm-ok'].forEach((id) => { $(id).disabled = on; });
		}

		async function pay(method, opts) {
			opts = opts || {};
			showErr('');
			const t = totals();
			if (!cart.length) { closeMore(); showErr(__('The cart is empty.')); return; }
			// "Credit" with no amount typed means nothing is paid now; every other method defaults to the exact total
			const received = opts.received != null ? opts.received : (method === 'credit' ? 0 : t.total);
			const onCredit = round2(Math.max(t.total - received, 0));

			if (method === 'credit' && onCredit <= 0) { showErr(__('Nothing is left on credit. Choose another payment method.')); return; }
			if (onCredit > 0 && !selected) {
				closeMore();
				showErr(__('Select a registered customer to sell on credit.'));
				$('cust').classList.add('pos-open');
				return;
			}

			setBusy(true);
			try {
				const res = await fetch(CHECKOUT_URL, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
					body: JSON.stringify({
						items: cart.map((l) => ({ product_id: l.id, quantity: l.qty })),
						discount: t.discount,
						paid: received,
						// Nothing typed: "exact" means whatever the server works out the total to be
						paid_exact: opts.received == null && method !== 'credit',
						payment_method: method,
						customer_id: selected ? selected.id : null,
						customer_name: customer || null,
						override_credit_limit: !!opts.override,
						held_uuid: activeHeld,
					}),
				});
				const data = await res.json();
				if (!res.ok) {
					const first = data.errors ? Object.values(data.errors)[0][0] : data.message;
					closeMore();
					setBusy(false);

					// Over the credit limit: admin/manager may override, everyone else must stop here
					if (data.errors && data.errors.credit_limit) {
						if (CAN_OVERRIDE_LIMIT && (await posConfirm(first, { title: __('Override the credit limit and complete this sale?') }))) {
							return pay(method, Object.assign({}, opts, { received: received, override: true }));
						}
						showErr(first + (CAN_OVERRIDE_LIMIT ? '' : ' ' + __('A manager or admin must approve this sale.')));
						return;
					}

					showErr(first || __('Could not complete the sale.'));
					load(); // stock may have changed
					return;
				}
				paying = true;   // the bill is saved: nothing more can be added to it
				window.location.href = data.receipt_url + (opts.print || AUTO_PRINT ? '?print=1' : '');
			} catch (e) {
				showErr(__('Something went wrong. Please try again.'));
				setBusy(false);
			}
		}

		// ---- "More" popup ----
		function openMore(preferredMethod) {
			if (!cart.length) { showErr(__('The cart is empty.')); return; }
			const sel = $('m-method');
			sel.innerHTML = '';
			Object.keys(METHODS).forEach((k) => {
				const o = document.createElement('option');
				o.value = k;
				o.textContent = METHODS[k];
				sel.appendChild(o);
			});
			if (preferredMethod && METHODS[preferredMethod]) sel.value = preferredMethod;
			$('m-discount').value = discount || '';
			$('m-received').value = '';
			$('m-customer').value = selected ? '' : customer;
			$('m-walkin').style.display = selected ? 'none' : '';
			updateMore();
			$('mask').classList.add('pos-open');
			$('m-received').focus();
		}
		function closeMore() { $('mask').classList.remove('pos-open'); }
		function updateMore() {
			const mt = totals(parseFloat($('m-discount').value) || 0);
			const total = mt.total;
			renderAdj($('m-adj'), mt);
			const typed = parseFloat($('m-received').value);
			const isCredit = $('m-method').value === 'credit';
			// Blank means "exact total", except for the Credit method where blank means "nothing paid now"
			const recv = isNaN(typed) ? (isCredit ? 0 : total) : typed;
			const onCredit = round2(Math.max(total - recv, 0));

			$('m-received').placeholder = isCredit ? __('0 (all on credit)') : __('Exact');
			$('m-total').textContent = money(total);
			$('m-change').textContent = money(Math.max(round2(recv - total), 0));

			$('m-credit-row').style.display = onCredit > 0 ? 'flex' : 'none';
			$('m-credit').textContent = money(onCredit);

			const showBal = onCredit > 0 && selected;
			$('m-bal-row').style.display = showBal ? 'flex' : 'none';
			if (showBal) $('m-bal').textContent = money(round2(selected.balance + onCredit));

			let warn = '';
			if (onCredit > 0 && !selected) {
				warn = __('Select a registered customer to sell on credit.');
			} else if (onCredit > 0 && selected.credit_limit != null && round2(selected.balance + onCredit) > selected.credit_limit) {
				warn = __('This sale takes :name over the credit limit of :amount.', { name: selected.name, amount: money(selected.credit_limit) }) + ' '
					+ (CAN_OVERRIDE_LIMIT ? __('You will be asked to confirm the override.') : __('A manager or admin must approve it.'));
			}
			$('m-warn').textContent = warn;
			$('m-warn').classList.toggle('pos-on', warn !== '');
		}

		// ---- events ----
		$('cat-list').addEventListener('click', (e) => {
			const btn = e.target.closest('.pos-cat');
			if (!btn) return;
			category = btn.dataset.id;
			markCategory();
			load();
		});

		let timer;
		$('search').addEventListener('input', (e) => {
			clearTimeout(timer);
			timer = setTimeout(() => { query = e.target.value.trim(); load(); }, 250);
		});

		// Enter after typing: an exact barcode or SKU goes into the bill ("5*code" adds 5), a name shows its list
		$('search').addEventListener('keydown', (e) => {
			if (e.key !== 'Enter') return;
			e.preventDefault();
			clearTimeout(timer);
			const text = e.target.value.trim();
			if (text) scan(text, true);
		});

		// ---- barcode scanning ----
		// Works wherever the cursor is (public/assets/js/barcode-scan.js). Quick scans wait for each other in a queue.
		let scans = Promise.resolve();

		function remember(p) {
			if (p.sku) {
				const key = BarcodeScan.plain(p.sku), other = known.get(key);
				if (!other || BarcodeScan.plain(other.p.barcode) !== key) known.set(key, { p: p, at: Date.now() });   // a barcode goes before a SKU
			}
			if (p.barcode) known.set(BarcodeScan.plain(p.barcode), { p: p, at: Date.now() });
		}

		function clearSearch() {
			clearTimeout(timer);
			$('search').value = '';
			if (query !== '') { query = ''; load(); }
		}

		function scan(text, typed) {
			const m = text.match(/^(\d{1,4}(?:\.\d{1,3})?)\s*[*xX]\s*(\S+)$/);
			const count = m && parseFloat(m[1]) > 0 ? parseFloat(m[1]) : 1;
			const code = m ? m[2] : text;
			scans = scans.then(() => scanOne(code, count, typed ? text : null)).catch(() => { });
			return scans;
		}

		function scanFailed(message) {
			BarcodeScan.beep(false);
			say('');
			showErr(message);
		}

		async function scanOne(code, count, typed) {
			if (paying) { scanFailed(__('Not added: the bill is being paid.')); return; }

			let res;
			const seen = known.get(BarcodeScan.plain(code));
			if (seen && Date.now() - seen.at < 180000 && seen.p.stock > 0) {
				res = { status: 'found', product: seen.p };
			} else {
				try {
					res = await api('GET', SCAN_URL + '?' + new URLSearchParams({ code: code }));
				} catch (e) {
					scanFailed(__('Could not look up :code. Scan it again.', { code: code }));
					return;
				}
			}

			if (res.status === 'found') { clearSearch(); addScanned(res.product, count); return; }
			// Typed by hand and not a code: it is a name, so show what matches
			if (res.status === 'unknown' && typed) { query = typed; load(); return; }
			clearSearch();
			scanFailed(res.message);
			if (res.status === 'unknown') openNewBarcode(code);
		}

		function addScanned(p, count) {
			remember(p);
			lastAdded = p.id;
			if (!addToCart(p, count)) { say(''); BarcodeScan.beep(false); return; }
			BarcodeScan.beep(true);
			const line = cart.find((l) => l.id === p.id);
			say(p.name + ' · ' + __(':count in the bill', { count: qtyText(line.qty) }) + ' · ' + money(p.price));
			const row = document.querySelector('#pos .pos-last');
			if (row) row.scrollIntoView({ block: 'nearest' });
		}

		function say(text) { showErr(text, 'okmsg'); }

		BarcodeScan.on((code, info) => {
			const open = document.querySelector('.pos-mask.pos-open');
			// The "new barcode" window gives way to the next scan, unless something was typed into it
			if (open && open.id === 'pos-nb-mask' && !newBarcodeTouched()) closeNewBarcode();
			else if (open) { BarcodeScan.beep(false); BarcodeScan.say(__('Not added: close the open window first.'), false); return; }
			// "5*" typed in the search box before the scan: 5 pieces
			const times = info.field === $('search') && /^\d{1,4}(\.\d{1,3})?\s*[*xX]\s*$/.test(info.before) ? info.before.trim() : '';
			if (times) $('search').value = '';
			scan(times + code);
		});

		function showSound() {
			const on = BarcodeScan.soundOn();
			$('sound').innerHTML = svg(on ? 'sound' : 'mute');
			$('sound').title = on ? __('Scan sound is on') : __('Scan sound is off');
			$('sound').setAttribute('aria-label', $('sound').title);
		}
		$('sound').addEventListener('click', () => { BarcodeScan.setSound(!BarcodeScan.soundOn()); showSound(); BarcodeScan.beep(true); });
		showSound();

		// ---- unknown barcode (only for people who may add products) ----
		let newCode = '';
		const NEW_FIELDS = ['nb-search', 'nb-name', 'nb-sell', 'nb-cost', 'nb-qty'];

		function newBarcodeTouched() { return NEW_FIELDS.some((id) => $(id).value !== ''); }

		function openNewBarcode(code) {
			if (!$('nb-mask')) return;
			newCode = code;
			$('nb-code').textContent = code;
			NEW_FIELDS.forEach((id) => { $(id).value = ''; });
			$('nb-hits').innerHTML = '';
			showErr('', 'nb-err');
			$('nb-mask').classList.add('pos-open');
			$('nb-search').focus();
		}

		function closeNewBarcode() {
			if (!$('nb-mask') || !$('nb-mask').classList.contains('pos-open')) return;
			$('nb-mask').classList.remove('pos-open');
			$('search').focus();
		}

		async function saveNewBarcode(url, data) {
			$('nb-ok').disabled = true;
			showErr('', 'nb-err');
			try {
				const res = await api('POST', url, Object.assign({ code: newCode }, data));
				closeNewBarcode();
				if (res.status === 'found') addScanned(res.product, 1); else showErr(res.message);
				load();
			} catch (e) {
				showErr(e.message, 'nb-err');
			}
			$('nb-ok').disabled = false;
		}

		if ($('nb-mask')) {
			let hitTimer, hitToken = 0;
			$('nb-search').addEventListener('input', () => {
				clearTimeout(hitTimer);
				hitTimer = setTimeout(async () => {
					const q = $('nb-search').value.trim(), token = ++hitToken, box = $('nb-hits');
					const list = q ? await api('GET', PRODUCTS_URL + '?' + new URLSearchParams({ q: q })).catch(() => []) : [];
					if (token !== hitToken) return;
					box.innerHTML = '';
					if (q && !list.length) box.appendChild(h('div', 'pos-empty', __('No products found.')));
					list.slice(0, 20).forEach((p) => {
						const b = h('button');
						b.type = 'button';
						b.append(h('span', null, p.name), h('span', null, p.barcode ? __('has a barcode') : money(p.price)));
						b.disabled = !!p.barcode;
						b.addEventListener('click', () => saveNewBarcode(SCAN_ATTACH_URL, { product_id: p.id }));
						box.appendChild(b);
					});
				}, 200);
			});
			$('nb-search').addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
			$('nb-cancel').addEventListener('click', closeNewBarcode);
			$('nb-form').addEventListener('submit', (e) => {
				e.preventDefault();
				saveNewBarcode(SCAN_PRODUCT_URL, {
					name: $('nb-name').value, category_id: $('nb-cat').value, unit_id: $('nb-unit').value,
					selling_price: $('nb-sell').value, purchase_price: $('nb-cost').value || null, quantity: $('nb-qty').value,
				});
			});
		}

		$('refresh').addEventListener('click', refreshAll);
		$('v-grid').addEventListener('click', () => { view = 'grid'; $('v-grid').classList.add('pos-on'); $('v-list').classList.remove('pos-on'); renderProducts(); });
		$('v-list').addEventListener('click', () => { view = 'list'; $('v-list').classList.add('pos-on'); $('v-grid').classList.remove('pos-on'); renderProducts(); });

		$('hold').addEventListener('click', holdBill);
		$('cancel').addEventListener('click', async () => {
			if (cart.length && !(await posConfirm(__('Clear the whole cart?')))) return;
			resetSale();
		});
		$('cust-toggle').addEventListener('click', () => {
			$('cust').classList.toggle('pos-open');
			if ($('cust').classList.contains('pos-open')) { $('customer').focus(); searchCustomers(); }
		});
		let custTimer;
		$('customer').addEventListener('input', () => { clearTimeout(custTimer); custTimer = setTimeout(searchCustomers, 200); });
		$('cust-new').addEventListener('click', openNewCustomer);
		$('nc-ok').addEventListener('click', saveNewCustomer);
		$('nc-cancel').addEventListener('click', () => $('nc-mask').classList.remove('pos-open'));
		$('nc-phone').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); saveNewCustomer(); } });

		$('pay-cash').addEventListener('click', () => pay('cash'));
		$('pay-card').addEventListener('click', () => pay('card'));
		$('pay-print').addEventListener('click', () => pay('cash', { print: true }));
		$('pay-wallet').addEventListener('click', (e) => { e.stopPropagation(); $('wallet-pop').classList.toggle('pos-open'); });
		$('wallet-pop').addEventListener('click', (e) => {
			const b = e.target.closest('button[data-m]');
			if (b) { $('wallet-pop').classList.remove('pos-open'); pay(b.dataset.m); }
		});
		document.addEventListener('click', () => $('wallet-pop').classList.remove('pos-open'));

		$('pay-more').addEventListener('click', () => openMore());
		$('pay-credit').addEventListener('click', () => {
			if (!cart.length) { showErr(__('The cart is empty.')); return; }
			if (!selected) {
				showErr(__('Select a registered customer first to sell on credit.'));
				$('cust').classList.add('pos-open');
				$('customer').focus();
				searchCustomers();
				return;
			}
			openMore('credit');
		});
		$('m-cancel').addEventListener('click', closeMore);
		$('m-discount').addEventListener('input', updateMore);
		$('m-received').addEventListener('input', updateMore);
		$('m-method').addEventListener('change', updateMore);
		$('m-ok').addEventListener('click', () => {
			discount = Math.max(parseFloat($('m-discount').value) || 0, 0);
			if (!selected) customer = $('m-customer').value.trim();
			renderCart();
			const recv = parseFloat($('m-received').value);
			pay($('m-method').value, { received: isNaN(recv) ? null : recv });
		});

		document.addEventListener('keydown', (e) => {
			if (e.key === 'F2') { e.preventDefault(); $('search').focus(); $('search').select(); }
			else if (e.key === 'F9') { e.preventDefault(); pay('cash'); }
			else if (e.key === 'Escape') { closeMore(); $('nc-mask').classList.remove('pos-open'); closeNewBarcode(); }
		});

		loadHeld();
		renderCustomer();
		renderCart();
		load();
		// Scanned on the receipt page of the last bill: it starts this one
		const first = new URLSearchParams(location.search).get('scan');
		window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });   // "Back" from a receipt must not show the paid bill
		if (first) { history.replaceState(null, '', location.pathname); scan(first); }
		// Timed prices change with the clock: refresh the list (and the cart rates) every 2 minutes
		setInterval(load, 120000);
		window.addEventListener('focus', loadHeld);
	})();
</script>
@endpush