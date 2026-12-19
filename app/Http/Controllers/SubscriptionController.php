<?php

namespace App\Http\Controllers;

use App\Models\PaymentSetting;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function showPaymentSetting(PaymentSetting $paymentSetting)
    {
        $payment = PaymentSetting::find(1);
        $payment = ($payment == null) ? [] : $payment;
        return view('subscription/payment_setting')->with('payment', $payment);
    }

    public function updatePaymentSetting(Request $request, PaymentSetting $paymentSetting)
    {
        $res = PaymentSetting::find($request->id);
        if (!$res) {
            $res = new PaymentSetting();
        }

        $res->razorpay_status = $request->input('razorpay_status');
        $res->stripe_status = $request->input('stripe_status');
        $res->paypal_status = $request->input('paypal_status');

        $res->razorpay_ki = $request->input('razorpay_ki');
        $res->razorpay_ck = $request->input('razorpay_ck');

        $res->stripe_sk = $request->input('stripe_sk');
        $res->stripe_pk = $request->input('stripe_pk');
        $res->stripe_ver = $request->input('stripe_ver');

        $res->paypal_ci = $request->input('paypal_ci');
        $res->paypal_sk = $request->input('paypal_sk');

        $res->save();

        return response()->json([
            'success' => 'Data Updated successfully.',
        ]);
    }
}
