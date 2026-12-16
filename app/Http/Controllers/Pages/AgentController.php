<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\AgentChatFile;
use App\Models\AgentChatMessage;
use App\Models\AgentSetting;
use App\Services\Agent\AgentAccessGate;
use App\Services\Agent\AgentToolValidationException;
use App\Services\Agent\Command\AgentActionService;
use App\Services\Agent\Command\AgentChatFileService;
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
    /** The mobile app (Mobile\AgentController) reuses all of this with its own screens and routes. */
    protected string $view = 'pages.agent.index';

    protected string $routes = 'pages.agent.';

    public function index(Request $request): View
    {
        $this->authorizeAgent($request);

        return $this->chatView($request, null);
    }

    public function show(Request $request, AgentChat $agentChat): View
    {
        $this->authorizeAgent($request);
        $this->authorizeOwner($request, $agentChat);

        return $this->chatView($request, $agentChat);
    }

    public function send(Request $request, AgentChatService $service, AgentChatFileService $fileService): JsonResponse
    {
        // A phone that locks mid-reply drops the connection; finish and save the reply anyway
        ignore_user_abort(true);

        $validated = $request->validate([
            'message' => ['nullable', 'required_without:files', 'string', 'max:4000'],
            'chat_id' => ['nullable', 'integer', 'exists:agent_chats,id'],
            'files' => ['nullable', 'array', 'max:' . AgentChatFileService::MAX_FILES],
            'files.*' => ['file', 'max:' . AgentChatFileService::MAX_KB],
        ], [
            'files.max' => 'You can send up to ' . AgentChatFileService::MAX_FILES . ' files at a time.',
            'files.*.max' => 'Each file can be up to ' . (AgentChatFileService::MAX_KB / 1024) . ' MB.',
        ]);

        $this->authorizeAgent($request);
        if ($limitMessage = $this->overDailyLimit($request)) {
            return response()->json(['error' => $limitMessage], 429);
        }

        $uploads = $request->file('files', []);
        $validated['message'] = trim((string) ($validated['message'] ?? ''))
            ?: (count($uploads) === 1 ? '(sent a file)' : '(sent ' . count($uploads) . ' files)');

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
            $files = $uploads ? $fileService->store($chat, $request->user(), $uploads) : collect();
            $reply = $service->send($request->user(), $chat, $validated['message'], $files);
        } catch (\Throwable $e) {
            Log::error('[Agent page] send failed', ['chat_id' => $chat->id, 'message' => $e->getMessage()]);

            return response()->json([
                'error' => 'Something went wrong — please try again.',
                'chat' => $this->chatSummary($chat->fresh()),
            ], 500);
        }

        return response()->json([
            'message' => $this->messagePayload($reply),
            // The user's own message as saved, so its file chips link to the stored files
            'sent' => isset($files) && $files->isNotEmpty() ? $this->filesPayload($files) : [],
            'chat' => $this->chatSummary($chat->fresh()),
        ]);
    }

    /** A file sent in a chat, for its owner to look at again. */
    public function file(Request $request, AgentChatFile $agentChatFile)
    {
        abort_unless($agentChatFile->user_id === $request->user()->id, 403);
        abort_if($agentChatFile->purged_at, 410, 'This file was deleted from the chat after ' . AgentChatFileService::KEEP_DAYS . ' days.');

        $path = \Illuminate\Support\Facades\Storage::disk($agentChatFile->disk)->path($agentChatFile->path);

        // Only photos and PDFs open in the browser; anything else (HTML, SVG...) downloads,
        // so an uploaded file can never run as a page on this site.
        if (in_array($agentChatFile->mime_type, [...AgentChatFile::IMAGE_TYPES, 'application/pdf'], true)) {
            return response()->file($path, ['Content-Type' => $agentChatFile->mime_type]);
        }

        return response()->download($path, $agentChatFile->original_name);
    }

    /** The Undo button on a card. */
    public function undo(Request $request, AgentAction $agentAction, AgentActionService $actions): JsonResponse
    {
        abort_unless($agentAction->user_id === $request->user()->id, 403);

        try {
            $message = $actions->undo($agentAction, $request->user());
        } catch (AgentToolValidationException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $agentAction->chat?->touch();

        return response()->json(['ok' => true, 'message' => $message]);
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

    protected function chatView(Request $request, ?AgentChat $active): View
    {
        $showArchived = $request->boolean('archived') || (bool) $active?->archived_at;

        $chats = AgentChat::where('user_id', $request->user()->id)
            ->archived($showArchived)
            ->latest('updated_at')
            ->limit(100)
            ->get()
            ->map(fn (AgentChat $c) => $this->chatSummary($c));

        return view($this->view, [
            'chats' => $chats,
            'showArchived' => $showArchived,
            'active' => $active ? $this->chatSummary($active) : null,
            'messages' => $active ? $this->messagesPayload($active) : collect(),
        ]);
    }

    protected function messagesPayload(AgentChat $chat)
    {
        $messages = $chat->messages()->get();
        $actions = AgentAction::where('agent_chat_id', $chat->id)->get()->keyBy('id');
        $files = AgentChatFile::where('agent_chat_id', $chat->id)->get()->groupBy('agent_chat_message_id');

        return $messages->map(fn (AgentChatMessage $m) => [
            ...$this->messagePayload($m, $actions),
            'files' => isset($files[$m->id]) ? $this->filesPayload($files[$m->id]) : [],
        ]);
    }

    /**
     * Cards carry the action they came from; its Undo state is looked up fresh, since a
     * record can be undone, or start being used elsewhere, after the reply was saved.
     */
    protected function messagePayload(AgentChatMessage $m, $actions = null): array
    {
        $service = app(AgentActionService::class);
        $actions ??= AgentAction::whereIn('id', collect($m->cards ?? [])->pluck('action.id')->filter())->get()->keyBy('id');

        $cards = collect($m->cards ?? [])->map(function (array $card) use ($actions, $service) {
            if (! empty($card['action']['id']) && ($action = $actions->get($card['action']['id']))) {
                $blocked = $service->blockedReason($action);
                $card['action']['undone'] = (bool) $action->undone_at;
                $card['action']['can_undo'] = $blocked === null;
                $card['action']['blocked'] = $action->undone_at ? null : $blocked;
                $card['action']['undo_url'] = route($this->routes . 'actions.undo', $action);
            }

            return $this->adaptCard($card);
        })->all();

        return [
            'id' => $m->id,
            'role' => $m->role,
            'text' => $m->content,
            'cards' => $cards,
            'is_error' => $m->is_error,
        ];
    }

    protected function filesPayload($files): array
    {
        return collect($files)->map(fn (AgentChatFile $f) => [
            'id' => $f->id,
            'name' => $f->original_name,
            'size' => AgentChatFile::size((int) $f->size_bytes),
            'url' => $f->purged_at ? null : route($this->routes . 'files.show', $f),
            'removed' => (bool) $f->purged_at,
            'is_image' => in_array($f->mime_type, AgentChatFile::IMAGE_TYPES, true),
        ])->values()->all();
    }

    protected function chatSummary(AgentChat $chat): array
    {
        return [
            'id' => $chat->id,
            'title' => $chat->title ?: 'Untitled chat',
            'archived' => (bool) $chat->archived_at,
            'updated' => $chat->updated_at?->diffForHumans(short: true),
            'url' => route($this->routes . 'show', $chat),
        ];
    }

    /** Lets the mobile screens point cards at the mobile pages. */
    protected function adaptCard(array $card): array
    {
        return $card;
    }

    /** Set in AI Agent Settings: who may use the agent at all. */
    protected function authorizeAgent(Request $request): void
    {
        abort_unless(app(AgentAccessGate::class)->can($request->user(), 'look_up'), 403, "You don't have access to the Agent. Ask an admin.");
    }

    /** Messages per person per day on the Agent page (admins aren't limited). */
    protected function overDailyLimit(Request $request): ?string
    {
        $limit = AgentSetting::current()->daily_messages_per_user;
        if (! $limit || $request->user()->hasRole('admin')) {
            return null;
        }

        $sent = AgentChatMessage::where('role', 'user')
            ->where('created_at', '>=', now()->startOfDay())
            ->whereIn('agent_chat_id', AgentChat::where('user_id', $request->user()->id)->select('id'))
            ->count();

        return $sent >= $limit
            ? "You've reached today's limit of {$limit} messages to the Agent. It resets at midnight; an admin can raise it in AI Agent Settings."
            : null;
    }

    protected function authorizeOwner(Request $request, AgentChat $chat): void
    {
        abort_unless($chat->user_id === $request->user()->id, 403);
    }
}
