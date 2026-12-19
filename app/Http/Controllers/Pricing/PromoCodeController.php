<?php

namespace App\Http\Controllers\Pricing;

use App\Http\Controllers\Controller;
use App\Models\PromoCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromoCodeController extends Controller
{
    public function index()
    {
        $promoCodes = PromoCode::orderByDesc('id')->get();
        return view('pricing.promo_codes.index', compact('promoCodes'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'promo_code' => ['required', 'string', 'max:100', 'unique:promo_codes,promo_code'],
            'disc' => ['required', 'numeric', 'min:0', 'max:100'],
            'additional_days' => ['nullable', 'integer', 'min:0'],
            'expiry_date' => ['nullable', 'date'],
            'disc_upto_inr' => ['nullable', 'numeric', 'min:0'],
            'min_cart_inr' => ['nullable', 'numeric', 'min:0'],
            'disc_upto_usd' => ['nullable', 'numeric', 'min:0'],
            'min_cart_usd' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'boolean'],
        ]);

        $validated['promo_code'] = strtoupper(trim($validated['promo_code']));
        $validated['additional_days'] = $validated['additional_days'] ?? 0;
        $validated['disc_upto_inr'] = $validated['disc_upto_inr'] ?? 0;
        $validated['min_cart_inr'] = $validated['min_cart_inr'] ?? 0;
        $validated['disc_upto_usd'] = $validated['disc_upto_usd'] ?? 0;
        $validated['min_cart_usd'] = $validated['min_cart_usd'] ?? 0;
        $validated['status'] = $request->boolean('status', true);

        $promo = PromoCode::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Promo code created successfully.',
            'data' => $promo,
        ]);
    }

    public function update(Request $request, PromoCode $promoCode): JsonResponse
    {
        $validated = $request->validate([
            'promo_code' => ['required', 'string', 'max:100', 'unique:promo_codes,promo_code,' . $promoCode->id],
            'disc' => ['required', 'numeric', 'min:0', 'max:100'],
            'additional_days' => ['nullable', 'integer', 'min:0'],
            'expiry_date' => ['nullable', 'date'],
            'disc_upto_inr' => ['nullable', 'numeric', 'min:0'],
            'min_cart_inr' => ['nullable', 'numeric', 'min:0'],
            'disc_upto_usd' => ['nullable', 'numeric', 'min:0'],
            'min_cart_usd' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'boolean'],
        ]);

        $validated['promo_code'] = strtoupper(trim($validated['promo_code']));
        $validated['additional_days'] = $validated['additional_days'] ?? 0;
        $validated['disc_upto_inr'] = $validated['disc_upto_inr'] ?? 0;
        $validated['min_cart_inr'] = $validated['min_cart_inr'] ?? 0;
        $validated['disc_upto_usd'] = $validated['disc_upto_usd'] ?? 0;
        $validated['min_cart_usd'] = $validated['min_cart_usd'] ?? 0;
        $validated['status'] = $request->boolean('status', true);

        $promoCode->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Promo code updated successfully.',
            'data' => $promoCode,
        ]);
    }

    public function destroy(PromoCode $promoCode): JsonResponse
    {
        $promoCode->delete();

        return response()->json([
            'success' => true,
            'message' => 'Promo code deleted successfully.',
        ]);
    }
}
