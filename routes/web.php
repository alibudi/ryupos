<?php

use App\Core\Tenancy\TenantContext;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::prefix('app/{tenant}')
        ->name('tenant.')
        ->middleware(ResolveTenantContext::class)
        ->where(['tenant' => '[a-z0-9][a-z0-9-]*'])
        ->group(function () {
            Route::get('dashboard', function (TenantContext $context) {
                return Inertia::render('Dashboard', ['tenantContext' => $context->toArray()]);
            })->name('dashboard');

            Route::prefix('branches/{branch}')
                ->name('branches.')
                ->middleware(ResolveBranchContext::class)
                ->where(['branch' => '[a-z0-9][a-z0-9-]*'])
                ->group(function () {
                    Route::get('dashboard', function (TenantContext $context) {
                        return Inertia::render('Dashboard', ['tenantContext' => $context->toArray()]);
                    })->name('dashboard');
                });
        });
});

require __DIR__.'/settings.php';
