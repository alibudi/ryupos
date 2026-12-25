<?php

use App\Modules\Inventory\Services\InventoryQuantity;

test('inventory quantities convert to milliunits without floating point rounding', function () {
    $quantity = new InventoryQuantity;

    expect($quantity->toMilliUnits('12.375', 3))->toBe(12375)
        ->and($quantity->fromMilliUnits(12375))->toBe('12.375')
        ->and($quantity->toMilliUnits('12.5', 1))->toBe(12500);
});

test('inventory quantities reject precision beyond the unit and invalid decimal values', function (string $value, int $decimalPlaces) {
    expect(fn () => (new InventoryQuantity)->toMilliUnits($value, $decimalPlaces))
        ->toThrow(InvalidArgumentException::class);
})->with([
    ['1.01', 0],
    ['1.2345', 3],
    ['-1', 3],
    ['1,5', 2],
]);
