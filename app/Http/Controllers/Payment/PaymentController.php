<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Payment\Gateways\CashfreeGateway;
use App\Http\Controllers\Payment\Gateways\NewRazorpayGateway;
use App\Http\Controllers\Payment\Gateways\PhonePeGateway;
use App\Http\Controllers\Payment\Gateways\RazorpayGateway;
use App\Http\Controllers\Payment\Gateways\StripeGateway;
use App\Http\Controllers\Utils\ApiController;
use App\Http\Controllers\Utils\DomainChecker;
use App\Http\Controllers\Utils\HelperController;
use App\Jobs\ChangeStatusJob;
use App\Models\Order;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use App\Models\PurchaseHistory;
use App\Models\Revenue\MasterPurchaseHistory;
use App\Models\Revenue\UserSubscriptions;
use App\Models\Subscription;
use App\Models\TransactionLog;
use App\Models\UserData;
use App\Services\Payment\PaymentCustomerService;
use App\Services\Payment\PaymentPricingService;
use App\Services\Payment\PaymentPurchaseService;
use App\Services\PaymentGateway;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PhonePe\payments\v2\standardCheckout\StandardCheckoutClient;
use Razorpay\Api\Api;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class PaymentController extends ApiController
{

    public static int $FREE_TEMPLATE_DISCOUNT = 50;

    function refreshTransaction(Request $request, $id = null): array|string
    {

        //        if (!DomainChecker::isPanel($request)) return "error";

        if ($id) {
            $gateway = $request->query('gateway');
            if (!$gateway) return "gateway not defined";
            return PaymentPurchaseService::enterTransData(
                request: $request,
                transaction_id: $id,
                method: $gateway,
                currency_code: "INR",
                isManual: 1,
                getPaymentData: true
            );
        }

        try {

            $errors = [];
            $data = [];

            $paymentGateway = PaymentGateway::initByGateway('razorpay', null);
            if (!$paymentGateway) {
                $errors[] = "Razorpay init failed";
            } else {
                /** @var Api $razorpay */
                $razorpay = $paymentGateway->client;
                $datas = $razorpay->payment->all(array('count' => '100'));
                $datas = $datas->toArray();
                foreach ($datas['items'] as $value) {

                    if (MasterPurchaseHistory::whereTransactionId($value['id'])->exists()) continue;

                    if ($value['status'] == 'captured') {
                        //                    if (!$this->isTester($value['notes']['user_id'])) {
                        $result = PaymentPurchaseService::enterTransData(
                            request: $request,
                            transaction_id: $value['id'],
                            method: 'Razorpay',
                            currency_code: "INR",
                            isManual: 1,
                            getPaymentData: true);
                        $data[] = $result;
                        //                    }
                    }
                }
            }

            $paymentGateway = PaymentGateway::initByGateway('stripe', null);
            if (!$paymentGateway) {
                $errors[] = "Stripe init failed";
            } else {
                /** @var StripeClient $stripe */
                $stripe = $paymentGateway->client;
                $datas = $stripe->charges->all(['limit' => 100]);
                $datas = $datas->toArray();
                foreach ($datas['data'] as $value) {

                    if (MasterPurchaseHistory::whereTransactionId($value['balance_transaction'])->exists()) continue;

                    if ($value['amount'] == $value['amount_captured'] && $value['amount_refunded'] === 0 && $value['amount'] > 100) {
                        //                    if (!$this->isTester($value['metadata']['user_id'])) {
                        $result = PaymentPurchaseService::enterTransData(
                            request: $request,
                            transaction_id: $value['balance_transaction'],
                            method: 'Stripe',
                            currency_code: $value['currency'],
                            isManual: 1,
                            getPaymentData: true);
                        $data[] = $result;
                        //                    }
                    }
                }
            }

            $paymentGateway = PaymentGateway::initByGateway('phonepe_pg', null);
            if (!$paymentGateway) {
                $errors[] = "PhonePe init failed";
            } else {
                /** @var StandardCheckoutClient $phonepe */
                $phonepe = $paymentGateway->client;
                $datas = Order::whereGateway('phonepe_pg')->where("status", "!=", "failed")->limit(100)->get();
                foreach ($datas as $value) {
                    try {
                        $phonepeData = $phonepe->getOrderStatus($value->crafty_id, true);
                        if ($phonepeData->getState() === 'COMPLETED' && !MasterPurchaseHistory::whereTransactionId($value->crafty_id)->exists()) {

                            $paidAmount = $phonepeData->getAmount() / 100;

                            $value->payment_id = $value->crafty_id;
                            $value->paid = $paidAmount;
                            $value->status = 'paid';
                            $value->save();

                            $result = PaymentPurchaseService::enterTransData(
                                request: $request,
                                transaction_id: $value->crafty_id,
                                method: 'phonepe_pg',
                                currency_code: "INR",
                                isManual: 1,
                                getPaymentData: true);
                            $data[] = $result;
                        }
                    } catch (Exception $e) {
                        $errors[] = "PhonePe order status check failed for order ID: {$value->crafty_id}, error: {$e->getMessage()}";
                    }
                }
            }
            $response['success'] = true;
            $response['message'] = 'Done';
            $response['data'] = $data;
            $response['errors'] = $errors;

        } catch (Exception $e) {
            $response['success'] = false;
            $response['data'] = $data;
            $response['errors'] = $errors;
            $response['message'] = $e->getMessage();
        }

        return $response;
    }

    function checkPromoCode(Request $request): array|string
    {
        $ipData = HelperController::getIpAndCountry($request);
        $amount = $request->get('amount');
        $code = $request->get('code');
        $show24Buyers = $request->get('sb', false);

        $data = PaymentPricingService::cpm($request, $amount, $code, $ipData['cur']);
        $currency = $ipData['cur'];
        $curSymbol = $currency === "INR" ? '₹' : '$';
        $data['curSymbol'] = $curSymbol;

        if ($currency === 'INR') $discount = round($amount * self::$FREE_TEMPLATE_DISCOUNT / 100);
        else $discount = $amount * self::$FREE_TEMPLATE_DISCOUNT / 100;

        $discAmount = $amount - $discount;
        $discAmount = number_format((float)$discAmount, 2, '.', '');

        $data['template_discount'] = self::$FREE_TEMPLATE_DISCOUNT;
        $data['template_amount'] = $curSymbol . $discAmount;

        if ($show24Buyers) {
            $models = [
                PurchaseHistory::class,
                TransactionLog::class,
            ];

            $last24Buyers = 0;
            foreach ($models as $model) {
                $last24Buyers += $model::where('created_at', '>=', now()->subHours(24))->count();
            }

            $data['last_24_hours_buyers'] = "$last24Buyers sold in last 24 hours";
        }
        return $this->sendResponse($data);
    }

    function getOrder(Request $request): array|string
    {
        $errorMsg = "Looks like this payment link was cancelled or already paid";

        $id = $request->get('id');
        if (is_null($id)) return $this->failed(msg: "Parameters missing!");

        $order = Order::whereCraftyId($id)->whereStatus('failed')->first();
        if (!$order) return $this->successed(msg: $errorMsg);

        $user_data = UserData::where("uid", $order->user_id)->first();
        if (!$user_data) return $this->failed(msg: "Invalid User");

        $ipData = HelperController::getIpAndCountry($request);

        $description = 'Premium Assets';
        $purchaseData = null;
        $promo = true;
        $id = null;
        $amount = 0;
        $offer_amount = 0;
        $offer_amount_str = null;
        $isInr = $order->currency === "INR";
        $offerMsg = null;
        $autoTrigger = false;

        if ($order->type === 'old_sub') {
            $purchaseData = Subscription::getSubs(ids: [$order->plan_id], currency: $order->currency, status: null);
            if (!$purchaseData) return $this->failed(msg: "Invalid Payment");
            $purchaseData = $purchaseData[0];
            $description = $purchaseData['package_name'];
            $id = "" . $purchaseData['id'];
            $amount = $purchaseData['price'];
        } else if ($order->type === 'new_sub') {
            $subPlan = SubPlan::with('plan')->where('string_id', $order->plan_id)->first();
            if (!$subPlan || !$subPlan->plan) return $this->failed(msg: "Invalid Payment");
            $description = $subPlan->plan->name;
            $id = $subPlan->string_id;
            $amount = (float)$subPlan->amount;
            $purchaseData = [
                'id' => $subPlan->string_id,
                'package_name' => $description,
                'validity' => $subPlan->validity,
                'price' => $amount,
            ];
        } else if ($order->type === 'offer_sub') {
            $offerPackage = OfferPackage::with('plan')->where('string_id', $order->plan_id)->first();
            if (!$offerPackage || !$offerPackage->plan) return $this->failed(msg: "Invalid Payment");
            $description = $offerPackage->plan->name;
            $id = $offerPackage->string_id;
            $amount = (float)($offerPackage->trial_amount > 0 ? $offerPackage->trial_amount : $offerPackage->amount);
            $purchaseData = [
                'id' => $offerPackage->string_id,
                'package_name' => $description,
                'validity' => $offerPackage->validity,
                'price' => $amount,
                'trial_amount' => (float)$offerPackage->trial_amount,
                'trial_days' => (int)$offerPackage->trial_days,
            ];
        } else if ($order->type === 'template') {
            $amount = (float)$order->amount;
            $id = $order->plan_id;
            $purchaseData = [
                'data' => ['id' => $id],
                'amount' => $amount,
            ];
            if ($isInr) $discount = round($amount * self::$FREE_TEMPLATE_DISCOUNT / 100);
            else $discount = $amount * self::$FREE_TEMPLATE_DISCOUNT / 100;
            $offer_amount = $amount - $discount;
            if ($isInr) $offer_amount = number_format((float)$offer_amount);
            else $offer_amount = number_format((float)$offer_amount, 2);
            $offerMsg = self::$FREE_TEMPLATE_DISCOUNT . "% Discount applied";
            $offer_amount_str = ($isInr ? "₹" : "$") . $offer_amount;
            $autoTrigger = $isInr;
        }

        $purchaseData['offer_amount'] = (float)$offer_amount;
        $purchaseData['offer_amount_str'] = $offer_amount_str;

        $returnRes['id'] = $id;
        $returnRes['amount'] = (float)$amount;
        $returnRes['currency'] = $order->currency;
        $returnRes['promo'] = $promo;
        $returnRes['orderData'] = $purchaseData;
        $returnRes['name'] = '';
        $returnRes['offer'] = (bool)$order->has_offer;
        $returnRes['offer_msg'] = $offerMsg;
        $returnRes['has_offer'] = (bool)$offerMsg;
        $returnRes['type'] = $order->gateway;
        $returnRes['auto_trigger'] = $autoTrigger;

        //        if (!is_null($order->razorpay_order_id)) {
        if ($order->gateway === 'razorpay') {
            $paymentGateway = PaymentGateway::initByGateway('razorpay', null);
            if (!$paymentGateway) return $this->failed(msg: "Razorpay init failed");

            if (!$promo) {
                $payment_data = [];
                $payment_data['key'] = $paymentGateway->credentials['publishable_key'];
                $payment_data['name'] = config('app.name', 'Payment Gateway');
                $payment_data['description'] = $description;
                if (str_starts_with($order->razorpay_order_id, "sub_")) {
                    $payment_data['subscription_id'] = $order->razorpay_order_id;
                } else {
                    $payment_data['customer_id'] = $user_data->razorpay_cus_id;
                    $payment_data['order_id'] = $order->razorpay_order_id;
                }
                $payment_data['remember_customer'] = True;
                $payment_data['notes'] = ['craftyId' => $order->crafty_id];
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

                if ($user_data->contact_no) {
                    $payment_data['prefill'] = ['contact' => $user_data->contact_no];
                }

                if (!DomainChecker::isAllowedIps($ipData['ip'])) {
                    ChangeStatusJob::dispatch($order->id)->delay(now()->addMinutes(5));
                }

                $returnRes['paymentData'] = $payment_data;
            }

            $returnRes['type'] = 'razorpay';
            $returnRes['create'] = $promo;

        } else if ($order->gateway === 'stripe') {
            try {
                $paymentGateway = PaymentGateway::initByGateway('stripe', null);
                if (!$paymentGateway) return $this->failed(msg: "Stripe init failed");
                $stripe = $paymentGateway->client;

                $datas = $stripe->customers->allPaymentMethods($user_data->stripe_cus_id, ['type' => 'card']);
                $returnRes['type'] = 'stripe';
                $returnRes['create'] = true;
                $returnRes['pm_data'] = [
                    'email' => $user_data->email,
                    'data' => $datas,
                    'ipData' => ['ip' => '', 'cc' => $isInr ? 'IN' : 'US', 'cn' => '', 'cur' => $order->currency]
                ];
            } catch (ApiErrorException|Exception $e) {
                return $this->successed(msg: $errorMsg);
            }
        }

        return $this->successed(datas: $returnRes);
    }

    function cancelSubscription(Request $request): array|string
    {
        $reason = $request->get('reason');
        $comment = $request->get('comment');

        if (empty($reason)) return $this->failed(msg: "Invalid Params");

        $reason = json_decode($reason, true);
        if (!is_array($reason)) return $this->failed(msg: "Reason not valid");

        $comment = 'comment => ' . $comment;
        $reason[] = $comment;

        $userData = UserData::whereUid($this->uid)->first();
        if (!$userData) return $this->failed(msg: "User not found");

        $data = TransactionLog::whereUserId($this->uid)->whereSubscriptionIsActive(1)->first();
        if (!$data) return $this->failed(msg: "Unknown error");

        $data = UserSubscriptions::whereGatewaySubscriptionId($data->subscription_id)->first();
        if (!$data) return $this->failed(msg: "Unknown error");

        $paymentGateway = PaymentGateway::initByGateway($data->payment_gateway, null);
        if (!$paymentGateway) return $this->failed(msg: "Gateway init failed");

        $success = false;
        $errorMsg = null;

        if ($paymentGateway->name === 'razorpay') {
            $errorMsg = RazorpayGateway::cancelSubscription($paymentGateway, $data, $userData);
        } else if ($paymentGateway->name === 'stripe') {
            $errorMsg = StripeGateway::cancelSubscription($paymentGateway, $data);
        } else if ($paymentGateway->name === 'phonepe_pg') {
            $errorMsg = PhonePeGateway::cancelSubscription($paymentGateway, $data);
        } else if ($paymentGateway->name === 'cashfree') {
            $errorMsg = CashfreeGateway::cancelSubscription($paymentGateway, $data);
        }

        if (empty($errorMsg)) {
            $data->cancellation_reason = json_encode($reason);
            $data->status = 'cancelled';
            $success = $data->save();
        }

        if (!$success) return $this->failed(msg: $errorMsg ?? "Please try after sometime");

        MasterPurchaseHistory::whereSubscriptionId($data->gateway_subscription_id)->whereSubscriptionIsActive(1)->update(['subscription_status' => 'cancelled', 'cancellation_reason' => json_encode($reason)]);
        TransactionLog::whereSubscriptionId($data->gateway_subscription_id)->whereSubscriptionIsActive(1)->update(['subscription_status' => 'cancelled', 'cancellation_reason' => json_encode($reason)]);

        return $this->successed(msg: "Your subscription has been canceled successfully");
    }

    function listMethods(Request $request): array|string
    {
        $this->uid = $request->input("u", $this->uid);
        $ipData = HelperController::getIpAndCountry($request);
        $user_data = UserData::where("uid", $this->uid)->first();

        if (!$user_data || $request->offer === true) {
            return $this::successed(datas: [
                'email' => '',
                'data' => ['data' => []],
                'ipData' => $ipData
            ]);
        }

        $paymentGateway = PaymentGateway::initByGateway('stripe', null);
        if (!$paymentGateway) return $this->failed(msg: "Stripe init failed");

        $stripeCusId = PaymentCustomerService::createUserPaymentGatewayRefId($user_data, null, $paymentGateway);

        return $this::successed(datas: [
            'email' => $user_data->email,
            'data' => $paymentGateway->client->customers->allPaymentMethods($stripeCusId, ['type' => 'card']),
            'ipData' => $ipData
        ]);

    }

    function updatePm(Request $request): array|string
    {
        $this->uid = $request->input("u", $this->uid);
        $pmId = $request->get('pm');
        $billing_details = $request->get('billing_details');
        $month = $request->get('month');
        $year = $request->get('year');

        $user = UserData::whereUid($this->uid)->first();
        if (empty($pmId) || empty($user) || empty($user->stripe_cus_id) || empty($billing_details) || empty($month) || empty($year)) return $this->failed("Parameters missing!");

        $isExists = UserSubscriptions::wherePaymentMethodId($pmId)->whereSubscriptionType(SubscriptionType::TOKENIZE->value)->whereStatus('active')->exists();
        if ($isExists) return $this->failed("Payment method is used by an active subscription.");

        $paymentGateway = PaymentGateway::initByGateway('stripe', null);
        if (!$paymentGateway) return $this->failed(msg: "Stripe init failed");
        $stripeClient = $paymentGateway->client;

        $billingDatas = json_decode($billing_details, true);

        try {
            $customer = $stripeClient->customers->retrieve($user->stripe_cus_id);
            $paymentMethod = $stripeClient->paymentMethods->retrieve($pmId);

            if (empty($paymentMethod->customer) || $paymentMethod->customer !== $customer->id) {
                return $this->failed(msg: "Unable to edit payment method.");
            }

            $subscriptions = $stripeClient->subscriptions->all([
                'customer' => $customer->id,
                'status' => 'all',
                'limit' => 100,
            ]);

            foreach ($subscriptions->data as $subscription) {
                if (in_array($subscription->status, ['active', 'past_due'], true) && $subscription->default_payment_method === $pmId) {
                    return $this->failed(msg: "Payment method is used by an active or past due subscription.");
                }
            }

            $data = $stripeClient->paymentMethods->update($pmId, ['billing_details' => $billingDatas, 'card' => ['exp_month' => $month, 'exp_year' => $year]]);

            return $this->successed(datas: ['data' => $data]);

        } catch (\Exception $e) {
            return $this->failed();
        }
    }

    function detachPm(Request $request): array|string
    {
        $this->uid = $request->input("u", $this->uid);
        $pmId = $request->get('pm');
        $user = UserData::whereUid($this->uid)->first();
        if (empty($pmId) || empty($user) || empty($user->stripe_cus_id)) return $this->failed("Parameters missing!");

        $isExists = UserSubscriptions::wherePaymentMethodId($pmId)->whereSubscriptionType(SubscriptionType::TOKENIZE->value)->whereStatus('active')->exists();
        if ($isExists) return $this->failed("Payment method is used by an active subscription.");

        $paymentGateway = PaymentGateway::initByGateway('stripe', null);
        if (!$paymentGateway) return $this->failed(msg: "Stripe init failed");
        $stripeClient = $paymentGateway->client;

        try {
            $customer = $stripeClient->customers->retrieve($user->stripe_cus_id);
            $paymentMethod = $stripeClient->paymentMethods->retrieve($pmId);

            if (empty($paymentMethod->customer) || $paymentMethod->customer !== $customer->id) {
                return $this->failed(msg: "Unable to detach payment method.");
            }

            if ($customer->invoice_settings->default_payment_method === $pmId) return $this->failed(msg: "Cannot detach default payment method.");

            $subscriptions = $stripeClient->subscriptions->all([
                'customer' => $customer->id,
                'status' => 'all',
                'limit' => 100,
            ]);

            foreach ($subscriptions->data as $subscription) {
                if (in_array($subscription->status, ['active', 'past_due'], true) && $subscription->default_payment_method === $pmId) {
                    return $this->failed(msg: "Payment method is used by an active or past due subscription.");
                }
            }

            $data = $stripeClient->paymentMethods->detach($pmId, []);

            return $this->successed(datas: ['data' => $data]);
        } catch (\Exception $e) {
            return $this->failed();
        }
    }

    function createOrder(Request $request): array|string
    {
        $this->uid = $request->input("u", $this->uid);
        $paymentMethodId = $request->get('id');
        $name = $request->get('name');
        $number = $request->get('number');
        $email = $request->get('email');
        $refId = $request->get('ref');
        $url = $request->get('url');
        $seats = $request->get('seats', 1);
        $offerApplied = $request->get('offer', false);
        $addOns = $request->get('add_ons');

        if (empty($addOns)) {
            $addOns = [];
        }

        if (is_string($addOns)) {
            $addOns = json_decode($addOns, true);
        }

        $assetDetails = $request->get('p');
        $from = $request->cookie('from') ?? $request->get('from') ?? 'Web';
        $code = $request->get('code');

        if ($assetDetails == null) {
            Log::error("Order creation failed - 2", ['assetDetails' => $assetDetails, 'request' => $request->all()]);
            return $this->failed(msg: "Parameters missing!");
        }

        $ipData = HelperController::getIpAndCountry($request);
        $currency = $ipData['cur'];
        $fromAllowedIp = DomainChecker::isAllowedIps($ipData['ip']);

        if (strtoupper($currency) != "INR") $currency = "USD";

        $isInr = $currency === "INR";

        if ($refId) {
            $order = Order::whereCraftyId($refId)->first();
            if ($order) $this->uid = $order->user_id;
        }

        if ($name && $email && $number) {
            $user_data = UserData::whereEmail($email)->first();
            if (!$user_data) {
                $user_data = UserData::create([
                    'uid' => HelperController::generateID(length: 16),
                    'name' => $name,
                    'email' => $email,
                    'contact_no' => $number,
                    'is_temp_user' => 1,
                ]);
            }
        } else {
            $user_data = UserData::where("uid", $this->uid)->first();
        }

        if (!$user_data){
            Log::error("Order creation failed - 4", ['user_data' => $user_data, 'userEmail' => $email, 'request' => $request->all()]);
            return $this->failed(msg: "Error");
        }

        $this->uid = $user_data->uid;

        $paymentDetails = PaymentPricingService::getPaymentDetails(
            request: $request,
            user_data: $user_data,
            ipData: $ipData,
            assetDetails: $assetDetails,
            code: $code,
            offerApplied: $offerApplied,
            url: $url,
            seats: $seats,
            from: $from,
            uid: $this->uid,
            fromAllowedIp: $fromAllowedIp,
        );

        if (!$paymentDetails['success']) {
            Log::error("Order creation failed - 5", ['userUid' => $user_data->uid, 'email' => $user_data->email, 'paymentDetails' => $paymentDetails, 'request' => $request->all()]);
            return $paymentDetails;
        }

        /** @var PaymentGateway $paymentGateway */
        $paymentGateway = $paymentDetails['paymentGateway'];
        if (!$paymentGateway) {
            Log::error("Order creation failed - 6", ['userUid' => $user_data->uid, 'email' => $user_data->email, 'paymentDetails' => $paymentDetails, 'request' => $request->all()]);
            return $this->failed(msg: "Gateway init failed");
        }

        $paymentGatewayRefId = PaymentCustomerService::createUserPaymentGatewayRefId(user_data: $user_data, number: $number, paymentGateway: $paymentGateway);
        if (!$paymentGatewayRefId) {
            Log::error("Order creation failed - 7", ['userUid' => $user_data->uid, 'email' => $user_data->email, 'paymentGatewayRefId' => $paymentGatewayRefId, 'request' => $request->all()]);
            return $this->failed(msg: "User error!");
        }

        $assetDetails = $paymentDetails['assetDetails'];
        $amount = $paymentDetails['amount'];
        $payMode = $paymentDetails['payMode'];
        $promoCodeId = $paymentDetails['promoCodeId'];
        $description = $paymentDetails['description'];
        $eventData = $paymentDetails['eventData'];
        $validity = $paymentDetails['validity'];
        $subId = $paymentDetails['subId'];
        $isMeta = $paymentDetails['isMeta'];
        $trialDays = $paymentDetails['trial_days'];
        $nextMandateAmount = $paymentDetails['nextMandateAmount'];
        $isUpgrade = $paymentDetails['is_upgrade'] ?? 0;

        if ($payMode !== 'template') $offerApplied = false;

        /** @var Subscription|OfferPackage|SubPlan|null $planData */
        $planData = $paymentDetails['planData'];

        $isSubscription = !empty($subId);

        $gatewayType = $paymentGateway->name;

        if ($gatewayType === 'stripe' && !$paymentMethodId) {
            $stripe_data = [
                'pmData' => $paymentGateway->client->customers->allPaymentMethods($paymentGatewayRefId, ['type' => 'card']),
                'email' => $user_data->email,
                'ip' => $ipData
            ];
            return $this->successed(datas: ['stripe_data' => $stripe_data, 'type' => $gatewayType]);
        }

        $craftyId = Order::generateCraftyId();

        $newAddOns = [];

        if ($gatewayType === 'razorpay') {
            $datas = null;

            if ($isSubscription || $planData !== null) {
                $datas = NewRazorpayGateway::createRazorpayOrder(
                    paymentGateway: $paymentGateway,
                    user_data: $user_data,
                    craftyId: $craftyId,
                    amount: $amount,
                    currency: $currency,
                    razorpayCusId: $paymentGatewayRefId,
                    description: $description,
                    userAddOns: $newAddOns,
                    planData: $planData,
                    nextMandateAmount: $nextMandateAmount,
                );
                $tokenizeFailed = empty($datas) || is_string($datas) || !empty($datas['error_code']);
                if ($tokenizeFailed) {
                    Log::warning('NewRazorpayGateway tokenized order failed, falling back to RazorpayGateway', [
                        'craftyId' => $craftyId,
                        'response' => $datas,
                    ]);
                    $datas = null;
                }
            }

            if (empty($datas)) {
                $datas = RazorpayGateway::createRazorpayOrder(
                    paymentGateway: $paymentGateway,
                    user_data: $user_data,
                    craftyId: $craftyId,
                    trialDays: $trialDays,
                    isMeta: $isMeta,
                    promoCodeId: $promoCodeId,
                    subId: $subId,
                    amount: $amount,
                    validity: $validity,
                    currency: $currency,
                    razorpayCusId: $paymentGatewayRefId,
                    description: $description,
                    seats: $seats,
                    userAddOns: $newAddOns,
                );
            }
        } else if ($gatewayType === 'cashfree') {
            try {
                $datas = CashfreeGateway::createCashfreeOrder(
                    paymentGateway: $paymentGateway,
                    user_data: $user_data,
                    craftyId: $craftyId,
                    amount: $amount,
                    currency: $currency,
                    customerRefId: $paymentGatewayRefId,
                    userAddOns: $newAddOns,
                    number: $number,
                    subId: $subId,
                    nextMandateAmount: $nextMandateAmount,
                    planName: $description,
                    url: $url
                );
            } catch (\Exception $e) {
                Log::error("Order creation failed - 8", ['gateway' => $gatewayType, 'userUid' => $user_data->uid, 'userEmail' => $user_data->email, 'craftyId' => $craftyId, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine(), 'trace' => $e->getTraceAsString(), 'request' => $request->all()]);
                return $this->failed(msg: $e->getMessage());
            }
        } else if ($gatewayType === 'stripe') {
            $datas = StripeGateway::createStripeOrder(
                paymentGateway: $paymentGateway,
                craftyId: $craftyId,
                paymentMethodId: $paymentMethodId,
                isSubscription: $isSubscription,
                amount: $amount,
                currency: $currency,
                stripeCusId: $paymentGatewayRefId,
                userAddOns: $newAddOns,
                planData: $planData,
            );
        } else if ($gatewayType === 'phonepe_pg') {
            $datas = PhonePeGateway::createPhonepe(
                paymentGateway: $paymentGateway,
                isSubscription: $isSubscription,
                craftyId: $craftyId,
                amount: $amount,
                seats: $seats,
                userAddOns: $newAddOns,
                planData: $planData,
            );
        } else {
            Log::error("Order creation failed - 9", ['gateway' => $gatewayType, 'userUid' => $user_data->uid, 'userEmail' => $user_data->email, 'craftyId' => $craftyId, 'request' => $request->all()]);
            return $this->failed(datas: ['gateway' => $gatewayType]);
        }

        if (empty($datas) || is_string($datas) || (isset($datas['error_code']) && !empty($datas['error_code']))) {
            Log::error("Order creation failed - 10", ['datas' => $datas, 'gateway' => $gatewayType, 'userUid' => $user_data->uid, 'userEmail' => $user_data->email, 'craftyId' => $craftyId, 'request' => $request->all()]);
            return $this->failed(msg: "Empty Data", datas: ['datas' => $datas, 'gatewayType' => $gatewayType], showDecoded: $this->isTester());
        }
        $notes = [
            'isTempUser' => $user_data->is_temp_user == 1,
            'craftyId' => $craftyId,
            'plan_id' => $assetDetails,
            'amount' => $amount,
            'currency' => $currency,
            'fromWallet' => 0,
            'coins' => 0,
            'from' => $from,
            'pay_mode' => $payMode,
            'code' => $promoCodeId,
            'ip' => $ipData['ip'],
            'seats' => $seats,
            'eventData' => json_encode($eventData),
            'add_ons' => $newAddOns,
            'is_upgrade' => $isUpgrade,
            'next_mandate_amount' => $datas['next_mandate_amount'] ?? 0,
        ];

        $orderData = [
            'emp_id' => Order::getOrderAssignEmpId($this->uid),
            'user_id' => $this->uid,
            'plan_id' => $assetDetails,
            'crafty_id' => $craftyId,
            'contact_no' => $user_data->contact_no,
            'order_id' => $datas['id'] ?? null,
            'subscription_id' => $datas['subscription_id'] ?? null,
            'subscription_type' => $datas['subscription_type'] ?? null,
            'gateway' => $gatewayType,
            'status' => 'pending',
            'currency' => $currency,
            'amount' => $amount,
            'type' => $payMode,
            'has_offer' => $offerApplied ? 1 : 0,
            'raw_notes' => json_encode($notes),
            'show_data' => $fromAllowedIp ? 0 : 1,
            'url' => $url,
            'fbc' => $request->cookie('_fbclid'),
            'fbp' => $request->cookie('_caid'),
            'gclid' => $request->cookie('_gclid'),
            'wbraid' => $request->cookie('_wbraid'),
            'gbraid' => $request->cookie('_gbraid'),
            'gcl_au' => $request->cookie('_gcl_au'),
            'ga' => $request->cookie('_ga'),
            'app_id' => $request->appId,
            'userAgent' => $request->header('User-Agent', 'Unknown'),
            'ip_address' => $ipData['ip'],
        ];

        if (isset($datas['key'])) {
            $orderData[$datas['key']] = $datas['id'];
        }

        Order::create($orderData);

        return $this->successed(datas: ['data' => $datas['data'], 'type' => $gatewayType, 'amount' => $amount, 'currency' => $currency, 'crafty_id' => $craftyId]);
    }

    function webhook(Request $request): array|string
    {
        Log::info('payment.webhook.incoming', [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'ip' => $request->ip(),
            'payload' => $request->all(),
        ]);

        try {
            $method = $request->get('method');
            $transaction_id = $request->get('transaction_id');
            $currency_code = $request->get('currency_code');
            $isManual = $request->has('isManual') ? $request->get('isManual') : 1;

            if ($method == null || $transaction_id == null) {
                Log::error("Payment webhook failed - 11", ['method' => $method, 'transaction_id' => $transaction_id, 'isManual' => $isManual, 'request' => $request->all()]);
                return $this->failed(msg: "Parameters missing!");
            }

            $data = PaymentPurchaseService::enterTransData($request, $transaction_id, $method, $currency_code, $isManual);

            $success = $data['success'];
            $msg = $data['msg'];
            $is_trial = $data['is_trial'] ?? false;
            $days = $data['days'] ?? 0;

            if (!$success){
                Log::error("Payment webhook failed - 12", ['data' => $data, 'transaction_id' => $transaction_id, 'userUid' => ($data['user_data'] ?? null)?->uid, 'userEmail' => ($data['user_data'] ?? null)?->email, 'isManual' => $isManual, 'request' => $request->all()]);
                return $this->failed(msg: $msg);
            }
            return $this->successed(msg: $msg, datas: ['is_trial' => $is_trial, 'days' => $days]);

        } catch (\Exception $e) {
            Log::error("Payment webhook failed - 13", ['msg' => $msg ?? null, 'transaction_id' => $transaction_id ?? null, 'userUid' => ($data ?? null) ? ($data['user_data']->uid ?? null) : null, 'userEmail' => ($data ?? null) ? ($data['user_data']->email ?? null) : null, 'request' => $request->all(), 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine(), 'trace' => $e->getTraceAsString()]);
            return $this->failed(msg: $e->getMessage());
        }
    }

    public static function removeOrdersDuplicate(Order $order): void
    {
        Order::whereUserId($order->user_id)->whereIn('status', ['pending', 'failed'])->update(['status' => 'override']);
    }

}
