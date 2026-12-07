<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CpdoBudgetAnalysisController;
use App\Http\Controllers\Api\CpdoCommentModerationController;
use App\Http\Controllers\Api\CpdoConcernAnalysisController;
use App\Http\Controllers\Api\CpdoLegislativeReviewController;
use App\Http\Controllers\Api\CpdoProposalController;
use App\Http\Controllers\Api\CpdoTechnicalReviewController;
use App\Http\Controllers\Api\DpwhAnalyticsController;
use App\Http\Controllers\Api\LegislativeReviewController;
use App\Http\Controllers\Api\PublicCommentController;
use App\Http\Controllers\Api\PublicProposalController;
use App\Http\Controllers\Api\ReviewerTechnicalReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/auth/register/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
    Route::post('/auth/register/resend', [AuthController::class, 'resendEmailVerification'])->middleware('throttle:5,1');

    Route::get('/proposals', [PublicProposalController::class, 'index']);
    Route::get('/proposals/{proposal}', [PublicProposalController::class, 'show']);
    Route::get('/proposals/{proposal}/budget-benchmark', [PublicProposalController::class, 'budgetBenchmark'])
        ->middleware('throttle:10,1');
    Route::get('/proposals/{proposal}/comments', [PublicProposalController::class, 'comments']);
    Route::get('/public-comments/{comment}/image', [PublicProposalController::class, 'commentImage'])
        ->name('public-comments.image');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/proposals/{proposal}/comments', [PublicCommentController::class, 'store'])
            ->middleware('role:citizen');
        Route::post('/comments/{comment}/votes', [PublicCommentController::class, 'vote'])
            ->middleware('role:citizen');
        Route::delete('/comments/{comment}', [PublicCommentController::class, 'destroy'])
            ->middleware('role:citizen');

        Route::prefix('cpdo')
            ->middleware('role:cpdo,admin')
            ->group(function (): void {
                Route::get('/proposals', [CpdoProposalController::class, 'index']);
                Route::post('/proposals', [CpdoProposalController::class, 'store']);
                Route::patch('/proposals/{proposal}', [CpdoProposalController::class, 'update']);
                Route::post('/proposals/{proposal}/publish', [CpdoProposalController::class, 'publish']);
                Route::get('/proposals/{proposal}/attachments/{attachment}', [CpdoProposalController::class, 'attachment'])
                    ->name('cpdo-proposal-attachments.download');
                Route::get('/proposals/technical-review/revisions', [CpdoTechnicalReviewController::class, 'returnedProposals']);
                Route::get('/proposals/legislative-review/revisions', [CpdoLegislativeReviewController::class, 'returnedProposals']);
                Route::post('/proposals/{proposal}/technical-review', [CpdoTechnicalReviewController::class, 'submit']);
                Route::get('/proposals/{proposal}/workspace', [CpdoProposalController::class, 'workspace']);
                Route::post('/proposals/{proposal}/brief', [CpdoProposalController::class, 'generateBrief']);
                Route::get('/proposals/{proposal}/concern-analysis', [CpdoConcernAnalysisController::class, 'show']);
                Route::post('/proposals/{proposal}/concern-analysis', [CpdoConcernAnalysisController::class, 'generate']);
                Route::post('/proposals/{proposal}/concern-analysis/retry', [CpdoConcernAnalysisController::class, 'retry']);
                Route::get('/proposals/{proposal}/budget-analysis', [CpdoBudgetAnalysisController::class, 'show']);
                Route::post('/proposals/{proposal}/budget-analysis', [CpdoBudgetAnalysisController::class, 'generate']);
                Route::get('/comments/pending', [CpdoCommentModerationController::class, 'pending']);
                Route::post('/comments/{comment}/moderation/retry', [CpdoCommentModerationController::class, 'retry']);
                Route::patch('/comments/{comment}/moderation', [CpdoCommentModerationController::class, 'decide']);
                Route::get('/comments/{comment}/image', [CpdoCommentModerationController::class, 'image'])
                    ->name('cpdo-comments.image');
                Route::get('/technical-reviews/{review}/document', [CpdoProposalController::class, 'technicalReviewDocument'])
                    ->name('technical-reviews.document');
                Route::get('/technical-reviews/{review}/cost-plan', [CpdoProposalController::class, 'technicalReviewCostPlan'])
                    ->name('technical-reviews.cost-plan');
                Route::get('/technical-reviews/{review}/attachments/{attachment}', [CpdoProposalController::class, 'technicalReviewAttachment'])
                    ->name('technical-reviews.attachments');

                Route::prefix('planning/dpwh')->group(function (): void {
                    Route::get('/region-year', [DpwhAnalyticsController::class, 'regionYear']);
                    Route::get('/summary', [DpwhAnalyticsController::class, 'summary']);
                    Route::post('/import', [DpwhAnalyticsController::class, 'import']);
                });
            });

        Route::prefix('reviewer')
            ->middleware('role:reviewer')
            ->group(function (): void {
                Route::get('/technical-reviews', [ReviewerTechnicalReviewController::class, 'index']);
                Route::get('/technical-reviews/{review}', [ReviewerTechnicalReviewController::class, 'show']);
                Route::post('/technical-reviews/{review}/claim', [ReviewerTechnicalReviewController::class, 'claim']);
                Route::patch('/technical-reviews/{review}/assessment', [ReviewerTechnicalReviewController::class, 'submitAssessment']);
                Route::get('/technical-reviews/{review}/documents/{kind}', [ReviewerTechnicalReviewController::class, 'document'])
                    ->name('reviewer-technical-reviews.document');
                Route::get('/technical-reviews/{review}/attachments/{attachment}', [ReviewerTechnicalReviewController::class, 'attachment'])
                    ->name('reviewer-technical-reviews.attachment');
                Route::get('/technical-reviews/{review}/proposal-attachments/{attachment}', [ReviewerTechnicalReviewController::class, 'proposalAttachment'])
                    ->name('reviewer-technical-reviews.proposal-attachment');

                Route::prefix('planning/dpwh')->group(function (): void {
                    Route::get('/region-year', [DpwhAnalyticsController::class, 'regionYear']);
                    Route::get('/summary', [DpwhAnalyticsController::class, 'summary']);
                });
            });

        Route::prefix('legislative')
            ->middleware('role:legislative')
            ->group(function (): void {
                Route::get('/summary', [LegislativeReviewController::class, 'summary']);
                Route::get('/reviews', [LegislativeReviewController::class, 'index']);
                Route::get('/reviews/{review}', [LegislativeReviewController::class, 'show']);
                Route::patch('/reviews/{review}/decision', [LegislativeReviewController::class, 'decide']);
                Route::get('/reviews/{review}/technical-documents/{kind}', [LegislativeReviewController::class, 'technicalDocument'])
                    ->name('legislative-reviews.technical-document');
                Route::get('/reviews/{review}/technical-attachments/{attachment}', [LegislativeReviewController::class, 'technicalAttachment'])
                    ->name('legislative-reviews.technical-attachment');

                Route::prefix('planning/dpwh')->group(function (): void {
                    Route::get('/region-year', [DpwhAnalyticsController::class, 'regionYear']);
                    Route::get('/summary', [DpwhAnalyticsController::class, 'summary']);
                });
            });
    });
});
