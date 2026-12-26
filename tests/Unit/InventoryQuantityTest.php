<?php

use App\Modules\Inventory\Services\InventoryQuantity;
use App\Modules\Inventory\Services\InventoryValuation;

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

test('inventory valuation multiplies fixed-precision stock without floating point rounding', function () {
    $valuation = new InventoryValuation(new InventoryQuantity);

    expect($valuation->indicativeValueIdr('12.500', 1000))->toBe('12500')
        ->and($valuation->indicativeValueIdr('1.234', 1000))->toBe('1234')
        ->and($valuation->indicativeValueIdr('1.235', 1000))->toBe('1235')
        ->and($valuation->indicativeValueIdr('0.000', 1000))->toBe('0')
        ->and($valuation->indicativeValueIdr('999999999999.999', '9223372036854775807'))->toBe('9223372036854766583627963145224');
});
