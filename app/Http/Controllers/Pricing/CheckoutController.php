<?php

namespace App\Http\Controllers\Pricing;

use App\Http\Controllers\Controller;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\SubPlan;
use App\Models\Pricing\Template;

class CheckoutController extends Controller
{
    public function index()
    {
        $subPlans = SubPlan::with('plan')->orderBy('id')->get();
        $offerPackages = OfferPackage::with('plan')->orderBy('id')->get();
        $templates = Template::where('status', true)->orderBy('id')->get();

        return view('pricing.checkout.index', compact('subPlans', 'offerPackages', 'templates'));
    }
}
