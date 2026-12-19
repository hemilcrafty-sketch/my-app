<?php

namespace App\Http\Controllers\Payment\Gateways;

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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;

class NewRazorpayGateway
{

    private static int $retryHours = 48;

    public static function createRazorpayOrder(
        PaymentGateway                         $paymentGateway,
        UserData                               $user_data,
                                               $craftyId,
                                               $amount,
                                               $currency,
                                               $razorpayCusId,
                                               $description,
                                               $userAddOns,
        Subscription|OfferPackage|SubPlan|null $planData,
                                               $nextMandateAmount = 0,
    ): array|string
    {
        try {
            $subscriptionType = SubscriptionType::TOKENIZE->value;

            /** @var Api $razorpay */
            $razorpay = $paymentGateway->client;
            $credentials = $paymentGateway->credentials;

            $subscriptionId = UserSubscriptions::generateSubId();

            foreach ($userAddOns as $userAddOn) {
                $amount += $userAddOn['amount'];
            }

            $maxAmount = $amount;

            if (!empty($nextMandateAmount)) {
                $maxAmount = $nextMandateAmount;
            } else {
                if ($planData && !($planData instanceof Subscription)) {
                    $maxAmount = $planData->amount;
                }
            }

            $maxAmount = max($maxAmount, $amount);

            $expireAt = now()->addYears(10)->timestamp;

            $datas = $razorpay->order->create([
                'amount' => $amount * 100,
                'currency' => $currency,
                'customer_id' => $razorpayCusId,
                'method' => 'upi',
                'payment_capture' => 1,
                'token' => [
                    'max_amount' => $maxAmount * 100,
                    'expire_at' => $expireAt,
                ],
                'notes' => ['craftyId' => $craftyId],
            ]);

            $orderId = $datas['id'];

            $payment_data = [];
            $payment_data['key'] = $credentials['key_id'];
            $payment_data['name'] = config('app.name', 'Payment Gateway');
            $payment_data['description'] = $description;
            $payment_data['customer_id'] = $razorpayCusId;
            $payment_data['order_id'] = $datas['id'];
            $payment_data['remember_customer'] = True;
            $payment_data['notes'] = ['craftyId' => $craftyId];
            $payment_data['recurring'] = '1';
            $payment_data['method'] = [ // Add this to restrict to UPI
                'upi' => true,
                'card' => true,
                'netbanking' => true,
                'wallet' => true
            ];
            $payment_data['config'] = [
                'display' => [
                    'preferences' => [
                        'show_default_blocks' => true,
                        'payment_options_order' => ['upi', 'card', 'netbanking', 'wallet'],
                        'highlight' => ['upi', 'card'],
                    ]
                ]
            ];

            $payment_data['prefill'] = [
                'email' => $user_data->email,
                'contact' => $user_data->contact_no
            ];

            return [
                'id' => $orderId,
                'subscription_id' => $subscriptionId,
                'next_mandate_amount' => $maxAmount,
                'subscription_type' => $subscriptionType,
                'key' => 'razorpay_order_id',
                'data' => $payment_data
            ];
        } catch (\Exception $e) {
            return $e->getMessage();
        }
    }

    public static function createAutoDebitOrder($token_id): array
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

        $userSubData = UserSubscriptions::whereTokenId($token_id)->whereSubscriptionType(SubscriptionType::TOKENIZE->value)->whereStatus('active')->first();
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

        $paymentGateway = PaymentGateway::initByGateway("razorpay", null);
        if (!$paymentGateway) return $callback(statusCode: 502, success: false, msg: 'Razorpay init failed');

        $razorpay = $paymentGateway->client;

        $lock = Cache::lock("razorpay:auto-debit-order:$token_id", 60);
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

            $order = $razorpay->order->create([
                'amount' => $amount * 100,
                'currency' => $refOrder->currency,
                'notes' => ['craftyId' => $craftyId],
            ]);

            $order = $order->toArray();
            $orderId = $order['id'];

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
                'app_id' => $refOrder->app_id,
                'ga' => $refOrder->ga,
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
                "payment_status" => $order['state'] ?? 'NOTIFICATION_IN_PROGRESS',
                "is_autopay" => true,
                "notification_time" => Carbon::now(),
            ]);

            $data = array(
                'email' => $userData->email,
                'contact' => $userData->contact_no,
                'amount' => $amount * 100,
                'currency' => $refOrder->currency,
                'order_id' => $orderId,
                'customer_id' => $userData->razorpay_cus_id,
                'token' => $token_id,
                'recurring' => '1',
                'description' => 'Creating recurring payment for Subscription',
                'notes' => array('craftyId' => $craftyId)
            );

            $client = new Client();
            $response = $client->post('https://api.razorpay.com/v1/payments/create/recurring', [
                'auth' => [$paymentGateway->credentials['key_id'], $paymentGateway->credentials['secret_key']],
                'headers' => ['Content-Type' => 'application/json'],
                'json' => $data,
            ]);

            $payment = json_decode($response->getBody(), true);

            return $callback(statusCode: 200, success: true, msg: 'Auto debit order created successfully', datas: ['order' => $order, 'payment' => $payment]);
        } finally {
            $lock->release();
        }
    }
}
