<?php

use App\Http\Controllers\Apis\Catalogs\CategoriesController;
use App\Http\Controllers\Apis\Catalogs\LocationController;
use App\Http\Controllers\Apis\Catalogs\OperatorController;
use App\Http\Controllers\Apis\Catalogs\RoutesController;
use App\Http\Controllers\Apis\Inventory\InventoryPartNumberController;
use App\Http\Controllers\Apis\Verification\CountValidationController;
use App\Http\Controllers\Apis\Verification\SearchVoucherController;
use App\Http\Controllers\Apis\Verification\VerificationController;
use App\Http\Controllers\Auth\LocalAuthController;
use App\Http\Middleware\AuditLocalAuthentication;
use App\Http\Middleware\AuditVerificationWebService;
use App\Http\Middleware\AuthenticateLocalApp;
use App\Http\Middleware\LocalAuthContext;
use App\Http\Middleware\ThrottleLocalLogin;
use Auth0\Laravel\Middleware\AuthorizerMiddleware;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')
    ->name('v1.auth.')
    ->withoutMiddleware([AuthorizerMiddleware::class, 'throttle:60,1'])
    ->middleware([AuditLocalAuthentication::class, 'throttle:local-app-auth', LocalAuthContext::class])
    ->group(function (): void {
        Route::post('login', [LocalAuthController::class, 'login'])->middleware(ThrottleLocalLogin::class)->name('login');
        Route::post('refresh', [LocalAuthController::class, 'refresh'])->name('refresh');
        Route::middleware(AuthenticateLocalApp::class)->group(function (): void {
            Route::get('me', [LocalAuthController::class, 'me'])->name('me');
            Route::post('logout', [LocalAuthController::class, 'logout'])->name('logout');
            Route::post('logout-all', [LocalAuthController::class, 'logoutAll'])->name('logout-all');
        });
    });

Route::withoutMiddleware(AuthorizerMiddleware::class)
    ->middleware([AuditLocalAuthentication::class, AuthenticateLocalApp::class])->group(function () {

        Route::prefix('v1')->name('v1.')->group(function () {

            Route::prefix('catalogs')->name('catalogs.')->group(function () {

                Route::get('products', [InventoryPartNumberController::class, 'index'])->middleware('permission:catalogs.products.list');
                Route::get('locations', [LocationController::class, 'index'])->middleware('permission:catalogs.locations.list');
                Route::get('operators', [OperatorController::class, 'index'])->middleware('permission:catalogs.operators.list');
                Route::get('routes', [RoutesController::class, 'index'])->middleware('permission:catalogs.routes.list');
                Route::get('categories', [CategoriesController::class, 'index'])->middleware('permission:catalogs.categories.list');

            });

            Route::prefix('verification')->name('verification')->middleware(AuditVerificationWebService::class)->group(function () {

                Route::post('search-voucher', [SearchVoucherController::class, 'index'])->middleware('permission:verification.search-voucher')->name('search-voucher');
                Route::post('start-voucher', [SearchVoucherController::class, 'saveStartVerification'])->middleware('permission:verification.start-voucher')->name('start-voucher');
                Route::post('verification', [VerificationController::class, 'saveVerification'])->middleware('permission:verification.saveverification')->name('verification');
                Route::post('finish-voucher', [SearchVoucherController::class, 'saveFinishVerification'])->middleware('permission:verification.finish-voucher')->name('finish-voucher');

                Route::post('start-count-validation', [CountValidationController::class, 'start'])->middleware('permission:verification.start-count-validation')->name('start-count-validation');
                Route::post('verified-counts', [CountValidationController::class, 'counts'])->middleware('permission:verification.verified-counts')->name('verified-counts');
                Route::post('save-count-validation', [CountValidationController::class, 'save'])->middleware('permission:verification.save-count-validation')->name('save-count-validation');
                Route::post('review-required-counts', [CountValidationController::class, 'reviewRequired'])->middleware('permission:verification.review-required-counts')->name('review-required-counts');
                Route::post('reclassify-verified-count', [CountValidationController::class, 'reclassify'])->middleware('permission:verification.reclassify-verified-count')->name('reclassify-verified-count');

            });

        });

    });
