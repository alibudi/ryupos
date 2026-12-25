<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Tenancy\TenantContext;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Inventory\Models\InventoryUnit;
use App\Models\Modules\Inventory\Models\Product;
use App\Models\Modules\Inventory\Models\ProductCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImportProductsFromCsv
{
    /** @return array{created: int, errors: array<int, string>, preview: array<int, array{line: int, name: string, sku: string, unit_code: string, selling_price_idr: string}>, total: int} */
    public function handle(Tenant $tenant, User $actor, UploadedFile $file, bool $previewOnly = false): array
    {
        $context = app(TenantContext::class);

        if (! $context->belongsToUser($actor) || $context->tenantId() !== $tenant->getKey()) {
            abort(404);
        }

        $path = $file->getRealPath();
        $stream = is_string($path) ? fopen($path, 'rb') : false;

        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The uploaded CSV file could not be read.']);
        }

        try {
            $header = fgetcsv($stream);

            if (! is_array($header)) {
                throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
            }

            if (isset($header[0]) && is_string($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
            }

            $header = array_map(static fn (mixed $value): string => strtolower(trim((string) $value)), $header);
            $requiredHeaders = ['name', 'sku', 'barcode', 'product_category_slug', 'unit_code', 'purchase_price_idr', 'selling_price_idr'];

            if ($header !== $requiredHeaders) {
                throw ValidationException::withMessages(['file' => 'CSV headers must be: '.implode(',', $requiredHeaders).'.']);
            }

            $rows = [];
            $errors = [];
            $seenSkus = [];
            $seenBarcodes = [];
            $lineNumber = 1;

            while (($values = fgetcsv($stream)) !== false) {
                $lineNumber++;

                if ($lineNumber > 1001) {
                    $errors[] = 'CSV may contain at most 1000 product rows.';

                    break;
                }

                if ($values === [null] || $values === []) {
                    continue;
                }

                if (count($values) !== count($requiredHeaders)) {
                    $errors[] = "Row {$lineNumber}: expected seven columns.";

                    continue;
                }

                $row = array_combine($requiredHeaders, array_map(static fn (mixed $value): string => trim((string) $value), $values));

                if (! is_array($row)) {
                    $errors[] = "Row {$lineNumber}: invalid CSV data.";

                    continue;
                }

                $sku = strtoupper($row['sku']);
                $valid = $row['name'] !== '' && mb_strlen($row['name']) <= 180
                    && $sku !== '' && mb_strlen($sku) <= 100
                    && ($row['barcode'] === '' || mb_strlen($row['barcode']) <= 100)
                    && preg_match('/^\d{1,18}$/', $row['purchase_price_idr']) === 1
                    && preg_match('/^\d{1,18}$/', $row['selling_price_idr']) === 1
                    && $row['unit_code'] !== '';

                if (! $valid) {
                    $errors[] = "Row {$lineNumber}: name, SKU, unit code, and IDR prices are required and must be valid.";

                    continue;
                }

                if (isset($seenSkus[$sku])) {
                    $errors[] = "Row {$lineNumber}: duplicate SKU in this file.";

                    continue;
                }

                if ($row['barcode'] !== '' && isset($seenBarcodes[$row['barcode']])) {
                    $errors[] = "Row {$lineNumber}: duplicate barcode in this file.";

                    continue;
                }

                $seenSkus[$sku] = true;
                if ($row['barcode'] !== '') {
                    $seenBarcodes[$row['barcode']] = true;
                }
                $row['sku'] = $sku;
                $row['line'] = $lineNumber;
                $rows[] = $row;
            }
        } finally {
            fclose($stream);
        }

        $units = InventoryUnit::query()->where('tenant_id', $tenant->getKey())->where('status', 'active')->get()->keyBy('code');
        $categories = ProductCategory::query()->where('tenant_id', $tenant->getKey())->where('status', 'active')->get()->keyBy('slug');

        foreach ($rows as $row) {
            if (! $units->has($row['unit_code'])) {
                $errors[] = "Row {$row['line']}: unit code does not exist in this tenant.";
            }

            if ($row['product_category_slug'] !== '' && ! $categories->has($row['product_category_slug'])) {
                $errors[] = "Row {$row['line']}: category slug does not exist in this tenant.";
            }

            $duplicateSku = Product::query()->where('tenant_id', $tenant->getKey())->where('sku', $row['sku'])->exists();
            $duplicateBarcode = $row['barcode'] !== ''
                && Product::query()->where('tenant_id', $tenant->getKey())->where('barcode', $row['barcode'])->exists();

            if ($duplicateSku || $duplicateBarcode) {
                $errors[] = "Row {$row['line']}: SKU or barcode already exists in this tenant.";
            }
        }

        $previewRows = array_map(static fn (array $row): array => [
            'line' => $row['line'],
            'name' => $row['name'],
            'sku' => $row['sku'],
            'unit_code' => $row['unit_code'],
            'selling_price_idr' => $row['selling_price_idr'],
        ], array_slice($rows, 0, 25));

        if ($previewOnly || $errors !== []) {
            return ['created' => 0, 'errors' => $errors, 'preview' => $previewRows, 'total' => count($rows)];
        }

        DB::transaction(function () use ($tenant, $rows, $units, $categories): void {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            foreach ($rows as $row) {
                Product::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'product_category_id' => $row['product_category_slug'] === '' ? null : $categories->get($row['product_category_slug'])?->getKey(),
                    'inventory_unit_id' => $units->get($row['unit_code'])->getKey(),
                    'name' => $row['name'],
                    'sku' => $row['sku'],
                    'barcode' => $row['barcode'] === '' ? null : $row['barcode'],
                    'purchase_price_idr' => (int) $row['purchase_price_idr'],
                    'selling_price_idr' => (int) $row['selling_price_idr'],
                    'status' => 'active',
                ]);
            }
        }, 3);

        return ['created' => count($rows), 'errors' => [], 'preview' => $previewRows, 'total' => count($rows)];
    }
}
