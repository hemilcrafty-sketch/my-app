<?php

namespace App\Http\Controllers\Pricing;

use App\Http\Controllers\Controller;
use App\Models\Pricing\OfferPackage;
use App\Models\Pricing\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfferPackageController extends Controller
{
    public function index()
    {
        $plans = Plan::orderBy('name')->get();
        $offerPackages = OfferPackage::with('plan')->orderByDesc('id')->get();
        return view('pricing.offer_packages.index', compact('plans', 'offerPackages'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'validity' => ['required', 'integer', 'min:1'],
            'gateway_sub_id' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'trial_amount' => ['nullable', 'numeric', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
        ]);

        $validated['trial_amount'] = $validated['trial_amount'] ?? 0;
        $validated['trial_days'] = $validated['trial_days'] ?? 0;

        $offerPackage = OfferPackage::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Offer Package created successfully.',
            'data' => $offerPackage->load('plan'),
        ]);
    }

    public function update(Request $request, OfferPackage $offerPackage): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'validity' => ['required', 'integer', 'min:1'],
            'gateway_sub_id' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'trial_amount' => ['nullable', 'numeric', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
        ]);

        $validated['trial_amount'] = $validated['trial_amount'] ?? 0;
        $validated['trial_days'] = $validated['trial_days'] ?? 0;

        $offerPackage->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Offer Package updated successfully.',
            'data' => $offerPackage->load('plan'),
        ]);
    }

    public function destroy(OfferPackage $offerPackage): JsonResponse
    {
        $offerPackage->delete();

        return response()->json([
            'success' => true,
            'message' => 'Offer Package deleted successfully.',
        ]);
    }
}
