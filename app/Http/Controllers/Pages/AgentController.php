<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\AgentChat;
use App\Models\AgentChatMessage;
use App\Services\Agent\Command\AgentChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The Agent page: staff ask Claude to look things up (and, from checkpoint 3, do things)
 * in Floor Manager. Each user only ever sees their own chats.
 */
class AgentController extends Controller
{
    public function index(Request $request): View
    {
        return $this->chatView($request, null);
    }

    public function show(Request $request, AgentChat $agentChat): View
    {
        $this->authorizeOwner($request, $agentChat);

        return $this->chatView($request, $agentChat);
    }

    public function send(Request $request, AgentChatService $service): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'chat_id' => ['nullable', 'integer', 'exists:agent_chats,id'],
        ]);

        if (! empty($validated['chat_id'])) {
            $chat = AgentChat::findOrFail($validated['chat_id']);
            $this->authorizeOwner($request, $chat);
        } else {
            $chat = AgentChat::create([
                'user_id' => $request->user()->id,
                'title' => Str::limit(Str::squish($validated['message']), 60),
            ]);
        }

        // Sending in an archived chat brings it back to the main list
        if ($chat->archived_at) {
            $chat->update(['archived_at' => null]);
        }

        try {
            $reply = $service->send($request->user(), $chat, $validated['message']);
        } catch (\Throwable $e) {
            Log::error('[Agent page] send failed', ['chat_id' => $chat->id, 'message' => $e->getMessage()]);

            return response()->json([
                'error' => 'Something went wrong — please try again.',
                'chat' => $this->chatSummary($chat->fresh()),
            ], 500);
        }

        return response()->json([
            'message' => $this->messagePayload($reply),
            'chat' => $this->chatSummary($chat->fresh()),
        ]);
    }

    public function archive(Request $request, AgentChat $agentChat): JsonResponse
    {
        $this->authorizeOwner($request, $agentChat);
        $agentChat->update(['archived_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function unarchive(Request $request, AgentChat $agentChat): JsonResponse
    {
        $this->authorizeOwner($request, $agentChat);
        $agentChat->update(['archived_at' => null]);

        return response()->json(['ok' => true]);
    }

    private function chatView(Request $request, ?AgentChat $active): View
    {
        $showArchived = $request->boolean('archived') || (bool) $active?->archived_at;

        $chats = AgentChat::where('user_id', $request->user()->id)
            ->archived($showArchived)
            ->latest('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (AgentChat $c) => $this->chatSummary($c));

        return view('pages.agent.index', [
            'chats' => $chats,
            'showArchived' => $showArchived,
            'active' => $active ? $this->chatSummary($active) : null,
            'messages' => $active
                ? $active->messages()->get()->map(fn (AgentChatMessage $m) => $this->messagePayload($m))
                : collect(),
        ]);
    }

    private function messagePayload(AgentChatMessage $m): array
    {
        return [
            'id' => $m->id,
            'role' => $m->role,
            'text' => $m->content,
            'cards' => $m->cards ?? [],
            'is_error' => $m->is_error,
        ];
    }

    private function chatSummary(AgentChat $chat): array
    {
        return [
            'id' => $chat->id,
            'title' => $chat->title ?: 'Untitled chat',
            'archived' => (bool) $chat->archived_at,
            'updated' => $chat->updated_at?->diffForHumans(short: true),
            'url' => route('pages.agent.show', $chat),
        ];
    }

    private function authorizeOwner(Request $request, AgentChat $chat): void
    {
        abort_unless($chat->user_id === $request->user()->id, 403);
    }
}
