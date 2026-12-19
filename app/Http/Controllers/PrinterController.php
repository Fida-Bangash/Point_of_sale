<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\ShopSetting;
use App\Support\PrinterSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Native\Desktop\DataObjects\Printer;
use Native\Desktop\Facades\System;

/** The receipt printer of this PC, and the look of the printed receipt (shared by the whole shop). */
class PrinterController extends Controller
{
    public function index()
    {
        return view('pages.printer-settings', [
            'settings' => PrinterSettings::all(),
            'printers' => $this->printers(),
            'native'   => PrinterSettings::native(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'printer'    => ['nullable', 'string', 'max:255'],
            'paper'      => ['required', Rule::in(array_keys(PrinterSettings::PAPERS))],
            'auto_print' => ['required', Rule::in(array_keys(PrinterSettings::AUTO))],
            'copies'     => ['required', 'integer', 'min:1', 'max:3'],
            'feed'       => ['required', 'integer', 'min:0', 'max:10'],
        ]);

        $data['printer'] = (string) ($data['printer'] ?? '');
        PrinterSettings::save($data);

        return back()->with('status', 'Printer settings saved for this PC.');
    }

    /** A test slip: in the desktop app straight to the chosen printer, otherwise the browser's print window. */
    public function test(): RedirectResponse
    {
        if (PrinterSettings::native()) {
            try {
                $this->send(view('pages.printer-test', $this->testData())->render());

                return back()->with('status', 'Test page sent to ' . (PrinterSettings::all()['printer'] ?: 'the Windows default printer') . '.');
            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors(['printer' => 'The printer could not be reached: ' . Str::limit($e->getMessage(), 150)]);
            }
        }

        return redirect()->route('printer.test-page', ['print' => 1]);
    }

    public function testPage()
    {
        return view('pages.printer-test', $this->testData());
    }

    /** Called by the receipts (partials/receipt/print) to print without the print window. */
    public function printHtml(Request $request): JsonResponse
    {
        $data = $request->validate(['html' => ['required', 'string', 'max:2000000']]);

        if (! PrinterSettings::native()) {
            return response()->json(['message' => 'Printing straight to the printer works only in the desktop app.'], 422);
        }

        try {
            $this->send($data['html']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The printer could not be reached.'], 503);
        }

        return response()->json(['ok' => true]);
    }

    public function design()
    {
        return view('pages.receipt-design', ['shop' => ShopSetting::current(), 'design' => ShopSetting::current()->receiptDesign()]);
    }

    public function updateDesign(Request $request): RedirectResponse
    {
        $request->validate([
            'title'          => ['nullable', 'string', 'max:40'],
            'header_text'    => ['nullable', 'string', 'max:100'],
            'font_size'      => ['required', Rule::in(['small', 'normal', 'large'])],
            'font'           => ['required', Rule::in(['mono', 'sans'])],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
        ]);

        $design = $this->designFrom($request);
        $shop   = ShopSetting::current();

        $shop->update([
            'receipt_design' => json_encode($design),
            'receipt_footer' => $request->input('receipt_footer'),
        ]);

        return back()->with('status', 'Receipt design saved. Every PC prints it this way after the next sync.');
    }

    /** The design page's live preview: the last sale (or a made-up one) drawn with the design in the query string. */
    public function preview(Request $request)
    {
        $shop = ShopSetting::current();
        $shop->receipt_footer = $request->has('receipt_footer') ? (string) $request->query('receipt_footer') : $shop->receipt_footer;

        $sale = Sale::query()->with(['items', 'user:id,name'])->latest('id')->first() ?? $this->sampleSale();

        return view('pages.receipt', [
            'sale'    => $sale,
            'shop'    => $shop,
            'size'    => $request->query('size') === 'a4' ? 'a4' : '80mm',
            'design'  => $request->has('font') ? $this->designFrom($request) : $shop->receiptDesign(),
            'preview' => true,
        ]);
    }

    private function designFrom(Request $request): array
    {
        $data = $request->only(array_keys(ShopSetting::RECEIPT_DESIGN));

        foreach (array_keys(ShopSetting::RECEIPT_SWITCHES) as $k) {
            $data[$k] = $request->boolean($k);
        }

        return ShopSetting::cleanDesign($data);
    }

    private function sampleSale(): Sale
    {
        $sale = new Sale([
            'invoice_no' => 'INV-20261218-0001', 'customer_name' => 'Walk-in customer', 'subtotal' => 1520, 'discount' => 51,
            'discount_note' => 'Sample offer', 'total' => 1469, 'paid' => 1500, 'change_amount' => 31, 'payment_method' => 'cash',
            'tax_mode' => 'off', 'tax_amount' => 0, 'sold_at' => now(),
        ]);
        $sale->setRelation('user', null);
        $sale->setRelation('items', collect([
            new \App\Models\SaleItem(['product_name' => 'Rice 1kg', 'quantity' => 1, 'unit_price' => 1010, 'line_total' => 1010, 'discount' => 0]),
            new \App\Models\SaleItem(['product_name' => 'Tea pack', 'quantity' => 1, 'unit_price' => 510, 'line_total' => 510, 'discount' => 51]),
        ]));

        return $sale;
    }

    private function testData(): array
    {
        return ['shop' => ShopSetting::current(), 'settings' => PrinterSettings::all(), 'size' => '80mm'];
    }

    /** Silent print through Electron, to this PC's printer ('' = the Windows default printer). */
    private function send(string $html): void
    {
        $s       = PrinterSettings::all();
        $printer = $s['printer'] !== '' ? new Printer($s['printer'], $s['printer'], '', []) : null;

        System::print($html, $printer, PrinterSettings::electronOptions($s));
    }

    /** @return array<int, array{name:string, label:string}> The printers Windows knows about (desktop app only). */
    private function printers(): array
    {
        if (! PrinterSettings::native()) {
            return [];
        }

        try {
            return collect(System::printers())
                ->map(fn (Printer $p) => ['name' => $p->name, 'label' => $p->displayName ?: $p->name])
                ->values()->all();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }
}
