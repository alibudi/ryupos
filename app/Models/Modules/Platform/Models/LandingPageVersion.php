<?php

namespace App\Models\Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $version
 * @property string $status
 * @property bool $is_current
 * @property array<string, mixed> $content
 * @property CarbonImmutable|null $published_at
 */
#[Fillable(['version', 'status', 'is_current', 'content', 'published_at'])]
class LandingPageVersion extends Model
{
    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'content' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }
}
