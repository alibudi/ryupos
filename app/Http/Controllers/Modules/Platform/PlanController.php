<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Platform\PublishPlanVersionRequest;
use App\Http\Requests\Modules\Platform\StorePlanVersionRequest;
use App\Http\Requests\Modules\Platform\UpdatePlanVersionRequest;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Platform\Models\PlatformFeature;
use App\Models\Modules\Platform\Models\PlatformModule;
use App\Modules\Platform\Actions\PublishPlanVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Plans/Index', [
            'plans' => Plan::query()
                ->with(['versions' => fn ($query) => $query->latest('version')])
                ->orderBy('name')
                ->get(),
            'modules' => PlatformModule::query()->where('is_enabled', true)->orderBy('name')->get(['code', 'name']),
            'features' => PlatformFeature::query()
                ->with('module:id,code,name')
                ->where('is_enabled', true)
                ->orderBy('code')
                ->get(['id', 'platform_module_id', 'code', 'name', 'value_type']),
        ]);
    }

    public function preview(PlanVersion $planVersion): Response
    {
        $planVersion->load('plan');
        $featureCodes = array_unique([
            ...array_keys($planVersion->entitlements ?? []),
            ...array_keys($planVersion->limits ?? []),
        ]);
        $features = PlatformFeature::query()->whereIn('code', $featureCodes)->pluck('name', 'code');
        $moduleNames = PlatformModule::query()->whereIn('code', $planVersion->module_codes ?? [])->pluck('name', 'code');

        return Inertia::render('platform/Plans/Preview', [
            'plan' => [
                'name' => $planVersion->display_name,
                'slug' => $planVersion->plan->slug,
                'version' => $planVersion->version,
                'description' => $planVersion->description,
                'monthlyPriceIdr' => $planVersion->monthly_price_idr,
                'yearlyPriceIdr' => $planVersion->yearly_price_idr,
                'modules' => collect($planVersion->module_codes ?? [])->map(fn (string $code): array => [
                    'code' => $code, 'name' => $moduleNames->get($code, $code),
                ])->values(),
                'entitlements' => collect($planVersion->entitlements ?? [])->map(fn (mixed $value, string $code): array => [
                    'code' => $code, 'name' => $features->get($code, $code), 'value' => $value,
                ])->values(),
                'limits' => collect($planVersion->limits ?? [])->map(fn (mixed $value, string $code): array => [
                    'code' => $code, 'name' => $features->get($code, $code), 'value' => $value,
                ])->values(),
                'trialDays' => $planVersion->trial_days,
                'isFeatured' => $planVersion->is_featured,
                'ctaLabel' => $planVersion->cta_label,
            ],
        ]);
    }

    public function store(StorePlanVersionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($data, $request): void {
            $plan = Plan::query()->create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'status' => 'active',
            ]);
            $planVersion = $plan->versions()->create(['version' => 1, ...$this->versionValues($data)]);

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'plan_version.created',
                'subject_type' => PlanVersion::class,
                'subject_id' => $planVersion->getKey(),
                'after_values' => $planVersion->only(['version', 'display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']),
            ]);
        });

        return to_route('platform.plans.index')->with('success', 'Draft plan created.');
    }

    public function update(UpdatePlanVersionRequest $request, Plan $plan): RedirectResponse
    {
        $data = $request->validated();
        $publishedVersion = $plan->versions()->where('status', 'published')->first();

        if ($publishedVersion !== null) {
            $draft = $plan->versions()->where('status', 'draft')->latest('version')->first();

            if ($draft === null) {
                return $this->createDraft($request, $plan, $data, (int) $publishedVersion->version + 1);
            }

            DB::transaction(function () use ($draft, $plan, $data, $request): void {
                $beforeValues = $draft->only(['display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']);
                $draft->fill($this->versionValues($data))->save();
                $plan->update(['name' => $data['name'], 'slug' => $data['slug']]);
                PlatformAuditEvent::query()->create([
                    'actor_user_id' => $request->user()->getKey(),
                    'event_type' => 'plan_version.updated',
                    'subject_type' => PlanVersion::class,
                    'subject_id' => $draft->getKey(),
                    'before_values' => $beforeValues,
                    'after_values' => $draft->only(['display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']),
                ]);
            });

            return to_route('platform.plans.index')->with('success', 'Draft plan updated.');
        }

        $draft = $plan->versions()->where('status', 'draft')->latest('version')->firstOrFail();
        $beforeValues = $draft->only(['display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']);
        $draft->fill($this->versionValues($data))->save();
        $plan->update(['name' => $data['name'], 'slug' => $data['slug']]);

        PlatformAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_type' => 'plan_version.updated',
            'subject_type' => PlanVersion::class,
            'subject_id' => $draft->getKey(),
            'before_values' => $beforeValues,
            'after_values' => $draft->only(['display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']),
        ]);

        return to_route('platform.plans.index')->with('success', 'Draft plan updated.');
    }

    public function publish(PublishPlanVersionRequest $request, PlanVersion $planVersion, PublishPlanVersion $publish): RedirectResponse
    {
        $publish->handle($planVersion, (int) $request->user()->getKey(), $request->validated('reason'));

        return to_route('platform.plans.index')->with('success', 'Plan version published.');
    }

    public function unpublish(PublishPlanVersionRequest $request, PlanVersion $planVersion): RedirectResponse
    {
        DB::transaction(function () use ($request, $planVersion): void {
            $lockedPlanVersion = PlanVersion::query()->lockForUpdate()->whereKey($planVersion->getKey())->firstOrFail();

            if ($lockedPlanVersion->sellable_at === null) {
                return;
            }

            $beforeValues = ['sellable_at' => $lockedPlanVersion->sellable_at->toIso8601String()];
            $lockedPlanVersion->forceFill(['sellable_at' => null])->save();
            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'plan_version.unpublished',
                'subject_type' => PlanVersion::class,
                'subject_id' => $lockedPlanVersion->getKey(),
                'before_values' => $beforeValues,
                'after_values' => ['sellable_at' => null],
                'reason' => $request->validated('reason'),
            ]);
        });

        return to_route('platform.plans.index')->with('success', 'Plan unpublished from public pricing.');
    }

    public function archive(PublishPlanVersionRequest $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan): void {
            $lockedPlan = Plan::query()->lockForUpdate()->whereKey($plan->getKey())->firstOrFail();
            $beforeValues = [
                'status' => $lockedPlan->status,
                'sellable_version_id' => $lockedPlan->versions()->whereNotNull('sellable_at')->value('id'),
            ];
            $lockedPlan->versions()->whereNotNull('sellable_at')->update(['sellable_at' => null]);
            $lockedPlan->update(['status' => 'archived']);

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'plan.archived',
                'subject_type' => Plan::class,
                'subject_id' => $lockedPlan->getKey(),
                'before_values' => $beforeValues,
                'after_values' => ['status' => 'archived', 'sellable_version_id' => null],
                'reason' => $request->validated('reason'),
            ]);
        });

        return to_route('platform.plans.index')->with('success', 'Plan diarsipkan.');
    }

    /** @param array<string, mixed> $data */
    private function createDraft(UpdatePlanVersionRequest $request, Plan $plan, array $data, int $version): RedirectResponse
    {
        $draft = $plan->versions()->create(['version' => $version, ...$this->versionValues($data)]);
        $plan->update(['name' => $data['name'], 'slug' => $data['slug']]);
        PlatformAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_type' => 'plan_version.created',
            'subject_type' => PlanVersion::class,
            'subject_id' => $draft->getKey(),
            'after_values' => $draft->only(['version', 'display_name', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements', 'limits']),
        ]);

        return to_route('platform.plans.index')->with('success', 'New draft version created.');
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function versionValues(array $data): array
    {
        return [
            'display_name' => $data['name'],
            'description' => $data['description'] ?? null,
            'monthly_price_idr' => $data['monthly_price_idr'] ?? null,
            'yearly_price_idr' => $data['yearly_price_idr'] ?? null,
            'module_codes' => $data['module_codes'],
            'entitlements' => $data['entitlements'],
            'limits' => $data['limits'],
            'trial_days' => $data['trial_days'],
            'sort_order' => $data['sort_order'],
            'is_featured' => $data['is_featured'],
            'cta_label' => $data['cta_label'],
        ];
    }
}
