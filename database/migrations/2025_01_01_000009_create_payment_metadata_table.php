<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from PaymentMetadata model (crafty-art-admin-panel)
 * (no original migration exists in source repositories).
 */
class CreatePaymentMetadataTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('payment_metadata', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->index();
            $table->json('meta_data')->nullable();
            $table->string('status')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('payment_metadata');
    }
}
