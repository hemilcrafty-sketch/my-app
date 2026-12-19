<?php

namespace App\Services\Payment;

use App\Http\Controllers\Utils\ApiController;
use App\Http\Controllers\Payment\Gateways\CashfreeGateway;
use App\Http\Controllers\Payment\Gateways\PhonePeGateway;
use App\Http\Controllers\Payment\Gateways\RazorpayGateway;
use App\Http\Controllers\Payment\Gateways\StripeGateway;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Jobs\PreDebitNotificationJob;
use App\Models\Order;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use App\Models\PromoCode;
use App\Models\PurchaseHistory;
use App\Models\Revenue\MasterPurchaseHistory;
use App\Models\Revenue\UserSubscriptions;
use App\Models\Subscription;
use App\Models\TransactionLog;
use App\Models\UserData;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;
use Stripe\StripeClient;

class PaymentPurchaseService
{
    public static function enterTransData(Request $request, $transaction_id, $method, $currency_code, $isManual, PaymentGateway $paymentGateway = null, $getPaymentData = false): array
    {
        if ($method === 'PhonePe') $method = 'phonepe_pg';


        if (!$paymentGateway || strtolower($paymentGateway->name) !== strtolower($method)) {
            $paymentGateway = PaymentGateway::initByGateway(strtolower($method), null);
        }

        if (!$paymentGateway) {
            Log::error("Payment webhook failed - 16", ['paymentGateway' => $paymentGateway, 'request' => $request->all(), 'transaction_id' => $transaction_id, 'method' => $method, 'isManual' => $isManual, 'getPaymentData' => $getPaymentData]);
            return ApiController::sendFailed(request: $request, msg: "Gateway init failed");
        }

        $cashfreeVerification = null;
        if (strtolower($paymentGateway->name) === 'cashfree') {
            $cashfreeVerification = PaymentMetadataService::verifyCashfreePayment($paymentGateway, $transaction_id);
            if (empty($cashfreeVerification['transaction'])) {
                return [
                    'success' => false,
                    'msg' => 'Payment is not completed.',
                    'status' => 'FAILED',
                ];
            }
        }
        $metaData = PaymentMetadataService::getMetaData($paymentGateway, $transaction_id, $getPaymentData, $cashfreeVerification);

        if (!$metaData['isSuccessed']) {
            Log::error("Payment webhook failed - 17", ['metaData' => $metaData, 'request' => $request->all(), 'userUid' => ($metaData['user_data'] ?? null)?->uid, 'userEmail' => ($metaData['user_data'] ?? null)?->email, 'transaction_id' => $transaction_id, 'method' => $method, 'isManual' => $isManual, 'getPaymentData' => $getPaymentData]);
            return ['success' => false, 'msg' => 'Payment not valid.', 'metaData' => $metaData];
        }

        $user_data = $metaData['user_data'];
        $transaction_id = $metaData['transaction_id'];

        $successRes = ['success' => true, 'msg' => 'Purchase successfully.', 'user_data' => $user_data, 'order' => $metaData['order']];

        if (PurchaseHistory::whereTransactionId($transaction_id)->exists()) return $successRes;
        if ($tData = TransactionLog::whereTransactionId($transaction_id)->first()) {
            return ['success' => true, 'msg' => 'Purchase is already exist.', 'is_trial' => $tData->is_trial == 1, 'days' => $tData->validity, 'user_data' => $user_data, 'order' => $metaData['order']];
        }

        $cheap_rate = false;

        $promo_code_id = $metaData['promoCodeId'];
        $totalPaidAmount = $metaData['paidAmount'];
        $totalNetAmount = $metaData['netAmount'];
        $feePercentage = $metaData['feePercentage'];
        $exchangeRate = $metaData['exchange_rate'];
        $fees = $metaData['fees'];
        $details = $metaData['details'];
        $subscriptionId = $metaData['subscriptionId'];
        $subscriptionType = $metaData['subscriptionType'];
        $tokenId = $metaData['tokenId'];
        $paymentMethodId = $metaData['paymentMethodId'];
        $sales_person_id = $metaData['sales_person_id'];
        $sales_person_id_for_report = $metaData['sales_person_id_for_report'];
        $transactionDateTime = $metaData['transaction_datetime'] ?? null;

        // if ($totalNetAmount < 0 && !$cheap_rate)
        // return ['success' => false, 'msg' => 'Payment not valid.', '$totalNetAmount' => $totalNetAmount, '$cheap_rate' => $cheap_rate, 'metaData' => $metaData];
        // return $errorRes;

        $eventData = is_array($details->eventData) ? $details->eventData : json_decode($details->eventData);
        $fbcId = $eventData->_fbclid ?? null;
        $gclId = $eventData->_gclid ?? $eventData->_wbraid ?? $eventData->_gbraid ?? null;
        $url = $eventData->url ?? null;

        $name = $metaData['name'];
        $email = $metaData['email'];
        $contact = $metaData['contact'];

        $currency_code = $details->currency ?? $currency_code;
        $fromWhere = $details->from ?? 'Web';

        $seats = $details->seats ?? 1;
        $is_upgrade = $details->is_upgrade ?? 0;
        $nextMandateAmount = $metaData['next_mandate_amount'] ?? 0;
        if (empty($nextMandateAmount)) $nextMandateAmount = $details->next_mandate_amount ?? 0;
        if (empty($nextMandateAmount)) $nextMandateAmount = 0;

        $assetDetails = json_decode($details->plan_id);

        $order = $metaData['order'] ?? null;
        $order_id = $order?->order_id;

        $appId = $metaData['order']->app_id ?? 1;
        $saveData = null;

        if ($assetDetails && !is_numeric($assetDetails)) {

            foreach ($assetDetails as $assetDetail) {

                $paidAmount = $assetDetail->inrVal;

                if (strtoupper($currency_code) != "INR") $paidAmount = $assetDetail->usdVal * $exchangeRate;

                $netAmount = $paidAmount - ($paidAmount * $feePercentage / 100);

                self::savePurchaseData(
                    request: $request,
                    user_data: $user_data,
                    contact: $contact,
                    assetDetail: $assetDetail,
                    transaction_id: $transaction_id,
                    currency_code: $currency_code,
                    paidAmount: $paidAmount,
                    netAmount: $netAmount,
                    promo_code_id: $promo_code_id,
                    method: $method,
                    fromWhere: $fromWhere,
                    isManual: $isManual,
                    cheap_rate: $cheap_rate,
                    fbcId: $fbcId,
                    gclId: $gclId,
                    sales_person_id_for_report: $sales_person_id_for_report,
                    transactionDateTime: $transactionDateTime,
                    order_id: $order_id,
                    appId: $appId,
                );
            }

        } else {
            $saveData = self::saveSubsData(
                user_data: $user_data,
                plan_id: $details->plan_id,
                totalPaidAmount: $totalPaidAmount,
                totalNetAmount: $totalNetAmount,
                contact: $contact,
                transaction_id: $transaction_id,
                subscriptionId: $subscriptionId,
                subscriptionType: $subscriptionType,
                tokenId: $tokenId,
                paymentMethodId: $paymentMethodId,
                currency_code: $currency_code,
                promo_code_id: $promo_code_id,
                paymentGateway: $paymentGateway,
                fromWhere: $fromWhere,
                isManual: $isManual,
                cheap_rate: $cheap_rate,
                fbcId: $fbcId,
                gclId: $gclId,
                url: $url,
                seats: $seats,
                sales_person_id: $sales_person_id,
                sales_person_id_for_report: $sales_person_id_for_report,
                is_upgrade: $is_upgrade,
                nextMandateAmount: $nextMandateAmount,
                transactionDateTime: $transactionDateTime,
                order_id: $order_id,
                appId: $appId,
            );

            if (!$saveData['success']){
                Log::error("Payment webhook failed - 18", ['saveData' => $saveData, 'userUid' => $user_data->uid, 'userEmail' => $user_data->email, 'request' => $request->all(), 'transaction_id' => $transaction_id, 'method' => $method, 'isManual' => $isManual, 'getPaymentData' => $getPaymentData]);
                return $saveData;
            }

            $successRes['is_trial'] = $saveData['is_trial'];
            $successRes['days'] = $saveData['days'];
        }

        $successRes['taData'] = $metaData;

        $isTempUserOrder = $order && is_array($order->raw_notes) && ($order->raw_notes['isTempUser'] ?? false);
        if ($order && $isTempUserOrder && $user_data->is_temp_user == 1) {
            $user_data->is_temp_user = 0;
            if (!isset($user_data->is_user_deleted) || !$user_data->is_user_deleted) {
                $user_data->save();
            }
        }

        return $successRes;
    }

    private static function savePurchaseData(
        Request $request,
        UserData $user_data,
                 $contact,
                 $assetDetail,
                 $transaction_id,
                 $currency_code,
                 $paidAmount,
                 $netAmount,
                 $promo_code_id,
                 $method,
                 $fromWhere,
                 $isManual,
                 $cheap_rate,
                 $fbcId,
                 $gclId,
                 $sales_person_id_for_report,
                 $transactionDateTime = null,
                 $order_id = null,
                 $appId = 1): void
    {
        $createdAt = self::formatTransactionDateTime($transactionDateTime);

        if ($assetDetail->type == 0 || $assetDetail->type == '0') $modelClass = PurchaseHistory::class;
        else return;

        if ($modelClass::where('transaction_id', $transaction_id)->where('product_id', $assetDetail->id)->exists()) return;

        $payment_id = self::generateID();
        while ($modelClass::where('payment_id', $payment_id)->exists()) {
            $payment_id = self::generateID();
        }

        if (!strcasecmp($currency_code, "INR")) {
            $currency_code = "INR";
            $amount = $assetDetail->inrVal;
        } else {
            $currency_code = "USD";
            $amount = $assetDetail->usdVal;
        }


        $lockKey = "save_data_{$transaction_id}_{$assetDetail->id}";
        $lock = Cache::lock($lockKey, 1); // Lock for 10 seconds

        try {
            if ($lock->get()) {
                if ($modelClass::where('transaction_id', $transaction_id)->where('product_id', $assetDetail->id)->exists()) return;
                $modelClass::firstOrCreate(
                    [
                        'transaction_id' => $transaction_id,
                        'product_id' => $assetDetail->id,
                    ],
                    [
                        'user_id' => $user_data->uid,
                        'contact_no' => $contact,
                        'product_id' => $assetDetail->id,
                        'product_type' => $assetDetail->type,
                        'order_id' => null,
                        'transaction_id' => $transaction_id,
                        'payment_id' => $payment_id,
                        'currency_code' => $currency_code,
                        'amount' => $amount,
                        'paid_amount' => $paidAmount,
                        'net_amount' => $netAmount,
                        'promo_code_id' => $promo_code_id,
                        'payment_method' => $method,
                        'from_where' => $fromWhere,
                        'fbc' => $fbcId,
                        'gclid' => $gclId,
                        'isManual' => $isManual,
                        'payment_status' => 1,
                        'status' => 1,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                        'app_id' => $appId,
                    ]
                );

                if ($assetDetail->type == 0 || $assetDetail->type == '0') {
                    if (empty($user_data->contact_no)) $user_data->contact_no = $contact;
                }

                DB::transaction(function () use (
                    $transaction_id,
                    $assetDetail,
                    $user_data,
                    $sales_person_id_for_report,
                    $contact,
                    $payment_id,
                    $currency_code,
                    $amount,
                    $paidAmount,
                    $netAmount,
                    $promo_code_id,
                    $method,
                    $fromWhere,
                    $fbcId,
                    $gclId,
                    $isManual,
                    $order_id,
                    $createdAt,
                    $appId
                ) {
                    $invoiceNo = MasterPurchaseHistory::generatePurchaseInvoiceNo(Carbon::parse($createdAt));
                    $masterPurchase = MasterPurchaseHistory::firstOrCreate(
                        [
                            'transaction_id' => $transaction_id,
                            'product_id' => $assetDetail->id,
                        ],
                        [
                            'user_id' => $user_data->uid,
                            'emp_id' => $sales_person_id_for_report,
                            'contact_no' => $contact,
                            'order_id' => $order_id,
                            'product_id' => $assetDetail->id,
                            'product_type' => MasterPurchaseHistory::$types[$assetDetail->type],
                            'transaction_id' => $transaction_id,
                            'payment_id' => $payment_id,
                            'currency_code' => $currency_code,
                            'amount' => $amount,
                            'paid_amount' => $paidAmount,
                            'net_amount' => $netAmount,
                            'promo_code_id' => $promo_code_id,
                            'payment_method' => $method,
                            'from_where' => $fromWhere,
                            'fbc' => $fbcId,
                            'gclid' => $gclId,
                            'isManual' => $isManual,
                            'status' => 1,
                            'invoice_no' => $invoiceNo,
                            'created_at' => $createdAt,
                            'updated_at' => $createdAt,
                            'app_id' => $appId,
                        ]
                    );
                });
            }

        } catch (Exception $e) {
            Log::error("Payment webhook failed - 19", ['request' => $request->all(), 'userUid' => $user_data->uid ?? null, 'userEmail' => $user_data->email ?? null, 'transaction_id' => $transaction_id, 'method' => $method, 'isManual' => $isManual, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine(), 'trace' => $e->getTraceAsString()]);
        }
    }

    private static function saveSubsData(
        UserData       $user_data,
                       $plan_id,
                       $totalPaidAmount,
                       $totalNetAmount,
                       $contact,
                       $transaction_id,
                       $subscriptionId,
                       $subscriptionType,
                       $tokenId,
                       $paymentMethodId,
                       $currency_code,
                       $promo_code_id,
        PaymentGateway $paymentGateway,
                       $fromWhere,
                       $isManual,
                       $cheap_rate,
                       $fbcId,
                       $gclId,
                       $url,
                       $seats,
                       $sales_person_id,
                       $sales_person_id_for_report,
                       $is_upgrade = 0,
                       $nextMandateAmount = 0,
                       $transactionDateTime = null,
                       $order_id = null,
                       $appId = 1,
    ): array
    {
        $createdAt = self::formatTransactionDateTime($transactionDateTime);

        $already = false;
        $is_e_mandate = TransactionLog::whereSubscriptionId($subscriptionId)->whereNotNull('subscription_id')->exists();

        $trial_days = 0;
        $is_trial = false;
        $cancellationReason = json_encode(["Change Plan"]);

        $promoData = PromoCode::find($promo_code_id);

        $isInr = strtoupper($currency_code) == "INR";
        $currency_code = $isInr ? 'INR' : 'USD';
        $plan_limit = [];

        $newPayMode = TransactionLog::$OFFER_PLAN;
        $newPlan = OfferPackage::with('plan')->where('string_id', $plan_id)->first();
        if (!$newPlan) {
            $newPayMode = TransactionLog::$NEW_PLAN;
            $newPlan = SubPlan::with('plan')->where('string_id', $plan_id)->first();
        }

        if ($newPlan && $newPlan->plan) {
            $validity = (int) $newPlan->validity;
            $price = (float) $newPlan->amount;
            $type = $newPayMode;

            if (!$is_e_mandate && $newPlan instanceof OfferPackage && !empty($newPlan->gateway_sub_id)) {
                $trial_days = (int) ($newPlan->trial_days ?? 0);
            }
            $is_trial = $trial_days > 0;
        } else {
            $subData = Subscription::find($plan_id);
            if (!$subData) return ["success" => false, "msg" => "plan not found"];
            $validity = $subData->validity;
            $trial_days = $subData->trial_days;
            $price = $isInr ? $subData->price : $subData->price_dollar;
            $type = TransactionLog::$OLD_PLAN;
            if (!$already && $isInr) $is_trial = $trial_days > 0;
        }

        if (!empty($plan_limit) && $is_trial) {
            $plan_limit = array_filter($plan_limit, function ($item) {
                return $item['slug'] !== 'ai_credit';
            });
            $plan_limit = array_values($plan_limit);
        }

        $plan_limit[] = [
            "sub_name" => "Device Limit",
            "slug" => "device_limit",
            "access_mode" => "lifetime",
            "limit" => $seats,
            "meta_value" => 1
        ];

        if ($promoData && empty($subscriptionId)) $validity = $validity + $promoData->additional_days;

        if ($tData = TransactionLog::whereTransactionId($transaction_id)->first()) {
            if ($tData->is_trial == 1) return ['success' => true, 'msg' => 'Purchase successfully.', 'is_trial' => true, 'days' => $tData->validity];
            return ['success' => true, 'msg' => 'Purchase successfully.'];
        }

        $payment_id = self::generateID();
        while (TransactionLog::where('payment_id', $payment_id)->exists()) {
            $payment_id = self::generateID();
        }

        if ($is_trial) $validity = $trial_days;

        $total_count = 0;
        $nextAmount = $nextMandateAmount;
        $sub_plan_id = null;
        if (!empty($subscriptionId)) {
            try {
                if (strtolower($paymentGateway->name) === 'razorpay') {
                    /** @var Api $razorpay */
                    $razorpay = $paymentGateway->client;

                    if ($subscriptionType == SubscriptionType::TOKENIZE->value) {
                        if (empty($nextAmount)) {
                            $nextAmount = $price;
                        }
                        $sub_plan_id = $plan_id;
                    } else {
                        $data = $razorpay->subscription->fetch($subscriptionId)->toArray();
                        $sub_plan_id = $data['plan_id'];
                        $planData = $razorpay->plan->fetch($data['plan_id'])->toArray();
                        $nextAmount = $planData['item']['amount'] / 100;
                        $total_count = $data['total_count'];
                    }
                } else if (strtolower($paymentGateway->name) === 'stripe') {
                    /** @var StripeClient $stripeClient */
                    $stripeClient = $paymentGateway->client;

                    if ($subscriptionType == SubscriptionType::TOKENIZE->value) {
                        if (empty($nextAmount)) {
                            $nextAmount = $price;
                        }
                        $sub_plan_id = $plan_id;
                    } else {
                        $data = $stripeClient->subscriptions->retrieve($subscriptionId);
                        $sub_plan_id = $data['plan']['id'];
                        $nextAmount = $data['plan']['amount'] / 100;
                    }
                } else if (in_array(strtolower($paymentGateway->name), ['phonepe_pg', 'cashfree'])) {
                    if (empty($nextAmount)) {
                        $nextAmount = $price;
                    }
                    $sub_plan_id = $plan_id;
                }
            } catch (Exception $e) {
                Log::error("saveSubsData: Fetch subscription details failed", [
                    'subscriptionId' => $subscriptionId,
                    'gateway' => $paymentGateway->name,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $startDate = Carbon::parse($createdAt);
        $endDate = Carbon::parse($createdAt)->addDays($validity);

        try {
            TransactionLog::firstOrCreate(
                ['transaction_id' => $transaction_id],
                [
                    'plan_id' => $plan_id,
                    'emp_id' => $sales_person_id_for_report,
                    'by_sales_team' => empty($sales_person_id) ? 0 : 1,
                    'subscription_id' => $subscriptionId,
                    'subscription_is_active' => empty($subscriptionId) ? 0 : 1,
                    'user_id' => $user_data->uid,
                    'contact_no' => $contact,
                    'order_id' => null,
                    'transaction_id' => $transaction_id,
                    'payment_id' => $payment_id,
                    'currency_code' => $currency_code,
                    'price_amount' => $price,
                    'paid_amount' => $totalPaidAmount,
                    'net_amount' => $totalNetAmount,
                    'next_amount' => $nextAmount,
                    'coins' => 0,
                    'discount' => 0,
                    'promo_code_id' => $promo_code_id,
                    'payment_method' => $paymentGateway->name,
                    'from_where' => $fromWhere,
                    'fbc' => $fbcId,
                    'gclid' => $gclId,
                    'isManual' => $isManual,
                    'validity' => $validity,
                    'yearly' => $validity >= 365 ? 1 : 0,
                    'plan_limit' => json_encode($plan_limit),
                    'type' => $type,
                    'is_trial' => $is_trial ? 1 : 0,
                    'is_e_mandate' => $is_e_mandate ? 1 : 0,
                    'url' => $url,
                    'payment_status' => 1,
                    'status' => 1,
                    'app_id' => $appId,
                    'expired_at' => $endDate,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]
            );

            DB::transaction(function () use (
                $transaction_id,
                $user_data,
                $sales_person_id_for_report,
                $sales_person_id,
                $contact,
                $type,
                $plan_id,
                $subscriptionId,
                $payment_id,
                $currency_code,
                $price,
                $totalPaidAmount,
                $totalNetAmount,
                $nextAmount,
                $promo_code_id,
                $paymentGateway,
                $fromWhere,
                $fbcId,
                $gclId,
                $isManual,
                $validity,
                $plan_limit,
                $is_trial,
                $is_e_mandate,
                $url,
                $endDate,
                $is_upgrade,
                $order_id,
                $createdAt,
                $appId
            ) {
                $invoiceNo = MasterPurchaseHistory::generatePurchaseInvoiceNo(Carbon::parse($createdAt));
                $masterPurchase = MasterPurchaseHistory::firstOrCreate(
                    ['transaction_id' => $transaction_id],
                    [
                        'user_id' => $user_data->uid,
                        'emp_id' => $sales_person_id_for_report,
                        'by_sales_team' => empty($sales_person_id) ? 0 : 1,
                        'contact_no' => $contact,
                        'order_id' => $order_id,
                        'product_type' => MasterPurchaseHistory::$sub_type[$type],
                        'product_id' => $plan_id,
                        'subscription_id' => $subscriptionId,
                        'subscription_is_active' => empty($subscriptionId) ? 0 : 1,
                        'transaction_id' => $transaction_id,
                        'payment_id' => $payment_id,
                        'currency_code' => $currency_code,
                        'amount' => $price,
                        'paid_amount' => $totalPaidAmount,
                        'net_amount' => $totalNetAmount,
                        'next_amount' => $nextAmount,
                        'promo_code_id' => $promo_code_id,
                        'payment_method' => $paymentGateway->name,
                        'from_where' => $fromWhere,
                        'fbc' => $fbcId,
                        'gclid' => $gclId,
                        'isManual' => $isManual,
                        'validity' => $validity,
                        'yearly' => $validity >= 365 ? 1 : 0,
                        'plan_limit' => json_encode($plan_limit),
                        'is_trial' => $is_trial ? 1 : 0,
                        'is_e_mandate' => $is_e_mandate ? 1 : 0,
                        'url' => $url,
                        'status' => 1,
                        'expired_at' => $endDate,
                        'is_upgrade' => $is_upgrade,
                        'invoice_no' => $invoiceNo,
                        'app_id' => $appId,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]
                );
            });

            if (!empty($subscriptionId)) {
                if ($paymentGateway->name == "phonepe_pg") {
                    $delay = self::getPreDebitNotificationDelay($createdAt, $validity - 1);
                    self::dispatchPreDebitNotification($delay, $paymentGateway->name, $subscriptionId, $nextAmount, true);
                } elseif (strtolower($paymentGateway->name) === 'razorpay' && $tokenId && $subscriptionType == SubscriptionType::TOKENIZE->value) {
                    $delay = self::getPreDebitNotificationDelay($createdAt, $validity - 1);
                    self::dispatchPreDebitNotification($delay, $paymentGateway->name, $tokenId);
                } elseif (strtolower($paymentGateway->name) === 'stripe' && $tokenId && $subscriptionType == SubscriptionType::TOKENIZE->value) {
                    $delay = self::getPreDebitNotificationDelay($createdAt, $validity);
                    self::dispatchPreDebitNotification($delay, $paymentGateway->name, $tokenId);
                } elseif (strtolower($paymentGateway->name) === 'cashfree') {
                    $delay = self::getPreDebitNotificationDelay($createdAt, $validity - 1);
                    self::dispatchPreDebitNotification($delay, $paymentGateway->name, $subscriptionId, $nextAmount, true);
                }
            }

            $models = [
                TransactionLog::class,
                MasterPurchaseHistory::class
            ];

            foreach ($models as $model) {
                /** @var class-string<TransactionLog|MasterPurchaseHistory> $model */
                $latest = $model::where('user_id', $user_data->uid)
                    ->latest('id') // or 'created_at' if you use timestamps
                    ->first();

                $model::where('user_id', $user_data->uid)
                    ->where('id', '!=', optional($latest)->id) // optional handles null case
                    ->update(['status' => '0']);

                $model::where('user_id', $user_data->uid)
                    ->where('id', '!=', optional($latest)->id) // optional handles null case
                    ->whereNotNull('subscription_id')
                    ->where('subscription_id', $subscriptionId) // optional handles null case
                    ->update(['subscription_is_active' => '0', 'cancellation_reason' => json_encode(["recurred"])]);
            }

            $user_data->is_premium = "1";
            if (!isset($user_data->is_user_deleted) || !$user_data->is_user_deleted) {
                $user_data->save();
            }

            $oldDatas = UserSubscriptions::where('user_id', $user_data->uid)
                ->where('status', '!=', 'cancelled')
                ->whereNotNull('gateway_subscription_id')
                ->where('gateway_subscription_id', "!=", $subscriptionId)
                ->get();

            $razorpayGateway = PaymentGateway::initByGateway('razorpay', null);
            $stripeGateway = PaymentGateway::initByGateway('stripe', null);
            $phonepeGateway = PaymentGateway::initByGateway('phonepe_pg', null);
            $cashfreeGateway = PaymentGateway::initByGateway('cashfree', null);

            /** @var UserSubscriptions[] $oldDatas */
            foreach ($oldDatas as $oldData) {
                if ($oldData->payment_gateway == "razorpay") {
                    $errorMsg = RazorpayGateway::cancelSubscription($razorpayGateway, $oldData, $user_data);
                } else if ($oldData->payment_gateway == "stripe") {
                    $errorMsg = StripeGateway::cancelSubscription($stripeGateway, $oldData);
                } else if ($oldData->payment_gateway == "phonepe_pg") {
                    $errorMsg = PhonepeGateway::cancelSubscription($phonepeGateway, $oldData);
                } else if ($oldData->payment_gateway == "cashfree") {
                    $errorMsg = CashfreeGateway::cancelSubscription($cashfreeGateway, $oldData);
                }

                if (empty($errorMsg)) {
                    $oldData->status = 'cancelled';
                    $oldData->cancellation_reason = $cancellationReason;
                    $oldData->save();
                }
            }

            MasterPurchaseHistory::where('user_id', $user_data->uid)
                ->where('subscription_is_active', 1)
                ->whereNotNull('subscription_id')
                ->where('subscription_id', "!=", $subscriptionId)
                ->update(['subscription_is_active' => 0, 'cancellation_reason' => $cancellationReason, 'subscription_status' => 'cancelled']);

            MasterPurchaseHistory::whereUserId($user_data->uid)->update(['total_purchases' => MasterPurchaseHistory::whereUserId($user_data->uid)->count()]);

            if (!empty($subscriptionId) && !empty($sub_plan_id)) {

                if (!UserSubscriptions::whereGatewaySubscriptionId($subscriptionId)->exists()) {
                    $res = new UserSubscriptions();
                    $res->user_id = $user_data->uid;
                    $res->plan_id = $sub_plan_id;
                    $res->payment_gateway = strtolower($paymentGateway->name);
                    $res->gateway_subscription_id = $subscriptionId;
                    $res->subscription_type = $subscriptionType;
                    $res->token_id = $tokenId;
                    $res->payment_method_id = $paymentMethodId;
                    $res->currency = $currency_code;
                    $res->amount = $nextAmount;
                    $res->status = "active";
                    $res->is_trial = $is_trial ? 1 : 0;
                    $res->trial_start = $is_trial ? $startDate : null;
                    $res->trial_end = $is_trial ? $endDate : null;
                    $res->current_start = $startDate;
                    $res->current_end = $endDate;
                    $res->total_count = $total_count;
                    $res->paid_count = MasterPurchaseHistory::whereSubscriptionId($subscriptionId)->count();
                    $res->created_at = $createdAt;
                    $res->updated_at = $createdAt;
                    $res->save();
                } else {
                    UserSubscriptions::whereGatewaySubscriptionId($subscriptionId)->update(['paid_count' => MasterPurchaseHistory::whereSubscriptionId($subscriptionId)->count()]);
                }
            }

        } catch (Exception $e) {
            Log::error("saveSubsData exception:", [
                'user_id' => $user_data->uid ?? null,
                'plan_id' => $plan_id,
                'transaction_id' => $transaction_id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return ["success" => false, "msg" => $e->getMessage(), "is_e_mandate" => false, "by_sales_team" => false, "is_offer_sub" => false];
        }

        $isOfferSub = MasterPurchaseHistory::$sub_type[$type] == 'offer_sub';
        return ["success" => true, "msg" => "done", "is_e_mandate" => $is_e_mandate, "by_sales_team" => !empty($sales_person_id), 'is_trial' => $is_trial, 'days' => $validity, "is_offer_sub" => $isOfferSub];
    }

    private static function formatTransactionDateTime($transactionDateTime): string
    {
        if (empty($transactionDateTime)) {
            return now()->format('Y-m-d H:i:s');
        }

        try {
            return Carbon::parse($transactionDateTime)->format('Y-m-d H:i:s');
        } catch (Exception) {
            return now()->format('Y-m-d H:i:s');
        }
    }

    private static function getPreDebitNotificationDelay(string $createdAt, int $days): ?Carbon
    {
        $delay = Carbon::parse($createdAt)->addDays($days);

        return $delay->isFuture() ? $delay : null;
    }

    private static function dispatchPreDebitNotification(?Carbon $delay, ...$payload): void
    {
        if ($delay) PreDebitNotificationJob::dispatch(...$payload)->delay($delay);
        else PreDebitNotificationJob::dispatch(...$payload);
    }

    public static function generateID($length = 10): string
    {
        $pool = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        return 'pay_' . substr(str_shuffle(str_repeat($pool, $length)), 0, $length);
    }
}
