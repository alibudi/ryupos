<?php

namespace App\Modules\Platform\Actions;

use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Platform\Models\PlatformFeature;
use App\Models\Modules\Platform\Models\PlatformModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishPlanVersion
{
    public function handle(PlanVersion $planVersion, int $actorUserId, ?string $reason = null): PlanVersion
    {
        $this->validateDependencies($planVersion);

        return DB::transaction(function () use ($planVersion, $actorUserId, $reason): PlanVersion {
            $plan = Plan::query()->lockForUpdate()->whereKey($planVersion->plan_id)->firstOrFail();
            $lockedVersion = $plan->versions()->lockForUpdate()->whereKey($planVersion->getKey())->firstOrFail();

            if ($lockedVersion->status !== 'draft') {
                throw ValidationException::withMessages([
                    'version' => 'Only a draft plan version can be published.',
                ]);
            }

            $beforeValues = [
                'sellable_version_id' => $plan->versions()->whereNotNull('sellable_at')->value('id'),
            ];

            $plan->versions()
                ->whereNotNull('sellable_at')
                ->update(['sellable_at' => null]);

            $lockedVersion->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'sellable_at' => now(),
            ])->save();

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $actorUserId,
                'event_type' => 'plan_version.published',
                'subject_type' => PlanVersion::class,
                'subject_id' => $lockedVersion->getKey(),
                'before_values' => $beforeValues,
                'after_values' => [
                    'sellable_version_id' => $lockedVersion->getKey(),
                    'monthly_price_idr' => $lockedVersion->monthly_price_idr,
                    'yearly_price_idr' => $lockedVersion->yearly_price_idr,
                ],
                'reason' => $reason,
            ]);

            $lockedVersion->refresh();

            return $lockedVersion;
        });
    }

    private function validateDependencies(PlanVersion $planVersion): void
    {
        $moduleCodes = $planVersion->module_codes ?? [];
        $activeModuleCodes = PlatformModule::query()
            ->whereIn('code', $moduleCodes)
            ->where('is_enabled', true)
            ->pluck('code')
            ->all();

        if (count($activeModuleCodes) !== count(array_unique($moduleCodes))) {
            throw ValidationException::withMessages([
                'module_codes' => 'Every included module must exist and be enabled.',
            ]);
        }

        if (in_array('point_of_sales', $moduleCodes, true) && ! in_array('inventory', $moduleCodes, true)) {
            throw ValidationException::withMessages([
                'module_codes' => 'Point of Sales requires the Inventory module.',
            ]);
        }

        $entitlements = $planVersion->entitlements ?? [];
        $limitValues = $planVersion->limits ?? [];
        $features = PlatformFeature::query()
            ->with('module')
            ->whereIn('code', array_unique([...array_keys($entitlements), ...array_keys($limitValues)]))
            ->where('is_enabled', true)
            ->get()
            ->keyBy('code');

        foreach ($entitlements as $featureCode => $value) {
            $feature = $features->get($featureCode);
            $validValue = $feature !== null
                && in_array($feature->module?->code, $moduleCodes, true)
                && match ($feature->value_type) {
                    'boolean' => is_bool($value),
                    'integer' => is_int($value) && $value >= 0,
                    'text' => is_string($value),
                    default => false,
                };

            if (! $validValue) {
                throw ValidationException::withMessages([
                    'entitlements' => "The entitlement [{$featureCode}] is unknown, disabled, incompatible, or has an invalid value.",
                ]);
            }
        }

        foreach ($limitValues as $featureCode => $value) {
            $feature = $features->get($featureCode);

            if ($feature === null || $feature->value_type !== 'integer' || ! in_array($feature->module?->code, $moduleCodes, true)
                || (! is_int($value) && $value !== null) || (is_int($value) && $value < 0)) {
                throw ValidationException::withMessages([
                    'limits' => "The usage limit [{$featureCode}] is invalid. Use a non-negative integer or null for unlimited.",
                ]);
            }
        }

        if ($planVersion->monthly_price_idr === null && $planVersion->yearly_price_idr === null) {
            throw ValidationException::withMessages([
                'monthly_price_idr' => 'At least one billing interval must have a configured price.',
            ]);
        }
    }
}
