<?php

namespace Database\Seeders;

use App\Models\GlobalSetting;
use Illuminate\Database\Seeder;

class CashfreeAlternativeGatewaySeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        GlobalSetting::updateOrCreate(
            ['key' => 'cashfree_alternative_gateway'],
            ['value' => [
                    'gateway' => 'razorpay',
                ],
            ]
        );

        $this->command->info("Successfully seeded cashfree alternative gateway global setting");
    }
}

