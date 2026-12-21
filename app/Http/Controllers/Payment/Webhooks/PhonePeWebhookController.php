<?php

namespace App\Http\Controllers\Payment\Webhooks;

use App\Http\Controllers\Payment\PaymentController;
use App\Http\Controllers\Utils\ApiController;
use App\Jobs\PreDebitNotificationJob;
use App\Models\Order;
use App\Models\Revenue\AutoPayTransaction;
use App\Models\Revenue\MasterPurchaseHistory;
use App\Models\Revenue\UserSubscriptions;
use App\Models\TransactionLog;
use App\Services\Payment\PaymentPurchaseService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PhonePeWebhookController extends ApiController
{
    public function handleWebhook(Request $request): JsonResponse
    {
        $data = null;
        try {
            $rawBody = $request->getContent();

            $data = json_decode($rawBody, true);

            Log::info('phonepe.webhook.incoming', [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'ip' => $request->ip(),
                'event' => $data['event'] ?? null,
                'payload' => $data ?? $rawBody,
            ]);

            if (!isset($data['event'])) return response()->json(['success' => false]);

            $event = $data['event'];
            $payload = $data['payload'];

            $merchantOrderId = $payload['merchantOrderId'] ?? null;
            $merchantSubscriptionId = $payload['merchantSubscriptionId'] ?? null;
            $orderId = $payload['orderId'] ?? null;
            $amount = $payload['amount'] ?? 0;

            if ($event === 'checkout.order.completed' || $event === 'subscription.redemption.transaction.completed' || $event === 'subscription.redemption.order.completed') {
                $order = Order::where('order_id', $orderId)->orWhere('crafty_id', $merchantOrderId)->orWhere('subscription_id', $merchantSubscriptionId)->first();
                if (!$order) return response()->json(['success' => true]);

                $order->status = 'paid';
                $order->payment_id = $merchantOrderId;
                $order->amount = $amount / 100;
                $order->paid = $amount / 100;
                $order->save();
                PaymentController::removeOrdersDuplicate($order);

                if ($event === 'subscription.redemption.transaction.completed' || $event === 'subscription.redemption.order.completed') {
                    if ($merchantOrderId) {
                        AutoPayTransaction::whereOrderId($merchantOrderId)->update(['payment_status' => 'PAID', 'status' => 'paid', 'payment_time' => Carbon::now()]);
                    }
                }

                PaymentPurchaseService::enterTransData(
                    request: $request,
                    transaction_id: $merchantOrderId,
                    method: 'phonepe_pg',
                    currency_code: "INR",
                    isManual: 0);
            } else if ($event === 'subscription.redemption.transaction.failed' || $event === 'subscription.redemption.order.failed') {
                $order = Order::query()->where('order_id', $orderId)->orWhere('crafty_id', $merchantOrderId)->first();
                if (!$order) {
                    return response()->json(['success' => true]);
                }

                AutoPayTransaction::whereOrderId($merchantOrderId)->update(['status' => 'failed', 'payment_status' => 'FAILED']);
                PreDebitNotificationJob::dispatch("phonepe_pg", $order->subscription_id, $amount / 100, true)->delay(now()->addMinutes(5));
            } else if ($event === 'checkout.order.failed') {
                $order = Order::where('order_id', $orderId)->orWhere('crafty_id', $merchantOrderId)->first();
                if (!$order) return response()->json(['success' => true]);

                $order->status = 'failed';
                $order->save();
            } else if ($event === 'subscription.revoked' || $event === 'subscription.cancelled') {
                if (!empty($merchantSubscriptionId)) {
                    TransactionLog::whereSubscriptionId($merchantSubscriptionId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
                    MasterPurchaseHistory::whereSubscriptionId($merchantSubscriptionId)->update(['subscription_is_active' => 0, 'subscription_status' => 'cancelled']);
                    UserSubscriptions::whereGatewaySubscriptionId($merchantSubscriptionId)->update(['status' => 'cancelled']);
                }
            }

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()]);
        }
    }

}
