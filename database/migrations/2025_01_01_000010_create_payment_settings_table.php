<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from PaymentSetting model & SubscriptionController::updatePaymentSetting()
 * (no original migration exists in source repositories).
 */
class CreatePaymentSettingsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('razorpay_status')->default(0);
            $table->string('razorpay_key')->nullable();
            $table->string('razorpay_secret')->nullable();
            $table->tinyInteger('stripe_status')->default(0);
            $table->string('stripe_key')->nullable();
            $table->string('stripe_secret')->nullable();
            $table->tinyInteger('paypal_status')->default(0);
            $table->string('paypal_key')->nullable();
            $table->string('paypal_secret')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('payment_settings');
    }
}
