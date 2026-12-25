<?php

use App\Models\Modules\Platform\Models\LandingPageVersion;
use App\Models\Modules\Platform\Models\Plan;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformAdministrator;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use App\Models\User;
use App\Modules\Platform\Actions\PublishPlanVersion;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});

function createPlatformPlan(string $slug, array $overrides = []): PlanVersion
{
    $plan = Plan::query()->create(['name' => ucfirst($slug), 'slug' => $slug, 'status' => 'active']);

    return $plan->versions()->create(array_merge([
        'version' => 1,
        'status' => 'draft',
        'display_name' => ucfirst($slug),
        'description' => 'Plan description',
        'monthly_price_idr' => 100000,
        'yearly_price_idr' => null,
        'module_codes' => ['inventory', 'point_of_sales'],
        'entitlements' => ['inventory.basic' => true, 'point_of_sales.checkout' => true],
        'limits' => ['inventory.outlets_limit' => 1, 'inventory.users_limit' => 3, 'inventory.warehouses_limit' => 1],
        'trial_days' => 0,
        'sort_order' => 0,
        'is_featured' => false,
        'cta_label' => 'Pilih paket',
    ], $overrides));
}

function makePlatformAdministrator(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    PlatformAdministrator::query()->create(['user_id' => $user->getKey()]);

    return $user;
}

test('public pricing only includes a sellable published version', function () {
    $sellable = createPlatformPlan('sellable', ['status' => 'published', 'published_at' => now(), 'sellable_at' => now()]);
    createPlatformPlan('draft');

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Welcome')
            ->has('plans', 1)
            ->where('plans.0.id', $sellable->getKey())
            ->where('plans.0.monthlyPriceIdr', 100000));
});

test('platform plan routes deny authenticated users without platform access', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->get(route('platform.plans.index'))->assertForbidden();
});

test('publishing validates module dependencies and leaves the draft unchanged on failure', function () {
    $planVersion = createPlatformPlan('invalid', [
        'module_codes' => ['point_of_sales'],
        'entitlements' => ['point_of_sales.checkout' => true],
        'limits' => [],
    ]);

    expect(fn () => app(PublishPlanVersion::class)->handle($planVersion, 10))
        ->toThrow(ValidationException::class);

    expect($planVersion->fresh()->status)->toBe('draft')
        ->and($planVersion->fresh()->sellable_at)->toBeNull();
});

test('publishing a plan version replaces the current public version and records an audit event', function () {
    $administrator = makePlatformAdministrator();
    $oldVersion = createPlatformPlan('starter', ['status' => 'published', 'published_at' => now(), 'sellable_at' => now()]);
    $newVersion = $oldVersion->plan->versions()->create([
        ...$oldVersion->only([
            'display_name', 'description', 'monthly_price_idr', 'yearly_price_idr', 'module_codes', 'entitlements',
            'limits', 'trial_days', 'sort_order', 'is_featured', 'cta_label',
        ]),
        'version' => 2,
    ]);

    app(PublishPlanVersion::class)->handle($newVersion, (int) $administrator->getKey(), 'Harga baru');

    expect($newVersion->fresh()->status)->toBe('published')
        ->and($newVersion->fresh()->sellable_at)->not->toBeNull()
        ->and($oldVersion->fresh()->sellable_at)->toBeNull()
        ->and(PlatformAuditEvent::query()->where('event_type', 'plan_version.published')->count())->toBe(1);
});

test('platform landing draft is saved, published, audited, and served publicly', function () {
    $administrator = makePlatformAdministrator();
    $content = [
        'headline' => 'Kelola bisnis dari satu tempat',
        'subheadline' => 'Paket untuk operasional harian.',
        'cta_label' => 'Mulai sekarang',
        'cta_url' => route('register'),
        'faq' => [['question' => 'Ada trial?', 'answer' => 'Ya, sesuai paket.']],
        'contact_email' => 'support@example.test',
    ];

    $this->actingAs($administrator)
        ->put(route('platform.landing.save'), $content)
        ->assertRedirect(route('platform.landing.edit'));

    $draft = LandingPageVersion::query()->where('status', 'draft')->firstOrFail();
    expect($draft->content['headline'])->toBe($content['headline']);

    $this->actingAs($administrator)
        ->post(route('platform.landing.publish', $draft), ['reason' => 'Approved landing copy'])
        ->assertRedirect(route('platform.landing.edit'));

    expect($draft->fresh()->status)->toBe('published')
        ->and($draft->fresh()->is_current)->toBeTrue()
        ->and(PlatformAuditEvent::query()->where('event_type', 'landing_page.published')->count())->toBe(1);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Welcome')
            ->where('landingContent.headline', $content['headline']));
});
