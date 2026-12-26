<?php

use App\Core\Tenancy\Actions\AcceptTenantInvitation;
use App\Core\Tenancy\Actions\CreateTenantInvitation;
use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\Actions\ResendTenantInvitation;
use App\Core\Tenancy\Actions\RevokeTenantInvitation;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Core\Tenancy\TenantContext;
use App\Models\Core\Authorization\Models\BranchRoleAssignment;
use App\Models\Core\Authorization\Models\Permission;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use App\Models\Core\Tenancy\Models\TenantMembership;
use App\Models\User;
use App\Notifications\TenantInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

function createActiveInvitationWorkspace(string $slug = 'invite-cafe'): array
{
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $workspace = app(OnboardTenantWorkspace::class)->handle(
        actor: $owner,
        name: ucfirst($slug),
        slug: $slug,
        branchName: 'Cabang Utama',
        branchCode: 'INV-01',
        idempotencyKey: 'inv-ws-'.$slug.'-'.uniqid(),
    );
    $workspace['tenant']->forceFill(['status' => 'active'])->save();

    $cashierRole = TenantRole::factory()->for($workspace['tenant'])->branchScoped()->create([
        'name' => 'Cashier',
        'slug' => 'cashier',
        'status' => 'active',
    ]);
    foreach (['dashboard.read', 'pos.read', 'pos.checkout'] as $code) {
        $perm = Permission::query()->where('code', $code)->where('scope', 'branch')->firstOrFail();
        $cashierRole->permissions()->attach($perm->getKey(), [
            'tenant_id' => $workspace['tenant']->getKey(),
            'role_scope' => 'branch',
        ]);
    }

    $context = app(TenantContext::class);
    $context->resolveTenant($workspace['tenant']->fresh(), $workspace['membership'], $owner);

    return [
        'owner' => $owner,
        'tenant' => $workspace['tenant']->fresh(),
        'branch' => $workspace['branch'],
        'membership' => $workspace['membership'],
        'cashierRole' => $cashierRole,
        'context' => $context,
    ];
}

test('authorized owner can invite a new employee, token is hashed only, and notification is dispatched without exposing raw token', function () {
    Notification::fake();
    $ws = createActiveInvitationWorkspace('invite-create');

    $response = $this->actingAs($ws['owner'])
        ->postJson(route('tenant.invitations.store', ['tenant' => $ws['tenant']->slug]), [
            'email' => '  New.Cashier@Example.COM  ',
            'role_id' => $ws['cashierRole']->getKey(),
            'branch_id' => $ws['branch']->getKey(),
        ])
        ->assertCreated()
        ->assertJsonPath('invitation.email', 'new.cashier@example.com')
        ->assertJsonPath('invitation.status', 'pending')
        ->assertJsonPath('notification_dispatched', true)
        ->assertJsonMissingPath('invitation.token_hash')
        ->assertJsonMissingPath('raw_token');

    $invitation = TenantInvitation::query()->where('id', $response->json('invitation.id'))->firstOrFail();

    expect($invitation->email)->toBe('new.cashier@example.com')
        ->and(strlen($invitation->token_hash))->toBe(64)
        ->and($invitation->toArray())->not->toHaveKey('token_hash');

    Notification::assertSentOnDemand(
        TenantInvitationNotification::class,
        fn (TenantInvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'new.cashier@example.com'
            && $notification->tenantName === $ws['tenant']->name
            && $notification->branchName === $ws['branch']->name,
    );
});

test('verified invitee accepts branch invitation atomically and gains only intended access', function () {
    Notification::fake();
    $ws = createActiveInvitationWorkspace('invite-accept');
    $invitee = User::factory()->create(['email' => 'staff@example.com', 'email_verified_at' => now()]);

    $created = app(CreateTenantInvitation::class)->handle(
        context: $ws['context'],
        email: 'STAFF@example.com',
        roleId: $ws['cashierRole']->getKey(),
        branchId: $ws['branch']->getKey(),
    );

    $this->actingAs($invitee)
        ->postJson(route('invitations.accept'), ['token' => $created['raw_token']])
        ->assertOk()
        ->assertJsonPath('status', 'accepted')
        ->assertJsonPath('tenant.slug', $ws['tenant']->slug)
        ->assertJsonPath('branch.slug', $ws['branch']->slug);

    $membership = TenantMembership::query()
        ->where('tenant_id', $ws['tenant']->getKey())
        ->where('user_id', $invitee->getKey())
        ->firstOrFail();

    expect($membership->status)->toBe('active')
        ->and(BranchRoleAssignment::query()
            ->where('tenant_id', $ws['tenant']->getKey())
            ->where('tenant_membership_id', $membership->getKey())
            ->where('branch_id', $ws['branch']->getKey())
            ->where('tenant_role_id', $ws['cashierRole']->getKey())
            ->exists())->toBeTrue()
        ->and($created['invitation']->fresh()->status)->toBe(TenantInvitationStatus::Accepted)
        ->and($created['invitation']->fresh()->accepted_by_user_id)->toBe($invitee->getKey());

    // Replay acceptance must fail
    $this->actingAs($invitee)
        ->postJson(route('invitations.accept'), ['token' => $created['raw_token']])
        ->assertStatus(422);
});

test('wrong user, unverified user, expired token, revoked token, and invalid token cannot accept invitation', function () {
    Notification::fake();
    $ws = createActiveInvitationWorkspace('invite-rejects');
    $wrongUser = User::factory()->create(['email' => 'other@example.com', 'email_verified_at' => now()]);
    $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.com']);

    $created = app(CreateTenantInvitation::class)->handle(
        context: $ws['context'],
        email: 'unverified@example.com',
        roleId: $ws['cashierRole']->getKey(),
        branchId: $ws['branch']->getKey(),
    );

    // Wrong email user
    expect(fn () => app(AcceptTenantInvitation::class)->handle($wrongUser, $created['raw_token']))
        ->toThrow(AuthorizationException::class);

    // Unverified matching user
    expect(fn () => app(AcceptTenantInvitation::class)->handle($unverified, $created['raw_token']))
        ->toThrow(AuthorizationException::class);

    // Invalid token
    expect(fn () => app(AcceptTenantInvitation::class)->handle($wrongUser, str_repeat('a', 64)))
        ->toThrow(ValidationException::class);

    // Expired invitation
    $unverified->forceFill(['email_verified_at' => now()])->save();
    $created['invitation']->forceFill(['expires_at' => now()->subMinute()])->save();
    expect(fn () => app(AcceptTenantInvitation::class)->handle($unverified, $created['raw_token']))
        ->toThrow(ValidationException::class);

    // Revoked invitation
    $created['invitation']->forceFill(['expires_at' => now()->addDays(7)])->save();
    app(RevokeTenantInvitation::class)->handle($ws['context'], $created['invitation']);
    expect(fn () => app(AcceptTenantInvitation::class)->handle($unverified, $created['raw_token']))
        ->toThrow(ValidationException::class);
});

test('resend rotates token and invalidates the previous token without reactivating revoked invitations', function () {
    Notification::fake();
    $ws = createActiveInvitationWorkspace('invite-resend');
    $invitee = User::factory()->create(['email' => 'rotate@example.com', 'email_verified_at' => now()]);

    $created = app(CreateTenantInvitation::class)->handle(
        context: $ws['context'],
        email: 'rotate@example.com',
        roleId: $ws['cashierRole']->getKey(),
        branchId: $ws['branch']->getKey(),
    );

    $resent = app(ResendTenantInvitation::class)->handle($ws['context'], $created['invitation']);

    expect($resent['raw_token'])->not->toBe($created['raw_token'])
        ->and($resent['invitation']->resent_count)->toBe(1);

    // Old token must fail
    expect(fn () => app(AcceptTenantInvitation::class)->handle($invitee, $created['raw_token']))
        ->toThrow(ValidationException::class);

    // New token succeeds
    $accepted = app(AcceptTenantInvitation::class)->handle($invitee, $resent['raw_token']);
    expect($accepted['invitation']->status)->toBe(TenantInvitationStatus::Accepted);

    // Cannot resend accepted invitation
    expect(fn () => app(ResendTenantInvitation::class)->handle($ws['context'], $accepted['invitation']))
        ->toThrow(ValidationException::class);
});

test('cross-tenant roles, cross-tenant branches, protected owner role, duplicate pending invite, and suspended membership are rejected', function () {
    Notification::fake();
    $wsA = createActiveInvitationWorkspace('invite-tenant-a');
    $wsB = createActiveInvitationWorkspace('invite-tenant-b');

    // Switch active context explicitly back to Tenant A before testing Tenant A rules
    $wsA['context']->resolveTenant($wsA['tenant'], $wsA['membership'], $wsA['owner']);

    // Cross-tenant role rejected
    expect(fn () => app(CreateTenantInvitation::class)->handle(
        context: $wsA['context'],
        email: 'cross@example.com',
        roleId: $wsB['cashierRole']->getKey(),
        branchId: $wsA['branch']->getKey(),
    ))->toThrow(ValidationException::class);

    // Cross-tenant branch rejected
    expect(fn () => app(CreateTenantInvitation::class)->handle(
        context: $wsA['context'],
        email: 'cross@example.com',
        roleId: $wsA['cashierRole']->getKey(),
        branchId: $wsB['branch']->getKey(),
    ))->toThrow(ValidationException::class);

    // Protected system owner role rejected
    $ownerRole = TenantRole::query()
        ->where('tenant_id', $wsA['tenant']->getKey())
        ->where('scope', 'tenant')
        ->where('slug', 'owner')
        ->firstOrFail();

    expect(fn () => app(CreateTenantInvitation::class)->handle(
        context: $wsA['context'],
        email: 'owner-esc@example.com',
        roleId: $ownerRole->getKey(),
    ))->toThrow(AuthorizationException::class);

    // Switch active context explicitly back to Tenant A before testing Tenant A rules
    $wsA['context']->resolveTenant($wsA['tenant'], $wsA['membership'], $wsA['owner']);

    // Duplicate pending invitation rejected
    $first = app(CreateTenantInvitation::class)->handle(
        context: $wsA['context'],
        email: 'dup@example.com',
        roleId: $wsA['cashierRole']->getKey(),
        branchId: $wsA['branch']->getKey(),
    );

    expect(fn () => app(CreateTenantInvitation::class)->handle(
        context: $wsA['context'],
        email: 'dup@example.com',
        roleId: $wsA['cashierRole']->getKey(),
        branchId: $wsA['branch']->getKey(),
    ))->toThrow(ValidationException::class);

    // Suspended existing membership must NOT be silently reactivated
    $suspendedUser = User::factory()->create(['email' => 'dup@example.com', 'email_verified_at' => now()]);
    TenantMembership::factory()->for($wsA['tenant'])->for($suspendedUser)->create(['status' => 'suspended']);

    expect(fn () => app(AcceptTenantInvitation::class)->handle($suspendedUser, $first['raw_token']))
        ->toThrow(ValidationException::class);

    expect(TenantMembership::query()
        ->where('tenant_id', $wsA['tenant']->getKey())
        ->where('user_id', $suspendedUser->getKey())
        ->value('status'))->toBe('suspended');
});

test('tenant A cannot list or revoke tenant B invitations and unauthorized member is denied', function () {
    Notification::fake();
    $wsA = createActiveInvitationWorkspace('iso-a');
    $wsB = createActiveInvitationWorkspace('iso-b');

    $invB = app(CreateTenantInvitation::class)->handle(
        context: $wsB['context'],
        email: 'b-staff@example.com',
        roleId: $wsB['cashierRole']->getKey(),
        branchId: $wsB['branch']->getKey(),
    );

    $this->actingAs($wsA['owner'])
        ->postJson(route('tenant.invitations.revoke', [
            'tenant' => $wsA['tenant']->slug,
            'invitation' => $invB['invitation']->getKey(),
        ]))
        ->assertNotFound();

    // Non-privileged active member in Tenant A denied
    $plainUser = User::factory()->create(['email_verified_at' => now()]);
    TenantMembership::factory()->for($wsA['tenant'])->for($plainUser)->create(['status' => 'active']);

    $this->actingAs($plainUser)
        ->getJson(route('tenant.invitations.index', ['tenant' => $wsA['tenant']->slug]))
        ->assertForbidden();
});
