<?php

namespace App\Services\Payment;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Models\Order;
use App\Models\Revenue\UserSubscriptions;
use App\Models\UserData;
use App\Models\UserDataDeleted;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Cashfree\ApiException;
use Cashfree\Cashfree;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PhonePe\common\exceptions\PhonePeException;
use PhonePe\payments\v2\standardCheckout\StandardCheckoutClient;
use Razorpay\Api\Api;
use Stripe\StripeClient;

class PaymentMetadataService
{
    public static function getMetaData(PaymentGateway $paymentGateway, $transaction_id, $getPaymentData, $cashfreeTransaction = null): array
    {
        $isSuccessed = false;
        $promoCodeId = 0;
        $paidAmount = 0;
        $netAmount = 0;
        $feePercentage = 0;
        $details = null;
        $name = $user_data->name ?? null;
        $email = $user_data->email ?? null;
        $contact = null;
        $error = null;
        $uid = null;
        $sales_person_id_for_report = 0;
        $sales_person_id = 0;
        $subscriptionId = null;
        $token_id = null;
        $payment_method_id = null;
        $subscriptionType = null;
        $exchange_rate = 1;
        $fees = 0;
        $orderData = null;
        $transactionDateTime = null;
        $nextMandateAmount = null;

        try {
            if (strtolower($paymentGateway->name) === 'stripe') {

                /** @var StripeClient $stripeClient */
                $stripeClient = $paymentGateway->client;

                if (str_starts_with($transaction_id, 'pi_')) {
                    $paymentIntent = $stripeClient->paymentIntents->retrieve($transaction_id);
                    if ($paymentIntent && isset($paymentIntent->latest_charge)) {
                        $charge = $stripeClient->charges->retrieve($paymentIntent->latest_charge);
                        $transaction_id = $charge->balance_transaction;
                    }
                }

                $transaction = $stripeClient->balanceTransactions->retrieve($transaction_id);
                if ($transaction) {

                    if (isset($transaction['source'])) {

                        $exchange_rate = $transaction->exchange_rate ?? 1;
                        $fees = ($transaction->fee / 100) ?? 0;

                        $charge = $stripeClient->charges->retrieve($transaction['source']);
                        $isSuccessed = !($charge->amount_refunded > 0);

                        $paidAmount = $transaction['amount'] / 100;
                        $netAmount = $transaction['net'] / 100;
                        $transactionDateTime = self::parseGatewayTransactionDateTime($transaction->created ?? null);

                        if ($paidAmount > 0) {
                            $feePercentage = (($paidAmount - $netAmount) / $paidAmount) * 100;
                        }

                        $metadata = $charge->metadata->toArray();
                        $craftyId = $metadata['craftyId'] ?? null;

                        $query = Order::whereStripeTxnId($transaction_id)->orWhere('payment_id', $transaction_id);
                        if (!empty($craftyId)) $query->orWhere('crafty_id', $craftyId);
                        $orderData = $query->first();

                        if ($orderData) {
                            $subscriptionId = $orderData->subscription_id;
                            if (empty($subscriptionId)) {
                                $subscriptionId = str_starts_with($orderData->stripe_payment_intent_id, "sub_") ? $orderData->stripe_payment_intent_id : $orderData->subscription_id;
                            }
                            $notes = $orderData->raw_notes;
                            if (isset($notes['code'])) {
                                $promoCodeId = $notes['code'];
                            }
                            $uid = $orderData->user_id;
                            $details = json_decode(json_encode($notes));
                            $sales_person_id_for_report = $orderData->emp_id;
                        }

                        $token_id = UserSubscriptions::generateTokenId();
                        $payment_method_id = $charge['payment_method'] ?? null;
                        $paymentMethod = $stripeClient->paymentMethods->retrieve($charge['payment_method']);

                        $name = $paymentMethod->billing_details->name ?? $name;
                        $email = $paymentMethod->billing_details->email ?? $email;
                        $contact = $paymentMethod->billing_details->phone ?? $contact;
                    }
                }
            } else if (strtolower($paymentGateway->name) === 'razorpay') {

                /** @var Api $stripeClient */
                $razorpay = $paymentGateway->client;

                $transaction = $razorpay->payment->fetch($transaction_id);

                if ($transaction && ($transaction['status'] == 'authorized' || $transaction['status'] == 'captured')) {
                    $token_id = $transaction['token_id'] ?? null;
                    $isSuccessed = !($transaction['amount_refunded'] > 0);

                    //                    $isSuccessed = true;
                    $paidAmount = $transaction['amount'] / 100;
                    $netAmount = ($transaction['amount'] - $transaction['fee'] - $transaction['tax']) / 100;
                    $transactionDateTime = self::parseGatewayTransactionDateTime($transaction['created_at'] ?? null);

                    $fees = $transaction['fee'] + $transaction['tax'];

                    if ($paidAmount > 0) {
                        $feePercentage = (($paidAmount - $netAmount) / $paidAmount) * 100;
                    }

                    $notes = $transaction['notes'] ?? [];
                    $craftyId = $notes['craftyId'] ?? null;

                    $query = Order::whereRazorpayPaymentId($transaction_id)->orWhere('payment_id', $transaction_id);
                    if (!empty($craftyId)) $query->orWhere('crafty_id', $craftyId);
                    $orderData = $query->first();

                    if ($orderData) {
                        $subscriptionId = $orderData->subscription_id;
                        if (empty($subscriptionId)) {
                            $subscriptionId = str_starts_with($orderData->razorpay_order_id, "sub_") ? $orderData->razorpay_order_id : $orderData->subscription_id;
                        }
                        $notes = $orderData->raw_notes;
                        if (isset($notes['code'])) {
                            $promoCodeId = $notes['code'];
                        }
                        $uid = $orderData->user_id;
                        $sales_person_id = $notes['sales_person_id'] ?? 0;
                        $details = json_decode(json_encode($notes));

                        if (empty($sales_person_id)) $sales_person_id_for_report = $orderData->emp_id;
                    }

                    $email = $transaction['email'] ?? $email;
                    $contact = $transaction['contact'] ?? $contact;
                }
            } else if (strtolower($paymentGateway->name) === 'phonepe_pg') {

                /** @var StandardCheckoutClient $phonePePaymentsClient */
                $phonePePaymentsClient = $paymentGateway->client;

                try {
                    $paymentData = $paymentGateway->getOrderStatus($transaction_id);
                    if (!empty($paymentData) && !is_string($paymentData)) {
                        if ($paymentData['state'] === 'COMPLETED') {
                            $isSuccessed = true;
                            $paidAmount = $paymentData['amount'] / 100;
                            $netAmount = $paidAmount;
                            $nextMandateAmount = self::getPhonePeMaxAmount($paymentData) ?? $nextMandateAmount;
                            $transactionDateTime = self::parseGatewayTransactionDateTime(
                                self::getPhonePePaymentTimestamp($paymentData)
                            );

                            $query = Order::whereOrderId($transaction_id)->orWhere('crafty_id', $transaction_id);
                            $orderData = $query->first();

                            if ($orderData) {
                                $subscriptionId = $orderData->subscription_id;
                                $notes = $orderData->raw_notes;
                                if (isset($notes['code'])) {
                                    $promoCodeId = $notes['code'];
                                }
                                $uid = $orderData->user_id;
                                $sales_person_id = $notes['sales_person_id'] ?? 0;
                                if (empty($notes['next_mandate_amount']) && !empty($nextMandateAmount)) {
                                    $notes['next_mandate_amount'] = $nextMandateAmount;
                                }
                                $details = json_decode(json_encode($notes));
                                if (empty($sales_person_id)) $sales_person_id_for_report = $orderData->emp_id;
                            }
                        }
                    } else {
                        $statusCheckResponse = $phonePePaymentsClient->getOrderStatus($transaction_id, true);
                        if ($statusCheckResponse->getState() === 'COMPLETED') {
                            $isSuccessed = true;
                            $paidAmount = $statusCheckResponse->getAmount() / 100;
                            $netAmount = $paidAmount;
                            $nextMandateAmount = self::getPhonePeMaxAmount($statusCheckResponse) ?? $nextMandateAmount;
                            $transactionDateTime = self::parseGatewayTransactionDateTime(
                                self::getPhonePePaymentTimestamp($statusCheckResponse)
                            );

                            $query = Order::whereOrderId($transaction_id)->orWhere('crafty_id', $transaction_id);
                            $orderData = $query->first();

                            if ($orderData) {
                                $subscriptionId = $orderData->subscription_id;
                                $notes = $orderData->raw_notes;
                                if (isset($notes['code'])) {
                                    $promoCodeId = $notes['code'];
                                }
                                $uid = $orderData->user_id;
                                $sales_person_id = $notes['sales_person_id'] ?? 0;
                                if (empty($notes['next_mandate_amount']) && !empty($nextMandateAmount)) {
                                    $notes['next_mandate_amount'] = $nextMandateAmount;
                                }
                                $details = json_decode(json_encode($notes));
                                if (empty($sales_person_id)) $sales_person_id_for_report = $orderData->emp_id;
                            }
                        }
                    }
                } catch (PhonePeException $e) {
                    $error = $e->getMessage();
                    $isSuccessed = false;
                }
            } else if (strtolower($paymentGateway->name) === 'cashfree') {

                $orderData = $cashfreeTransaction['order'] ?? null;
                $transaction = $cashfreeTransaction['transaction'] ?? null;

                if ($orderData && $transaction) {
                    $uid = $orderData->user_id;
                    $subscriptionId = $orderData->subscription_id;
                    $notes = $orderData->raw_notes ?? [];
                    $details = (object) $notes;

                    $isSuccessed = true;
                    $paidAmount = (float) ($transaction['payment_amount'] ?? 0);

                    if ($orderData->status !== 'paid') {
                        $orderData->status = 'paid';
                        $orderData->payment_id = $transaction['cf_payment_id'];
                        $orderData->amount = $paidAmount;
                        $orderData->paid = $paidAmount;
                        $orderData->save();

                        PaymentController::removeOrdersDuplicate($orderData);
                    }

                    $netAmount = $paidAmount;
                    $statusCheckResponse = $transaction;
                    $transaction_id = $transaction['cf_payment_id'] ?? $transaction_id;

                    $transactionDateTime = self::parseGatewayTransactionDateTime($transaction['payment_initiated_date'] ?? null);

                    $promoCodeId = $notes['code'] ?? $promoCodeId;
                    $sales_person_id = $notes['sales_person_id'] ?? 0;

                    if (empty($sales_person_id)) {
                        $sales_person_id_for_report = $orderData->emp_id;
                    }
                    $nextMandateAmount = $notes['next_mandate_amount'] ?? $nextMandateAmount;
                    $token_id = $subscriptionId;
                }
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
        $user_data = UserData::where("uid", $uid)->first();
        if (!$user_data) {
            $user_data = UserDataDeleted::where("uid", $uid)->first();
            if ($user_data) {
                $user_data = json_decode($user_data->raw_data);
                $user_data->is_user_deleted = true;
            }
        }
        if (!$user_data) {
            $error = "User data not found for uid: $uid";
            $isSuccessed = false;
        } else {
            $name = $name ?? $user_data->name;
            $email = $email ?? $user_data->email;
            $contact = $contact ?? $user_data->contact_no;
        }

        if (empty($sales_person_id)) $sales_person_id = 0;

        if ($orderData) {
            $subscriptionType = $orderData->subscription_type ?? $subscriptionType;

            if ($isSuccessed && !in_array($orderData->status, ['paid', 'success'], true)) {
                $orderData->payment_id = $transaction_id;
                $orderData->amount = $paidAmount;
                $orderData->paid = $paidAmount;
                $orderData->status = 'paid';
                $orderData->save();
            }
        }

        if ($subscriptionType !== SubscriptionType::TOKENIZE->value) {
            $token_id = null;
            $payment_method_id = null;
        }

        return [
            'isSuccessed' => $isSuccessed,
            'promoCodeId' => $promoCodeId,
            'transaction_id' => $transaction_id,
            'paidAmount' => $paidAmount,
            'netAmount' => $netAmount,
            'feePercentage' => $feePercentage,
            'exchange_rate' => $exchange_rate,
            'fees' => $fees,
            'transaction_date' => $transactionDateTime?->format('Y-m-d'),
            'transaction_time' => $transactionDateTime?->format('H:i:s'),
            'transaction_datetime' => $getPaymentData ? $transactionDateTime?->format('Y-m-d H:i:s') : null,
            'details' => $details,
            'name' => $name,
            'email' => $email,
            'contact' => $contact,
            'error' => $error,
            'user_data' => $user_data,
            'subscriptionId' => $subscriptionId,
            'subscriptionType' => $subscriptionType,
            'tokenId' => $token_id,
            'paymentMethodId' => $payment_method_id,
            'method' => $paymentGateway->name,
            'sales_person_id' => $sales_person_id,
            'sales_person_id_for_report' => $sales_person_id_for_report,
            'orderData' => $statusCheckResponse ?? null,
            '$transaction' => isset($transaction) ? (is_array($transaction) ? $transaction : $transaction->toArray()) : null,
            '$charge' => $charge ?? null,
            'order' => $orderData,
            'next_mandate_amount' => $nextMandateAmount,
        ];
    }

    private static function parseGatewayTransactionDateTime($value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $timestamp = (int)$value;
                $timestampInSeconds = $timestamp > 9999999999 ? $timestamp / 1000 : $timestamp;

                return Carbon::createFromTimestamp($timestampInSeconds)->timezone(config('app.timezone'));
            }

            return Carbon::parse($value)->timezone(config('app.timezone'));
        } catch (Exception) {
            return null;
        }
    }

    private static function getPhonePePaymentTimestamp($phonepeData): ?int
    {
        $paymentDetails = self::getPaymentDetailValue($phonepeData, 'paymentDetails', 'getPaymentDetails') ?? [];

        if (!is_iterable($paymentDetails)) {
            return null;
        }

        foreach ($paymentDetails as $paymentDetail) {
            $paymentState = strtoupper(trim((string)self::getPaymentDetailValue($paymentDetail, 'state', 'getState')));

            if ($paymentState !== 'COMPLETED') {
                continue;
            }

            $timestamp = self::getPaymentDetailValue($paymentDetail, 'timestamp', 'getTimestamp');

            return is_numeric($timestamp) ? (int)$timestamp : null;
        }

        return null;
    }

    private static function getPhonePeMaxAmount($phonepeData): ?float
    {
        $maxAmount = self::getPaymentDetailValue($phonepeData, 'maxAmount', 'getMaxAmount');

        if (empty($maxAmount)) {
            $subscriptionDetails = self::getPaymentDetailValue(
                $phonepeData,
                'subscriptionDetails',
                'getSubscriptionDetails'
            );
            $maxAmount = self::getPaymentDetailValue($subscriptionDetails, 'maxAmount', 'getMaxAmount');
        }

        if (empty($maxAmount)) {
            $paymentFlow = self::getPaymentDetailValue($phonepeData, 'paymentFlow', 'getPaymentFlow');
            $subscriptionDetails = self::getPaymentDetailValue(
                $paymentFlow,
                'subscriptionDetails',
                'getSubscriptionDetails'
            );
            $maxAmount = self::getPaymentDetailValue($subscriptionDetails, 'maxAmount', 'getMaxAmount');
        }

        return is_numeric($maxAmount) ? ((float)$maxAmount / 100) : null;
    }


    private static function getPaymentDetailValue($paymentDetail, string $key, string $method)
    {
        if (is_object($paymentDetail) && method_exists($paymentDetail, $method)) {
            return $paymentDetail->{$method}();
        }

        if (is_object($paymentDetail) && isset($paymentDetail->{$key})) {
            return $paymentDetail->{$key};
        }

        if (is_array($paymentDetail) && array_key_exists($key, $paymentDetail)) {
            return $paymentDetail[$key];
        }

        return null;
    }

    public static function verifyCashfreePayment($paymentGateway, $transactionId): array|false
    {
        try {
            /** @var Cashfree $cashfree */
            $cashfree = $paymentGateway->client;

            $orderData = Order::select('orders.*')
                ->selectSub(function ($query) {
                    $query->from('orders as first_order')
                        ->selectRaw('MIN(first_order.id)')
                        ->whereColumn('first_order.subscription_id', 'orders.subscription_id')
                        ->where('first_order.gateway', 'cashfree');
                }, 'first_subscription_order_id')
                ->where('gateway', 'cashfree')
                ->where(function ($query) use ($transactionId) {
                    $query->where('order_id', $transactionId)->orWhere('crafty_id', $transactionId);
                })
                ->first();

            if (!$orderData) {
                Log::info("verifyCashfreePayment order not found for transactionId: $transactionId");
                return [
                    'order' => null,
                    'transaction' => null,
                ];
            }
            $transaction = null;

            if ($orderData->subscription_id) {
                $isAuth = (int) $orderData->first_subscription_order_id === (int) $orderData->id;

                $headers = [
                    'x-client-id' => $paymentGateway->credentials['client_id'],
                    'x-client-secret' => $paymentGateway->credentials['client_secret'],
                    'x-api-version' => '2026-01-01',
                ];

                $paymentsRes = Http::withHeaders($headers)->get('https://sandbox.cashfree.com/pg/subscriptions/' . rawurlencode($orderData->subscription_id) . '/payments');

                if ($paymentsRes->successful()) {
                    $paymentsList = $paymentsRes->json();

                    if ($isAuth) {
                        $transaction = collect($paymentsList)->first(
                            fn($payment) => ($payment['payment_type'] ?? null) === 'AUTH'
                                && ($payment['payment_status'] ?? null) === 'SUCCESS'
                        );
                    } else {
                        $transaction = collect($paymentsList)->first(
                            fn($payment) => ($payment['payment_type'] ?? null) === 'CHARGE'
                                && ($payment['payment_status'] ?? null) === 'SUCCESS'
                                && ($payment['cf_payment_id'] ?? null) == $orderData->payment_id
                        );
                    }
                }
            } else {
                $payments = json_decode(json_encode($cashfree->PGOrderFetchPayments($transactionId)[0] ?? []), true);

                $transaction = collect($payments)->first(
                    fn($payment) =>
                    strtoupper($payment['payment_status'] ?? '') === 'SUCCESS'
                );
            }

            return [
                'order' => $orderData,
                'transaction' => $transaction,
            ];
        } catch (\Throwable $e) {
            Log::info("verifyCashfreePayment error: " . $e->getMessage());
            return [
                'order' => null,
                'transaction' => null,
            ];
        }
    }
}
