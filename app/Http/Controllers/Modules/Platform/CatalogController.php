<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\Modules\Platform\Models\PlatformFeature;
use App\Models\Modules\Platform\Models\PlatformModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Catalog/Index', [
            'modules' => PlatformModule::query()->with('features')->orderBy('name')->get(),
        ]);
    }

    public function storeModule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'alpha_dash:ascii', 'unique:platform_modules,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $module = PlatformModule::query()->create([...$data, 'is_enabled' => true]);
            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'platform_module.created',
                'subject_type' => PlatformModule::class,
                'subject_id' => $module->getKey(),
                'after_values' => $module->only(['code', 'name', 'description', 'is_enabled']),
            ]);
        });

        return to_route('platform.catalog.index')->with('success', 'Modul dibuat.');
    }

    public function updateModule(Request $request, PlatformModule $platformModule): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_enabled' => ['required', 'boolean'],
        ]);

        if (! $data['is_enabled'] && PlanVersion::query()->whereNotNull('sellable_at')->get()->contains(
            fn (PlanVersion $version): bool => in_array($platformModule->code, $version->module_codes ?? [], true),
        )) {
            return back()->withErrors(['is_enabled' => 'Unpublish paket aktif yang menggunakan modul ini sebelum menonaktifkannya.']);
        }

        $beforeValues = $platformModule->only(['name', 'description', 'is_enabled']);
        $platformModule->fill($data)->save();
        PlatformAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_type' => 'platform_module.updated',
            'subject_type' => PlatformModule::class,
            'subject_id' => $platformModule->getKey(),
            'before_values' => $beforeValues,
            'after_values' => $platformModule->only(['name', 'description', 'is_enabled']),
        ]);

        return to_route('platform.catalog.index')->with('success', 'Modul diperbarui.');
    }

    public function storeFeature(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'platform_module_id' => ['required', 'integer', 'exists:platform_modules,id'],
            'code' => ['required', 'string', 'max:100', 'alpha_dash:ascii', 'unique:platform_features,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'value_type' => ['required', 'in:boolean,integer,text'],
        ]);

        $feature = PlatformFeature::query()->create([...$data, 'is_enabled' => true]);
        PlatformAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_type' => 'platform_feature.created',
            'subject_type' => PlatformFeature::class,
            'subject_id' => $feature->getKey(),
            'after_values' => $feature->only(['platform_module_id', 'code', 'name', 'description', 'value_type', 'is_enabled']),
        ]);

        return to_route('platform.catalog.index')->with('success', 'Fitur dibuat.');
    }

    public function updateFeature(Request $request, PlatformFeature $platformFeature): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_enabled' => ['required', 'boolean'],
        ]);

        if (! $data['is_enabled'] && PlanVersion::query()->whereNotNull('sellable_at')->get()->contains(
            fn (PlanVersion $version): bool => array_key_exists($platformFeature->code, $version->entitlements ?? [])
                || array_key_exists($platformFeature->code, $version->limits ?? []),
        )) {
            return back()->withErrors(['is_enabled' => 'Unpublish paket aktif yang menggunakan fitur ini sebelum menonaktifkannya.']);
        }

        $beforeValues = $platformFeature->only(['name', 'description', 'is_enabled']);
        $platformFeature->fill($data)->save();
        PlatformAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_type' => 'platform_feature.updated',
            'subject_type' => PlatformFeature::class,
            'subject_id' => $platformFeature->getKey(),
            'before_values' => $beforeValues,
            'after_values' => $platformFeature->only(['name', 'description', 'is_enabled']),
        ]);

        return to_route('platform.catalog.index')->with('success', 'Fitur diperbarui.');
    }
}
