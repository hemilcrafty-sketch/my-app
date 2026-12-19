<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from TransactionLog model
 * (no original migration exists in source repositories).
 */
class CreateTransactionLogsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->string('plan_id')->nullable()->index();
            $table->string('subscription_id')->nullable()->index();
            $table->tinyInteger('subscription_is_active')->default(0);
            $table->text('cancellation_reason')->nullable();
            $table->string('user_id')->index();
            $table->string('contact_no')->nullable();
            $table->string('order_id')->nullable()->index();
            $table->string('transaction_id')->index();
            $table->string('payment_id')->nullable()->index();
            $table->string('currency_code', 16)->default('INR');
            $table->double('price_amount')->default(0);
            $table->double('paid_amount')->default(0);
            $table->double('net_amount')->default(0);
            $table->integer('coins')->nullable();
            $table->double('discount')->nullable();
            $table->integer('promo_code_id')->default(0);
            $table->string('payment_method')->index();
            $table->string('from_where')->nullable();
            $table->string('fbc')->nullable();
            $table->string('gclid')->nullable();
            $table->text('url')->nullable();
            $table->tinyInteger('isManual')->default(0);
            $table->integer('validity')->default(0);
            $table->tinyInteger('yearly')->default(0);
            $table->longText('plan_limit')->nullable();
            $table->integer('type')->default(0);
            $table->integer('payment_status')->default(1);
            $table->integer('status')->nullable()->index();
            $table->string('subscription_status')->nullable()->index();
            $table->tinyInteger('is_trial')->default(0);
            $table->tinyInteger('is_e_mandate')->default(0);
            $table->string('expired_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('transaction_logs');
    }
}
