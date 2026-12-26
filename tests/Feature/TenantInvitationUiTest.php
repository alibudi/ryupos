<?php

use App\Core\Tenancy\Actions\CreateTenantInvitation;
use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\Actions\RevokeTenantInvitation;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

function createInvitationUiWorkspace(string $slug = 'inv-ui'): array
{
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $ws = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: 'UI Workspace '.$slug,
        slug: $slug,
        branchName: 'Cabang Utama',
        branchCode: 'UI-01',
        idempotencyKey: 'ui-ws-'.$slug.'-'.uniqid(),
    );
    $ws['tenant']->forceFill(['status' => 'active'])->save();

    $cashierRole = TenantRole::factory()->for($ws['tenant'])->branchScoped()->create([
        'name' => 'Cashier',
        'slug' => 'cashier',
        'status' => 'active',
    ]);
    $posRead = Permission::query()->where('code', 'pos.read')->where('scope', 'branch')->firstOrFail();
    $dashRead = Permission::query()->where('code', 'dashboard.read')->where('scope', 'branch')->firstOrFail();
    $cashierRole->permissions()->attach([
        $posRead->getKey() => ['tenant_id' => $ws['tenant']->getKey(), 'role_scope' => 'branch'],
        $dashRead->getKey() => ['tenant_id' => $ws['tenant']->getKey(), 'role_scope' => 'branch'],
    ]);

    $context = app(TenantContext::class);
    $context->resolveTenant($ws['tenant']->fresh(), $ws['membership'], $owner);

    return [
        'owner' => $owner,
        'tenant' => $ws['tenant']->fresh(),
        'branch' => $ws['branch'],
        'membership' => $ws['membership'],
        'cashierRole' => $cashierRole,
        'context' => $context,
    ];
}

test('authorized owner sees Undangan tim menu and Inertia invitation list excludes raw token and token_hash', function () {
    Notification::fake();
    $wsA = createInvitationUiWorkspace('ui-a');
    $wsB = createInvitationUiWorkspace('ui-b');

    $wsA['context']->resolveTenant($wsA['tenant'], $wsA['membership'], $wsA['owner']);
    app(CreateTenantInvitation::class)->handle($wsA['context'], 'alpha@example.com', $wsA['cashierRole']->getKey(), $wsA['branch']->getKey());

    $wsB['context']->resolveTenant($wsB['tenant'], $wsB['membership'], $wsB['owner']);
    app(CreateTenantInvitation::class)->handle($wsB['context'], 'beta@example.com', $wsB['cashierRole']->getKey(), $wsB['branch']->getKey());

    $this->actingAs($wsA['owner'])
        ->get(route('tenant.invitations.index', ['tenant' => $wsA['tenant']->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('invitations/Index')
            ->where('tenant.slug', $wsA['tenant']->slug)
            ->has('invitations.data', 1)
            ->where('invitations.data.0.email', 'alpha@example.com')
            ->missing('invitations.data.0.token_hash')
            ->missing('invitations.data.0.raw_token')
            ->where('navigation.groups', fn ($groups): bool => collect($groups)
                ->flatMap(fn ($group) => $group['items'])
                ->pluck('iconKey')
                ->contains('invitations'))
            ->where('roles', fn ($roles): bool => ! collect($roles)->contains(fn ($r) => $r['slug'] === 'owner' && $r['scope'] === 'tenant')));
});

test('cashier without invitation permission does not see Undangan tim menu and receives 403', function () {
    $ws = createInvitationUiWorkspace('ui-cashier');
    $cashier = User::factory()->create(['email_verified_at' => now()]);
    $membership = TenantMembership::factory()->for($ws['tenant'])->for($cashier)->create(['status' => 'active']);
    BranchRoleAssignment::factory()->create([
        'tenant_id' => $ws['tenant']->getKey(),
        'tenant_membership_id' => $membership->getKey(),
        'branch_id' => $ws['branch']->getKey(),
        'tenant_role_id' => $ws['cashierRole']->getKey(),
    ]);

    $this->actingAs($cashier)
        ->get(route('tenant.branches.dashboard', ['tenant' => $ws['tenant']->slug, 'branch' => $ws['branch']->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('navigation.groups.0.items', fn ($items): bool => ! collect($items)->pluck('iconKey')->contains('invitations')));

    $this->actingAs($cashier)
        ->get(route('tenant.invitations.index', ['tenant' => $ws['tenant']->slug]))
        ->assertForbidden();
});

test('owner can create, resend, and revoke invitations via Inertia routes and filter list by status', function () {
    Notification::fake();
    $ws = createInvitationUiWorkspace('ui-crud');

    $this->actingAs($ws['owner'])
        ->post(route('tenant.invitations.store', ['tenant' => $ws['tenant']->slug]), [
            'email' => 'team.member@example.com',
            'role_id' => $ws['cashierRole']->getKey(),
            'branch_id' => $ws['branch']->getKey(),
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $invitation = TenantInvitation::query()->where('tenant_id', $ws['tenant']->getKey())->firstOrFail();

    $this->actingAs($ws['owner'])
        ->post(route('tenant.invitations.resend', ['tenant' => $ws['tenant']->slug, 'invitation' => $invitation->getKey()]))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($invitation->fresh()->resent_count)->toBe(1);

    $this->actingAs($ws['owner'])
        ->post(route('tenant.invitations.revoke', ['tenant' => $ws['tenant']->slug, 'invitation' => $invitation->getKey()]))
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($ws['owner'])
        ->get(route('tenant.invitations.index', ['tenant' => $ws['tenant']->slug, 'status' => 'revoked']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('invitations.data', 1)
            ->where('invitations.data.0.status', 'revoked'));

    $this->actingAs($ws['owner'])
        ->get(route('tenant.invitations.index', ['tenant' => $ws['tenant']->slug, 'status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('invitations.data', 0));
});

test('acceptance page handles unauthenticated, unverified, email_mismatch, valid, accepted, revoked, expired, and invalid states', function () {
    Notification::fake();
    $ws = createInvitationUiWorkspace('ui-accept');
    $invitee = User::factory()->create(['email' => 'join@example.com', 'email_verified_at' => now()]);
    $unverified = User::factory()->unverified()->create(['email' => 'join2@example.com']);
    $wrongUser = User::factory()->create(['email' => 'wrong@example.com', 'email_verified_at' => now()]);

    $created = app(CreateTenantInvitation::class)->handle($ws['context'], 'join@example.com', $ws['cashierRole']->getKey(), $ws['branch']->getKey());
    $created2 = app(CreateTenantInvitation::class)->handle($ws['context'], 'join2@example.com', $ws['cashierRole']->getKey(), $ws['branch']->getKey());

    // Invalid token
    $this->get(route('invitations.accept.show', ['token' => 'short']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('invitations/Accept')->where('state', 'invalid')->where('token', ''));

    // Guest preserves intended URL
    $guestUrl = route('invitations.accept.show', ['token' => $created['raw_token']]);
    $this->get($guestUrl)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('invitations/Accept')->where('state', 'unauthenticated')->where('token', ''))
        ->assertSessionHas('url.intended', $guestUrl);

    // Unverified matching user
    $this->actingAs($unverified)
        ->get(route('invitations.accept.show', ['token' => $created2['raw_token']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'unverified')->where('token', ''));

    // Wrong email user
    $this->actingAs($wrongUser)
        ->get($guestUrl)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'email_mismatch')->where('token', ''));

    // Valid verified invitee sees accept button and submits acceptance
    $this->actingAs($invitee)
        ->get($guestUrl)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'valid')->where('token', $created['raw_token']));

    $this->actingAs($invitee)
        ->post(route('invitations.accept'), ['token' => $created['raw_token']])
        ->assertRedirect(route('tenant.branches.dashboard', ['tenant' => $ws['tenant']->slug, 'branch' => $ws['branch']->slug]));

    // Re-visiting shows accepted
    $this->actingAs($invitee)
        ->get($guestUrl)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'accepted')->where('token', ''));

    // Expired
    $created2['invitation']->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->get(route('invitations.accept.show', ['token' => $created2['raw_token']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'expired'));

    // Revoked
    $created2['invitation']->forceFill(['expires_at' => now()->addDays(7)])->save();
    $ws['context']->resolveTenant($ws['tenant'], $ws['membership'], $ws['owner']);
    app(RevokeTenantInvitation::class)->handle($ws['context'], $created2['invitation']);
    $this->get(route('invitations.accept.show', ['token' => $created2['raw_token']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('state', 'revoked'));
});
