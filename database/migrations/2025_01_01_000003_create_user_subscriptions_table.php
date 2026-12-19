<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from UserSubscriptions model
 * (no original migration exists in source repositories).
 */
class CreateUserSubscriptionsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('user_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('user_id')->index();
            $table->string('plan_id')->nullable();
            $table->string('payment_gateway')->index();
            $table->string('gateway_subscription_id')->unique();
            $table->string('subscription_type')->nullable();
            $table->string('token_id')->nullable()->index();
            $table->string('payment_method_id')->nullable();
            $table->string('mandate_id')->nullable();
            $table->string('gateway_customer_id')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->string('currency', 16)->default('INR');
            $table->integer('amount')->default(0);
            $table->string('status')->index();
            $table->tinyInteger('is_trial')->default(0);
            $table->string('trial_start')->nullable();
            $table->string('trial_end')->nullable();
            $table->string('current_start')->nullable();
            $table->string('current_end')->nullable();
            $table->integer('total_count')->nullable();
            $table->integer('paid_count')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('user_subscriptions');
    }
}
