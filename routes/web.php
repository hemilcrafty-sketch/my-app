<?php

use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\Pricing\CheckoutController;
use App\Http\Controllers\Pricing\OfferPackageController;
use App\Http\Controllers\Pricing\PaymentConfigController;
use App\Http\Controllers\Pricing\PlanController;
use App\Http\Controllers\Pricing\PromoCodeController;
use App\Http\Controllers\Pricing\SubPlanController;
use App\Http\Controllers\Pricing\TemplateController;
use App\Http\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Admin Authentication Routes
Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit');

Route::middleware('auth')->group(function () {
    Route::get('/', function () {
        return redirect()->route('payment_configuration.index');
    });

    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    // Payment Configuration
    Route::prefix('payment_configuration')->group(function () {
        Route::get('/', [PaymentConfigController::class, 'index'])->name('payment_configuration.index');
        Route::post('/add-gateway', [PaymentConfigController::class, 'addNewGateway'])->name('payment.config.add-gateway');
        Route::get('/{id}/get', [PaymentConfigController::class, 'getGateway'])->name('payment.config.get');
        Route::post('/{id}/update', [PaymentConfigController::class, 'updateGateway'])->name('payment.config.update');
    });

    // Plans CRUD
    Route::prefix('plans')->group(function () {
        Route::get('/', [PlanController::class, 'index'])->name('plans.index');
        Route::post('/', [PlanController::class, 'store'])->name('plans.store');
        Route::post('/{plan}/update', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    });

    // Sub Plans CRUD
    Route::prefix('sub_plans')->group(function () {
        Route::get('/', [SubPlanController::class, 'index'])->name('sub_plans.index');
        Route::post('/', [SubPlanController::class, 'store'])->name('sub_plans.store');
        Route::post('/{subPlan}/update', [SubPlanController::class, 'update'])->name('sub_plans.update');
        Route::delete('/{subPlan}', [SubPlanController::class, 'destroy'])->name('sub_plans.destroy');
    });

    // Offer Packages CRUD
    Route::prefix('offer_packages')->group(function () {
        Route::get('/', [OfferPackageController::class, 'index'])->name('offer_packages.index');
        Route::post('/', [OfferPackageController::class, 'store'])->name('offer_packages.store');
        Route::post('/{offerPackage}/update', [OfferPackageController::class, 'update'])->name('offer_packages.update');
        Route::delete('/{offerPackage}', [OfferPackageController::class, 'destroy'])->name('offer_packages.destroy');
    });

    // Templates CRUD
    Route::prefix('templates')->group(function () {
        Route::get('/', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/', [TemplateController::class, 'store'])->name('templates.store');
        Route::post('/{template}/update', [TemplateController::class, 'update'])->name('templates.update');
        Route::delete('/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    });

    // Promo Codes CRUD
    Route::prefix('promo_codes')->group(function () {
        Route::get('/', [PromoCodeController::class, 'index'])->name('promo_codes.index');
        Route::post('/', [PromoCodeController::class, 'store'])->name('promo_codes.store');
        Route::post('/{promoCode}/update', [PromoCodeController::class, 'update'])->name('promo_codes.update');
        Route::delete('/{promoCode}', [PromoCodeController::class, 'destroy'])->name('promo_codes.destroy');
    });

    // Test Checkout
    Route::match(['get', 'post'], 'checkout', [CheckoutController::class, 'index'])->name('checkout.index');

    // Payment Settings
    Route::get('payment_setting', [SubscriptionController::class, 'showPaymentSetting'])
        ->name('payment_setting');

    Route::post('update_payment/{id}', [SubscriptionController::class, 'updatePaymentSetting'])
        ->name('payment.update');
});
