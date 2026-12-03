<?php

namespace App\Livewire\Panel\Shop\Product;

use App\Exports\ProductsImportTemplateExport;
use App\Imports\ProductsImport;
use App\Services\Shop\ProductImageSeoService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class Import extends Component
{
    use WithFileUploads;

    public $file = null;

    public function mount(): void
    {
        $this->authorize('shop_product_import');
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $this->authorize('shop_product_import');

        return Excel::download(
            new ProductsImportTemplateExport,
            'products-import-template.xlsx'
        );
    }

    public function import(): void
    {
        $this->authorize('shop_product_import');

        $this->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ], [
            'file.required' => __('general.import_file_required'),
            'file.mimes' => __('general.import_file_invalid'),
        ]);

        $path = $this->file->getRealPath();
        $format = ProductsImport::detectFormat($path);
        $importer = new ProductsImport(app(ProductImageSeoService::class), $format);

        Excel::import($importer, $path);

        $this->reset('file');

        if ($importer->created > 0) {
            Flux::toast(
                variant: 'success',
                text: __('general.products_imported', ['count' => number_format($importer->created)])
            );
        }

        if ($importer->updated > 0) {
            Flux::toast(
                variant: 'success',
                text: __('general.products_updated', ['count' => number_format($importer->updated)])
            );
        }

        if ($importer->unchanged > 0) {
            Flux::toast(
                variant: 'info',
                text: __('general.products_unchanged', ['count' => number_format($importer->unchanged)])
            );
        }

        if ($importer->skipped > 0) {
            Flux::toast(
                variant: 'warning',
                text: __('general.products_import_skipped', ['count' => number_format($importer->skipped)])
            );
        }

        if ($importer->created === 0 && $importer->updated === 0 && $importer->unchanged === 0 && $importer->skipped === 0) {
            Flux::toast(variant: 'danger', text: __('general.products_import_empty'));
        }

        $this->redirect(route('panel.shop.product.index'), navigate: true);
    }

    #[Layout('layouts.panels.shop')]
    public function render(): View
    {
        $this->authorize('shop_product_import');

        return view('livewire.panel.shop.product.import');
    }
}
