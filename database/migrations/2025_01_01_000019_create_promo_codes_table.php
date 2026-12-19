<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('promo_code')->unique();
            $table->decimal('disc', 5, 2)->default(0);
            $table->integer('additional_days')->default(0);
            $table->date('expiry_date')->nullable();
            $table->decimal('disc_upto_inr', 10, 2)->default(0);
            $table->decimal('min_cart_inr', 10, 2)->default(0);
            $table->decimal('disc_upto_usd', 10, 2)->default(0);
            $table->decimal('min_cart_usd', 10, 2)->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_codes');
    }
};
