
<?php

namespace Database\Seeders;

use App\Models\Pricing\PaymentConfiguration;
use Illuminate\Database\Seeder;

class PaymentConfigurationSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            [
                'gateway' => 'cashfree',
                'payment_scope' => 'NATIONAL',
                'credentials' => [
                    'client_id' => env('CASHFREE_CLIENT_ID'),
                    'client_secret' => env('CASHFREE_CLIENT_SECRET'),
                    'mode' => env('CASHFREE_MODE', 'sandbox'),
                ],
                'payment_types' => [],
                'is_active' => true,
            ],
            [
                'gateway' => 'phonepe_pg',
                'payment_scope' => 'NATIONAL',
                'credentials' => [
                    'client_id' => env('PHONEPE_CLIENT_ID'),
                    'client_secret' => env('PHONEPE_CLIENT_SECRET'),
                    'client_version' => env('PHONEPE_CLIENT_VERSION', '1'),
                    'merchant_user_id' => env('PHONEPE_MERCHANT_USER_ID'),
                    'webhook_username' => env('PHONEPE_WEBHOOK_USERNAME'),
                    'webhook_password' => env('PHONEPE_WEBHOOK_PASSWORD'),
                ],
                'payment_types' => ['subscription'],
                'is_active' => true,
            ],
            [
                'gateway' => 'razorpay',
                'payment_scope' => 'NATIONAL',
                'credentials' => [
                    'key_id' => env('RAZORPAY_KEY_ID'),
                    'secret_key' => env('RAZORPAY_SECRET_KEY'),
                ],
                'payment_types' => ['template', 'offer_sub'],
                'is_active' => true,
            ],
            [
                'gateway' => 'stripe',
                'payment_scope' => 'INTERNATIONAL',
                'credentials' => [
                    'secret_key' => env('STRIPE_SECRET'),
                    'publishable_key' => env('STRIPE_KEY'),
                ],
                'payment_types' => ['template', 'subscription', 'offer_sub'],
                'is_active' => true,
            ],
        ];

        foreach ($configs as $config) {
            PaymentConfiguration::updateOrCreate(
                ['gateway' => $config['gateway']],
                $config
            );
        }
    }
}
