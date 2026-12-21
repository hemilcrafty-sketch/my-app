<?php

namespace App\Http\Controllers\Payment\Webhooks;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Http\Controllers\Utils\ApiController;
use App\Jobs\PreDebitNotificationJob;
use App\Models\Order;
use App\Models\Revenue\AutoPayTransaction;
use App\Models\Revenue\MasterPurchaseHistory;
use App\Models\Revenue\UserSubscriptions;
use App\Models\TransactionLog;
use App\Models\UserData;
use App\Services\Payment\PaymentPurchaseService;
use App\Services\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;

class RazorpayWebhookController extends ApiController
{
    public function handleWebhook(Request $request): JsonResponse
    {
        Log::info('razorpay.webhook.incoming', [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'ip' => $request->ip(),
            'event' => $request->event ?? null,
            'payload' => $request->all(),
        ]);

        $webhookSecret = "yaNDXu6SqjfuQo6cqi9EmMaTudF6hWT9";

        $signature = $request->header('X-Razorpay-Signature') ?? "";
        $payload = $request->getContent() ?? "";

        if (!$this->verifySignature($payload, $signature, $webhookSecret)) {
            return response()->json(['status' => 'invalid signature'], 400);
        }

        $event = $request->event ?? null;
        $payloadData = $request->payload ?? [];

        switch ($event) {
            case 'order.paid':         // ✅ Order paid
                $this->handleOrderPaid($request, $payloadData);
                break;

            case 'subscription.charged':
                $this->handleSubscriptionCharged($request, $payloadData);
                break;

            case 'subscription.paused':
                $this->handleSubscriptionStatus($payloadData, 'paused');
                break;

            case 'subscription.resumed':
                $this->handleSubscriptionStatus($payloadData, 'active');
                break;

            case 'subscription.halted':
                $this->handleSubscriptionStatus($payloadData, 'halted');
                break;

            case 'subscription.pending':
                $this->handleSubscriptionStatus($payloadData, 'pending');
                break;

            case 'subscription.cancelled':
                $this->handleSubscriptionCancelled($payloadData);
                break;

            case 'payment.authorized': // ⏳ Payment authorized
                $this->handlePaymentAuthorized($payloadData);
                break;

            case 'payment.captured':   // ✅ Payment success
                $this->handlePaymentSuccess($request, $payloadData);
                break;

            case 'payment_link.paid':   // ✅ Payment success
                $this->handlePaymentLinkPaid($request, $payloadData);
                break;

            case 'payment.failed':     // ❌ Payment failed
                $this->handlePaymentFailed($payloadData);
                break;

            case 'refund.created':     // 🟡 Refund initiated
                $this->handleRefundCreated($payloadData);
                break;

            case 'refund.processed':   // 🔄 Refund success
                $this->handleRefundProcessed($payloadData);
                break;

            case 'refund.failed':      // ❌ Refund failed
                $this->handleRefundFailed($payloadData);
                break;

            case 'payment.dispute.lost': // ❌ Refund failed
                $this->handleDisputeLost($payloadData);
                break;
        }

        return response()->json(['status' => 'ok']);
    }

    private function verifySignature($payload, $signature, $secret): bool
    {
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature);
    }

    private function handleOrderPaid(Request $request, $payload): void
    {
        $orderEntity = $payload['order']['entity'];
        $payment = $payload['payment']['entity'];

        $notes = $payment['notes'] ?? [];
        $craftyId = $notes['craftyId'] ?? null;
        $query = Order::where('order_id', $orderEntity['id']);
        if (!empty($craftyId)) $query->orWhere('crafty_id', $craftyId);
        $order = $query->first();

        if ($order) {
            $order->status = 'paid';
            $order->razorpay_payment_id = $payment['id'];
            if (empty($order->order_id)) $order->order_id = $orderEntity['id'];
            $order->payment_id = $payment['id'];
            $order->amount = $payment['amount'] / 100;
            $order->paid = $payment['amount'] / 100;
            $order->save();
            PaymentController::removeOrdersDuplicate($order);

            PaymentPurchaseService::enterTransData(
                request: $request,
                transaction_id: $payment['id'],
                method: 'Razorpay',
                currency_code: "INR",
                isManual: 0);
        }
    }

    private function handleSubscriptionCharged(Request $request, $payload): void
    {
        $subscription = $payload['subscription']['entity'];
        $payment = $payload['payment']['entity'];

        $notes = $subscription['notes'] ?? [];
        $craftyId = $notes['craftyId'] ?? null;

        $refOrder = Order::whereSubscriptionId($subscription['id'])->orWhere('crafty_id', $craftyId)->first();
        if (!$refOrder) return;

        $order = Order::whereOrderId($payment['order_id'])->first();
        if ($order) {
            $order->status = 'paid';
            $order->razorpay_payment_id = $payment['id'];
            $order->payment_id = $payment['id'];
            $order->amount = $payment['amount'] / 100;
            $order->paid = $payment['amount'] / 100;
            $order->save();
            PaymentController::removeOrdersDuplicate($order);
        } else {
            $orderData = [
                'emp_id' => Order::getOrderAssignEmpId($refOrder->user_id),
                'user_id' => $refOrder->user_id,
                'plan_id' => $refOrder->plan_id,
                'crafty_id' => Order::generateCraftyId(),
                'contact_no' => $refOrder->contact_no,
                'order_id' => $payment['order_id'],
                'subscription_id' => $subscription['id'],
                'razorpay_order_id' => $payment['order_id'],
                'razorpay_payment_id' => $payment['id'],
                'payment_id' => $payment['id'],
                'gateway' => 'razorpay',
                'status' => 'paid',
                'currency' => 'INR',
                'amount' => $payment['amount'] / 100,
                'paid' => $payment['amount'] / 100,
                'type' => $refOrder->type,
                'has_offer' => 0,
                'raw_notes' => json_encode($refOrder->raw_notes),
                'show_data' => 1,
                'url' => config('app.url', url('/')),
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
        }

        PaymentPurchaseService::enterTransData(
            request: $request,
            transaction_id: $payment['id'],
            method: 'Razorpay',
            currency_code: "INR",
            isManual: 0);
    }

    private function handleSubscriptionStatus($payload, $status): void
    {
        $subscription = $payload['subscription']['entity'];
        TransactionLog::whereSubscriptionId($subscription['id'])->update(['subscription_status' => $status]);
        MasterPurchaseHistory::whereSubscriptionId($subscription['id'])->update(['subscription_status' => $status]);
        UserSubscriptions::whereGatewaySubscriptionId($subscription['id'])->update(['status' => $status]);
    }

    private function handleSubscriptionCancelled($payload): void
    {
        $subscription = $payload['subscription']['entity'];
        TransactionLog::whereSubscriptionId($subscription['id'])->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
        MasterPurchaseHistory::whereSubscriptionId($subscription['id'])->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
        UserSubscriptions::whereGatewaySubscriptionId($subscription['id'])->update(['status' => 'cancelled']);
    }

    private function handlePaymentAuthorized($payload): void
    {
        $payment = $payload['payment']['entity'];
        $order = Order::where('razorpay_order_id', $payment['order_id'])->first();
        if ($order && !in_array($order->status, ["paid", "success"], true)) {
            $order->status = 'processing';
            $order->save();
        }

        $paymentGateway = PaymentGateway::initByGateway('razorpay', null);
        if ($paymentGateway) {
            try {
                /** @var Api $razorpay */
                $razorpay = $paymentGateway->client;
                $razorpay->payment->fetch($payment['id'])->capture(array('amount' => $payment['amount'], 'currency' => $payment['currency']));
            } catch (\Throwable $e) {
                Log::error("Razorpay capture failed in handlePaymentAuthorized: " . $e->getMessage(), [
                    'payment_id' => $payment['id'] ?? null,
                    'order_id' => $payment['order_id'] ?? null,
                ]);
            }
        }
    }

    private function handlePaymentSuccess(Request $request, $payload): void
    {
        $payment = $payload['payment']['entity'];

        $order = Order::where('razorpay_order_id', $payment['order_id'])->first();
        if ($order) {
            if ($order->status !== 'paid') $order->status = 'success';
//            $order->razorpay_payment_id = $payment['id'];
//            $order->amount = $payment['amount'] / 100;
//            $order->paid = $payment['amount'] / 100;
            $order->save();
        }

//        PaymentController::enterTransData(
//            request: $request,
//            transaction_id: $payment['id'],
//            method: 'Razorpay',
//            currency_code: "INR",
//            isManual: 0);
    }

    private function handlePaymentLinkPaid(Request $request, $payload): void
    {

        $paymentLink = $payload['payment_link']['entity'];
        $payment = $payload['payment']['entity'];

//        $orderEntity = $payload['order']['entity'];
        // Payment link handling requires application-specific sales models.
    }

    private function handlePaymentFailed($payload): void
    {
        $payment = $payload['payment']['entity'];
        $order = Order::query()->where('razorpay_order_id', $payment['order_id'])->where('order_id', $payment['order_id'])->first();
        if ($order && !in_array($order->status, ["paid", "success"], true)) {
            $order->status = 'failed';
            $order->save();

            AutoPayTransaction::whereOrderId($order->order_id)->update(['status' => 'failed', 'payment_status' => 'FAILED']);
            if ($order->subscription_type == SubscriptionType::TOKENIZE->value) {
                $userSub = UserSubscriptions::whereGatewaySubscriptionId($order->subscription_id)->first();
                if ($userSub && $userSub->token_id)
                    PreDebitNotificationJob::dispatch("razorpay", $userSub->token_id)->delay(now()->addMinutes(5));
            }
        }
    }

    private function handleRefundCreated($payload): void
    {
        $refund = $payload['refund']['entity'];
        $order = Order::where('razorpay_payment_id', $refund['payment_id'])->first();
        if ($order) {
            $order->status = 'refund_initiated';
            $order->save();
        }
        MasterPurchaseHistory::whereTransactionId($refund['payment_id'])->update(['payment_status' => 'refund_initiated']);
    }

    private function handleRefundProcessed($payload): void
    {
        $refund = $payload['refund']['entity'];
        $order = Order::where('razorpay_payment_id', $refund['payment_id'])->first();
        if ($order) {
            $order->status = 'refunded';
            $order->save();
        }
        MasterPurchaseHistory::whereTransactionId($refund['payment_id'])->update(['payment_status' => 'refunded']);
    }

    private function handleRefundFailed($payload): void
    {
        $refund = $payload['refund']['entity'];
        $order = Order::where('razorpay_payment_id', $refund['payment_id'])->first();
        if ($order) {
            $order->status = 'refund_failed';
            $order->save();
        }
        MasterPurchaseHistory::whereTransactionId($refund['payment_id'])->update(['payment_status' => 'refund_failed']);
    }

    private function handleDisputeLost($payload): void
    {
        $refund = $payload['refund']['entity'];
        $order = Order::where('razorpay_payment_id', $refund['payment_id'])->first();
        if ($order) {
            $order->status = 'refunded';
            $order->save();
        }
        TransactionLog::whereTransactionId($refund['payment_id'])->delete();
        MasterPurchaseHistory::whereTransactionId($refund['payment_id'])->update(['payment_status' => 'lost_dispute']);
    }
}
