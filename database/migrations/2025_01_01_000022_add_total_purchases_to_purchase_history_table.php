<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_history')) {
            Schema::table('purchase_history', function (Blueprint $table) {
                if (!Schema::hasColumn('purchase_history', 'total_purchases')) {
                    $table->integer('total_purchases')->default(0)->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_history')) {
            Schema::table('purchase_history', function (Blueprint $table) {
                if (Schema::hasColumn('purchase_history', 'total_purchases')) {
                    $table->dropColumn('total_purchases');
                }
            });
        }
    }
};
