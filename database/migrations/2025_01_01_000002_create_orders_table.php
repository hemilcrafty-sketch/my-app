<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from Order model & PaymentController::createOrder()
 * (no original migration exists in source repositories).
 */
class CreateOrdersTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('emp_id')->default(0)->index();
            $table->string('user_id')->nullable()->index();
            $table->text('plan_id')->nullable();
            $table->string('contact_no')->nullable();
            $table->string('crafty_id')->unique();
            $table->string('razorpay_order_id')->nullable()->index();
            $table->string('razorpay_payment_id')->nullable()->index();
            $table->string('stripe_payment_intent_id')->nullable()->index();
            $table->string('stripe_txn_id')->nullable()->index();
            $table->string('order_id')->nullable()->index();
            $table->string('subscription_id')->nullable()->index();
            $table->string('subscription_type')->nullable();
            $table->string('gateway')->nullable()->index();
            $table->string('payment_id')->nullable()->index();
            $table->string('status')->default('pending')->index();
            $table->string('amount')->nullable();
            $table->string('paid')->nullable();
            $table->string('currency', 16)->default('INR');
            $table->tinyInteger('has_offer')->default(0);
            $table->integer('email_template_count')->default(0);
            $table->integer('whatsapp_template_count')->default(0);
            $table->tinyInteger('followup_call')->default(0);
            $table->text('followup_note')->nullable();
            $table->string('type')->index();
            $table->longText('raw_notes')->nullable();
            $table->tinyInteger('is_deleted')->default(0);
            $table->tinyInteger('show_data')->default(1);
            $table->text('url')->nullable();
            $table->string('fbc')->nullable();
            $table->string('fbp')->nullable();
            $table->string('gclid')->nullable();
            $table->string('wbraid')->nullable();
            $table->string('gbraid')->nullable();
            $table->string('gcl_au')->nullable();
            $table->string('ga')->nullable();
            $table->string('app_id')->nullable();
            $table->text('userAgent')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('orders');
    }
}
