<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\AnalyzePublicConcerns;
use App\Models\Proposal;
use App\Models\PublicConcernAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CpdoConcernAnalysisController extends Controller
{
    public function show(Proposal $proposal): JsonResponse
    {
        return response()->json([
            'data' => $proposal->concernAnalysis,
        ]);
    }

    public function generate(Proposal $proposal): JsonResponse
    {
        abort_unless(
            $proposal->status === 'published'
                && $proposal->feedback_start
                && now()->gte($proposal->feedback_start),
            409,
            'Public feedback synthesis is available after the consultation opens.',
        );

        [$analysis, $dispatch] = DB::transaction(function () use ($proposal): array {
            $lockedProposal = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $analysis = PublicConcernAnalysis::query()
                ->where('proposal_id', $lockedProposal->id)
                ->lockForUpdate()
                ->first();

            if ($analysis && $analysis->status === 'running') {
                return [$analysis, false];
            }

            $analysis ??= new PublicConcernAnalysis(['proposal_id' => $lockedProposal->id]);
            $analysis->forceFill([
                'status' => 'pending',
                'error_message' => null,
                'completed_at' => null,
            ])->save();

            return [$analysis, true];
        });

        if ($dispatch) {
            AnalyzePublicConcerns::dispatch($analysis->id);
        }

        return response()->json([
            'data' => $analysis->fresh(),
            'message' => $dispatch
                ? 'Public feedback synthesis has been queued.'
                : 'Public feedback synthesis is already running.',
        ], 202);
    }

    public function retry(Proposal $proposal): JsonResponse
    {
        abort_unless(
            $proposal->feedback_deadline && now()->gt($proposal->feedback_deadline),
            409,
            'The public consultation must close before concern analysis can run.',
        );

        $analysis = PublicConcernAnalysis::query()->firstOrCreate(
            ['proposal_id' => $proposal->id],
            ['status' => 'pending'],
        );

        abort_unless($analysis->status === 'failed', 409, 'Only failed concern analyses can be retried.');

        return $this->generate($proposal);
    }
}
