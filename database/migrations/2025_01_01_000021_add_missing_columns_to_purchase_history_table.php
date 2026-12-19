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
                if (!Schema::hasColumn('purchase_history', 'next_amount')) {
                    $table->double('next_amount')->default(0)->after('net_amount');
                }
                if (!Schema::hasColumn('purchase_history', 'app_id')) {
                    $table->integer('app_id')->default(1)->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_history')) {
            Schema::table('purchase_history', function (Blueprint $table) {
                $cols = array_filter(['next_amount', 'app_id'], fn ($c) => Schema::hasColumn('purchase_history', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
