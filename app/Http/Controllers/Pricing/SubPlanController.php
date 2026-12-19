<?php

namespace App\Http\Controllers\Pricing;

use App\Http\Controllers\Controller;
use App\Models\Pricing\Plan;
use App\Models\Pricing\SubPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubPlanController extends Controller
{
    public function index()
    {
        $plans = Plan::orderBy('name')->get();
        $subPlans = SubPlan::with('plan')->orderByDesc('id')->get();
        return view('pricing.sub_plans.index', compact('plans', 'subPlans'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'validity' => ['required', 'integer', 'min:1'],
            'gateway_sub_id' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
        ]);

        $subPlan = SubPlan::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Sub Plan created successfully.',
            'data' => $subPlan->load('plan'),
        ]);
    }

    public function update(Request $request, SubPlan $subPlan): JsonResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'validity' => ['required', 'integer', 'min:1'],
            'gateway_sub_id' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
        ]);

        $subPlan->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Sub Plan updated successfully.',
            'data' => $subPlan->load('plan'),
        ]);
    }

    public function destroy(SubPlan $subPlan): JsonResponse
    {
        $subPlan->delete();

        return response()->json([
            'success' => true,
            'message' => 'Sub Plan deleted successfully.',
        ]);
    }
}
