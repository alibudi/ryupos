<?php

namespace App\Modules\Inventory\Services;

use InvalidArgumentException;

class InventoryQuantity
{
    public function toMilliUnits(string $value, int $decimalPlaces): int
    {
        if ($decimalPlaces < 0 || $decimalPlaces > 3
            || preg_match('/^(0|[1-9]\d{0,11})(?:\.(\d{1,3}))?$/', $value, $matches) !== 1
        ) {
            throw new InvalidArgumentException('Quantity must be a positive decimal with at most three fractional digits.');
        }

        $fraction = $matches[2] ?? '';

        if (strlen(rtrim($fraction, '0')) > $decimalPlaces) {
            throw new InvalidArgumentException('Quantity exceeds the decimal precision configured for this unit.');
        }

        $whole = (int) $matches[1];
        $fractionMilli = (int) str_pad(substr($fraction, 0, 3), 3, '0');

        return ($whole * 1000) + $fractionMilli;
    }

    public function fromMilliUnits(int $quantity): string
    {
        if ($quantity < 0 || $quantity > 999_999_999_999_999) {
            throw new InvalidArgumentException('Quantity is outside the supported stock range.');
        }

        $whole = intdiv($quantity, 1000);
        $fraction = $quantity % 1000;

        return $whole.'.'.str_pad((string) $fraction, 3, '0', STR_PAD_LEFT);
    }
}
