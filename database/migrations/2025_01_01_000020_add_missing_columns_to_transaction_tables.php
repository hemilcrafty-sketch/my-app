<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_logs')) {
            Schema::table('transaction_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('transaction_logs', 'emp_id')) {
                    $table->integer('emp_id')->default(0)->after('plan_id');
                }
                if (!Schema::hasColumn('transaction_logs', 'by_sales_team')) {
                    $table->tinyInteger('by_sales_team')->default(0)->after('emp_id');
                }
                if (!Schema::hasColumn('transaction_logs', 'next_amount')) {
                    $table->double('next_amount')->default(0)->after('net_amount');
                }
                if (!Schema::hasColumn('transaction_logs', 'app_id')) {
                    $table->integer('app_id')->default(1)->after('status');
                }
            });
        }

        if (Schema::hasTable('master_purchase_history')) {
            Schema::table('master_purchase_history', function (Blueprint $table) {
                if (!Schema::hasColumn('master_purchase_history', 'next_amount')) {
                    $table->double('next_amount')->default(0)->after('net_amount');
                }
                if (!Schema::hasColumn('master_purchase_history', 'app_id')) {
                    $table->integer('app_id')->default(1)->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('transaction_logs', function (Blueprint $table) {
            $cols = array_filter(['emp_id', 'by_sales_team', 'next_amount', 'app_id'], fn ($c) => Schema::hasColumn('transaction_logs', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('master_purchase_history', function (Blueprint $table) {
            $cols = array_filter(['next_amount', 'app_id'], fn ($c) => Schema::hasColumn('master_purchase_history', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
