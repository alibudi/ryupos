<?php

namespace App\Modules\Inventory\Enums;

enum StockDocumentType: string
{
    case Opening = 'opening';
    case Receipt = 'receipt';
    case Issue = 'issue';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case SaleReturnIn = 'sale_return_in';

    public function movementType(): string
    {
        return strtoupper($this->value);
    }

    public function direction(): string
    {
        return in_array($this, [self::Issue, self::AdjustmentOut, self::TransferOut], true) ? 'out' : 'in';
    }
}
