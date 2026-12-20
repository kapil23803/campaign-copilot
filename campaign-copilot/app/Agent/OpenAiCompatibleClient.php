<?php

namespace App\Agent;

use Illuminate\Support\Facades\Http;

/** Works with any OpenAI-compatible endpoint (Gemini, Groq, OpenRouter, ...). Config: config/agent.php */
class OpenAiCompatibleClient implements LlmClient
{
    public function chat(array $messages, array $tools): array
    {
        $key = config('agent.api_key');
        if (! $key) {
            throw new \RuntimeException('LLM_API_KEY is not set in .env');
        }

        $message = Http::withToken($key)
            ->timeout(60)
            ->post(rtrim(config('agent.base_url'), '/') . '/chat/completions', [
                'model' => config('agent.model'),
                'messages' => $messages,
                'tools' => $tools,
                'tool_choice' => 'auto',
            ])
            ->throw()
            ->json('choices.0.message') ?? [];

        $calls = [];
        foreach ($message['tool_calls'] ?? [] as $i => $call) {
            $calls[] = [
                'id' => ($call['id'] ?? '') ?: 'call_' . $i . '_' . uniqid(),
                'type' => 'function',
                'function' => [
                    'name' => $call['function']['name'] ?? '',
                    'arguments' => $call['function']['arguments'] ?? '{}',
                ],
            ];
        }

        return ['content' => $message['content'] ?? null, 'tool_calls' => $calls];
    }
}
