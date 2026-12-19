<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from PaymentConfiguration model & PaymentConfigController validation rules
 * (no original migration exists in source repositories).
 */
class CreatePaymentConfigurationsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('payment_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('payment_scope')->index(); // NATIONAL | INTERNATIONAL
            $table->string('gateway')->unique();
            $table->json('credentials');
            $table->json('payment_types');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('payment_configurations');
    }
}
