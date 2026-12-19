<?php

namespace App\Http\Controllers\Payment\Gateways;

use App\Models\UserData;
use App\Services\PaymentGateway;
use Cashfree\Cashfree;
use Cashfree\Model\CreateOrderRequest;
use Cashfree\Model\CustomerDetails;
use Cashfree\Model\OrderMeta;
use App\Http\Controllers\Utils\HelperController;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Models\Order;
use App\Models\Revenue\AutoPayTransaction;
use App\Models\Revenue\UserSubscriptions;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CashfreeGateway
{
    private static int $retryHours = 48;
    public static function createCashfreeOrder(
        PaymentGateway $paymentGateway,
        UserData $user_data,
        $craftyId,
        $amount,
        $currency,
        $customerRefId,
        $userAddOns,
        $subId,
        $nextMandateAmount,
        $url,
        $number = null,
        $planName = null,
    ): array {
        /** @var Cashfree $cashfree */
        $cashfree = $paymentGateway->client;
        $customer_name = substr(preg_replace('/[^a-zA-Z0-9 ]/', '', $user_data->name ?? ''), 0, 100);
        $customer_name = strlen($customer_name) < 3 ? 'Customer' : $customer_name;

        $existingCus = $user_data->gateway_customer_id[$paymentGateway->name] ?? null;
        $savedContact = is_array($existingCus) ? ($existingCus['contact_no'] ?? null) : null;
        $phone = $savedContact ?: HelperController::normalizePhoneNumber($user_data->contact_no ?: $number);
        $addonsAmount = 0;
        if (!empty($userAddOns)) {
            foreach ($userAddOns as $userAddOn) {
                $addonsAmount += $userAddOn['amount'];
            }
        }
        $amount += $addonsAmount;
        $nextMandateAmount += $addonsAmount;
        $maxAmount = max($amount, $nextMandateAmount);
        if (!empty($subId)) {
            $subscriptionId = UserSubscriptions::generateSubId();
            $expireAt = now('Asia/Kolkata')->addYears(10)->toIso8601String();
            $headers = [
                'x-client-id' => $paymentGateway->credentials['client_id'],
                'x-client-secret' => $paymentGateway->credentials['client_secret'],
                'x-api-version' => '2026-01-01',
            ];

            $url = !empty($url) ? $url : (config('app.url') ?: url('/'));
            $separator = str_contains($url, '?') ? '&' : '?';
            $returnUrl = rtrim($url, '&?') . $separator . "transaction_id=" . $craftyId . "&type=cashfree";
            $payload = [
                'subscription_id' => $subscriptionId,
                'subscription_expiry_time' => $expireAt,

                'customer_details' => [
                    'customer_name' => $customer_name,
                    'customer_email' => $user_data->email,
                    'customer_phone' => $phone,
                ],

                'plan_details' => [
                    'plan_name'       => $craftyId,
                    'plan_type'       => 'ON_DEMAND',
                    'plan_currency'   => $currency === 'INR' ? 'INR' : 'USD',
                    'plan_max_amount' => (float) $maxAmount,
                    'plan_max_cycles' => 120,
                    'plan_note'       => 'On-demand charges',
                ],

                'authorization_details' => [
                    'authorization_amount' => (float) $amount,
                    'authorization_amount_refund' => false,
                ],

                'subscription_meta' => [
                    'return_url' => $returnUrl,
                    'notification_channel' => ['EMAIL', 'SMS'],
                ],

                'subscription_tags' => [
                    'crafty_id' => (string) $craftyId,
                ],
            ];
            $res = Http::withHeaders($headers)
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post("https://sandbox.cashfree.com/pg/subscriptions", $payload);

            $subData = $res->json() ?? [];

            if ($res->failed()) {
                throw new \RuntimeException(
                    $subData['message'] ?? 'Cashfree subscription creation failed.'
                );
            }
            return [
                'id' => $craftyId,
                'subscription_id' => $subscriptionId,
                'subscription_type' => SubscriptionType::TOKENIZE->value,
                'next_mandate_amount' => $maxAmount,
                'key' => 'order_id',
                'data' => [
                    'order_id' => $craftyId,
                    'mode' => $paymentGateway->credentials['mode'] ?? 'sandbox',
                    'client_id' => $paymentGateway->credentials['client_id'] ?? null,
                    'subscription_id' => $subscriptionId,
                    'payment_session_id' => $subData['subscription_session_id'] ?? null,
                    'subscription_session_id' => $subData['subscription_session_id'] ?? null,
                    'is_subscription' => true,
                    'cf_subscription_id' => $subData['cf_subscription_id'] ?? null,
                    'prefill' => [
                        'name' => $customer_name,
                        'email' => $user_data->email,
                        'contact' => $phone,
                    ],
                ],
            ];
        }
        // One-time order
        try {
            $create_orders_request = new CreateOrderRequest();
            $create_orders_request->setOrderAmount((float) $amount);
            $create_orders_request->setOrderCurrency($currency === 'INR' ? 'INR' : 'USD');
            $create_orders_request->setOrderId($craftyId);

            $customer_details = new CustomerDetails();
            $customer_details->setCustomerId($customerRefId);
            $customer_details->setCustomerPhone($phone);
            $customer_details->setCustomerName($customer_name);
            $customer_details->setCustomerEmail($user_data->email);
            $create_orders_request->setCustomerDetails($customer_details);

            $order_meta = new OrderMeta();
            $order_meta->setReturnUrl(config('app.url', url('/')));
            $order_meta->setNotifyUrl(url('api/payment/cashfree/webhook'));
            $create_orders_request->setOrderMeta($order_meta);


            $response = $cashfree->PGCreateOrder($create_orders_request);
            $orderResponse = isset($response[0]) ? json_decode(json_encode($response[0]), true) : [];

            $sessionId = $orderResponse['payment_session_id'] ?? null;
            $cfOrderId = $orderResponse['cf_order_id'] ?? null;

            $payment_data = [
                'payment_session_id' => $sessionId,
                'cf_order_id' => $cfOrderId,
                'order_id' => $craftyId,
                'is_subscription' => false,
                'subscription_id' => null,
                'mode' => $paymentGateway->credentials['mode'] ?? 'sandbox',
                'client_id' => $paymentGateway->credentials['client_id'] ?? null,
                'prefill' => [
                    'name' => $customer_name,
                    'email' => $user_data->email,
                    'contact' => $phone
                ]
            ];

            return [
                'id' => $payment_data['cf_order_id'],
                'subscription_id' => null,
                'key' => 'order_id',
                'data' => $payment_data
            ];
        } catch (\Exception $e) {
            Log::critical('Cashfree createCashfreeOrder Exception: ' . $e->getMessage());
            return [];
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

        // 1. Find subscription by gateway_subscription_id or token_id
        $userSubData = UserSubscriptions::where(function ($query) use ($token_id) {
            $query->where('gateway_subscription_id', $token_id)
                ->orWhere('token_id', $token_id);
        })
            ->where('status', 'active')
            ->first();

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
                msg: "Auto debit order already created for this subscription in the last " . self::$retryHours . " hours",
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

        // 2. Initialize Cashfree Gateway
        $paymentGateway = PaymentGateway::initByGateway("cashfree", null);
        if (!$paymentGateway) return $callback(statusCode: 502, success: false, msg: 'Cashfree init failed');

        $lock = Cache::lock("cashfree:auto-debit-order:$token_id", 60);
        if (!$lock->get()) {
            return $callback(statusCode: 429, success: false, msg: 'Auto debit order creation is already in progress for this subscription');
        }

        try {
            $recentTransaction = $recentAutoDebitTransaction();
            if ($recentTransaction) {
                return $callback(
                    statusCode: 409,
                    success: false,
                    msg: "Auto debit order already created for this subscription in the last " . self::$retryHours . " hours",
                    datas: [
                        'order_id' => $recentTransaction->order_id,
                        'created_at' => $recentTransaction->created_at?->toDateTimeString(),
                    ]
                );
            }

            $craftyId = Order::generateCraftyId();
            $amount = $userSubData->amount;

            $orderData = [
                'emp_id' => $refOrder->emp_id,
                'user_id' => $refOrder->user_id,
                'plan_id' => $refOrder->plan_id,
                'crafty_id' => $craftyId,
                'contact_no' => $refOrder->contact_no,
                'order_id' => $craftyId,
                'subscription_id' => $userSubData->gateway_subscription_id,
                'subscription_type' => $userSubData->subscription_type,
                'gateway' => 'cashfree',
                'status' => 'pending',
                'currency' => $refOrder->currency ?? 'INR',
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

            $order = Order::create($orderData);

            AutoPayTransaction::create([
                "user_id" => $userSubData->user_id,
                "order_id" => $craftyId,
                "subscription_id" => $userSubData->gateway_subscription_id,
                'subscription_type' => $userSubData->subscription_type,
                'payment_gateway' => 'cashfree',
                "amount" => $amount,
                "currency" => $refOrder->currency ?? 'INR',
                "transaction_type" => "manual",
                "status" => "pending",
                "payment_status" => 'NOTIFICATION_IN_PROGRESS',
                "is_autopay" => true,
                "notification_time" => Carbon::now(),
            ]);


            $httpResponse = Http::withHeaders([
                'x-client-id'     => $paymentGateway->credentials['client_id'],
                'x-client-secret' => $paymentGateway->credentials['client_secret'],
                'x-api-version'   => '2026-01-01',
            ])->acceptJson()->asJson()->post("https://sandbox.cashfree.com/pg/subscriptions/pay", [
                'subscription_id'       => $userSubData->gateway_subscription_id,
                'payment_id'            => $craftyId,
                'payment_type'          => 'CHARGE',
                'payment_amount'        => (float) $amount,
                'payment_schedule_date' => now('Asia/Kolkata')->addDay()->toIso8601String(),
                'payment_remarks'       => 'Usage charge',
            ]);

            $payment = $httpResponse->json();

            if ($httpResponse->failed()) {
                $order->update(['status' => 'failed']);

                AutoPayTransaction::where('order_id', $craftyId)
                    ->where('subscription_id', $userSubData->gateway_subscription_id)
                    ->update([
                        'status' => 'failed',
                        'payment_status' => 'FAILED',
                    ]);

                return $callback(
                    statusCode: $httpResponse->status(),
                    success: false,
                    msg: $payment['message'] ?? 'Cashfree charge request failed'
                );
            }
            return $callback(statusCode: 200, success: true, msg: 'Auto debit order created successfully', datas: ['order' => $order, 'payment' => $payment]);
        } catch (\Throwable $e) {
            Log::error('Cashfree createAutoDebitOrder exception: ' . $e->getMessage(), [
                'token_id' => $token_id,
                'trace'    => $e->getTraceAsString(),
            ]);
            return $callback(statusCode: 500, success: false, msg: 'Auto debit failed: ' . $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    public static function cancelSubscription(?PaymentGateway $paymentGateway, UserSubscriptions $sub): ?string
    {
        if (!$paymentGateway) {
            $paymentGateway = PaymentGateway::initByGateway("cashfree", null);
        }

        if (!$paymentGateway) {
            return "Payment gateway not found";
        }

        $subId = $sub->gateway_subscription_id;
        if (empty($subId)) {
            return "Subscription ID not found";
        }

        try {
            $url = "https://sandbox.cashfree.com/pg/subscriptions/" . rawurlencode($subId) . '/manage';

            $headers = [
                'x-client-id'     => $paymentGateway->credentials['client_id'],
                'x-client-secret' => $paymentGateway->credentials['client_secret'],
                'x-api-version'   => '2026-01-01',
                'Content-Type'    => 'application/json',
                'Accept'          => 'application/json',
            ];

            $response = Http::withHeaders($headers)
                ->timeout(30)
                ->post($url, [
                    'subscription_id' => $subId,
                    'action'          => 'CANCEL',
                ]);

            if ($response->successful()) {
                return null;
            }

            $resJson = $response->json();
            return $resJson['message'] ?? 'Failed to cancel Cashfree subscription';
        } catch (\Exception $e) {
            Log::error("Cashfree cancelSubscription error: " . $e->getMessage());
            return "Something went wrong";
        }
    }
}
