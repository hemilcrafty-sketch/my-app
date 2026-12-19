<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from UserData model @property annotations & payment usage
 * (no original migration exists in source repositories).
 */
class CreateUserDataTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('user_data', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 16)->nullable();
            $table->string('uid')->unique();
            $table->string('user_name')->nullable();
            $table->text('bio')->nullable();
            $table->tinyInteger('is_username_update')->default(0);
            $table->string('refer_id')->nullable();
            $table->string('stripe_cus_id')->nullable()->index();
            $table->string('razorpay_cus_id')->nullable()->index();
            $table->json('gateway_customer_id')->nullable();
            $table->string('photo_uri')->nullable();
            $table->string('name');
            $table->string('country_code', 16)->nullable();
            $table->string('number', 32)->nullable();
            $table->string('contact_no', 32)->nullable();
            $table->tinyInteger('contact_no_verified')->default(0);
            $table->string('email')->nullable()->index();
            $table->string('password')->nullable();
            $table->string('login_type')->default('email');
            $table->integer('total_validity')->default(0);
            $table->integer('validity')->default(0);
            $table->integer('ai_credit')->default(0);
            $table->tinyInteger('is_premium')->nullable()->default(0);
            $table->tinyInteger('special_user')->nullable()->default(0);
            $table->tinyInteger('can_update')->default(0);
            $table->tinyInteger('web_update')->default(0);
            $table->tinyInteger('cheap_rate')->default(0);
            $table->tinyInteger('creator')->default(0);
            $table->tinyInteger('hoc')->default(0);
            $table->tinyInteger('is_vendor')->default(0);
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->integer('coins')->nullable()->default(0);
            $table->string('device_id')->nullable();
            $table->integer('device_limit')->default(1);
            $table->string('fldr_str')->nullable();
            $table->string('email_preferance')->nullable();
            $table->integer('profile_count')->default(0);
            $table->tinyInteger('is_temp_user')->default(0);
            $table->string('temp_user_password')->nullable();
            $table->tinyInteger('is_system_generated')->default(0);
            $table->string('bucket_name')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('user_data');
    }
}
