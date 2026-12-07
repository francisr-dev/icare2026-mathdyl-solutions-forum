<?php

namespace App\Services;

use App\Exceptions\AiApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ForumAiClient
{
    public function moderateComment(string $category, string $text): array
    {
        $result = $this->post(config('forum_ai.moderation_path'), [
            'task' => 'comment_moderation',
            'model' => config('forum_ai.model'),
            'input' => [
                'category' => $category,
                'text' => $text,
            ],
        ]);

        $decision = $result['decision'] ?? null;
        if (! in_array($decision, ['approved', 'rejected', 'review'], true)) {
            throw new AiApiException('The moderation API returned an invalid decision.');
        }

        $model = $result['model'] ?? config('forum_ai.model');
        if ($model !== null && (! is_string($model) || mb_strlen($model) > 160)) {
            throw new AiApiException('The moderation API returned an invalid model identifier.');
        }

        $reasons = $result['reasons'] ?? [];
        if (! is_array($reasons) || count(array_filter($reasons, 'is_string')) !== count($reasons)) {
            throw new AiApiException('The moderation API returned invalid reasons.');
        }

        return [
            'decision' => $decision,
            'reasons' => array_slice($reasons, 0, 20),
            'model' => $model,
        ];
    }

    private function post(string $path, array $payload): array
    {
        $baseUrl = config('forum_ai.base_url');
        $apiKey = config('forum_ai.api_key');

        if (! is_string($baseUrl) || trim($baseUrl) === '' || ! is_string($apiKey) || trim($apiKey) === '') {
            throw new AiApiException('The AI API is not configured.');
        }
        if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new AiApiException('The AI API URL must use HTTPS.');
        }

        try {
            $response = Http::acceptJson()
                ->withOptions(['allow_redirects' => false])
                ->withToken($apiKey)
                ->timeout(max(1, (int) config('forum_ai.timeout', 20)))
                ->post(rtrim($baseUrl, '/').'/'.ltrim($path, '/'), $payload);
        } catch (ConnectionException $exception) {
            throw new AiApiException('The AI API could not be reached.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new AiApiException('The AI API returned an unsuccessful response.');
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new AiApiException('The AI API returned an invalid response body.');
        }

        return $body;
    }
}
