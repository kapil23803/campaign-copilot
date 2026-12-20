<?php

namespace App\Agent;

interface LlmClient
{
    /**
     * @param  array $messages OpenAI-style chat messages
     * @param  array $tools    OpenAI-style tool definitions
     * @return array{content: ?string, tool_calls: array}  tool_calls items: {id, function: {name, arguments(JSON string)}}
     */
    public function chat(array $messages, array $tools): array;
}
