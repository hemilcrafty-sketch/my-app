<?php

namespace App\Http\Controllers\Payment\Webhooks;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Utils\ApiController;
use App\Models\Order;
use App\Models\Revenue\MasterPurchaseHistory;
use App\Models\TransactionLog;
use App\Services\Payment\PaymentPurchaseService;
use App\Services\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Payment\SubscriptionType;
use App\Jobs\PreDebitNotificationJob;
use App\Models\Revenue\AutoPayTransaction;
use App\Models\Revenue\UserSubscriptions;
use Illuminate\Support\Facades\Log;

class CashfreeWebhookController extends ApiController
{
    /**
     * Handle incoming Cashfree webhook events.
     */
    public function handleWebhook(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signature  = $request->header('x-webhook-signature', '');
        $timestamp  = $request->header('x-webhook-timestamp', '');

        Log::info('cashfree.webhook.incoming', [
            'url' => $request->fullUrl(),
            'method' => $request->method(),
            'ip' => $request->ip(),
            'payload' => json_decode($rawPayload, true) ?? $rawPayload,
        ]);


        $gateway = PaymentGateway::initByGateway('cashfree', null);
        if (!$gateway) {
            Log::error('cashfree.webhook.error', ['message' => 'Gateway not initialized']);
            return response()->json(['status' => 'gateway not initialized'], 401);
        }

        $secret = $gateway->credentials['client_secret'] ?? null;

        // Verify signature timing-safely
        if (!$this->verifySignature($rawPayload, $signature, $timestamp, $secret)) {
            return response()->json(['status' => 'invalid signature'], 401);
        }

        $decoded     = json_decode($rawPayload, true) ?? [];
        $event       = $decoded['type'] ?? null;
        $payloadData = $decoded['data'] ?? [];

        $normalizedEvent = strtoupper(str_replace([' ', '.'], '_', $event ?? ''));
        $normalizedEvent = preg_replace('/_WEBHOOK$/', '', $normalizedEvent);

        switch ($normalizedEvent) {
            case 'PAYMENT_SUCCESS':
                $this->handleOrderPaid($request, $payloadData);
                break;

            case 'PAYMENT_FAILED':
                $this->handlePaymentFailed($payloadData);
                break;

            case 'REFUND_STATUS':
                $this->handleRefundStatus($payloadData);
                break;

            case 'DISPUTE_CLOSED':
                $this->handleDisputeClosed($payloadData);
                break;

            case 'SUBSCRIPTION_AUTH_STATUS':
                $this->handleSubscriptionAuthStatus($payloadData);
                break;

            case 'SUBSCRIPTION_STATUS_CHANGED':
                $this->handleSubscriptionStatusChanged($payloadData);
                break;

            case 'SUBSCRIPTION_PAYMENT_SUCCESS':
                $this->handleSubscriptionPaymentSuccess($request, $payloadData);
                break;

            case 'SUBSCRIPTION_PAYMENT_FAILED':
                $this->handleSubscriptionPaymentFailed($payloadData);
                break;

            case 'SUBSCRIPTION_PAYMENT_CANCELLED':
                $this->handleSubscriptionPaymentCancelled($payloadData);
                break;

            case 'SUBSCRIPTION_REFUND_STATUS':
                $this->handleSubscriptionRefundStatus($payloadData);
                break;

            default:
                Log::info('cashfree.webhook.ignored', [
                    'event' => $normalizedEvent
                ]);
        }

        return response()->json(['status' => 'ok']);
    }

    private function handleOrderPaid(Request $request, array $payload): void
    {
        $orderData = $payload['order'] ?? [];
        $paymentData = $payload['payment'] ?? [];

        $orderId = $orderData['order_id'] ?? null;
        $paymentId = $paymentData['cf_payment_id'] ?? $orderId;

        $order = null;
        if ($orderId) {
            $order = Order::where('crafty_id', $orderId)
                ->orWhere('order_id', $orderId)
                ->first();
        }

        if (!$order) return;
        $paidAmount = $paymentData['payment_amount'] ?? $orderData['order_amount'] ?? $order->amount;
        $order->status = 'paid';
        if (empty($order->order_id)) {
            $order->order_id = $orderId;
        }
        $order->payment_id = $paymentId;
        $order->amount = $paidAmount;
        $order->paid = $paidAmount;
        $order->save();
        try {
            PaymentController::removeOrdersDuplicate($order);
            PaymentPurchaseService::enterTransData(
                request: $request,
                transaction_id: $orderId,
                method:'cashfree',
                currency_code: $orderData['order_currency'] ?? 'INR',
                isManual: 0
            );
        } catch (\Throwable $e) {
            Log::error('order.status_update.remove_orders_duplicate_failed', ['error' => $e->getMessage()]);
        }
    }

    private function handlePaymentFailed(array $payload): void
    {
        $orderData = $payload['order'] ?? [];
        $orderId = $orderData['order_id'] ?? null;
        if (!$orderId) return;

        $order = Order::where('crafty_id', $orderId)
            ->orWhere('order_id', $orderId)
            ->first();

        if ($order && !in_array($order->status, ["paid", "success"], true)) {
            $order->status = 'failed';
            $order->save();
        }
    }

    private function handleRefundStatus(array $payload): void
    {
        $refund = $payload['refund'] ?? [];
        $paymentId = $refund['cf_payment_id'] ?? null;
        $refundStatus = strtoupper($refund['refund_status'] ?? '');
        if (!$paymentId || !$refundStatus) return;

        $statuses = [
            'PENDING'          => 'refund_initiated',
            'PENDING_APPROVAL' => 'refund_initiated',
            'ONHOLD'           => 'refund_initiated',
            'SUCCESS'          => 'refunded',
            'CANCELLED'        => 'refund_failed',
            'REJECTED'         => 'refund_failed',
        ];

        $status = $statuses[$refundStatus] ?? null;
        if (!$status) return;

        Order::where('payment_id', $paymentId)->update(['status' => $status]);
        MasterPurchaseHistory::whereTransactionId($paymentId)->update(['payment_status' => $status]);
    }

    private function handleDisputeClosed(array $payload): void
    {
        $dispute = $payload['dispute'] ?? [];
        $orderDetails = $payload['order_details'] ?? [];
        $disputeStatus = $dispute['dispute_status'] ?? null;

        $lostStatuses = [
            'DISPUTE_MERCHANT_LOST',
            'RETRIEVAL_MERCHANT_LOST',
            'CHARGEBACK_MERCHANT_LOST',
            'PRE_ARBITRATION_MERCHANT_LOST',
            'ARBITRATION_MERCHANT_LOST',
        ];

        if (!in_array($disputeStatus, $lostStatuses, true)) return;

        $paymentId = $orderDetails['cf_payment_id'] ?? null;
        if (!$paymentId) return;

        Order::where('payment_id', $paymentId)->update(['status' => 'refunded']);
        TransactionLog::whereTransactionId($paymentId)->delete();
        MasterPurchaseHistory::whereTransactionId($paymentId)->update(['payment_status' => 'lost_dispute']);
    }

    /**
     * Timing-safe verification of Cashfree webhook signature.
     */
    private function verifySignature(string $payload, string $signature, string $timestamp, ?string $secret): bool
    {
        if (empty($secret) || empty($signature) || empty($timestamp)) {
            Log::warning('cashfree.webhook.verifySignature.missing_credentials_or_headers', [
                'has_secret' => !empty($secret),
                'has_signature' => !empty($signature),
                'has_timestamp' => !empty($timestamp)
            ]);
            return false;
        }

        $expected = base64_encode(
            hash_hmac('sha256', $timestamp . $payload, $secret, true)
        );

        $isValid = hash_equals($expected, $signature);
        if (!$isValid) {
            Log::warning('cashfree.webhook.verifySignature.mismatch');
        }

        return $isValid;
    }

    /**
     * Handle subscription mandate authorization status.
     */
    private function handleSubscriptionAuthStatus(array $payload): void
    {
        Log::info('SUBSCRIPTION_AUTH_STATUS::handleSubscriptionAuthStatus', ['payload' => $payload]);
        $order = $this->getSubscriptionOrder($payload);

        if ($order && !in_array($order->status, ["paid", "success"], true)) {
            $order->status = 'processing';
            $order->save();
        }
    }

    /**
     * Handle subscription lifecycle status changes.
     */
    private function handleSubscriptionStatusChanged(array $payload): void
    {
        $data = $payload['subscription_details'] ?? [];
        $subId = $data['subscription_id'] ?? ($payload['subscription_id'] ?? null);
        $rawStatus = strtoupper($data['subscription_status'] ?? '');
        $statuses = [
            'ACTIVE'                => 'active',
            'CUSTOMER_PAUSED'       => 'paused',
            'PAUSED'                => 'paused',
            'ON_HOLD'               => 'halted',
            'BANK_APPROVAL_PENDING' => 'pending',
            'CANCELLED'             => 'cancelled',
            'CUSTOMER_CANCELLED'    => 'cancelled',
        ];

        $status = $statuses[$rawStatus] ?? null;

        Log::info('SUBSCRIPTION_STATUS_CHANGED::handleSubscriptionStatusChanged', ['subId' => $subId, 'rawStatus' => $rawStatus, 'status' => $status]);

        if (!$subId || !$status) return;

        try {
            if ($status === 'cancelled') {
                TransactionLog::where('subscription_id', $subId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
                MasterPurchaseHistory::where('subscription_id', $subId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
                UserSubscriptions::where('gateway_subscription_id', $subId)->update(['status' => 'cancelled']);
            } else {
                TransactionLog::where('subscription_id', $subId)->update(['subscription_status' => $status]);
                MasterPurchaseHistory::where('subscription_id', $subId)->update(['subscription_status' => $status]);
                UserSubscriptions::where('gateway_subscription_id', $subId)->update(['status' => $status]);
            }
        } catch (\Throwable $e) {
            Log::error('cashfree.webhook.subscription_status_changed error', [
                'sub_id' => $subId,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle successful subscription payment.
     */
    private function handleSubscriptionPaymentSuccess(Request $request, array $payload): void
    {
        $cfPaymentId = $payload['cf_payment_id'] ?? null;

        $order = $this->getSubscriptionOrder($payload);
        if (!$order) {
            return;
        }

        $order->update([
            'payment_id' => $cfPaymentId,
        ]);

        PaymentPurchaseService::enterTransData(
            request: $request,
            transaction_id: $order->crafty_id,
            method: 'cashfree',
            currency_code: $payload['payment_currency'] ?? 'INR',
            isManual: 0
        );

        AutoPayTransaction::where('order_id', $order->order_id)
            ->where('status', 'pending')
            ->latest()
            ->update(['status' => 'success', 'payment_status' => 'SUCCESS']);
    }


    /**
     * Handle failed subscription payment.
     */
    private function handleSubscriptionPaymentFailed(array $payload): void
    {
        Log::info('SUBSCRIPTION_PAYMENT_FAILED::handleSubscriptionPaymentFailed', ['payload' => $payload]);
        $order = $this->getSubscriptionOrder($payload);

        if ($order && !in_array($order->status, ["paid", "success"], true)) {
            $order->status = 'failed';
            $order->save();
            AutoPayTransaction::where('order_id', $order->order_id)->update(['status' => 'failed', 'payment_status' => 'FAILED']);
            if ($order->subscription_type == SubscriptionType::CUSTOM->value) {
                $userSub = UserSubscriptions::whereGatewaySubscriptionId($order->subscription_id)->first();
                if ($userSub &&  $userSub->gateway_subscription_id) {
                    PreDebitNotificationJob::dispatch("cashfree", $userSub->gateway_subscription_id)->delay(now()->addMinutes(5));
                }
            }
        }
    }

    /**
     * Handle cancelled subscription payment.
     */
    private function handleSubscriptionPaymentCancelled(array $payload): void
    {
        $subId =$payload['subscription_id'] ?? null;

        Log::info('SUBSCRIPTION_PAYMENT_CANCELLED::handleSubscriptionPaymentCancelled', ['subId' => $subId]);

        if (!$subId) return;

        TransactionLog::where('subscription_id', $subId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
        MasterPurchaseHistory::where('subscription_id', $subId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
        UserSubscriptions::where('gateway_subscription_id', $subId)->update(['status' => 'cancelled']);
    }

    /**
     * Handle subscription refund status.
     */
    private function handleSubscriptionRefundStatus(array $refund): void
    {
        $paymentId = $refund['cf_payment_id'] ?? $refund['payment_id'] ?? null;
        $refundStatus = strtoupper($refund['refund_status'] ?? '');

        Log::info('SUBSCRIPTION_REFUND_STATUS::handleSubscriptionRefundStatus', ['paymentId' => $paymentId, 'refundStatus' => $refundStatus]);

        if (!$paymentId || !$refundStatus) return;

        if ($refundStatus === 'SUCCESS') {
            Order::where('payment_id', $paymentId)->update(['status' => 'refunded']);
            MasterPurchaseHistory::where('transaction_id', $paymentId)->update(['payment_status' => 'refunded']);
        }
    }
    private function getSubscriptionOrder(array $payload): ?Order
    {
        $subscription = $payload['subscription_details'] ?? [];
        $paymentType = strtoupper($payload['payment_type'] ?? '');

        $craftyId = match ($paymentType) {
            'AUTH' => $subscription['subscription_tags']['crafty_id'] ?? null,
            'CHARGE' => $payload['payment_id'] ?? null,
            default => null,
        };

        return $craftyId
            ? Order::where('crafty_id', $craftyId)->first()
            : null;
    }
}
