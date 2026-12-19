<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_packages', function (Blueprint $table) {
            $table->id();
            $table->string('string_id')->unique();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->integer('validity');
            $table->string('gateway_sub_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->decimal('trial_amount', 10, 2)->default(0);
            $table->integer('trial_days')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_packages');
    }
};
