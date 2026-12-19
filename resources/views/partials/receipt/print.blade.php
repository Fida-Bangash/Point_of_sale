{{-- Printing for every receipt: posPrint() prints straight to this PC's printer in the desktop app when
     "Print straight to the printer" is chosen, otherwise it opens the normal print window.
     ?print=1 prints as soon as the page has loaded. --}}
@php $printer = \App\Support\PrinterSettings::all(); @endphp
	<div class="receipt-feed"></div>
	<script>
	(function () {
		const SILENT = @json($printer['auto_print'] === 'silent' && \App\Support\PrinterSettings::native());
		const URL = @json(route('printer.print-html'));
		const CSRF = @json(csrf_token());

		window.posPrint = async function () {
			if (!SILENT) { window.print(); return; }
			try {
				const copy = document.documentElement.cloneNode(true);
				copy.querySelectorAll('.toolbar, .flash, script').forEach((el) => el.remove());
				const res = await fetch(URL, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
					body: JSON.stringify({ html: '<!DOCTYPE html>' + copy.outerHTML }),
				});
				if (!res.ok) throw new Error('print failed');
			} catch (e) {
				window.print();   // the printer could not be reached: let the user choose one
			}
		};

		@if(request()->boolean('print'))
		window.addEventListener('load', function () { window.posPrint(); });
		@endif
	})();
	</script>
