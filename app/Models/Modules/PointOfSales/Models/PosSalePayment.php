<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'sale_id', 'method', 'amount_idr', 'cash_received_idr', 'change_idr', 'reference'])]
class PosSalePayment extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'amount_idr' => 'integer',
            'cash_received_idr' => 'integer',
            'change_idr' => 'integer',
        ];
    }

    /** @return BelongsTo<PosSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'sale_id');
    }
}
