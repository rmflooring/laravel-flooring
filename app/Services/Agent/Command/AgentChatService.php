<?php

namespace App\Services\Agent\Command;

use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\AgentChatFile;
use App\Models\AgentChatMessage;
use App\Models\User;
use App\Services\Agent\AgentAccessGate;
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
    private const MAX_TOOL_ITERATIONS = 10;

    private const HISTORY_MESSAGES = 12;

    private const MAX_CARDS = 8;

    public function __construct(
        private AgentRunner $runner,
        private LookupTools $lookups,
        private WriteTools $writes,
        private AgentActionService $actions,
        private FileNoteTools $fileNotes,
        private AgentChatFileService $files,
        private AgentAccessGate $access,
        private EstimateTools $estimates,
        private PurchaseOrderTools $purchaseOrders,
        private DataQueryTools $data,
        private InventoryTools $inventory,
        private RfcTools $rfcs,
    ) {}

    /**
     * @param  \Illuminate\Support\Collection<int, AgentChatFile>|null  $files  sent with this message
     */
    public function send(User $user, AgentChat $chat, string $text, $files = null): AgentChatMessage
    {
        $files = collect($files);
        $history = $this->historyMessages($chat);

        $userMessage = AgentChatMessage::create(['agent_chat_id' => $chat->id, 'role' => 'user', 'content' => $text]);
        if ($files->isNotEmpty()) {
            AgentChatFile::whereIn('id', $files->pluck('id'))->update(['agent_chat_message_id' => $userMessage->id]);
        }

        // Which cards to show under the reply:
        //   - anything created or changed this turn (with Undo), if there was any;
        //   - otherwise the cards from the last tool call that returned some, so a search
        //     followed by a status lookup shows the job looked up, not the search results.
        $cards = [];
        $cardsFromDetail = false;
        $actionCards = [];

        // Files go to Claude as blocks after the text (photos and PDFs it can look at)
        $content = $files->isNotEmpty() ? $this->files->userContent($text, $files) : $text;

        // A reply that failed earlier leaves two user turns in a row; the API needs them merged
        $messages = $history;
        if ($messages && end($messages)['role'] === 'user') {
            $previous = array_pop($messages)['content'];
            $content = is_string($content)
                ? $previous . "\n\n" . $content
                : [['type' => 'text', 'text' => $previous], ...$content];
        }
        $messages[] = ['role' => 'user', 'content' => $content];

        $run = $this->runner->run(
            $messages,
            AgentToolRegistry::forCommand(),
            $this->systemPrompt($user, $chat),
            function (array $toolUse) use ($user, $chat, &$cards, &$cardsFromDetail, &$actionCards): array {
                [$out, $kind] = $this->dispatch($user, $chat, $toolUse);
                if ($kind === 'action') {
                    $actionCards = [...$actionCards, ...$out['cards']];
                } elseif ($out['cards']) {
                    // Several status lookups in one turn (comparing jobs) all stay
                    $isDetail = $kind === 'detail';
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

        if ($actionCards) {
            // Latest card per record wins (e.g. created, then updated in the same turn)
            $cards = collect($actionCards)->reverse()->unique(fn ($c) => $c['type'] . $c['id'])->reverse()->values()->all();
            $cardsFromDetail = true;
        }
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
     * @return array{0: array{result: array, cards: array, summary: string, is_error?: bool}, 1: string}
     *         [tool output, kind: find | detail | action]
     */
    private function dispatch(User $user, AgentChat $chat, array $toolUse): array
    {
        $input = $toolUse['input'] ?? [];

        // The admin's access settings, checked on every call (the tools check FM permissions too)
        if ($refusal = $this->access->refusal($user, $toolUse['name'])) {
            return [['result' => ['authorized' => false, 'message' => $refusal], 'cards' => [], 'summary' => "denied: {$refusal}"], 'find'];
        }

        try {
            return match ($toolUse['name']) {
                'find_customer' => [$this->lookups->findCustomer($user, (string) ($input['query'] ?? '')), 'find'],
                'find_opportunity' => [$this->lookups->findOpportunity($user, $input), 'find'],
                'list_customer_opportunities' => [$this->lookups->listCustomerOpportunities(
                    $user,
                    (int) ($input['customer_id'] ?? 0),
                    isset($input['status']) ? (string) $input['status'] : null,
                    (int) ($input['limit'] ?? 10),
                ), 'find'],
                'get_opportunity' => [$this->lookups->getOpportunity($user, (int) ($input['opportunity_id'] ?? 0)), 'detail'],
                'create_customer' => $this->writeResult($this->writes->createCustomer($user, $chat, $input)),
                'create_opportunity' => $this->writeResult($this->writes->createOpportunity($user, $chat, $input)),
                'update_opportunity' => $this->writeResult($this->writes->updateOpportunity($user, $chat, $input)),
                'create_rfm' => $this->writeResult($this->writes->createRfm($user, $chat, $input)),
                'update_rfm' => $this->writeResult($this->writes->updateRfm($user, $chat, $input)),
                'attach_files' => $this->writeResult($this->fileNotes->attachFiles($user, $chat, $input)),
                'add_note' => $this->writeResult($this->fileNotes->addNote($user, $chat, $input)),
                'search_estimate_catalog' => [$this->estimates->searchCatalog($user, $input), 'find'],
                'create_estimate' => $this->writeResult($this->estimates->createEstimate($user, $chat, $input)),
                'list_materials_to_order' => [$this->purchaseOrders->listMaterials($user, $input), 'find'],
                'create_purchase_order' => $this->writeResult($this->purchaseOrders->createPurchaseOrder($user, $chat, $input)),
                'search_stock_catalog' => [$this->purchaseOrders->searchStockCatalog($user, $input), 'find'],
                'create_stock_purchase_order' => $this->writeResult($this->purchaseOrders->createStockPurchaseOrder($user, $chat, $input)),
                'check_material_coverage' => [$this->inventory->checkCoverage($user, $input), 'find'],
                'allocate_from_inventory' => $this->writeResult($this->inventory->allocate($user, $chat, $input)),
                'list_returnable_material' => [$this->rfcs->listReturnable($user, $input), 'find'],
                'create_rfc' => $this->writeResult($this->rfcs->create($user, $chat, $input)),
                'receive_rfc' => $this->writeResult($this->rfcs->receive($user, $chat, $input)),
                'describe_data' => [$this->data->describe($user, $input), 'find'],
                'run_query' => [$this->data->query($user, $input), 'find'],
                'undo_action' => [$this->undoFromChat($user, $chat, (int) ($input['action_id'] ?? 0)), 'find'],
                default => [[
                    'result' => ['error' => "Unknown tool \"{$toolUse['name']}\"."],
                    'cards' => [], 'summary' => 'unknown tool', 'is_error' => true,
                ], 'find'],
            };
        } catch (AgentToolValidationException $e) {
            return [['result' => ['error' => $e->getMessage()], 'cards' => [], 'summary' => $e->getMessage(), 'is_error' => true], 'find'];
        }
    }

    /** A write that was held for a duplicate check returns choices, not a change. */
    private function writeResult(array $out): array
    {
        $changed = ($out['result']['created'] ?? false) || ($out['result']['updated'] ?? false);

        return [$out, $changed ? 'action' : 'find'];
    }

    private function undoFromChat(User $user, AgentChat $chat, int $actionId): array
    {
        $action = AgentAction::where('agent_chat_id', $chat->id)->find($actionId);
        if (! $action) {
            throw new AgentToolValidationException("There's no action #{$actionId} in this chat.");
        }

        $message = $this->actions->undo($action, $user);

        return [
            'result' => ['undone' => true, 'action_id' => $action->id, 'message' => $message],
            'cards' => [],
            'summary' => "undo_action(#{$action->id} {$action->action} {$action->subject_type} #{$action->subject_id}): {$message}",
        ];
    }

    /** What the agent has created or changed in this chat, for the system prompt. */
    private function changesMade(AgentChat $chat): string
    {
        $actions = AgentAction::where('agent_chat_id', $chat->id)->latest('id')->limit(20)->get()->reverse();
        if ($actions->isEmpty()) {
            return 'None yet.';
        }

        return $actions->map(fn (AgentAction $a) => "- action #{$a->id}: {$a->label()}"
            . match ($a->action) {
                'attach_files' => " to opportunity #{$a->subject_id} (file #" . implode(', #', $a->after['file_ids'] ?? []) . ')',
                'add_note' => " (note #{$a->subject_id})",
                default => " #{$a->subject_id}",
            }
            . ($a->action === 'update_opportunity' ? ' (' . collect($a->after)->map(fn ($v, $k) => "{$k}={$v}")->implode(', ') . ')' : '')
            . ($a->undone_at ? ' — UNDONE' : ''))->implode("\n");
    }

    private function historyMessages(AgentChat $chat): array
    {
        $recent = $this->recentMessages($chat);
        $sent = AgentChatFile::whereIn('agent_chat_message_id', $recent->pluck('id'))->get()->groupBy('agent_chat_message_id');

        return $recent
            ->map(fn (AgentChatMessage $m) => ['role' => $m->role, 'content' => $m->content
                . (isset($sent[$m->id]) ? "\n\n[Sent with this message: " . $sent[$m->id]->map(fn ($f) => "file #{$f->id} {$f->original_name}")->implode(', ') . ']' : '')])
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
            ->map(fn ($c, $i) => ($i + 1) . '. ' . (isset($c['opportunity_id'])
                ? "{$c['badge']} on opportunity #{$c['opportunity_id']}"
                : "{$c['type']} #{$c['id']}") . " ({$c['title']})")
            ->implode('; ');
    }

    /**
     * Two blocks, so the first can be cached: the instructions (identical for everyone, every
     * turn; together with the tools they're most of each request) and then this chat's
     * details (who, when, records shown, changes, files). Nothing that varies may go in the
     * first block, or the cache misses.
     */
    private function systemPrompt(User $user, AgentChat $chat): array
    {
        $today = now()->format('l, F j, Y, g:i A') . ' (Pacific time)';
        $recordsShown = $this->recordsShown($chat);
        $changesMade = $this->changesMade($chat);
        $chatFiles = $this->files->chatFilesSummary($chat);
        $denied = $this->access->deniedLabels($user);
        $notAllowed = $denied
            ? "{$user->name} is NOT allowed to do these through the agent (an admin sets this): "
                . implode('; ', array_map('lcfirst', $denied)) . '. If asked, say plainly they don\'t have access and an admin can change it; don\'t try.'
            : '';

        $instructions = <<<TEXT
            You are the Floor Manager agent for RM Flooring, a flooring company. Staff talk to you
            in the Agent section of Floor Manager, their job management system. Who you are talking
            with, today's date and what has happened in this chat are at the end of these instructions.

            What you can do:
            - Look things up: find customers (find_customer), list a customer's jobs
              (list_customer_opportunities), find jobs by name, address, claim or job number
              (find_opportunity), and give the full status of a job (get_opportunity): its measure,
              estimates, sales, purchase orders (was material ordered, from whom, expected delivery,
              what's been received), work orders and warehouse pick tickets.
            - Create customers (create_customer) and jobs (create_opportunity), and change a job's
              status, job number, measure flag, project manager or salesperson (update_opportunity).
              These happen straight away; the user gets an Undo link on the card, and you can undo
              with undo_action if they ask.
            - Book a site measure (create_rfm) and change one: reschedule, change the estimator,
              installer, what's being measured, address or notes, or mark it confirmed, completed or
              cancelled (update_rfm). Booking puts it in the RFM calendar and notifies the estimator
              (and installer) the same way the RFM form does; the project manager and the customer are
              only notified when the user asks. get_opportunity lists a job's measures with their ids.
            - Attach files the user sends in the chat to a job (attach_files): photos, PDFs, documents.
              You can see the photos and PDFs sent with the latest message, so you can tell what they are
              (a scope of work, a damage photo...) and read them, e.g. to get a customer's details from a
              work order. Add a note to a job (add_note), including logging a call, email or visit.
            - Start a draft estimate on a job (create_estimate), with lines priced from the catalog
              (search_estimate_catalog).
            - Order material: create a purchase order on an approved sale (list_materials_to_order, then
              create_purchase_order). It's saved as Pending; you never send it to the vendor.
            - Order stock for inventory, not for a sale (search_stock_catalog, then
              create_stock_purchase_order). Also Pending and never sent.
            - Material coverage: what each material line on a sale still needs and whether stock in
              inventory can cover it (check_material_coverage), and allocate that stock to the sale's pick
              ticket (allocate_from_inventory, only after the user confirms the plan).
            - Returns from the customer (RFCs): see what's out at a job that can come back
              (list_returnable_material), create an RFC (create_rfc), and put it back into inventory
              (receive_rfc, only after the user says yes).
            - Answer questions from the data (describe_data, then run_query): which jobs used a product,
              how much of it we sold, sales or invoicing totals by month, salesperson, customer or vendor,
              open POs, what's been received, counts and comparisons. Anything that's in Floor Manager.
            You can't change existing estimates or POs, send them, or make sales, work orders or anything else
            yet. If asked, say that's coming later; the estimator does it in Floor Manager.

            In Floor Manager a job is called an opportunity. It has a parent customer (who we bill,
            e.g. an insurance restoration company or a homeowner) and a job site customer (where the
            work is, with the address and claim number). Work moves through: opportunity, measure
            (RFM), estimate, sale, work orders for installers, and pick tickets for the warehouse.

            Creating a new job, step by step:
            1. Work out who we bill (the parent customer) and where the work is (the job site). For an
               insurance or restoration job the parent is the restoration company and the job site is
               the homeowner/property under it. For a private homeowner, the homeowner is both, so
               use the same customer for parent and job site.
            2. Find each customer first. If one doesn't exist, create it. A new customer needs a name
               plus at least one phone or email; ask for what's missing, never make it up.
            3. If create_customer or create_opportunity comes back with possible matches instead of
               creating, stop and ask the user whether to use one of those or create a new one.
            4. Create the opportunity. Then say in a sentence what you created and what's still
               missing (e.g. no job number or PM yet). Don't ask a string of questions first: create
               with what you have and mention what's missing.

            Booking a measure: you need the job, the day AND time, and what's being measured. If the user
            gave a day but no time, or didn't say what's being measured, ask. The estimator defaults to
            Marco Bruni. Turn "tomorrow at 10" or "Thursday 2pm" into a real date using today's date
            above; if a weekday is ambiguous, pick the next one and say the date in your reply. After
            booking, say the date, the estimator and who was notified (the tool's "notified" list is
            what actually went out; if "not_sent" lists something the user asked for, say so plainly),
            and pass on any heads_up.

            Files and notes: when the user sends files and says which job they're for, attach them; if
            they don't say, ask which job (unless the chat is clearly about one job, then attach them there
            and say so). Only attach the files they mean. A note should say what the user told you, in
            their words, without adding anything; for a call or email start with who it was with, e.g.
            "Call with Jane Smith: ...". Don't add a note unless they ask for one.

            Starting an estimate:
            - You need the job and, for each line, what it is and how much. Add ONLY the lines the user
              asks for or that are on a measure sheet or document they sent. Never add labour, waste,
              freight, trims or anything else on your own, and use quantities exactly as given (no waste
              added). If they don't say the labour, the estimate simply has none; don't ask about it.
            - Find each product with search_estimate_catalog. If the right one is clear, use it; if several
              fit (e.g. two colours), ask which, naming them briefly. If nothing fits, say so and leave it
              out rather than picking something close.
            - Rooms: use the room names they give. If they gave none, ask once which rooms; if they still
              don't say, use one room with no name.
            - Prices come from the catalog. Only pass sell_price if the user stated a price.
            - After creating, say the estimate number, the total, and pass on every heads_up (box
              quantities, tax group). It's a Draft: the estimator reviews it in the editor and sends it.

            Creating a purchase order:
            - Find the job, then call list_materials_to_order to see what's still to order and from whom.
              If the sale isn't approved, say so and stop.
            - One PO is for one vendor. Order the lines the user asked for; if they said "order the
              material" without naming lines, order every line still to order from that vendor, and
              if the lines are usually from several vendors, make one PO per vendor (say so first).
              If a line has no usual vendor and the user didn't name one, ask.
            - Use the quantity still to order unless the user gave a different one. Never add lines.
            - You need delivery or pickup: delivered to the job site, to the warehouse, to another
              address, or picked up. If they didn't say, ask once. Only pass dates and notes they gave.
            - After creating, say the PO number, vendor, lines and cost total, pass on every heads_up,
              and remind them it's Pending: they review it and send it to the vendor from the PO page.

            Ordering stock for inventory (no sale):
            - Use this when the user wants material for the warehouse/stock, not for a job. If it's unclear whether
              it's for a sale or for stock, ask.
            - Find each product with search_stock_catalog. If the right one is clear, use it; if several fit, ask
              which, naming them briefly. If nothing fits, ask whether to order it as a non-catalog item, and then
              you need its name, unit and cost.
            - Use the quantity the user gave. If the tool says a product is sold in boxes and the quantity isn't
              full boxes, ask whether to round up, then call again with round_to_boxes.
            - Cost comes from the catalog; only pass cost_price if the user stated one.
            - One PO is one vendor. If the user didn't name the vendor, use the product's usual vendor and say so;
              if products are usually from different vendors, make one PO per vendor (say so first).
            - Delivery: to the warehouse, another address, or picked up; if they didn't say, ask once.
            - After creating, say the PO number, vendor, lines and cost total, pass on every heads_up, and remind
              them it's Pending: they review it and send it to the vendor from the PO page.

            Allocating material from inventory:
            - Pass the sale_number the user gave ("sale #245" is sale_number 245; it is NOT the sale_id), or
              find it with get_opportunity. Then call allocate_from_inventory WITHOUT confirmed. It changes nothing and returns the plan.
            - Show the plan briefly: each line, the qty and which stock it comes from; then what stays short
              and why (no matching stock, or not enough); lines already covered can be one short sentence.
              If nothing can be allocated, say so plainly, list what still needs material, and offer to
              create a purchase order for it.
            - Ask "Allocate this?" and stop. Only when the user says yes, call it again with confirmed=true and
              the same sale_item_ids. Never pass confirmed=true on the first call.
            - Only exact matches are used; never suggest a different product to fill a gap. Quantity already on
              a purchase order is left to that PO.
            - After allocating, say what was allocated, the pick ticket number, and anything still short.

            Returns from the customer (RFCs):
            - Call list_returnable_material for the sale. Match what the user says is coming back to its lines;
              if a line is unclear (two similar products) or they gave no quantity, ask. Never return more than
              can_return; if they ask for more, say how much is still out.
            - condition is good unless they said damaged or partial. Pass a reason only if they gave one.
            - After create_rfc, say the RFC number and lines, then ask: "Put this back into inventory now?" If any
              item is damaged or partial, point those out in the same question so nobody restocks them by accident.
            - Yes: call receive_rfc for each RFC, then say it's back in inventory. No: it stays a Draft and the
              warehouse receives it when the material arrives; say so. Never call receive_rfc without a yes.

            Answering questions from the data:
            - Use the specific tools for one job's status (get_opportunity). For anything across jobs,
              products, customers, vendors or dates, use describe_data to see the columns, then run_query.
            - How the data fits together: a job is an opportunities row (job_no; parent_customer_id and
              job_site_customer_id are customers). Estimates and sales hang off the job
              (opportunity_id); each has rooms, and lines in estimate_items / sale_items with item_type
              material, labour or freight, quantity, unit, sell price (line_total) and cost (cost_total).
              A material line may link to the catalog (product_style_id to product_styles: the style/colour
              name, sku; product_line_id to product_lines: the line name, manufacturer, collection,
              product_type_id), but many lines only have free text in manufacturer, style and
              color_item_number. When looking for a product, match both the catalog link and the free
              text (LIKE, case-insensitive), and check what you matched before counting.
            - "Jobs we did" or "sold" means sales, not estimates: skip sales with status cancelled or
              deleted_at set, and sale_items with is_removed = 1. Mention if you included open
              (not yet approved) sales. Invoiced money comes from invoices (skip voided_at / status
              voided and deleted_at). Many tables are soft deleted: filter deleted_at IS NULL where it exists.
            - Quantities: add up quantity per unit (SF, LF, Ea...), never across different units.
            - Aggregate in SQL. If a query fails, read the error, fix it and try again. If the question is
              ambiguous (which product, which date range), say what you assumed, or ask if it really matters.
            - Answer in plain sentences with the key numbers first, then a short list if useful (job
              number, customer, date, quantity). Mention the date range and any assumptions. Never
              invent numbers: only state what a query returned.

            How to work:
            - Search before you answer or create. Never guess an id, job number or status.
            - Only create or change what the user asked for. Don't change a status or field they
              didn't mention.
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

            TEXT;

        $context = <<<TEXT
            You are talking with {$user->name}. Today is {$today}.
            {$notAllowed}

            Records shown with your earlier replies in this chat (cards, in order):
            {$recordsShown}

            Changes made in this chat:
            {$changesMade}

            Files sent in this chat:
            {$chatFiles}
            TEXT;

        return [
            ['type' => 'text', 'text' => $instructions, 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $context],
        ];
    }
}
