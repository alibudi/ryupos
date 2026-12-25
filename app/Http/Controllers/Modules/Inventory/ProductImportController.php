<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Inventory\ImportProductsCsvRequest;
use App\Modules\Inventory\Actions\ImportProductsFromCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ProductImportController extends Controller
{
    public function preview(ImportProductsCsvRequest $request, TenantContext $context, ImportProductsFromCsv $importProducts): RedirectResponse
    {
        $file = $request->file('file');
        abort_if($file === null, 422);
        $preview = $importProducts->handle($context->tenant(), $context->user(), $file, true);

        return back()->with('inventoryCsvPreview', $preview);
    }

    public function store(ImportProductsCsvRequest $request, TenantContext $context, ImportProductsFromCsv $importProducts): RedirectResponse
    {
        $file = $request->file('file');
        abort_if($file === null, 422);
        $result = $importProducts->handle($context->tenant(), $context->user(), $file);

        if ($result['errors'] !== []) {
            throw ValidationException::withMessages(['file' => implode(' ', array_slice($result['errors'], 0, 20))]);
        }

        return back()->with('success', $result['created'].' produk berhasil diimpor.');
    }
}
