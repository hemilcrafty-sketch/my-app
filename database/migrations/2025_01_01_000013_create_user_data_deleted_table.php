<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from UserDataDeleted model
 * (no original migration exists in source repositories).
 */
class CreateUserDataDeletedTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('user_data_deleted', function (Blueprint $table) {
            $table->id();
            $table->integer('user_int_id')->index();
            $table->string('uid')->index();
            $table->string('refer_id')->nullable();
            $table->string('stripe_cus_id')->nullable();
            $table->string('razorpay_cus_id')->nullable();
            $table->string('photo_uri')->nullable();
            $table->string('name');
            $table->string('country_code', 16)->nullable();
            $table->string('number', 32)->nullable();
            $table->string('email')->nullable()->index();
            $table->string('login_type')->nullable();
            $table->integer('total_validity')->default(0);
            $table->integer('validity')->default(0);
            $table->integer('ai_credit')->default(0);
            $table->tinyInteger('is_premium')->nullable();
            $table->tinyInteger('special_user')->nullable();
            $table->tinyInteger('can_update')->default(0);
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->integer('coins')->nullable();
            $table->string('device_id')->nullable();
            $table->string('fldr_str')->nullable();
            $table->string('creation_date')->nullable();
            $table->json('raw_data')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('user_data_deleted');
    }
}
