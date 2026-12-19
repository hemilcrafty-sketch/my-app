<?php

namespace App\Http\Controllers\Payment\Gateways;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Models\Order;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use App\Models\Revenue\AutoPayTransaction;
use App\Models\Revenue\UserSubscriptions;
use App\Models\Subscription;
use App\Models\UserData;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class StripeGateway
{

    private static int $retryHours = 48;

    public static function createStripeOrder(
        PaymentGateway                         $paymentGateway,
                                               $craftyId,
                                               $paymentMethodId,
                                               $isSubscription,
                                               $amount,
                                               $currency,
                                               $stripeCusId,
                                               $userAddOns,
        Subscription|OfferPackage|SubPlan|null $planData,
                                               $nextMandateAmount = 0,
    ): array|string
    {

        try{

        /** @var StripeClient $stripeClient */
        $stripeClient = $paymentGateway->client;

        $subscriptionType = null;
        $subscriptionId = null;

        if ($isSubscription) {
            $subscriptionType = SubscriptionType::TOKENIZE->value;
            $subscriptionId = UserSubscriptions::generateSubId();
        }

        foreach ($userAddOns as $userAddOn) {
            $amount += $userAddOn['amount'];
        }

        $isInr = strtoupper($currency) === "INR";
        $priceKey = $isInr ? 'inr_offer_price' : 'usd_offer_price';

        $maxAmount = $amount;

        if (!empty($nextMandateAmount)) {
            $maxAmount = $nextMandateAmount;
        } else {
            if ($planData && !($planData instanceof Subscription)) {
                $maxAmount = $planData->amount;
            }
        }

        $maxAmount = max($maxAmount, $amount);

        try {
            $paymentMethod = $stripeClient->paymentMethods->retrieve(
                $paymentMethodId
            );

            $cardCountry = $paymentMethod->card->country ?? null;

            $payData = [
                'amount' => (int)($amount * 100),
                'currency' => $currency,
                'customer' => $stripeCusId,
                'payment_method' => $paymentMethodId,
                'description' => 'Payment for Craftyart Service',
                'return_url' => 'https://www.craftyartapp.com',
                'confirmation_method' => 'automatic',
                'setup_future_usage' => 'off_session',
                'confirm' => true,
                'metadata' => [
                    'craftyId' => $craftyId
                ],
            ];

            if (strtoupper($cardCountry ?? '') === 'IN') {
                $payData['payment_method_options'] = [
                    'card' => [
                        'mandate_options' => [
                            'amount' => (int)($maxAmount * 100),
                            'amount_type' => 'maximum',
                            'interval' => 'sporadic',
                            'reference' => $subscriptionId,
                            'start_date' => now()->timestamp,
                            'description' => 'CraftyArt automatic subscription payments',
                            'supported_types' => ['india'],
                        ],
                    ],
                ];
            }

            $paymentIntent = $stripeClient->paymentIntents->create($payData);
        } catch (ApiErrorException $e) {
            return ['error' => $e->getMessage(), 'error_code' => $e->getStripeCode()];
        }

        return [
            'id' => $paymentIntent->id,
            'subscription_id' => $subscriptionId,
            'next_mandate_amount' => $maxAmount,
            'subscription_type' => $subscriptionType,
            'key' => 'stripe_payment_intent_id',
            'data' => $paymentIntent
        ];
        } catch(\Exception $e){
            return $e->getMessage();
        }
    }

//    public static function createStripeOrder(
//        PaymentGateway $paymentGateway,
//                       $craftyId,
//                       $paymentMethodId,
//                       $subId,
//                       $amount,
//                       $currency,
//                       $stripeCusId,
//                       $seats,
//                       $userAddOns
//    ): array
//    {
//
//        /** @var StripeClient $stripeClient */
//        $stripeClient = $paymentGateway->client;
//
//        $subscriptionType = null;
//        $isSub = $subId && $currency !== "INR";
//
//        if ($isSub) {
//            $payData = [
//                'customer' => $stripeCusId,
//                'items' => [
//                    [
//                        'price' => $subId,
//                        'quantity' => $seats,
//                    ],
//                ],
//                'payment_behavior' => 'default_incomplete',
//                'payment_settings' => [
//                    'save_default_payment_method' => 'on_subscription',
//                ],
//                'expand' => ['latest_invoice.payment_intent'],
//                'metadata' => [
//                    'craftyId' => $craftyId
//                ],
//            ];
//
//            $addons = [];
//
//            foreach ($userAddOns as $userAddOn) {
//                $addons[] = [
//                    'price_data' => [
//                        'currency' => $userAddOn['currency'],
//                        'product_data' => [
//                            'name' => $userAddOn['name'],
//                            'description' => "One-time add-on service"
//                        ],
//                        'unit_amount' => $userAddOn['amount'] * 100,
//                    ],
//                    'quantity' => 1,
//                ];
//            }
//
//            if (!empty($addons)) $payData['add_invoice_items'] = $addons;
//            $subscriptionType = SubscriptionType::STANDARD->value;
//        } else {
//
//            foreach ($userAddOns as $userAddOn) {
//                $amount += $userAddOn['amount'];
//            }
//
////            $amount = $amount * $seats;
//
//            $payData = [
//                'amount' => (int)($amount * 100),
//                'currency' => $currency,
//                'customer' => $stripeCusId,
//                'payment_method' => $paymentMethodId,
//                'description' => 'Payment for Craftyart Service',
//                'return_url' => 'https://www.craftyartapp.com',
//                'confirmation_method' => 'automatic',
//                'setup_future_usage' => 'off_session',
//                'confirm' => true,
//                'metadata' => [
//                    'craftyId' => $craftyId
//                ],
//            ];
//        }
//
//        try {
//            if ($isSub) $paymentIntent = $stripeClient->subscriptions->create($payData);
//            else $paymentIntent = $stripeClient->paymentIntents->create($payData);
//
//            if ($isSub) $paymentIntent->client_secret = $paymentIntent->latest_invoice->payment_intent->client_secret;
//        } catch (ApiErrorException $e) {
//            return [];
//        }
//
//        return ['id' => $paymentIntent->id, 'subscription_type' => $subscriptionType, 'key' => 'stripe_payment_intent_id', 'data' => $paymentIntent];
//    }

    public static function createAutoDebitOrder($tokenId): array
    {
        $callback = function (int $statusCode, bool $success, string $msg, array $datas = []) {
            $response['statusCode'] = $statusCode;
            $response['success'] = $success;
            $response['msg'] = $msg;

            foreach ($datas as $key => $value) {
                $response[$key] = $value;
            }

            return $response;
        };

        $userSubData = UserSubscriptions::whereTokenId($tokenId)->whereSubscriptionType(SubscriptionType::TOKENIZE->value)->whereNotNull('payment_method_id')->whereStatus('active')->first();
        if (!$userSubData) return $callback(statusCode: 502, success: false, msg: 'User subscription not found');

        $recentAutoDebitTransaction = function () use ($userSubData) {
            return AutoPayTransaction::whereSubscriptionId($userSubData->gateway_subscription_id)
                ->whereIsAutopay(true)
                ->where('status', '!=', 'failed')
                ->where('created_at', '>=', Carbon::now()->subHours(self::$retryHours))
                ->latest()
                ->first();
        };

        $recentTransaction = $recentAutoDebitTransaction();
        if ($recentTransaction) {
            return $callback(
                statusCode: 409,
                success: false,
                msg: "Auto debit order already created for this token in the last " . self::$retryHours . " hours",
                datas: [
                    'order_id' => $recentTransaction->order_id,
                    'created_at' => $recentTransaction->created_at?->toDateTimeString(),
                ]
            );
        }

        $userData = UserData::whereUid($userSubData->user_id)->first();
        if (!$userData) return $callback(statusCode: 502, success: false, msg: 'User not found');

        $refOrder = Order::whereSubscriptionId($userSubData->gateway_subscription_id)->first();
        if (!$refOrder) return $callback(statusCode: 502, success: false, msg: 'Order not found');

        $paymentGateway = PaymentGateway::initByGateway("stripe", null);
        if (!$paymentGateway) return $callback(statusCode: 502, success: false, msg: 'Stripe init failed');

        /** @var StripeClient $stripeClient */
        $stripeClient = $paymentGateway->client;

        $lock = Cache::lock("stripe:auto-debit-order:$tokenId", 60);
        if (!$lock->get()) {
            return $callback(statusCode: 429, success: false, msg: 'Auto debit order creation is already in progress for this token');
        }

        try {
            $recentTransaction = $recentAutoDebitTransaction();
            if ($recentTransaction) {
                return $callback(
                    statusCode: 409,
                    success: false,
                    msg: "Auto debit order already created for this token in the last " . self::$retryHours . " hours",
                    datas: [
                        'order_id' => $recentTransaction->order_id,
                        'created_at' => $recentTransaction->created_at?->toDateTimeString(),
                    ]
                );
            }

            $craftyId = Order::generateCraftyId();

            $amount = $userSubData->amount;

            $payData = [
                'amount' => (int)($amount * 100),
                'currency' => strtolower($refOrder->currency),
                'customer' => $userData->stripe_cus_id,
                'payment_method' => $userSubData->payment_method_id,
                'description' => 'Recurring Payment for Craftyart Service',
                'confirmation_method' => 'automatic',
                'off_session' => true,
                'confirm' => true,
                'metadata' => [
                    'craftyId' => $craftyId
                ],
            ];

            $mandateId = !empty($userSubData->mandate_id)
                ? $userSubData->mandate_id
                : self::getMandateIdFromSetupPayment(
                    stripeClient: $stripeClient,
                    paymentIntentId: $refOrder->stripe_payment_intent_id ?? $refOrder->order_id
                );

            if (empty($userSubData->mandate_id) && !empty($mandateId)) {
                $userSubData->mandate_id = $mandateId;
                $userSubData->save();
            }

            if (!empty($mandateId)) {
                $payData['mandate'] = $mandateId;
            }

            try {
                $paymentIntent = $stripeClient->paymentIntents->create($payData);
            } catch (ApiErrorException $e) {
                return $callback(statusCode: 502, success: false, msg: $e->getMessage());
            }

            $orderId = $paymentIntent->id;

            $orderData = [
                'emp_id' => $refOrder->emp_id,
                'user_id' => $refOrder->user_id,
                'plan_id' => $refOrder->plan_id,
                'crafty_id' => $craftyId,
                'contact_no' => $refOrder->contact_no,
                'order_id' => $orderId,
                'subscription_id' => $userSubData->gateway_subscription_id,
                'subscription_type' => $userSubData->subscription_type,
                'gateway' => $paymentGateway->name,
                'status' => 'pending',
                'currency' => $refOrder->currency,
                'amount' => $amount,
                'paid' => 0,
                'type' => $refOrder->type,
                'has_offer' => 0,
                'raw_notes' => json_encode($refOrder->raw_notes),
                'show_data' => 0,
                'url' => $refOrder->url,
                'fbc' => $refOrder->fbc,
                'fbp' => $refOrder->fbp,
                'gclid' => $refOrder->gclid,
                'wbraid' => $refOrder->wbraid,
                'gbraid' => $refOrder->gbraid,
                'gcl_au' => $refOrder->gcl_au,
                'ga' => $refOrder->ga,
                'app_id' => $refOrder->app_id,
                'userAgent' => $refOrder->userAgent,
                'ip_address' => $refOrder->ip_address,
            ];

            Order::create($orderData);

            AutoPayTransaction::create([
                "user_id" => $userSubData->user_id,
                "order_id" => $orderId,
                "subscription_id" => $userSubData->gateway_subscription_id,
                'subscription_type' => $userSubData->subscription_type,
                'payment_gateway' => $userSubData->payment_gateway,
                "amount" => $amount,
                "currency" => $refOrder->currency,
                "transaction_type" => "manual",
                "status" => "pending",
                "payment_status" => strtoupper($paymentIntent->status ?? 'processing'),
                "is_autopay" => true,
                "notification_time" => Carbon::now(),
            ]);

            return $callback(statusCode: 200, success: true, msg: 'Auto debit order created successfully');
        } finally {
            $lock->release();
        }
    }

    private static function getMandateIdFromSetupPayment(StripeClient $stripeClient, ?string $paymentIntentId): ?string
    {
        if (empty($paymentIntentId) || !str_starts_with($paymentIntentId, 'pi_')) {
            return null;
        }

        try {
            $paymentIntent = $stripeClient->paymentIntents->retrieve(
                $paymentIntentId,
                ['expand' => ['latest_charge']]
            );

            $charge = $paymentIntent->latest_charge ?? null;
            if (is_string($charge)) {
                $charge = $stripeClient->charges->retrieve($charge);
            }

            return $charge->payment_method_details->card->mandate ?? null;
        } catch (ApiErrorException) {
            return null;
        }
    }

    public static function cancelSubscription(?PaymentGateway $paymentGateway, UserSubscriptions $sub): ?string
    {

        if (!$paymentGateway) {
            $paymentGateway = PaymentGateway::initByGateway("stripe", null);
        }

        if (!$paymentGateway) {
            return "Payment gateway not found";
        }

        if ($sub->subscription_type == SubscriptionType::TOKENIZE->value) {
            return null;
        }

        /** @var StripeClient|null $stripeClient */
        $stripeClient = $paymentGateway->client;

        try {
            $stripeClient->subscriptions->cancel($sub->gateway_subscription_id);
            return null;
        } catch (\Exception $e) {
            return "Something went wrong";
        }

    }
}
