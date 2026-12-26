<?php

namespace App\Models\Modules\PointOfSales\Models;

use App\Concerns\BelongsToTenant;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'branch_id', 'warehouse_id', 'code', 'name', 'status'])]
class PosRegister extends Model
{
    use BelongsToTenant;

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<PosShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(PosShift::class, 'register_id');
    }
}
