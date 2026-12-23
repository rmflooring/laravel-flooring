<?php

namespace App\Services\Agent;

use App\Models\AgentApiCall;
use App\Models\AgentToolCall;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The shared tool-use loop behind every Floor Manager agent (email agent, knowledge
 * chat, and the Agent page). Each caller supplies its own tools, system prompt and a
 * tool executor; this class owns the loop itself plus the logging every agent gets:
 *   - each Claude API request → agent_api_calls (model + token usage, for cost)
 *   - each tool call          → agent_tool_calls (the audit log)
 *
 * The executor receives one tool_use block and returns:
 *   [
 *     'content'  => string,  // tool_result content sent back to Claude
 *     'is_error' => bool,    // optional — tells Claude the call failed
 *     'stop'     => bool,    // optional — end the run after this round of tool calls
 *     'summary'  => ?string, // optional — human-readable line for the audit log
 *   ]
 * An exception thrown by the executor is logged and returned to Claude as an error
 * tool_result rather than failing the whole run.
 */
class AgentRunner
{
    public function __construct(private ClaudeAgentService $claude) {}

    /**
     * @param  array  $messages  Starting Messages API history (must end with a user turn)
     * @param  array{channel: string, user_id?: ?int, agent_task_id?: ?int, conversation_id?: ?int}  $context
     * @return array{
     *     outcome: 'final'|'stopped'|'max_iterations',
     *     content: array,      // content blocks of the last Claude response
     *     text: string,        // text from the last Claude response
     *     stop_reason: ?string,
     *     messages: array,     // full history, including tool calls and results
     *     iterations: int,
     * }
     */
    public function run(
        array $messages,
        array $tools,
        string|array $system, // a string, or text blocks (to mark a cacheable part)
        callable $executeTool,
        array $context,
        int $maxIterations = 5,
    ): array {
        $content = [];
        $stopReason = null;

        for ($i = 1; $i <= $maxIterations; $i++) {
            $started = microtime(true);
            $response = $this->claude->sendWithTools($messages, $tools, $system);
            $this->logApiCall($context, $response, $started);

            $content = $response['content'] ?? [];
            $stopReason = $response['stop_reason'] ?? null;

            $toolUses = array_values(array_filter($content, fn (array $b) => ($b['type'] ?? null) === 'tool_use'));

            if ($stopReason !== 'tool_use' || empty($toolUses)) {
                return $this->result('final', $content, $stopReason, $messages, $i);
            }

            // Thinking blocks must go back to the API unchanged, so append the whole
            // response content as-is. The one exception: a tool called with no
            // arguments comes back as input {}, which json() decodes to [] and would
            // be sent back as a JSON array; the API rejects that ("Input should be an
            // object"). Found live 2026-12-23: describe_data takes no inputs, so every
            // Agent page data question failed. Only this copy is changed; $toolUses
            // (what the tools run with) keeps the plain array.
            $messages[] = ['role' => 'assistant', 'content' => array_map(
                fn (array $b) => ($b['type'] ?? null) === 'tool_use' && empty($b['input'])
                    ? array_merge($b, ['input' => new \stdClass()])
                    : $b,
                $content
            )];

            // All tool results for one response go back in a single user message.
            $toolResults = [];
            $stop = false;
            foreach ($toolUses as $toolUse) {
                $outcome = $this->executeOne($executeTool, $toolUse, $context);

                $block = [
                    'type' => 'tool_result',
                    'tool_use_id' => $toolUse['id'],
                    'content' => $outcome['content'],
                ];
                if (! empty($outcome['is_error'])) {
                    $block['is_error'] = true;
                }
                $toolResults[] = $block;

                $stop = $stop || ! empty($outcome['stop']);
            }
            $messages[] = ['role' => 'user', 'content' => $toolResults];

            if ($stop) {
                return $this->result('stopped', $content, $stopReason, $messages, $i);
            }
        }

        return $this->result('max_iterations', $content, $stopReason, $messages, $maxIterations);
    }

    private function executeOne(callable $executeTool, array $toolUse, array $context): array
    {
        $started = microtime(true);

        try {
            $outcome = $executeTool($toolUse);
        } catch (\Throwable $e) {
            Log::error('[Agent] Tool execution threw', [
                'tool' => $toolUse['name'] ?? null,
                'channel' => $context['channel'] ?? null,
                'message' => $e->getMessage(),
            ]);
            $outcome = [
                'content' => 'This action failed because of an internal error. Tell the user it could not be completed.',
                'is_error' => true,
                'summary' => 'Internal error: ' . $e->getMessage(),
            ];
        }

        $outcome['content'] = is_string($outcome['content'] ?? null)
            ? $outcome['content']
            : json_encode($outcome['content'] ?? '');

        $this->logToolCall($context, $toolUse, $outcome, $started);

        return $outcome;
    }

    private function result(string $outcome, array $content, ?string $stopReason, array $messages, int $iterations): array
    {
        return [
            'outcome' => $outcome,
            'content' => $content,
            'text' => collect($content)
                ->filter(fn (array $b) => ($b['type'] ?? null) === 'text')
                ->map(fn (array $b) => $b['text'] ?? '')
                ->implode("\n"),
            'stop_reason' => $stopReason,
            'messages' => $messages,
            'iterations' => $iterations,
        ];
    }

    private function logApiCall(array $context, array $response, float $started): void
    {
        try {
            $usage = $response['usage'] ?? [];
            AgentApiCall::create([
                ...$this->contextColumns($context),
                'model' => $response['model'] ?? ClaudeAgentService::MODEL,
                'input_tokens' => (int) ($usage['input_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
                'cache_read_tokens' => (int) ($usage['cache_read_input_tokens'] ?? 0),
                'cache_write_tokens' => (int) ($usage['cache_creation_input_tokens'] ?? 0),
                'stop_reason' => $response['stop_reason'] ?? null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (\Throwable $e) {
            // Logging must never break the agent itself.
            Log::warning('[Agent] Could not log API call', ['message' => $e->getMessage()]);
        }
    }

    private function logToolCall(array $context, array $toolUse, array $outcome, float $started): void
    {
        try {
            AgentToolCall::create([
                ...$this->contextColumns($context),
                'tool' => Str::limit((string) ($toolUse['name'] ?? 'unknown'), 60, ''),
                'input' => $toolUse['input'] ?? [],
                'is_error' => ! empty($outcome['is_error']),
                'result_summary' => Str::limit((string) ($outcome['summary'] ?? $outcome['content']), 2000),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Agent] Could not log tool call', ['message' => $e->getMessage()]);
        }
    }

    private function contextColumns(array $context): array
    {
        return [
            'channel' => $context['channel'],
            'user_id' => $context['user_id'] ?? null,
            'agent_task_id' => $context['agent_task_id'] ?? null,
            'conversation_id' => $context['conversation_id'] ?? null,
        ];
    }
}
