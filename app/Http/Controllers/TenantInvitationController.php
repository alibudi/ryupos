<?php

namespace App\Http\Controllers;

use App\Core\Tenancy\Actions\AcceptTenantInvitation;
use App\Core\Tenancy\Actions\CreateTenantInvitation;
use App\Core\Tenancy\Actions\ResendTenantInvitation;
use App\Core\Tenancy\Actions\RevokeTenantInvitation;
use App\Core\Tenancy\Enums\TenantInvitationStatus;
use App\Core\Tenancy\TenantContext;
use App\Http\Requests\Tenancy\AcceptTenantInvitationRequest;
use App\Http\Requests\Tenancy\StoreTenantInvitationRequest;
use App\Models\Core\Authorization\Models\TenantRole;
use App\Models\Core\Organization\Models\Branch;
use App\Models\Core\Tenancy\Models\TenantInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TenantInvitationController extends Controller
{
    public function index(Request $request, TenantContext $context): Response|JsonResponse
    {
        Gate::authorize('viewAny', TenantInvitation::class);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,accepted,revoked,expired'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $statusFilter = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $invitations = TenantInvitation::query()
            ->where('tenant_id', $context->tenantId())
            ->with([
                'role:id,name,slug,scope',
                'branch:id,name,slug',
                'invitedByMembership.user:id,name',
            ])
            ->when($search !== '', fn ($query) => $query->where('email', 'like', '%'.Str::lower($search).'%'))
            ->when($statusFilter === 'pending', fn ($query) => $query
                ->where('status', TenantInvitationStatus::Pending->value)
                ->where('expires_at', '>', now()))
            ->when($statusFilter === 'expired', fn ($query) => $query
                ->where('status', TenantInvitationStatus::Pending->value)
                ->where('expires_at', '<=', now()))
            ->when(
                in_array($statusFilter, ['accepted', 'revoked'], true),
                fn ($query) => $query->where('status', $statusFilter),
            )
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (TenantInvitation $invitation): array => $this->present($invitation));

        if ($this->isApiJson($request)) {
            return response()->json(['invitations' => $invitations]);
        }

        $roles = TenantRole::query()
            ->where('tenant_id', $context->tenantId())
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->where('is_system', false)
                    ->orWhere('scope', '!=', 'tenant')
                    ->orWhere('slug', '!=', 'owner');
            })
            ->orderBy('scope')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'scope'])
            ->map(fn (TenantRole $role): array => [
                'id' => $role->getKey(),
                'name' => $role->name,
                'slug' => $role->slug,
                'scope' => $role->scope,
            ])
            ->values();

        $branches = Branch::query()
            ->where('tenant_id', $context->tenantId())
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'slug'])
            ->map(fn (Branch $branch): array => [
                'id' => $branch->getKey(),
                'name' => $branch->name,
                'code' => $branch->code,
                'slug' => $branch->slug,
            ])
            ->values();

        return Inertia::render('invitations/Index', [
            'tenant' => [
                'name' => $context->tenant()->name,
                'slug' => $context->tenant()->slug,
            ],
            'invitations' => $invitations,
            'filters' => [
                'status' => $statusFilter ?? '',
                'search' => $search,
            ],
            'roles' => $roles,
            'branches' => $branches,
        ]);
    }

    public function store(
        StoreTenantInvitationRequest $request,
        TenantContext $context,
        CreateTenantInvitation $createInvitation,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('create', TenantInvitation::class);

        $data = $request->validated();
        $result = $createInvitation->handle(
            context: $context,
            email: $data['email'],
            roleId: (int) $data['role_id'],
            branchId: isset($data['branch_id']) ? (int) $data['branch_id'] : null,
        );

        if ($this->isApiJson($request)) {
            return response()->json([
                'invitation' => $this->present($result['invitation']),
                'notification_dispatched' => true,
            ], 201);
        }

        return back()->with('success', "Undangan berhasil dibuat untuk {$result['invitation']->email}.");
    }

    public function resend(
        Request $request,
        TenantContext $context,
        ResendTenantInvitation $resendInvitation,
    ): RedirectResponse|JsonResponse {
        $invitation = $this->findScopedInvitation($context, (int) $request->route('invitation'));
        Gate::authorize('manage', $invitation);

        $result = $resendInvitation->handle($context, $invitation);

        if ($this->isApiJson($request)) {
            return response()->json([
                'invitation' => $this->present($result['invitation']),
                'notification_dispatched' => true,
            ]);
        }

        return back()->with('success', "Undangan untuk {$result['invitation']->email} telah dikirim ulang dengan token baru.");
    }

    public function revoke(
        Request $request,
        TenantContext $context,
        RevokeTenantInvitation $revokeInvitation,
    ): RedirectResponse|JsonResponse {
        $invitation = $this->findScopedInvitation($context, (int) $request->route('invitation'));
        Gate::authorize('manage', $invitation);

        $revoked = $revokeInvitation->handle($context, $invitation);
        $revoked->load(['role:id,name,slug,scope', 'branch:id,name,slug']);

        if ($this->isApiJson($request)) {
            return response()->json([
                'invitation' => $this->present($revoked),
            ]);
        }

        return back()->with('success', "Undangan untuk {$revoked->email} telah dibatalkan.");
    }

    public function showAccept(Request $request): Response
    {
        $rawToken = is_string($request->query('token')) ? trim($request->query('token')) : '';
        $user = $request->user();

        if ($rawToken === '' || strlen($rawToken) < 32) {
            return Inertia::render('invitations/Accept', [
                'state' => 'invalid',
                'token' => '',
                'invitation' => null,
            ]);
        }

        $tokenHash = hash('sha256', $rawToken);
        $invitation = TenantInvitation::query()
            ->with(['tenant:id,name,slug,status', 'role:id,name,scope,status', 'branch:id,name,status'])
            ->where('token_hash', $tokenHash)
            ->first();

        if ($invitation === null || ! hash_equals($invitation->token_hash, $tokenHash)) {
            return Inertia::render('invitations/Accept', [
                'state' => 'invalid',
                'token' => '',
                'invitation' => null,
            ]);
        }

        if ($invitation->status === TenantInvitationStatus::Accepted) {
            $state = 'accepted';
        } elseif ($invitation->status === TenantInvitationStatus::Revoked) {
            $state = 'revoked';
        } elseif ($invitation->expires_at->isPast()) {
            $state = 'expired';
        } elseif ($invitation->tenant === null || $invitation->tenant->status !== 'active') {
            $state = 'tenant_inactive';
        } elseif ($invitation->role === null || $invitation->role->status !== 'active'
            || ($invitation->role_scope === 'branch' && ($invitation->branch === null || $invitation->branch->status !== 'active'))
        ) {
            $state = 'role_or_branch_invalid';
        } elseif ($user === null) {
            $request->session()->put('url.intended', $request->fullUrl());
            $state = 'unauthenticated';
        } elseif (! $user->hasVerifiedEmail()) {
            $request->session()->put('url.intended', $request->fullUrl());
            $state = 'unverified';
        } elseif (! hash_equals($invitation->email, Str::lower(trim($user->email)))) {
            $state = 'email_mismatch';
        } else {
            $state = 'valid';
        }

        $summary = in_array($state, ['valid', 'unauthenticated', 'unverified', 'email_mismatch'], true) ? [
            'tenantName' => $invitation->tenant->name,
            'roleName' => $invitation->role->name,
            'roleScope' => $invitation->role_scope,
            'branchName' => $invitation->branch?->name,
            'expiresAt' => $invitation->expires_at->toIso8601String(),
        ] : null;

        return Inertia::render('invitations/Accept', [
            'state' => $state,
            'token' => $state === 'valid' ? $rawToken : '',
            'invitation' => $summary,
        ]);
    }

    public function accept(
        AcceptTenantInvitationRequest $request,
        AcceptTenantInvitation $acceptInvitation,
    ): RedirectResponse|JsonResponse {
        $result = $acceptInvitation->handle(
            user: $request->user(),
            rawToken: $request->validated('token'),
        );

        if ($this->isApiJson($request)) {
            return response()->json([
                'status' => 'accepted',
                'tenant' => [
                    'name' => $result['tenant']->name,
                    'slug' => $result['tenant']->slug,
                ],
                'branch' => $result['branch'] === null ? null : [
                    'name' => $result['branch']->name,
                    'slug' => $result['branch']->slug,
                ],
                'role_scope' => $result['invitation']->role_scope,
            ]);
        }

        $targetUrl = $result['branch'] !== null
            ? route('tenant.branches.dashboard', [
                'tenant' => $result['tenant']->slug,
                'branch' => $result['branch']->slug,
            ])
            : route('tenant.dashboard', ['tenant' => $result['tenant']->slug]);

        return redirect()->to($targetUrl)->with('success', "Selamat datang di {$result['tenant']->name}.");
    }

    private function isApiJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    private function findScopedInvitation(TenantContext $context, int $invitationId): TenantInvitation
    {
        return TenantInvitation::query()
            ->where('tenant_id', $context->tenantId())
            ->whereKey($invitationId)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(TenantInvitation $invitation): array
    {
        return [
            'id' => $invitation->getKey(),
            'email' => $invitation->email,
            'status' => $invitation->isExpired() ? 'expired' : $invitation->status->value,
            'role_scope' => $invitation->role_scope,
            'role' => $invitation->role === null ? null : [
                'id' => $invitation->role->getKey(),
                'name' => $invitation->role->name,
                'slug' => $invitation->role->slug,
                'scope' => $invitation->role->scope,
            ],
            'branch' => $invitation->branch === null ? null : [
                'id' => $invitation->branch->getKey(),
                'name' => $invitation->branch->name,
                'slug' => $invitation->branch->slug,
            ],
            'invited_by' => $invitation->invitedByMembership?->user?->name,
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
            'revoked_at' => $invitation->revoked_at?->toIso8601String(),
            'resent_at' => $invitation->resent_at?->toIso8601String(),
            'resent_count' => $invitation->resent_count,
            'created_at' => $invitation->created_at?->toIso8601String(),
        ];
    }
}
