<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from MasterPurchaseHistory model (connection: crafty_revenue_mysql)
 * (no original migration exists in source repositories).
 */
class CreateMasterPurchaseHistoryTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('purchase_history', function (Blueprint $table) {
            $table->id();
            $table->integer('emp_id')->default(0)->index();
            $table->string('invoice_no')->nullable()->index();
            $table->tinyInteger('by_sales_team')->default(0);
            $table->string('user_id')->index();
            $table->string('contact_no')->nullable();
            $table->string('product_id')->index();
            $table->string('product_type')->index();
            $table->string('subscription_id')->nullable()->index();
            $table->tinyInteger('subscription_is_active')->default(0);
            $table->text('cancellation_reason')->nullable();
            $table->string('order_id')->nullable()->index();
            $table->string('transaction_id')->index();
            $table->string('payment_id')->index();
            $table->string('currency_code', 16)->default('INR');
            $table->double('amount')->default(0);
            $table->double('paid_amount')->nullable();
            $table->double('net_amount')->default(0);
            $table->integer('promo_code_id')->default(0);
            $table->integer('discount')->default(0);
            $table->string('payment_method')->index();
            $table->string('from_where')->nullable();
            $table->string('fbc')->nullable();
            $table->string('gclid')->nullable();
            $table->tinyInteger('isManual')->default(0);
            $table->text('url')->nullable();
            $table->integer('validity')->default(0);
            $table->tinyInteger('yearly')->default(0);
            $table->longText('plan_limit')->nullable();
            $table->string('subscription_status')->nullable()->index();
            $table->tinyInteger('is_trial')->default(0);
            $table->tinyInteger('is_e_mandate')->default(0);
            $table->tinyInteger('is_upgrade')->default(0);
            $table->string('payment_status')->default('paid')->index();
            $table->integer('refund_by')->nullable();
            $table->integer('status')->default(1)->index();
            $table->tinyInteger('email_sent')->default(0);
            $table->tinyInteger('wp_sent')->default(0);
            $table->tinyInteger('used')->default(0);
            $table->integer('purchase_module_app_id')->nullable()->index();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('purchase_history');
    }
}
