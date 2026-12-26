<?php

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Modules\Inventory\InventoryControlController;
use App\Http\Controllers\Modules\Inventory\InventoryController;
use App\Http\Controllers\Modules\Inventory\InventoryDashboardController;
use App\Http\Controllers\Modules\Inventory\InventoryReportController;
use App\Http\Controllers\Modules\Inventory\InventoryThresholdController;
use App\Http\Controllers\Modules\Inventory\ProductController;
use App\Http\Controllers\Modules\Inventory\ProductImportController;
use App\Http\Controllers\Modules\Inventory\StockDocumentController;
use App\Http\Controllers\Modules\Inventory\StockTransferController;
use App\Http\Controllers\Modules\Inventory\WarehouseController;
use App\Http\Controllers\Modules\Inventory\WarehouseUserAssignmentController;
use App\Http\Controllers\Modules\Platform\AuditController;
use App\Http\Controllers\Modules\Platform\CatalogController;
use App\Http\Controllers\Modules\Platform\DashboardController;
use App\Http\Controllers\Modules\Platform\LandingPageController;
use App\Http\Controllers\Modules\Platform\PlanController;
use App\Http\Controllers\Modules\Platform\TenantController;
use App\Http\Controllers\Modules\PointOfSales\PosCashMovementController;
use App\Http\Controllers\Modules\PointOfSales\PosController;
use App\Http\Controllers\Modules\PointOfSales\PosReportController;
use App\Http\Controllers\Modules\PointOfSales\PosShiftController;
use App\Http\Controllers\Modules\PointOfSales\SaleReturnController;
use App\Http\Controllers\Modules\Subscription\InvoiceController;
use App\Http\Controllers\Modules\Subscription\PaymentWebhookController;
use App\Http\Controllers\Modules\Subscription\SubscriptionController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\TenantInvitationController;
use App\Http\Middleware\RequirePlatformAdministratorMfa;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Modules\Platform\Models\LandingPageVersion;
use App\Models\Modules\Platform\Models\PlanVersion;
use App\Models\Modules\Platform\Models\PlatformFeature;
use App\Models\Modules\Platform\Models\PlatformModule;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $publishedVersions = PlanVersion::query()
        ->with('plan:id,name,slug')
        ->whereNotNull('sellable_at')
        ->whereHas('plan', fn ($query) => $query->where('status', 'active'))
        ->orderBy('sort_order')
        ->get([
            'id', 'plan_id', 'version', 'display_name', 'description', 'monthly_price_idr', 'yearly_price_idr',
            'module_codes', 'entitlements', 'limits', 'trial_days', 'is_featured', 'cta_label',
        ]);

    $featureCodes = $publishedVersions->flatMap(fn (PlanVersion $version) => array_keys([
        ...($version->entitlements ?? []), ...($version->limits ?? []),
    ]))->unique();
    $featureNames = PlatformFeature::query()->whereIn('code', $featureCodes)->pluck('name', 'code');
    $moduleCodes = $publishedVersions->flatMap(fn (PlanVersion $version) => $version->module_codes ?? [])->unique();
    $moduleNames = PlatformModule::query()
        ->whereIn('code', $moduleCodes)->pluck('name', 'code');

    $publishedPlans = $publishedVersions->map(fn (PlanVersion $version): array => [
        'id' => $version->getKey(),
        'name' => $version->display_name,
        'slug' => $version->plan->slug,
        'description' => $version->description,
        'monthlyPriceIdr' => $version->monthly_price_idr,
        'yearlyPriceIdr' => $version->yearly_price_idr,
        'modules' => collect($version->module_codes ?? [])->map(fn (string $code): array => [
            'code' => $code, 'name' => $moduleNames->get($code, $code),
        ])->values(),
        'entitlements' => collect($version->entitlements ?? [])->map(fn (mixed $value, string $code): array => [
            'code' => $code, 'name' => $featureNames->get($code, $code), 'value' => $value,
        ])->values(),
        'limits' => collect($version->limits ?? [])->map(fn (mixed $value, string $code): array => [
            'code' => $code, 'name' => $featureNames->get($code, $code), 'value' => $value,
        ])->values(),
        'trialDays' => $version->trial_days,
        'isFeatured' => $version->is_featured,
        'ctaLabel' => $version->cta_label,
    ]);

    $currentLandingPage = LandingPageVersion::query()
        ->where('is_current', true)
        ->first();
    $landingContent = $currentLandingPage === null ? [
        'headline' => 'Kelola operasional toko dalam satu workspace.',
        'subheadline' => 'Pilih paket yang sesuai kebutuhan bisnis.',
        'cta_label' => 'Daftar',
        'cta_url' => route('register'),
        'faq' => [],
        'contact_email' => null,
    ] : $currentLandingPage->content;

    return Inertia::render('Welcome', ['plans' => $publishedPlans, 'landingContent' => $landingContent]);
})->name('home');

Route::get('pricing', fn () => redirect()->to(route('home').'#pricing'))->name('pricing');
Route::post('billing/webhooks/{providerCode}', PaymentWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('billing.webhooks.receive');
Route::get('invitations/accept', [TenantInvitationController::class, 'showAccept'])
    ->middleware('throttle:30,1')
    ->name('invitations.accept.show');

Route::middleware(['auth', 'verified', 'can:platform.admin', RequirePlatformAdministratorMfa::class])
    ->prefix('platform')
    ->name('platform.')
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::patch('tenants/{tenant}/status', [TenantController::class, 'updateStatus'])->name('tenants.status');
        Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::post('catalog/modules', [CatalogController::class, 'storeModule'])->name('catalog.modules.store');
        Route::put('catalog/modules/{platformModule}', [CatalogController::class, 'updateModule'])->name('catalog.modules.update');
        Route::post('catalog/features', [CatalogController::class, 'storeFeature'])->name('catalog.features.store');
        Route::put('catalog/features/{platformFeature}', [CatalogController::class, 'updateFeature'])->name('catalog.features.update');
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('plan-versions/{planVersion}/preview', [PlanController::class, 'preview'])->name('plan_versions.preview');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::post('plans/{plan}/archive', [PlanController::class, 'archive'])->name('plans.archive');
        Route::post('plan-versions/{planVersion}/publish', [PlanController::class, 'publish'])->name('plan_versions.publish');
        Route::post('plan-versions/{planVersion}/unpublish', [PlanController::class, 'unpublish'])->name('plan_versions.unpublish');
        Route::get('landing-page', [LandingPageController::class, 'edit'])->name('landing.edit');
        Route::get('landing-page/{landingPageVersion}/preview', [LandingPageController::class, 'preview'])->name('landing.preview');
        Route::put('landing-page', [LandingPageController::class, 'save'])->name('landing.save');
        Route::post('landing-page/{landingPageVersion}/publish', [LandingPageController::class, 'publish'])->name('landing.publish');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('onboarding', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('onboarding', [OnboardingController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('onboarding.store');
    Route::post('invitations/accept', [TenantInvitationController::class, 'accept'])
        ->middleware('throttle:20,1')
        ->name('invitations.accept');

    Route::prefix('app/{tenant}')
        ->name('tenant.')
        ->middleware(ResolveTenantContext::class)
        ->where(['tenant' => '[a-z0-9][a-z0-9-]*'])
        ->group(function () {
            Route::get('dashboard', function (TenantContext $context) {
                return Inertia::render('Dashboard', ['tenantContext' => $context->toArray()]);
            })->name('dashboard');

            Route::get('billing', [SubscriptionController::class, 'show'])->name('billing.show');
            Route::post('billing/checkout', [SubscriptionController::class, 'checkout'])->name('billing.checkout');
            Route::post('billing/trial', [SubscriptionController::class, 'startTrial'])->name('billing.trial');
            Route::post('billing/cancel', [SubscriptionController::class, 'cancel'])->name('billing.cancel');
            Route::get('billing/invoices/{invoiceNumber}', [InvoiceController::class, 'show'])->name('billing.invoices.show');
            Route::get('invitations', [TenantInvitationController::class, 'index'])->name('invitations.index');
            Route::post('invitations', [TenantInvitationController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('invitations.store');
            Route::post('invitations/{invitation}/resend', [TenantInvitationController::class, 'resend'])
                ->whereNumber('invitation')
                ->middleware('throttle:20,1')
                ->name('invitations.resend');
            Route::post('invitations/{invitation}/revoke', [TenantInvitationController::class, 'revoke'])
                ->whereNumber('invitation')
                ->middleware('throttle:20,1')
                ->name('invitations.revoke');
            Route::get('inventory/dashboard', [InventoryDashboardController::class, 'tenant'])->name('inventory.dashboard');

            Route::prefix('branches/{branch}')
                ->name('branches.')
                ->middleware(ResolveBranchContext::class)
                ->where(['branch' => '[a-z0-9][a-z0-9-]*'])
                ->group(function () {
                    Route::get('dashboard', [TenantDashboardController::class, 'show'])->name('dashboard');

                    Route::get('inventory', [InventoryController::class, 'index'])
                        ->middleware('subscription.entitlement:inventory.basic,read')
                        ->name('inventory.index');
                    Route::middleware('subscription.entitlement:inventory.basic')->group(function (): void {
                        Route::post('inventory/products', [ProductController::class, 'store'])->name('inventory.products.store');
                        Route::put('inventory/products/{product}', [ProductController::class, 'update'])->name('inventory.products.update');
                        Route::post('inventory/products/{product}/archive', [ProductController::class, 'archive'])->name('inventory.products.archive');
                        Route::post('inventory/categories', [ProductController::class, 'storeCategory'])->name('inventory.categories.store');
                        Route::put('inventory/categories/{category}', [ProductController::class, 'updateCategory'])->name('inventory.categories.update');
                        Route::post('inventory/categories/{category}/archive', [ProductController::class, 'archiveCategory'])->name('inventory.categories.archive');
                        Route::post('inventory/units', [ProductController::class, 'storeUnit'])->name('inventory.units.store');
                        Route::put('inventory/units/{unit}', [ProductController::class, 'updateUnit'])->name('inventory.units.update');
                        Route::post('inventory/units/{unit}/archive', [ProductController::class, 'archiveUnit'])->name('inventory.units.archive');
                        Route::post('inventory/products/import', [ProductImportController::class, 'store'])->name('inventory.products.import');
                        Route::post('inventory/products/import/preview', [ProductImportController::class, 'preview'])->name('inventory.products.import.preview');
                        Route::post('inventory/warehouses', [WarehouseController::class, 'store'])->name('inventory.warehouses.store');
                        Route::put('inventory/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('inventory.warehouses.update');
                        Route::post('inventory/warehouses/{warehouse}/archive', [WarehouseController::class, 'archive'])->name('inventory.warehouses.archive');
                        Route::post('inventory/warehouses/{warehouse}/default', [WarehouseController::class, 'setDefault'])->name('inventory.warehouses.default');
                        Route::post('inventory/warehouses/{warehouse}/members', [WarehouseUserAssignmentController::class, 'store'])->name('inventory.warehouses.members.store');
                        Route::delete('inventory/warehouses/{warehouse}/members/{membership}', [WarehouseUserAssignmentController::class, 'destroy'])->name('inventory.warehouses.members.destroy');
                        Route::post('inventory/documents', [StockDocumentController::class, 'store'])->name('inventory.documents.store');
                        Route::post('inventory/thresholds', [InventoryThresholdController::class, 'store'])->name('inventory.thresholds.store');
                    });
                    Route::middleware('subscription.entitlement:inventory.basic')->group(function (): void {
                        Route::get('inventory/controls', [InventoryControlController::class, 'index'])->name('inventory.controls.index');
                        Route::post('inventory/adjustments', [InventoryControlController::class, 'storeAdjustment'])->name('inventory.adjustments.store');
                        Route::post('inventory/opnames', [InventoryControlController::class, 'startOpname'])->name('inventory.opnames.store');
                        Route::post('inventory/opnames/{document}/submit', [InventoryControlController::class, 'submitOpname'])->name('inventory.opnames.submit');
                        Route::post('inventory/controls/{document}/approve', [InventoryControlController::class, 'approve'])->name('inventory.controls.approve');
                        Route::post('inventory/controls/{document}/reject', [InventoryControlController::class, 'reject'])->name('inventory.controls.reject');
                        Route::get('inventory/reports', [InventoryReportController::class, 'index'])->name('inventory.reports.index');
                        Route::get('inventory/reports/export', [InventoryReportController::class, 'export'])
                            ->middleware('subscription.entitlement:inventory.basic,export')
                            ->name('inventory.reports.export');
                        Route::get('inventory/reports/balances/export', [InventoryReportController::class, 'exportBalances'])
                            ->middleware('subscription.entitlement:inventory.basic,export')
                            ->name('inventory.reports.balances.export');
                    });
                    Route::middleware('subscription.entitlement:inventory.transfers')->group(function (): void {
                        Route::get('inventory/transfers', [StockTransferController::class, 'index'])->name('inventory.transfers.index');
                        Route::post('inventory/transfers', [StockTransferController::class, 'store'])->name('inventory.transfers.store');
                        Route::post('inventory/transfers/{transfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('inventory.transfers.dispatch');
                        Route::post('inventory/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('inventory.transfers.receive');
                        Route::post('inventory/transfers/{transfer}/reject', [StockTransferController::class, 'reject'])->name('inventory.transfers.reject');
                    });
                    Route::middleware('subscription.entitlement:point_of_sales.checkout')->prefix('pos')->name('pos.')->group(function (): void {
                        Route::get('/', [PosController::class, 'index'])->name('index');
                        Route::post('registers', [PosController::class, 'storeRegister'])->name('registers.store');
                        Route::post('shifts', [PosController::class, 'openShift'])->name('shifts.open');
                        Route::get('shifts', [PosShiftController::class, 'index'])->name('shifts.index');
                        Route::post('shifts/{shift}/close', [PosShiftController::class, 'close'])->whereNumber('shift')->name('shifts.close');
                        Route::post('cash-movements', [PosCashMovementController::class, 'store'])->name('cash_movements.store');
                        Route::post('checkout', [PosController::class, 'checkout'])->name('checkout');
                        Route::get('sales', [PosController::class, 'sales'])->name('sales.index');
                        Route::get('sales/{sale}', [PosController::class, 'show'])->whereNumber('sale')->name('sales.show');
                        Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store'])->whereNumber('sale')->name('sales.returns.store');
                        Route::get('reports', [PosReportController::class, 'index'])->name('reports.index');
                        Route::get('reports/export', [PosReportController::class, 'export'])->name('reports.export');
                    });
                });
        });
});

require __DIR__.'/settings.php';
