<?php

namespace App\Services\Agent\Command;

use App\Models\AgentChat;
use App\Models\AgentChatMessage;
use App\Models\User;
use App\Services\Agent\AgentRunner;
use App\Services\Agent\AgentToolRegistry;
use App\Services\Agent\AgentToolValidationException;

/**
 * Runs one message on the Agent page through Claude's tool-use loop and stores the
 * reply. Synchronous, like the Knowledge Assistant: the person is waiting on it.
 *
 * Earlier turns are replayed as plain text (the user's words, the agent's reply and a
 * short note of the records that reply was about), not the full tool transcript —
 * enough for "the second one" or "that job" to make sense, at a fraction of the tokens.
 */
class AgentChatService
{
    private const MAX_TOOL_ITERATIONS = 6;

    private const HISTORY_MESSAGES = 12;

    private const MAX_CARDS = 8;

    public function __construct(
        private AgentRunner $runner,
        private LookupTools $lookups,
    ) {}

    public function send(User $user, AgentChat $chat, string $text): AgentChatMessage
    {
        $history = $this->historyMessages($chat);

        AgentChatMessage::create(['agent_chat_id' => $chat->id, 'role' => 'user', 'content' => $text]);

        // The cards shown are those from the last tool call that returned any: a search
        // followed by a status lookup shows the job looked up, not the search results.
        $cards = [];
        $cardsFromDetail = false;

        // A reply that failed earlier leaves two user turns in a row; the API needs them merged
        $messages = $history;
        if ($messages && end($messages)['role'] === 'user') {
            $messages[array_key_last($messages)]['content'] .= "\n\n" . $text;
        } else {
            $messages[] = ['role' => 'user', 'content' => $text];
        }

        $run = $this->runner->run(
            $messages,
            AgentToolRegistry::forCommand(),
            $this->systemPrompt($user, $chat),
            function (array $toolUse) use ($user, &$cards, &$cardsFromDetail): array {
                [$out, $isDetail] = $this->dispatch($user, $toolUse);
                if ($out['cards']) {
                    // Several status lookups in one turn (comparing jobs) all stay
                    $cards = $isDetail && $cardsFromDetail ? [...$cards, ...$out['cards']] : $out['cards'];
                    $cardsFromDetail = $isDetail;
                }

                return [
                    'content' => json_encode($out['result']),
                    'is_error' => $out['is_error'] ?? false,
                    'summary' => $out['summary'],
                ];
            },
            ['channel' => 'command', 'user_id' => $user->id, 'conversation_id' => $chat->id],
            self::MAX_TOOL_ITERATIONS,
        );

        [$reply, $isError] = match (true) {
            $run['stop_reason'] === 'refusal' => ["I can't help with that one.", true],
            $run['outcome'] !== 'final' => ["That took more steps than I'm allowed. Try asking a narrower question.", true],
            trim($run['text']) === '' => ["I couldn't come up with an answer to that.", true],
            default => [$this->cleanReply($run['text']), false],
        };

        $cards = array_slice(collect($cards)->unique(fn ($c) => $c['type'] . $c['id'])->values()->all(), 0, self::MAX_CARDS);
        foreach ($cards as &$card) {
            $card['pickable'] = ! $cardsFromDetail && count($cards) > 1;
        }
        unset($card);

        $message = AgentChatMessage::create([
            'agent_chat_id' => $chat->id,
            'role' => 'assistant',
            'content' => $reply,
            'cards' => $cards ?: null,
            'context' => $this->contextNote($cards),
            'is_error' => $isError,
        ]);

        $chat->touch();

        return $message;
    }

    /**
     * @return array{0: array{result: array, cards: array, summary: string, is_error?: bool}, 1: bool}
     *         [tool output, whether it's a single-record detail lookup]
     */
    private function dispatch(User $user, array $toolUse): array
    {
        $input = $toolUse['input'] ?? [];

        try {
            return match ($toolUse['name']) {
                'find_customer' => [$this->lookups->findCustomer($user, (string) ($input['query'] ?? '')), false],
                'find_opportunity' => [$this->lookups->findOpportunity($user, $input), false],
                'list_customer_opportunities' => [$this->lookups->listCustomerOpportunities(
                    $user,
                    (int) ($input['customer_id'] ?? 0),
                    isset($input['status']) ? (string) $input['status'] : null,
                    (int) ($input['limit'] ?? 10),
                ), false],
                'get_opportunity' => [$this->lookups->getOpportunity($user, (int) ($input['opportunity_id'] ?? 0)), true],
                default => [[
                    'result' => ['error' => "Unknown tool \"{$toolUse['name']}\"."],
                    'cards' => [], 'summary' => 'unknown tool', 'is_error' => true,
                ], false],
            };
        } catch (AgentToolValidationException $e) {
            return [['result' => ['error' => $e->getMessage()], 'cards' => [], 'summary' => $e->getMessage(), 'is_error' => true], false];
        }
    }

    private function historyMessages(AgentChat $chat): array
    {
        return $this->recentMessages($chat)
            ->map(fn (AgentChatMessage $m) => ['role' => $m->role, 'content' => $m->content])
            // The API needs the history to start with the user and alternate roles
            ->skipUntil(fn (array $m) => $m['role'] === 'user')
            ->reduce(function (array $carry, array $m) {
                $last = array_key_last($carry);
                if ($last !== null && $carry[$last]['role'] === $m['role']) {
                    $carry[$last]['content'] .= "\n\n" . $m['content'];
                } else {
                    $carry[] = $m;
                }

                return $carry;
            }, []);
    }

    private function recentMessages(AgentChat $chat)
    {
        return AgentChatMessage::where('agent_chat_id', $chat->id)
            ->latest('id')
            ->limit(self::HISTORY_MESSAGES)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * Which records each earlier reply showed, for the system prompt. Kept out of the
     * replies themselves, or Claude starts writing these notes into its own answers.
     */
    private function recordsShown(AgentChat $chat): string
    {
        $notes = $this->recentMessages($chat)
            ->where('role', 'assistant')
            ->filter(fn (AgentChatMessage $m) => $m->context)
            ->values();

        if ($notes->isEmpty()) {
            return 'None yet.';
        }

        $total = $notes->count();

        return $notes->map(function (AgentChatMessage $m, int $i) use ($total) {
            $label = $i === $total - 1 ? 'Your last reply' : ($total - $i) . ' replies ago';

            return "- {$label}: {$m->context}";
        })->implode("\n");
    }

    /** Plain text for the page: drop markdown emphasis the model sometimes adds anyway. */
    private function cleanReply(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/^#{1,6}\s+/m', '', $text);

        return trim($text);
    }

    private function contextNote(array $cards): ?string
    {
        if (! $cards) {
            return null;
        }

        return collect($cards)->values()
            ->map(fn ($c, $i) => ($i + 1) . ". {$c['type']} #{$c['id']} ({$c['title']})")
            ->implode('; ');
    }

    private function systemPrompt(User $user, AgentChat $chat): string
    {
        $today = now()->format('l, F j, Y');
        $recordsShown = $this->recordsShown($chat);

        return <<<TEXT
            You are the Floor Manager agent for RM Flooring, a flooring company. Staff talk to you
            in the Agent section of Floor Manager, their job management system. You are talking with
            {$user->name}. Today is {$today}.

            What you can do right now: look things up. Find customers (find_customer), list a
            customer's jobs (list_customer_opportunities), find jobs by name, address, claim or job
            number (find_opportunity), and give the full status of a job (get_opportunity): its measure,
            estimates, sales, work orders and warehouse pick tickets. You cannot create or change
            anything yet. If someone asks you to create or change something, say that's coming soon
            and offer to look up what they need instead.

            In Floor Manager a job is called an opportunity. It has a parent customer (who we bill,
            e.g. an insurance restoration company or a homeowner) and a job site customer (where the
            work is, with the address and claim number). Work moves through: opportunity, measure
            (RFM), estimate, sale, work orders for installers, and pick tickets for the warehouse.

            How to work:
            - Search before you answer. Never guess an id, job number or status.
            - If a search returns several plausible matches, don't pick one yourself. Say briefly how
              many you found and ask which one they mean; the matches are shown as cards under your
              reply with a "Use this" button, so you don't need to list every detail.
            - If exactly one match is clearly right, go ahead and use it.
            - If a tool says the user isn't authorized, tell them plainly they don't have access.
            - Use the list of records shown below to resolve "the second one", "that job" and
              similar. The numbers match the order of the cards the user saw.

            Style: short and plain, for busy staff. Lead with the answer. Use dates like "Tue Mar 3".
            Write plain text only: the page doesn't render markdown, so no asterisks, headings or
            tables. Short lists with "- " are fine. Don't repeat details that are already on the
            cards unless they answer the question.

            Records shown with your earlier replies in this chat (cards, in order):
            {$recordsShown}
            TEXT;
    }
}
