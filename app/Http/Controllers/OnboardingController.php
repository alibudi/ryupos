<?php

namespace App\Http\Controllers;

use App\Core\Tenancy\Actions\OnboardTenantWorkspace;
use App\Core\Tenancy\Exceptions\OnboardingIdempotencyConflictException;
use App\Http\Requests\Onboarding\StoreTenantWorkspaceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('onboarding/Create');
    }

    public function store(
        StoreTenantWorkspaceRequest $request,
        OnboardTenantWorkspace $onboard,
    ): RedirectResponse|JsonResponse {
        $data = $request->validated();

        try {
            $result = $onboard->handle(
                actor: $request->user(),
                name: $data['name'],
                slug: $data['slug'],
                branchName: $data['branch_name'],
                branchCode: $data['branch_code'],
                idempotencyKey: $data['idempotency_key'],
            );
        } catch (OnboardingIdempotencyConflictException) {
            $message = 'Permintaan dengan kunci yang sama sudah digunakan untuk data workspace berbeda. Muat ulang halaman untuk membuat workspace baru.';

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 409);
            }

            return back()->withErrors(['idempotency_key' => $message]);
        }

        $billingUrl = route('tenant.billing.show', ['tenant' => $result['tenant']->slug]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'tenant' => [
                    'name' => $result['tenant']->name,
                    'slug' => $result['tenant']->slug,
                    'status' => $result['tenant']->status,
                ],
                'branch' => [
                    'name' => $result['branch']->name,
                    'code' => $result['branch']->code,
                    'slug' => $result['branch']->slug,
                    'status' => $result['branch']->status,
                ],
                'replayed' => $result['replayed'],
                'redirect_url' => $billingUrl,
            ], $result['replayed'] ? 200 : 201);
        }

        $notice = $result['replayed']
            ? 'Workspace Anda sudah dibuat sebelumnya. Lanjutkan proses langganan di halaman ini.'
            : 'Workspace berhasil dibuat dengan status menunggu aktivasi. Pilih paket langganan untuk melanjutkan.';

        return redirect()->to($billingUrl)->with('success', $notice);
    }
}
