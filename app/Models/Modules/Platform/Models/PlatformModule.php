<?php

namespace App\Models\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'description', 'is_enabled'])]
class PlatformModule extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    /** @return HasMany<PlatformFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlatformFeature::class);
    }
}
