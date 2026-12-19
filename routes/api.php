<?php

use App\Http\Controllers\Payment\Gateways\PhonePeGateway;
use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Payment\Webhooks\CashfreeWebhookController;
use App\Http\Controllers\Payment\Webhooks\PhonePeWebhookController;
use App\Http\Controllers\Payment\Webhooks\RazorpayWebhookController;
use App\Http\Controllers\Payment\Webhooks\StripeWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// main api
Route::any('payment/order/create', [PaymentController::class, 'createOrder']);
Route::any('payment/webhook', [PaymentController::class, 'webhook']);

Route::any('payment/razorpay', [PaymentController::class, 'createOrder']);
Route::any('payment/stripe', [PaymentController::class, 'createOrder']);

//stripe apis
Route::any('payment/list', [PaymentController::class, 'listMethods']);
Route::any('payment/update', [PaymentController::class, 'updatePm']);
Route::any('payment/detach', [PaymentController::class, 'detachPm']);

//api
Route::any('payment/pc', [PaymentController::class, 'checkPromoCode']);
Route::any('payment/order', [PaymentController::class, 'getOrder']);
Route::any('payment/refreshTransaction', [PaymentController::class, 'refreshTransaction']);
Route::any('payment/refreshTransaction/{id}', [PaymentController::class, 'refreshTransaction']);

// Gateway Webhooks
Route::any('payment/razorpay/webhook', [RazorpayWebhookController::class, 'handleWebhook']);
Route::any('payment/stripe/webhook', [StripeWebhookController::class, 'handleWebhook']);
Route::any('payment/phonepe/webhook', [PhonePeWebhookController::class, 'handleWebhook']);
Route::any('payment/cashfree/webhook', [CashfreeWebhookController::class, 'handleWebhook']);

// PhonePe Polling
Route::any('order_status', [PhonePeGateway::class, 'checkOrderStatus']);

//cancel sub
Route::any('cancel-subscription', [PaymentController::class, 'cancelSubscription']);