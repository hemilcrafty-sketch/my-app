<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reconstructed from GlobalSetting model
 * (no original migration exists in source repositories).
 */
class CreateGlobalSettingsTable extends Migration
{
    public function up()
    {
        Schema::connection('mysql')->create('global_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::connection('mysql')->dropIfExists('global_settings');
    }
}
