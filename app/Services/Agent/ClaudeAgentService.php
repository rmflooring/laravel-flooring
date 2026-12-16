<?php

namespace App\Services\Agent;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper over the Claude Messages API (tool-use). No Anthropic PHP SDK
 * exists, so this follows the same raw-HTTP convention GraphMailService uses
 * for Microsoft Graph.
 */
class ClaudeAgentService
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';

    // Claude Opus 5.5: thinking is always on (adaptive); depth is set with effort,
    // whose default on this model is medium — set explicitly below.
    public const MODEL = 'claude-opus-5-5';

    private const MAX_TOKENS = 16000;

    // If Claude's safety classifier declines a request (stop_reason "refusal"), the API
    // re-runs it on a fallback model inside the same call instead of just stopping.
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /**
     * @param  array  $messages  Messages API `messages` array (role/content pairs)
     * @param  array  $tools     Tool schema array
     * @return array  Decoded Messages API response
     */
    public function sendWithTools(array $messages, array $tools, string|array $system): array
    {
        $key = config('services.anthropic.key');
        if (! $key) {
            throw new \RuntimeException('ANTHROPIC_API_KEY is not configured.');
        }

        $response = Http::withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => '2023-06-01',
            'content-type' => 'application/json',
            'anthropic-beta' => self::FALLBACK_BETA,
        ])->timeout(180)->post(self::API_URL, [
            'model' => self::MODEL,
            'max_tokens' => self::MAX_TOKENS,
            'system' => $system,
            'messages' => $messages,
            'tools' => $tools,
            'thinking' => ['type' => 'adaptive'],
            'output_config' => ['effort' => 'medium'],
            'fallbacks' => 'default',
            // Automatic prompt caching: each request in a tool loop reads the previous one's
            // prefix (tools, system, conversation so far) at a fraction of the price. Callers
            // can also mark a block of $system that stays the same across conversations.
            'cache_control' => ['type' => 'ephemeral'],
        ]);

        if (! $response->successful()) {
            Log::error('[Agent] Claude API request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new \RuntimeException('Claude API request failed: ' . $response->status());
        }

        return $response->json();
    }
}
