
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'crafty_id') && !Schema::hasColumn('orders', 'ref_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->renameColumn('crafty_id', 'ref_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'ref_id') && !Schema::hasColumn('orders', 'crafty_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->renameColumn('ref_id', 'crafty_id');
            });
        }
    }
};
