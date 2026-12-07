<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AiApiException;
use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\PublicComment;
use App\Services\ForumAiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PublicCommentController extends Controller
{
    public function store(Request $request, Proposal $proposal, ForumAiClient $ai): JsonResponse
    {
        abort_unless($proposal->status === 'published', 404);
        abort_unless($proposal->consultationIsOpen(), 409, 'The consultation is not currently open.');

        $data = $request->validate([
            'category' => ['required', 'string', 'in:concern,recommendation,question,other'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'location' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $imagePath = isset($data['image'])
            ? $data['image']->store('public-comment-attachments', 'local')
            : null;
        if ($imagePath === false) {
            throw new RuntimeException('The comment image could not be stored.');
        }

        $comment = PublicComment::create([
            'proposal_id' => $proposal->id,
            'user_id' => $request->user()->id,
            'category' => $data['category'],
            'description' => $data['description'],
            'image_path' => $imagePath,
            'location' => $data['location'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'moderation_status' => 'pending',
        ]);

        try {
            $result = $ai->moderateComment($comment->category, $comment->description);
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
        } catch (AiApiException $exception) {
            Log::warning('AI moderation failed; comment remains unpublished.', [
                'comment_id' => $comment->id,
                'failure_reason' => $exception->getMessage(),
            ]);

            $comment->forceFill([
                'moderation_error' => 'AI moderation is unavailable; this comment is pending review.',
            ])->save();
        }

        $statusCode = $comment->moderation_status === 'pending' ? 202 : 201;

        return response()->json([
            'data' => [
                'id' => $comment->id,
                'moderation_status' => $comment->moderation_status,
                'message' => $comment->moderation_status === 'pending'
                    ? 'Your comment is awaiting moderation.'
                    : 'Your comment was reviewed.',
            ],
        ], $statusCode);
    }

    public function vote(Request $request, PublicComment $comment): JsonResponse
    {
        abort_unless($comment->moderation_status === 'approved', 404);
        abort_unless($comment->category === 'recommendation', 409, 'Only recommendations can be upvoted.');
        abort_unless($comment->proposal->consultationIsOpen(), 409, 'The consultation is not currently open.');

        $vote = $comment->votes()->firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        if (! $vote->wasRecentlyCreated) {
            throw ValidationException::withMessages([
                'vote' => ['You have already supported this recommendation.'],
            ]);
        }

        return response()->json([
            'message' => 'Recommendation supported.',
            'votes_count' => $comment->votes()->count(),
        ], 201);
    }

    public function destroy(Request $request, PublicComment $comment): Response
    {
        abort_unless($comment->user_id === $request->user()->id, 403, 'You can only delete your own recommendation.');
        abort_unless($comment->category === 'recommendation', 409, 'Only recommendations can be deleted here.');
        abort_unless($comment->proposal->consultationIsOpen(), 409, 'Recommendations can only be deleted during the consultation.');

        $comment->delete();

        return response()->noContent();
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
