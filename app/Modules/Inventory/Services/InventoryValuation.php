<?php

namespace App\Modules\Inventory\Services;

use InvalidArgumentException;

class InventoryValuation
{
    public function __construct(private readonly InventoryQuantity $quantities) {}

    public function indicativeValueIdr(string $quantity, string|int $purchasePriceIdr): string
    {
        $price = (string) $purchasePriceIdr;
        if (preg_match('/^(0|[1-9]\d{0,18})$/', $price) !== 1) {
            throw new InvalidArgumentException('The reference purchase price must be a whole non-negative IDR amount.');
        }

        $milliUnits = $this->quantities->toMilliUnits($quantity, 3);
        $product = $this->multiplyIntegerStrings((string) $milliUnits, $price);
        $whole = strlen($product) > 3 ? substr($product, 0, -3) : '0';
        $remainder = (int) str_pad(substr($product, -3), 3, '0', STR_PAD_LEFT);

        if ($remainder >= 500) {
            $whole = $this->incrementIntegerString($whole);
        }

        return ltrim($whole, '0') ?: '0';
    }

    private function multiplyIntegerStrings(string $left, string $right): string
    {
        $leftDigits = array_reverse(array_map('intval', str_split($left)));
        $rightDigits = array_reverse(array_map('intval', str_split($right)));
        $result = array_fill(0, count($leftDigits) + count($rightDigits) + 1, 0);

        foreach ($leftDigits as $leftIndex => $leftDigit) {
            $carry = 0;
            foreach ($rightDigits as $rightIndex => $rightDigit) {
                $position = $leftIndex + $rightIndex;
                $sum = $result[$position] + ($leftDigit * $rightDigit) + $carry;
                $result[$position] = $sum % 10;
                $carry = intdiv($sum, 10);
            }
            $position = $leftIndex + count($rightDigits);
            while ($carry > 0) {
                $sum = $result[$position] + $carry;
                $result[$position] = $sum % 10;
                $carry = intdiv($sum, 10);
                $position++;
            }
        }

        return implode('', array_reverse(array_slice($result, 0, count($leftDigits) + count($rightDigits))));
    }

    private function incrementIntegerString(string $value): string
    {
        $digits = array_reverse(array_map('intval', str_split($value)));
        $carry = 1;

        foreach ($digits as $index => $digit) {
            $sum = $digit + $carry;
            $digits[$index] = $sum % 10;
            $carry = intdiv($sum, 10);
            if ($carry === 0) {
                break;
            }
        }

        if ($carry > 0) {
            $digits[] = $carry;
        }

        return implode('', array_reverse($digits));
    }
}
