<?php

namespace App\Concerns;

use App\Core\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant_context', function (Builder $query): void {
            app(TenantContext::class)->scope($query);
        });

        static::saving(function (Model $model): void {
            $context = app(TenantContext::class);
            $tenantId = $context->tenantId();

            if ($tenantId === null) {
                throw new AuthorizationException;
            }

            if ($model->exists && (int) $model->getOriginal('tenant_id') !== $tenantId) {
                throw new AuthorizationException;
            }

            if ($model->isDirty('tenant_id')
                && $model->getAttribute('tenant_id') !== null
                && (int) $model->getAttribute('tenant_id') !== $tenantId
            ) {
                throw new AuthorizationException;
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::deleting(function (Model $model): void {
            if (! app(TenantContext::class)->owns($model)) {
                throw new AuthorizationException;
            }
        });
    }
}
