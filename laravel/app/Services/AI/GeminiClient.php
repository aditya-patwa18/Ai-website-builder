<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiClient
{
    public function generateJson(string $systemPrompt, string $userPrompt, array $jsonSchema = [], int $maxRetries = 2): array
    {
        $geminiKey = trim((string) config('ai.gemini.api_key'));
        $openrouterKey = trim((string) config('ai.openrouter.api_key'));

        if ($geminiKey !== '') {
            return $this->callGemini($geminiKey, $systemPrompt, $userPrompt, $jsonSchema, $maxRetries);
        }

        if ($openrouterKey !== '') {
            return $this->callOpenRouter($openrouterKey, $systemPrompt, $userPrompt, $maxRetries);
        }

        throw new RuntimeException(
            'No AI API key configured. Please add GEMINI_API_KEY (free at aistudio.google.com) or OPENROUTER_API_KEY to laravel/.env.'
        );
    }

    private function callGemini(string $apiKey, string $systemPrompt, string $userPrompt, array $jsonSchema, int $maxRetries): array
    {
        $model = config('ai.gemini.model', 'gemini-2.5-flash');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $generationConfig = [
            'temperature' => 0.4,
            'responseMimeType' => 'application/json',
        ];
        if (! empty($jsonSchema)) {
            $generationConfig['responseSchema'] = $jsonSchema;
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => $generationConfig,
        ];

        $lastError = null;
        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                $response = Http::timeout(120)
                    ->withHeaders(['Content-Type' => 'application/json'])
                    ->post($url, $payload);

                if (! $response->successful()) {
                    throw new RuntimeException("Gemini API HTTP {$response->status()}: " . $response->body());
                }

                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                if (! is_string($text) || trim($text) === '') {
                    throw new RuntimeException('Gemini returned an empty response.');
                }

                return $this->decodeJsonText($text);
            } catch (\Throwable $e) {
                $lastError = $e;
                if ($attempt < $maxRetries) {
                    usleep(500_000 * ($attempt + 1));
                }
            }
        }

        throw new RuntimeException('Gemini request failed: ' . ($lastError?->getMessage() ?? 'Unknown error'));
    }

    private function callOpenRouter(string $apiKey, string $systemPrompt, string $userPrompt, int $maxRetries): array
    {
        $model = config('ai.openrouter.model', 'openrouter/free');
        $url = 'https://openrouter.ai/api/v1/chat/completions';

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'response_format' => ['type' => 'json_object'],
        ];

        $lastError = null;
        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                $response = Http::timeout(120)
                    ->withToken($apiKey)
                    ->post($url, $payload);

                if (! $response->successful()) {
                    throw new RuntimeException("OpenRouter API HTTP {$response->status()}: " . $response->body());
                }

                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;
                if (! is_string($text) || trim($text) === '') {
                    throw new RuntimeException('OpenRouter returned an empty response.');
                }

                return $this->decodeJsonText($text);
            } catch (\Throwable $e) {
                $lastError = $e;
                if ($attempt < $maxRetries) {
                    usleep(500_000 * ($attempt + 1));
                }
            }
        }

        throw new RuntimeException('OpenRouter request failed: ' . ($lastError?->getMessage() ?? 'Unknown error'));
    }

    private function decodeJsonText(string $text): array
    {
        $trimmed = trim($text);
        if (preg_match('/^```(?:json)?\s*\n([\s\S]*?)\n```\s*$/', $trimmed, $m)) {
            $trimmed = trim($m[1]);
        }

        $decoded = json_decode($trimmed, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('AI response was not valid JSON: ' . json_last_error_msg());
        }

        return $decoded;
    }
}
