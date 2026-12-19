<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from AutoPayTransaction model & gateway auto-debit inserts
 * (no original migration exists in source repositories).
 */
class CreateAutopayTransactionsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('autopay_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('user_id')->index();
            $table->string('order_id')->index();
            $table->string('subscription_id')->index();
            $table->string('subscription_type')->nullable();
            $table->string('payment_gateway')->nullable()->index();
            $table->string('transaction_id')->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 16)->default('INR');
            $table->string('transaction_type')->default('manual');
            $table->string('status')->index();
            $table->string('payment_status')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('webhook_data')->nullable();
            $table->boolean('is_autopay')->default(true);
            $table->timestamp('notification_time')->nullable();
            $table->timestamp('payment_time')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('autopay_transactions');
    }
}
