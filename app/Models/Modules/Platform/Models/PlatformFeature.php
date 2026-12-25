<?php

namespace App\Models\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['platform_module_id', 'code', 'name', 'description', 'value_type', 'is_enabled'])]
class PlatformFeature extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    /** @return BelongsTo<PlatformModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(PlatformModule::class, 'platform_module_id');
    }
}
