<?php

namespace App\Http\Controllers\Modules\Platform;

use App\Http\Controllers\Controller;
use App\Models\Core\Tenancy\Models\Tenant;
use App\Models\Modules\Platform\Models\PlatformAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(): Response
    {
        $tenants = Tenant::query()
            ->with(['memberships' => fn ($query) => $query->where('status', 'active')->with(['user:id,name,email', 'tenantRoleAssignments.role'])])
            ->latest('id')
            ->paginate(30)
            ->through(fn (Tenant $tenant): array => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'createdAt' => $tenant->created_at?->toIso8601String(),
                'owners' => $tenant->memberships
                    ->filter(fn ($membership): bool => $membership->tenantRoleAssignments->contains(fn ($assignment): bool => $assignment->role?->slug === 'owner'))
                    ->map(fn ($membership): array => ['name' => $membership->user?->name, 'email' => $membership->user?->email])
                    ->values(),
            ]);

        return Inertia::render('platform/Tenants/Index', ['tenants' => $tenants]);
    }

    public function updateStatus(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $tenant, $data): void {
            $lockedTenant = Tenant::query()->lockForUpdate()->whereKey($tenant->getKey())->firstOrFail();
            $beforeStatus = $lockedTenant->status;
            $lockedTenant->update(['status' => $data['status']]);
            PlatformAuditEvent::query()->create([
                'actor_user_id' => $request->user()->getKey(),
                'event_type' => 'tenant.status_changed',
                'subject_type' => Tenant::class,
                'subject_id' => $lockedTenant->getKey(),
                'before_values' => ['status' => $beforeStatus],
                'after_values' => ['status' => $lockedTenant->status],
                'reason' => $data['reason'],
            ]);
        });

        return to_route('platform.tenants.index')->with('success', 'Status tenant diperbarui.');
    }
}
