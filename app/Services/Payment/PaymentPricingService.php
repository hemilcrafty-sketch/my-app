<?php

namespace App\Services\Payment;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Utils\ApiController;
use App\Models\GlobalSetting;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use App\Models\Pricing\Template;
use App\Models\PromoCode;
use App\Models\PurchaseHistory;
use App\Models\Subscription;
use App\Models\TransactionLog;
use App\Models\UserData;
use App\Services\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentPricingService
{
    public static function getPaymentDetails(
        Request  $request,
        UserData $user_data,
        $ipData,
        $assetDetails,
        $code,
        $offerApplied,
        $url,
        $seats,
        $from,
        $uid,
        $fromAllowedIp = false,
    ): array {
        $validity = 0;
        $subId = null;
        $isMeta = false;
        $trial_days = 0;
        $trialAmount = 0;
        $tempAssetData = json_decode($assetDetails, true);
        $currency = $ipData['cur'];
        $isInr = strtoupper($currency) == "INR";
        $isUpgrade = false;
        $nextMandateAmount = 0;

        /** @var Subscription|OfferPackage|SubPlan|null $planData */
        $planData = null;

        $cheapRate = false;

        if ($tempAssetData && is_array($tempAssetData)) {
            $assetDatas = self::getAssetData($tempAssetData, $currency, $uid, $offerApplied, $cheapRate);
            if (!$assetDatas['success']) {
                $errData = !empty($assetDatas['is_already_purchased']) ? ['is_already_purchased' => true] : [];
                return ApiController::sendFailed(request: $request, msg: $assetDatas['message'], datas: $errData, showDecoded: true);
            }

            $payMode = $assetDatas['payMode'];
            $description = 'Premium Templates';
            $amount = $assetDatas['message'];
            $assetDetails = json_encode($assetDatas['datas']);

            $paymentGateway = PaymentGateway::initByType($payMode, $isInr ? "NATIONAL" : "INTERNATIONAL");
            if (!$paymentGateway) return ApiController::sendFailed(request: $request, msg: 'Gateway Error', showDecoded: true);
        } else {

            if (is_numeric($assetDetails)) {
                $res = Subscription::whereId($assetDetails)->whereStatus(1)->first();
                if (!$res) return ApiController::sendFailed(request: $request, msg: 'Sub Error', showDecoded: true);
                $description = $res->package_name;
                if ($isInr) $amount = $res->price;
                else $amount = $res->price_dollar;
                $payMode = 'old_sub';
                $validity = $res->validity;
                $subId = $isInr ? $res->sub_id : $res->stripe_sub_id;
                $isMeta = $res->is_meta == 1;
                $trial_days = $res->trial_days;
                $planData = $res;

                $paymentGateway = self::getAppAlternativeGateway($from);
                if (!$paymentGateway) {
                    $paymentGateway = PaymentGateway::initByType("subscription", $isInr ? "NATIONAL" : "INTERNATIONAL");
                }
                if (!$paymentGateway) return ApiController::sendFailed(request: $request, msg: 'Gateway Error', showDecoded: true);
            } else {
                $initType = 'offer_sub';
                $newPayMode = 'offer_sub';
                $newPlan = OfferPackage::with('plan')->where('string_id', $assetDetails)->first();

                if (!$newPlan) {
                    $initType = 'subscription';
                    $newPayMode = 'new_sub';
                    $newPlan = SubPlan::with('plan')->where('string_id', $assetDetails)->first();
                }

                if (!$newPlan || !$newPlan->plan) {
                    return ApiController::sendFailed(request: $request, msg: 'Sub Error', showDecoded: true);
                } else {
                    $paymentGateway = self::getAppAlternativeGateway($from);
                    if (!$paymentGateway) {
                        $paymentGateway = PaymentGateway::initByType($initType, $isInr ? "NATIONAL" : "INTERNATIONAL");
                    }

                    if (!$paymentGateway) return ApiController::sendFailed(request: $request, msg: 'Gateway Error', showDecoded: true);

                    $description = $newPlan->plan->name;
                    $amount = (float) $newPlan->amount;
                    $nextMandateAmount = ($amount * $seats) ?? 0;
                    $payMode = $newPayMode;
                    $validity = (int) $newPlan->validity;
                    $planData = $newPlan;

                    $subId = $newPlan->gateway_sub_id ?: null;
                    if ($newPlan instanceof OfferPackage && $subId) {
                        $trial_days = (int) ($newPlan->trial_days ?? 0);
                        $trialAmount = (float) ($newPlan->trial_amount ?? 0);
                    }

                    if ($trialAmount > 0) $amount = $trialAmount;
                }
            }
            if ($cheapRate) $amount = 1;
        }

        if ($amount <= 0) return ApiController::sendFailed(request: $request, msg: 'Amount Error', datas: ['data' => $planData, "amount" => $amount], showDecoded: true);

        $amount = $amount * $seats;

        $promoCodeId = 0;
        if ($trial_days < 1) {
            $promoCode = self::cpm($request, $amount, $code, $currency, true);
            if ($promoCode['success']) {
                $amount = $promoCode['amount'];
                $promoCodeId = $promoCode['id'];
            }
        }

        $isSubPayMode = in_array($payMode, ['old_sub', 'new_sub', 'offer_sub']);

        if ($isSubPayMode) {
            $activeLog = TransactionLog::whereUserId($user_data->uid)
                ->whereStatus(1)
                ->where('expired_at', '>', now())
                ->latest('id')
                ->first();

            if ($activeLog && $activeLog->plan_id == $assetDetails) {
                return ApiController::sendFailed(request: $request, msg: "You already have this plan active.", datas: ['is_already_purchased' => true], showDecoded: true);
            }
        }

        //        if ($subId !== null) $cheapRate = false;

        $eventData = [
            '_fbclid' => $request->cookie('_fbclid'),
            '_caid' => $request->cookie('_caid'),
            '_gclid' => $request->cookie('_gclid'),
            '_wbraid' => $request->cookie('_wbraid'),
            '_gbraid' => $request->cookie('_gbraid'),
            '_ga' => $request->cookie('_ga'),
            '_gcl_au' => $request->cookie('_gcl_au'),
            'userAgent' => $request->header('User-Agent', 'Unknown'),
            'clientIp' => ApiController::findIp($request) ?? '0.0.0.0',
            'url' => $url
        ];

        return ApiController::sendSuccessed(request: $request, datas: [
            'amount' => $amount,
            'payMode' => $payMode,
            'promoCodeId' => $promoCodeId,
            'description' => $description,
            'eventData' => $eventData,
            'assetDetails' => $assetDetails,
            'validity' => $validity,
            'subId' => $subId,
            'isMeta' => $isMeta,
            'trial_days' => $trial_days,
            'planData' => $planData,
            'paymentGateway' => $paymentGateway,
            'is_upgrade' => $isUpgrade ? 1 : 0,
            'nextMandateAmount' => $nextMandateAmount,
        ], showDecoded: true);
    }

    private static function getAppAlternativeGateway($from): ?PaymentGateway
    {
        if (!in_array(strtolower((string)$from), ['old_android_app', 'new_ios_app', 'new_android_app', 'mobile'])) return null;
        $setting = GlobalSetting::where('key', 'cashfree_alternative_gateway')->first();
        $val = is_array($setting?->value) ? $setting->value : json_decode($setting?->value ?? '', true);
        return PaymentGateway::initByGateway($val['gateway'] ?? '', null);
    }

    public static function getAssetData(array $assetDetails, $currency, $uid, $offerApplied, $isCheapRateUser): array
    {
        $payMode = null;
        $amount = 0;
        $paymentDatas = [];
        $alreadyPurchasedCount = 0;
        /** @var array $assetDetail */
        foreach ($assetDetails as $assetDetail) {
            if (($assetDetail['type'] ?? null) == 0 || ($assetDetail['type'] ?? null) === '0') { // 0 = template
                if (($assetDetail['id'] ?? '') != 'draft') {
                    $alreadyPurchased = PurchaseHistory::where('user_id', $uid)
                        ->where('product_id', $assetDetail['id'])
                        ->whereIn('payment_status', [1, '1', 'paid'])
                        ->exists();

                    if ($alreadyPurchased) {
                        $alreadyPurchasedCount++;
                        continue;
                    }

                    $template = Template::where('string_id', $assetDetail['id'])->where('status', 1)->first();
                    $inrVal = $template ? (float) $template->amount : (float) ($assetDetail['inrVal'] ?? $assetDetail['inr_val'] ?? $assetDetail['amount'] ?? 0);
                    $usdVal = $template ? (float) $template->amount : (float) ($assetDetail['usdVal'] ?? $assetDetail['usd_val'] ?? $assetDetail['amount'] ?? 0);

                    if ($inrVal <= 0 && $usdVal <= 0) {
                        $response['success'] = false;
                        $response['message'] = 'Template not found';
                        return $response;
                    }

                    if ($offerApplied) {
                        $inrVal = round($inrVal - ($inrVal * PaymentController::$FREE_TEMPLATE_DISCOUNT / 100));
                        $usdVal = round($usdVal - ($usdVal * PaymentController::$FREE_TEMPLATE_DISCOUNT / 100), 2);
                    }

                    $pyt = [
                        'id' => $assetDetail['id'],
                        'type' => 0,
                        'inrVal' => $isCheapRateUser ? 1 : $inrVal,
                        'usdVal' => $isCheapRateUser ? 1 : $usdVal,
                    ];
                    $pyt['inrAmount'] = '₹' . $pyt['inrVal'];
                    $pyt['usdAmount'] = '$' . $pyt['usdVal'];

                    $paymentDatas[] = $pyt;
                    $amount += strtoupper($currency) == 'INR' ? $pyt['inrVal'] : $pyt['usdVal'];
                    if (is_null($payMode)) $payMode = "template";
                }
            } else {
                $response['success'] = false;
                $response['message'] = 'Invalid type';
                return $response;
            }
        }

        if ($amount <= 0 || is_null($payMode)) {
            $response['success'] = false;
            if ($alreadyPurchasedCount > 0) {
                $response['message'] = 'You have already purchased this template.';
                $response['is_already_purchased'] = true;
            } else {
                $response['message'] = 'Invalid amount';
            }
        } else {
            $response['success'] = true;
            $response['message'] = $amount;
            $response['datas'] = $paymentDatas;
            $response['payMode'] = $payMode;
        }
        return $response;
    }

    public static function cpm(Request $request, $amount, $code, $currency, $provideID = false): array
    {
        if ($amount == null || $code == null) {
            return ApiController::sendFailed(request: $request, msg: "Parameters missing!", showDecoded: true);
        }

        if (!is_numeric($amount)) {
            return ApiController::sendFailed(request: $request, msg: "Amount invalid!", showDecoded: true);
        }

        $promoData = PromoCode::where('promo_code', strtoupper(trim($code)))->first();

        if (!$promoData || $promoData->status == 0) {
            return ApiController::sendFailed(request: $request, msg: "Code is invalid!", showDecoded: true);
        }

        if ($promoData->expiry_date) {
            $expiryDate = Carbon::createFromFormat('Y-m-d', $promoData->expiry_date)->endOfDay();

            if ($expiryDate->isPast()) {
                return ApiController::sendFailed(request: $request, msg: "Code is expired!", showDecoded: true);
            }
        }

        $isInr = $currency === "INR";

        $curSymbol = $isInr ? '₹' : '$';
        $minimumPurchase = $isInr ? $promoData->min_cart_inr : $promoData->min_cart_usd;
        $discountUpto = $isInr ? $promoData->disc_upto_inr : $promoData->disc_upto_usd;

        if ($amount < $minimumPurchase) {
            return ApiController::sendFailed(request: $request, msg: "Minimum order value is $curSymbol$minimumPurchase", showDecoded: true);
        }

        if ($currency === 'INR') $discount = round($amount * $promoData->disc / 100);
        else $discount = $amount * $promoData->disc / 100;

        if ($discountUpto > 0) $discount = min($discount, $discountUpto);

        $discAmount = $amount - $discount;
        $discAmount = number_format((float)$discAmount, 2, '.', '');

        $response = [
            'discount' => $promoData->disc,
            'amount' => $discAmount,
            'saving' => $discount,
            'msg' => "You have saved ",
            'curSymbol' => $curSymbol,
            'amountStr' => $curSymbol . $discAmount,
            'additional_days' => $promoData->additional_days,
            'code' => $code
        ];

        if ($provideID) $response['id'] = $promoData->id;

        return ApiController::sendSuccessed(request: $request, msg: "Promo code applied", datas: $response, showDecoded: true);
    }
}
