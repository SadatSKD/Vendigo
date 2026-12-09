<?php

namespace App\Assistant;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiClient
{
    public function reply(string $prompt, array $contents): array
    {
        $key = config('assistant.api_key');
        $model = config('assistant.model');
        if (! is_string($key) || $key === '' || ! is_string($model) || ! preg_match('/^[a-zA-Z0-9._-]+$/', $model)) {
            throw new RuntimeException('Gemini is not configured.');
        }

        $response = Http::connectTimeout(5)->timeout(18)->withHeaders([
            'x-goog-api-key' => $key,
        ])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
            'systemInstruction' => ['parts' => [['text' => $prompt]]],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.35,
                'maxOutputTokens' => 650,
                'responseMimeType' => 'application/json',
                // MIME alone can return a JSON array; require the object we validate below.
                'responseJsonSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'answer' => ['type' => 'string'],
                        'link_ids' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['answer', 'link_ids'],
                    'additionalProperties' => false,
                ],
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gemini is unavailable.');
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        $result = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($result) || ! is_string($result['answer'] ?? null)
            || trim($result['answer']) === '' || mb_strlen($result['answer']) > 1600
            || ! is_array($result['link_ids'] ?? null)) {
            throw new RuntimeException('Gemini returned an invalid answer.');
        }

        return ['answer' => trim($result['answer']), 'link_ids' => $result['link_ids']];
    }
}
