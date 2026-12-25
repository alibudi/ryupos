<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\Platform\PublishPlanVersionRequest;
use App\Http\Requests\Modules\Platform\SaveLandingPageRequest;
use App\Models\Modules\Platform\Models\LandingPageVersion;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LandingPageController extends Controller
{
    public function preview(LandingPageVersion $landingPageVersion): Response
    {
        return Inertia::render('platform/LandingPage/Preview', ['content' => $landingPageVersion->content]);
    }

    public function edit(): Response
    {
        $draft = LandingPageVersion::query()->where('status', 'draft')->latest('version')->first();
        $current = LandingPageVersion::query()->where('is_current', true)->first();

        return Inertia::render('platform/LandingPage/Edit', [
            'draft' => $draft,
            'current' => $current,
            'defaults' => [
                'headline' => 'Kelola operasional toko dalam satu workspace.',
                'subheadline' => 'Pilih paket yang sesuai kebutuhan bisnis.',
                'cta_label' => 'Daftar',
                'cta_url' => route('register'),
                'faq' => [],
                'contact_email' => null,
            ],
        ]);
    }

    public function save(SaveLandingPageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $draft = LandingPageVersion::query()->where('status', 'draft')->latest('version')->first();
        $beforeValues = $draft?->content;
        $content = [
            'headline' => $data['headline'],
            'subheadline' => $data['subheadline'],
            'cta_label' => $data['cta_label'],
            'cta_url' => $data['cta_url'],
            'faq' => $data['faq'],
            'contact_email' => $data['contact_email'] ?? null,
        ];

        DB::transaction(function () use ($draft, $content, $beforeValues, $request): void {
            $landingPageVersion = $draft ?? LandingPageVersion::query()->create([
                'version' => ((int) LandingPageVersion::query()->max('version')) + 1,
                'status' => 'draft',
                'content' => $content,
            ]);

            if ($draft !== null) {
                $landingPageVersion->update(['content' => $content]);
            }

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'landing_page.draft_saved',
                'subject_type' => LandingPageVersion::class,
                'subject_id' => $landingPageVersion->getKey(),
                'before_values' => $beforeValues,
                'after_values' => $content,
            ]);
        });

        return to_route('platform.landing.edit')->with('success', 'Draft landing page tersimpan.');
    }

    public function publish(LandingPageVersion $landingPageVersion, PublishPlanVersionRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($landingPageVersion, $request): void {
            $lockedVersion = LandingPageVersion::query()->lockForUpdate()->whereKey($landingPageVersion->getKey())->firstOrFail();

            if ($lockedVersion->status !== 'draft') {
                abort(422, 'Hanya draft yang dapat diterbitkan.');
            }

            $beforeValues = LandingPageVersion::query()->where('is_current', true)->value('content');
            LandingPageVersion::query()->where('is_current', true)->update(['is_current' => false]);
            $lockedVersion->forceFill(['status' => 'published', 'is_current' => true, 'published_at' => now()])->save();

            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'landing_page.published',
                'subject_type' => LandingPageVersion::class,
                'subject_id' => $lockedVersion->getKey(),
                'before_values' => $beforeValues,
                'after_values' => $lockedVersion->content,
            ]);
        });

        return to_route('platform.landing.edit')->with('success', 'Landing page diterbitkan.');
    }
}
