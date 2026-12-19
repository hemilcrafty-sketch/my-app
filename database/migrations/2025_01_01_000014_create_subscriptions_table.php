<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from Subscription model
 * (no original migration exists in source repositories).
 */
class CreateSubscriptionsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('is_base_price')->default(0);
            $table->string('package_name');
            $table->text('desc')->nullable();
            $table->integer('validity')->default(0);
            $table->double('actual_price')->default(0);
            $table->double('actual_price_dollar')->nullable();
            $table->double('price')->default(0);
            $table->double('price_dollar')->nullable();
            $table->integer('months')->default(0);
            $table->tinyInteger('has_offer')->default(0);
            $table->integer('sequence_number')->default(0);
            $table->tinyInteger('status')->default(1)->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('subscriptions');
    }
}
