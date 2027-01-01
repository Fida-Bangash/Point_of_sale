<?php

namespace App\Http\Controllers;

use App\Services\ProductImportService;
use App\Support\DeviceIdentity;
use App\Support\SpreadsheetReader;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Add or update many products from an Excel / CSV sheet: upload, look at what will happen, then import. */
class ProductImportController extends Controller
{
    private const SESSION = 'product_import';

    public function __construct(private readonly ProductImportService $import) {}

    public function show(Request $request)
    {
        $sheet = $request->session()->get(self::SESSION);
        $checked = $sheet ? $this->import->check($sheet['rows']) : null;

        return view('pages.product-import', [
            'checked' => $checked,
            'fileName' => $sheet['name'] ?? null,
            'counterPc' => DeviceIdentity::isCounter(),
        ]);
    }

    public function upload(Request $request)
    {
        abort_if(DeviceIdentity::isCounter(), 403);

        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ], ['file.required' => __('Choose the Excel or CSV file.'), 'file.max' => __('The file is bigger than 10 MB.')]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());

        if (! in_array($ext, ['xlsx', 'csv', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => __('Upload an Excel (.xlsx) or CSV file. An old .xls file: open it in Excel and "Save As" .xlsx or CSV.')]);
        }

        try {
            $rows = SpreadsheetReader::read($file->getRealPath(), $ext);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $checked = $this->import->check($rows);

        if ($checked['missing'] !== []) {
            throw ValidationException::withMessages(['file' => __('The first row must have the column headings, with at least a "Name" column. Download the template to see them.')]);
        }

        if ($checked['rows'] === []) {
            throw ValidationException::withMessages(['file' => __('The sheet has no products under the headings.')]);
        }

        $request->session()->put(self::SESSION, ['name' => $file->getClientOriginalName(), 'rows' => $rows]);

        return redirect()->route('products.import');
    }

    public function apply(Request $request)
    {
        abort_if(DeviceIdentity::isCounter(), 403);

        $sheet = $request->session()->get(self::SESSION);

        if (! $sheet) {
            return redirect()->route('products.import')->withErrors(['file' => __('Upload the file again.')]);
        }

        // Checked again now: the products may have changed since the file was uploaded.
        $result = $this->import->apply($this->import->check($sheet['rows']));
        $request->session()->forget(self::SESSION);

        return redirect()->route('product-list')->with('status',
            ($result['created'] === 1 ? __('Import done: :created new product, :updated updated.', ['created' => $result['created'], 'updated' => $result['updated']]) : __('Import done: :created new products, :updated updated.', ['created' => $result['created'], 'updated' => $result['updated']])));
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('products.import');
    }

    /** A CSV that opens in Excel with the right headings and two example rows. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'SKU', 'Barcode', 'Category', 'Sub Category', 'Brand', 'Unit', 'Purchase Price', 'Selling Price', 'Quantity', 'Alert Quantity', 'Active']);
            fputcsv($out, ['Atta 10kg', '', '8964000000011', 'Flour', 'Wheat Flour', 'Sunridge', 'Bag', '1150', '1250', '20', '5', 'yes']);
            fputcsv($out, ['Cheeni 1kg', '', '', 'Sugar', '', '', 'Kg', '140', '155', '50', '10', 'yes']);
            fclose($out);
        }, 'products-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
