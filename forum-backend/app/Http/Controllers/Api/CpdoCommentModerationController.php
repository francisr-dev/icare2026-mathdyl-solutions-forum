<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AiApiException;
use App\Http\Controllers\Controller;
use App\Models\PublicComment;
use App\Services\ForumAiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CpdoCommentModerationController extends Controller
{
    public function pending(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'proposal_id' => ['sometimes', 'integer', 'exists:proposals,id'],
        ]);

        $query = PublicComment::query()
            ->where('moderation_status', 'pending')
            ->with('proposal:id,title')
            ->latest();
        if (isset($filters['proposal_id'])) {
            $query->where('proposal_id', $filters['proposal_id']);
        }

        $comments = $query->paginate(25);
        $comments->getCollection()->transform(fn (PublicComment $comment) => [
            'id' => $comment->id,
            'proposal_id' => $comment->proposal_id,
            'proposal_title' => $comment->proposal->title,
            'category' => $comment->category,
            'description' => $comment->description,
            'location' => $comment->location,
            'latitude' => $comment->latitude,
            'longitude' => $comment->longitude,
            'image_url' => $comment->image_path
                ? route('cpdo-comments.image', ['comment' => $comment->id])
                : null,
            'moderation_result' => $comment->moderation_result,
            'moderation_error' => $comment->moderation_error,
            'created_at' => $comment->created_at,
        ]);

        return response()->json($comments);
    }

    public function image(PublicComment $comment): StreamedResponse
    {
        abort_unless($comment->image_path !== null, 404);
        abort_unless(Storage::disk('local')->exists($comment->image_path), 404);

        return Storage::disk('local')->response($comment->image_path);
    }

    public function retry(PublicComment $comment, ForumAiClient $ai): JsonResponse
    {
        abort_unless($comment->moderation_status === 'pending', 409, 'Only pending comments can be retried.');

        try {
            $this->applyAiDecision($comment, $ai->moderateComment($comment->category, $comment->description));
        } catch (AiApiException $exception) {
            Log::warning('AI moderation retry failed; comment remains unpublished.', [
                'comment_id' => $comment->id,
                'failure_reason' => $exception->getMessage(),
            ]);

            $comment->forceFill([
                'moderation_error' => 'AI moderation is unavailable; this comment is pending review.',
            ])->save();
        }

        return response()->json([
            'data' => [
                'id' => $comment->id,
                'moderation_status' => $comment->fresh()->moderation_status,
            ],
        ], $comment->fresh()->moderation_status === 'pending' ? 202 : 200);
    }

    public function decide(Request $request, PublicComment $comment): JsonResponse
    {
        abort_unless($comment->moderation_status === 'pending', 409, 'Only pending comments can be reviewed.');

        $data = $request->validate([
            'decision' => ['required', 'string', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['decision'] === 'rejected') {
            $this->discardRejectedImage($comment);
        }

        $comment->forceFill([
            'moderation_status' => $data['decision'],
            'moderation_result' => [
                'source' => 'human',
                'decision' => $data['decision'],
                'reason' => $data['reason'] ?? null,
            ],
            'moderation_error' => null,
            'moderated_by' => $request->user()->id,
            'moderated_at' => now(),
        ])->save();

        return response()->json(['data' => $comment->fresh()]);
    }

    private function applyAiDecision(PublicComment $comment, array $result): void
    {
        $status = match ($result['decision']) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'pending',
        };

        if ($status === 'rejected') {
            $this->discardRejectedImage($comment);
        }

        $comment->forceFill([
            'moderation_status' => $status,
            'moderation_result' => $result,
            'moderation_error' => null,
            'moderated_at' => $status === 'pending' ? null : now(),
        ])->save();
    }

    private function discardRejectedImage(PublicComment $comment): void
    {
        if (! $comment->image_path) {
            return;
        }

        if (! Storage::disk('local')->delete($comment->image_path)) {
            Log::error('Rejected comment image could not be deleted.', [
                'comment_id' => $comment->id,
            ]);

            return;
        }

        $comment->image_path = null;
    }
}
