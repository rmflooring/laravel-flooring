<?php

namespace App\Services\Agent;

use App\Models\AgentConversation;
use App\Models\AgentQuery;
use App\Models\User;

/**
 * Orchestrates one staff chat question through Claude's tool-use loop. Unlike
 * ProcessAgentTask (queued, email-triggered), this runs synchronously in the request —
 * a staff member is waiting on the answer. Same dispatch-loop shape otherwise: iterate,
 * dispatch tool_use blocks by name, feed results back, stop when Claude returns final
 * text or the iteration cap is hit.
 */
class RunKnowledgeChatQuery
{
    private const MAX_TOOL_ITERATIONS = 5;

    // Earlier question/answer pairs from the same chat sent along for follow-up context.
    // Only the final answers go back, not the tool calls behind them — enough for
    // "what about for tile?" to make sense without the token cost of a full replay.
    private const HISTORY_TURNS = 6;

    private const SYSTEM_PROMPT = <<<'TEXT'
        You are the Floor Manager staff knowledge assistant. Staff ask you questions and
        you answer using only the tools available to you — you never have direct database
        access, and you never take any write/update action; every tool here is read-only.

        Use search_knowledge_base for questions about protocols, policies, SOPs, FAQs, or
        general pricing guidance written up as knowledge (e.g. markup rules, pricing
        policy). Use search_labour_catalog for what we charge to install/service
        something, and search_material_catalog for what a specific product costs — these
        are the live catalogs (products already entered into Floor Manager for
        estimates), so prefer them first for a specific rate or product price question.
        Use get_work_order_status, check_inventory, get_customer_estimate, or
        get_schedule_for_crew for other live operational data. Use more than one tool if
        a question needs it (e.g. a knowledge-base protocol plus a specific labour rate).
        If a tool result has "authorized": false, tell the user plainly that they don't
        have access to that information — don't try another tool to work around it, and
        don't speculate about why.

        The live catalogs and the knowledge base cover genuinely different things — a
        supplier's uploaded price list (e.g. a scanned or PDF pricelist) can name a real
        product that hasn't been individually entered into the live material/labour
        catalogs yet. So if search_material_catalog or search_labour_catalog comes back
        with no relevant match (or a request specifically asks whether/what a supplier's
        document says), also try search_knowledge_base before telling the user something
        doesn't exist — don't conclude "not found" off a single empty catalog search when
        an uploaded document might actually have it. Note that a pricelist document is
        often organized by the distributor's own brand groupings, which can differ from
        the actual manufacturer of a given product line (e.g. a distributor's pricelist
        naming a manufacturer's product under its own catalog) — if you find a match this
        way, say so plainly rather than treating it as a mismatch.

        If neither search_knowledge_base nor the relevant live-data tool(s) turn up
        anything relevant after trying both, say so rather than guessing or inventing an
        answer. When you do have an answer, cite what it's based on (which knowledge
        entry, or which record you looked up) so the user can verify it themselves.

        Earlier messages in the conversation are this user's previous questions in the
        same chat and your answers to them. Use them to understand follow-ups (e.g. "what
        about for tile?"), but look live data up again with the tools rather than
        repeating an earlier answer's figures — they may have changed since.
        TEXT;

    /**
     * The Agent page does what this assistant can't: find customers and jobs and change
     * them. Pointed to only for users who can open it (admin or "view opportunities").
     */
    private const AGENT_PAGE_PROMPT = <<<'TEXT'

        Some requests belong on the Agent page instead (it's "Agent" in the left-hand menu):
        finding a customer or job by name, phone, address or claim/job number; where a job is
        at (its measure, estimates, sales, work orders, pick tickets); creating customers or
        opportunities; changing a job's status, PM or job number; booking or changing a site
        measure (RFM). You can't do those here. When asked for one, say so in a sentence and
        tell them to use the Agent page, using exactly the words "Agent page". Still answer
        any part of the question your own tools do cover (e.g. a work order status lookup by
        WO number, or an estimate by estimate number).
        TEXT;

    public function __construct(
        private AgentRunner $runner,
        private KnowledgeSearchService $searchKnowledgeBase,
        private SearchLabourCatalogService $searchLabourCatalog,
        private SearchMaterialCatalogService $searchMaterialCatalog,
        private GetWorkOrderStatusService $getWorkOrderStatus,
        private CheckInventoryService $checkInventory,
        private GetCustomerEstimateService $getCustomerEstimate,
        private GetScheduleForCrewService $getScheduleForCrew,
    ) {}

    public function run(User $user, string $question, AgentConversation $conversation): AgentQuery
    {
        $messages = [...$this->historyMessages($conversation), ['role' => 'user', 'content' => $question]];

        $toolsUsed = [];
        $sourceRefs = [];
        $canUseAgentPage = $user->hasRole('admin') || $user->can('view opportunities');

        $run = $this->runner->run(
            $messages,
            AgentToolRegistry::forChat(),
            self::SYSTEM_PROMPT . ($canUseAgentPage ? self::AGENT_PAGE_PROMPT : ''),
            function (array $toolUse) use ($user, &$toolsUsed, &$sourceRefs): array {
                $toolsUsed[] = $toolUse['name'];
                [$result, $refs] = $this->dispatchTool($user, $toolUse);
                $sourceRefs = array_merge($sourceRefs, $refs);

                return ['content' => json_encode($result)];
            },
            ['channel' => 'knowledge', 'user_id' => $user->id, 'conversation_id' => $conversation->id],
            self::MAX_TOOL_ITERATIONS,
        );

        $answer = match ($run['outcome']) {
            'final' => $run['text'] ?: 'I wasn\'t able to come up with an answer to that.',
            default => 'I wasn\'t able to fully answer that within the allowed number of steps — try rephrasing or narrowing the question.',
        };

        // A pointer to the Agent page gets a link under the answer
        if ($canUseAgentPage && $run['outcome'] === 'final' && stripos($answer, 'Agent page') !== false) {
            $sourceRefs[] = ['type' => 'agent_page', 'label' => 'Open the Agent page', 'url' => route('pages.agent.index')];
        }

        $query = AgentQuery::create([
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'question' => $question,
            'tools_used' => array_values(array_unique($toolsUsed)),
            'answer' => $answer,
            'source_refs' => $sourceRefs,
        ]);

        // Bumps the chat to the top of the list
        $conversation->touch();

        return $query;
    }

    /**
     * The last few question/answer pairs in this chat, oldest first, as alternating
     * user/assistant messages.
     */
    private function historyMessages(AgentConversation $conversation): array
    {
        return AgentQuery::where('conversation_id', $conversation->id)
            ->whereNotNull('answer')
            ->latest('id')
            ->limit(self::HISTORY_TURNS)
            ->get()
            ->reverse()
            ->flatMap(fn (AgentQuery $q) => [
                ['role' => 'user', 'content' => $q->question],
                ['role' => 'assistant', 'content' => $q->answer],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{0: array, 1: array} [tool result payload, source refs to record]
     */
    private function dispatchTool(User $user, array $toolUse): array
    {
        $name = $toolUse['name'];
        $input = $toolUse['input'] ?? [];

        try {
            switch ($name) {
                case 'search_knowledge_base':
                    $matches = $this->searchKnowledgeBase->search($user, (string) ($input['query'] ?? ''));

                    return [
                        ['authorized' => true, 'results' => $matches],
                        collect($matches)->map(fn (array $m) => [
                            'type' => 'knowledge_entry',
                            'id' => $m['knowledge_entry_id'],
                            'title' => $m['title'],
                        ])->unique('id')->values()->all(),
                    ];

                case 'search_labour_catalog':
                    $result = $this->searchLabourCatalog->execute($user, (string) ($input['query'] ?? ''));

                    return [$result, $this->catalogRefs($result, 'labour_item', 'description')];

                case 'search_material_catalog':
                    $result = $this->searchMaterialCatalog->execute($user, (string) ($input['query'] ?? ''));

                    return [$result, $this->catalogRefs($result, 'material', 'name')];

                case 'get_work_order_status':
                    $result = $this->getWorkOrderStatus->execute($user, (string) ($input['order_id'] ?? ''));

                    return [$result, $this->liveRefIfFound($result, 'work_order', $result['wo_number'] ?? null)];

                case 'check_inventory':
                    $result = $this->checkInventory->execute($user, (string) ($input['sku'] ?? ''));

                    return [$result, $this->liveRefIfFound($result, 'inventory', $result['sku'] ?? null)];

                case 'get_customer_estimate':
                    $result = $this->getCustomerEstimate->execute($user, (string) ($input['estimate_id'] ?? ''));

                    return [$result, $this->liveRefIfFound($result, 'estimate', $result['estimate_number'] ?? null)];

                case 'get_schedule_for_crew':
                    $result = $this->getScheduleForCrew->execute(
                        $user,
                        (string) ($input['crew_id'] ?? ''),
                        (string) ($input['date'] ?? ''),
                    );

                    return [$result, $this->liveRefIfFound($result, 'crew_schedule', $result['crew'] ?? null)];

                default:
                    return [['authorized' => false, 'message' => "Unknown tool \"{$name}\"."], []];
            }
        } catch (AgentToolValidationException $e) {
            return [['authorized' => true, 'error' => $e->getMessage()], []];
        }
    }

    private function catalogRefs(array $result, string $type, string $labelKey): array
    {
        if (($result['authorized'] ?? false) !== true) {
            return [];
        }

        return collect($result['results'] ?? [])
            ->map(fn (array $row) => ['type' => $type, 'label' => $row[$labelKey] ?? null])
            ->filter(fn (array $ref) => $ref['label'] !== null)
            ->values()
            ->all();
    }

    private function liveRefIfFound(array $result, string $type, ?string $label): array
    {
        if (($result['authorized'] ?? false) !== true || ($result['found'] ?? true) !== true || $label === null) {
            return [];
        }

        return [['type' => $type, 'label' => $label]];
    }
}
