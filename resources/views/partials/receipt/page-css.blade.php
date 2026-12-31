{{-- A page that shows only a bill: the grey screen around the paper and the buttons on top (never printed). --}}
		body { margin: 0; background: #f3f4f6; color: #000; }
		.toolbar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; font-family: Arial, sans-serif; }
		.toolbar a, .toolbar button { display: inline-block; margin: 2px 4px; padding: 7px 14px; border: 1px solid #0e1628; background: #0e1628; color: #fff; border-radius: 6px; text-decoration: none; cursor: pointer; font: 13px Arial, sans-serif; }
		.toolbar [hidden] { display: none; }
		.toolbar .light { background: #fff; color: #0e1628; border-color: #cfd4de; }
		.flash { padding: 8px; text-align: center; background: #e8f7ee; color: #1b6b3a; font: 13px Arial, sans-serif; }
		@media print { body { background: #fff; } .toolbar, .flash { display: none; } }
@include('partials.receipt.css')
