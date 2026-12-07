<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AiApiException;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Services\CabuyaoBudgetAnalysisService;
use Illuminate\Http\JsonResponse;

class CpdoBudgetAnalysisController extends Controller
{
    public function show(Proposal $proposal): JsonResponse
    {
        return response()->json([
            'data' => $proposal->budgetAnalysis,
        ]);
    }

    public function generate(
        Proposal $proposal,
        CabuyaoBudgetAnalysisService $analysis,
    ): JsonResponse {
        try {
            return response()->json([
                'data' => $analysis->generate($proposal),
            ]);
        } catch (AiApiException) {
            return response()->json([
                'message' => 'Budget analysis is unavailable; retry the analysis.',
            ], 503);
        }
    }
}
