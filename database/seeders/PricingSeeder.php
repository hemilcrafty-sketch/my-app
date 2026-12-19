<?php

namespace Database\Seeders;

use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\Plan;
use App\Models\Pricing\SubPlan;
use App\Models\Pricing\Template;
use App\Models\PromoCode;
use Illuminate\Database\Seeder;

class PricingSeeder extends Seeder
{
    public function run(): void
    {
        $basic = Plan::firstOrCreate(['name' => 'Basic']);
        $pro = Plan::firstOrCreate(['name' => 'Pro']);
        $business = Plan::firstOrCreate(['name' => 'Business']);

        $subPlans = [
            [
                'string_id' => 'sub_basic_monthly',
                'plan_id' => $basic->id,
                'validity' => 30,
                'gateway_sub_id' => 'plan_basic_monthly',
                'amount' => 199.00,
            ],
            [
                'string_id' => 'sub_pro_monthly',
                'plan_id' => $pro->id,
                'validity' => 30,
                'gateway_sub_id' => 'plan_pro_monthly',
                'amount' => 499.00,
            ],
            [
                'string_id' => 'sub_pro_yearly',
                'plan_id' => $pro->id,
                'validity' => 365,
                'gateway_sub_id' => 'plan_pro_yearly',
                'amount' => 2999.00,
            ],
            [
                'string_id' => 'sub_business_yearly',
                'plan_id' => $business->id,
                'validity' => 365,
                'gateway_sub_id' => 'plan_business_yearly',
                'amount' => 4999.00,
            ],
        ];

        foreach ($subPlans as $subPlan) {
            SubPlan::firstOrCreate(
                ['string_id' => $subPlan['string_id']],
                $subPlan
            );
        }

        $offerPackages = [
            [
                'string_id' => 'offer_pro_trial',
                'plan_id' => $pro->id,
                'validity' => 30,
                'gateway_sub_id' => 'plan_offer_pro_trial',
                'amount' => 499.00,
                'trial_amount' => 1.00,
                'trial_days' => 7,
            ],
            [
                'string_id' => 'offer_basic_special',
                'plan_id' => $basic->id,
                'validity' => 90,
                'gateway_sub_id' => null,
                'amount' => 399.00,
                'trial_amount' => 0.00,
                'trial_days' => 0,
            ],
            [
                'string_id' => 'offer_business_trial',
                'plan_id' => $business->id,
                'validity' => 365,
                'gateway_sub_id' => 'plan_offer_business_trial',
                'amount' => 3999.00,
                'trial_amount' => 9.00,
                'trial_days' => 14,
            ],
        ];

        foreach ($offerPackages as $offer) {
            OfferPackage::firstOrCreate(
                ['string_id' => $offer['string_id']],
                $offer
            );
        }

        $templates = [
            [
                'string_id' => 'tpl_wedding_invite',
                'name' => 'Wedding Invitation Card',
                'amount' => 99.00,
                'status' => true,
            ],
            [
                'string_id' => 'tpl_business_flyer',
                'name' => 'Business Flyer',
                'amount' => 149.00,
                'status' => true,
            ],
            [
                'string_id' => 'tpl_birthday_poster',
                'name' => 'Birthday Poster',
                'amount' => 79.00,
                'status' => true,
            ],
            [
                'string_id' => 'tpl_modern_resume',
                'name' => 'Modern Resume Template',
                'amount' => 199.00,
                'status' => true,
            ],
        ];

        foreach ($templates as $template) {
            Template::firstOrCreate(
                ['string_id' => $template['string_id']],
                $template
            );
        }

        $promoCodes = [
            [
                'promo_code' => 'SAVE20',
                'disc' => 20,
                'additional_days' => 0,
                'expiry_date' => now()->addYear()->format('Y-m-d'),
                'disc_upto_inr' => 500,
                'min_cart_inr' => 99,
                'disc_upto_usd' => 10,
                'min_cart_usd' => 1,
                'status' => true,
            ],
            [
                'promo_code' => 'FLAT10',
                'disc' => 10,
                'additional_days' => 7,
                'expiry_date' => null,
                'disc_upto_inr' => 0,
                'min_cart_inr' => 0,
                'disc_upto_usd' => 0,
                'min_cart_usd' => 0,
                'status' => true,
            ],
        ];

        foreach ($promoCodes as $promo) {
            PromoCode::firstOrCreate(
                ['promo_code' => $promo['promo_code']],
                $promo
            );
        }
    }
}
