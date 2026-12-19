<?php

namespace App\Jobs;

use App\Http\Controllers\Payment\Gateways\CashfreeGateway;
use App\Http\Controllers\Payment\Gateways\NewRazorpayGateway;
use App\Http\Controllers\Payment\Gateways\PhonePeGateway;
use App\Http\Controllers\Payment\Gateways\StripeGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PreDebitNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private string $gatewayName;
    private string $merchantSubscriptionIdORTokenId;
    private int $amount;
    private bool $autoDebit;

    public function __construct(
        string $gatewayName,
        string $merchantSubscriptionIdORTokenId,
        int    $amount = 0,
        bool   $autoDebit = true
    )
    {
        $this->gatewayName = $gatewayName;
        $this->merchantSubscriptionIdORTokenId = $merchantSubscriptionIdORTokenId;
        $this->amount = $amount;
        $this->autoDebit = $autoDebit;
    }

    public function handle(): void
    {
        if ($this->gatewayName == 'phonepe_pg') {
            PhonePeGateway::sendPreDebitNotification($this->merchantSubscriptionIdORTokenId, $this->amount, $this->autoDebit);
        } elseif ($this->gatewayName == 'razorpay') {
            NewRazorpayGateway::createAutoDebitOrder($this->merchantSubscriptionIdORTokenId);
        } elseif ($this->gatewayName == 'stripe') {
            StripeGateway::createAutoDebitOrder($this->merchantSubscriptionIdORTokenId);
        } elseif ($this->gatewayName == 'cashfree') {
            CashfreeGateway::createAutoDebitOrder($this->merchantSubscriptionIdORTokenId);
        }
    }

}
