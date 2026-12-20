<?php

namespace Tests\Support;

use App\Agent\LlmClient;

/** Scripted stand-in for the model: returns queued responses, records what it was asked. */
class FakeLlm implements LlmClient
{
    public array $seen = [];

    public function __construct(private array $script) {}

    public function chat(array $messages, array $tools): array
    {
        $this->seen[] = $messages;

        return array_shift($this->script) ?? self::say('(script exhausted)');
    }

    public static function say(string $text): array
    {
        return ['content' => $text, 'tool_calls' => []];
    }

    public static function tool(string $name, array $args, string $id = 'c1'): array
    {
        return ['content' => null, 'tool_calls' => [['id' => $id, 'type' => 'function',
            'function' => ['name' => $name, 'arguments' => json_encode($args ?: new \stdClass)]]]];
    }
}
