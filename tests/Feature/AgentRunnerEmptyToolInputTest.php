<?php

namespace Tests\Feature;

use App\Services\Agent\AgentRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A tool called with no arguments ({}) must go back to the API as "input":{}, not [] —
 * live 2026-12-23 every "ask the data" question failed with a 400 because describe_data
 * takes no inputs.
 */
class AgentRunnerEmptyToolInputTest extends TestCase
{
    use RefreshDatabase;

    private function runWithToolInput(string $inputJson, ?array &$executed = null): array
    {
        config(['services.anthropic.key' => 'test-key']);

        $toolUseBody = '{"stop_reason":"tool_use","usage":{},"content":['
            . '{"type":"thinking","thinking":"","signature":"sig"},'
            . '{"type":"tool_use","id":"tu_1","name":"describe_data","input":' . $inputJson . '}]}';

        Http::fakeSequence('api.anthropic.com/*')
            ->push($toolUseBody, 200, ['Content-Type' => 'application/json'])
            ->push(['stop_reason' => 'end_turn', 'usage' => [], 'content' => [['type' => 'text', 'text' => 'Done.']]]);

        $executed = [];

        return app(AgentRunner::class)->run(
            [['role' => 'user', 'content' => 'how much 6mm cork do i have in stock']],
            [['name' => 'describe_data', 'description' => 'x', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]]],
            'system',
            function (array $toolUse) use (&$executed) {
                $executed[] = $toolUse['input'];

                return ['content' => 'tables...', 'summary' => 'describe_data'];
            },
            ['channel' => 'command', 'user_id' => null],
        );
    }

    private function secondRequestBody(): string
    {
        $requests = Http::recorded()->map(fn ($pair) => $pair[0])->values();
        $this->assertCount(2, $requests);

        return $requests[1]->body();
    }

    public function test_empty_tool_input_is_sent_back_as_an_object(): void
    {
        $run = $this->runWithToolInput('{}', $executed);

        $this->assertSame('final', $run['outcome']);
        $this->assertSame('Done.', $run['text']);
        $body = $this->secondRequestBody();
        $this->assertStringContainsString('"name":"describe_data","input":{}', $body);
        $this->assertStringNotContainsString('"input":[]', $body);
        $this->assertSame([[]], $executed, 'the executor still gets a plain array');
    }

    public function test_non_empty_tool_input_is_sent_back_unchanged(): void
    {
        $run = $this->runWithToolInput('{"tables":["inventory_receipts"]}', $executed);

        $this->assertSame('final', $run['outcome']);
        $this->assertStringContainsString('"input":{"tables":["inventory_receipts"]}', $this->secondRequestBody());
        $this->assertSame([['tables' => ['inventory_receipts']]], $executed);
    }
}
