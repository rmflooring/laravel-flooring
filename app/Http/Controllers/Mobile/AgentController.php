<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Pages\AgentController as PagesAgentController;
use App\Models\AgentChat;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Agent on the mobile app. Same chats, access grid, daily limit and Undo as the
 * desktop Agent page (it reuses that controller); only the screens, routes and card
 * links differ: a chat list, then one chat per screen, and cards open the mobile job
 * and measure pages where there is one.
 */
class AgentController extends PagesAgentController
{
    protected string $view = 'mobile.agent.chat';

    protected string $routes = 'mobile.agent.';

    /** The chat list. */
    public function index(Request $request): View
    {
        $this->authorizeAgent($request);
        $showArchived = $request->boolean('archived');

        return view('mobile.agent.index', [
            'showArchived' => $showArchived,
            'chats' => AgentChat::where('user_id', $request->user()->id)
                ->archived($showArchived)
                ->latest('updated_at')
                ->limit(100)
                ->get()
                ->map(fn (AgentChat $c) => $this->chatSummary($c)),
        ]);
    }

    /** An empty chat to start a new conversation. */
    public function create(Request $request): View
    {
        $this->authorizeAgent($request);

        return view($this->view, ['active' => null, 'messages' => collect(), 'chats' => collect(), 'showArchived' => false]);
    }

    protected function adaptCard(array $card): array
    {
        $user = request()->user();
        $oppId = match ($card['type'] ?? null) {
            'opportunity' => $card['id'] ?? null,
            'files', 'note' => $card['opportunity_id'] ?? null,
            default => null,
        };

        if ($oppId) {
            $card['url'] = route('mobile.opportunity.show', $oppId);
        } elseif (($card['type'] ?? null) === 'rfm' && ! empty($card['id']) && ($user->hasRole('admin') || $user->can('view rfms'))) {
            $card['url'] = route('mobile.rfms.show', $card['id']);
        }

        return $card;
    }
}
