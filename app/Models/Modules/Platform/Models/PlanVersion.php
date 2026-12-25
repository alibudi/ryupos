<?php

namespace App\Models\Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $plan_id
 * @property int $version
 * @property string $status
 * @property string $display_name
 * @property string|null $description
 * @property int|null $monthly_price_idr
 * @property int|null $yearly_price_idr
 * @property array<int, string> $module_codes
 * @property array<string, mixed> $entitlements
 * @property array<string, mixed> $limits
 * @property int $trial_days
 * @property int $sort_order
 * @property bool $is_featured
 * @property string $cta_label
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $sellable_at
 * @property-read Plan $plan
 */
#[Fillable([
    'plan_id', 'version', 'status', 'display_name', 'description', 'monthly_price_idr', 'yearly_price_idr',
    'module_codes', 'entitlements', 'limits', 'trial_days', 'sort_order', 'is_featured',
    'cta_label', 'published_at', 'sellable_at',
])]
class PlanVersion extends Model
{
    protected function casts(): array
    {
        return [
            'module_codes' => 'array',
            'entitlements' => 'array',
            'limits' => 'array',
            'is_featured' => 'boolean',
            'published_at' => 'immutable_datetime',
            'sellable_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
