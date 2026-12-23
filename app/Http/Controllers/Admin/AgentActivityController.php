<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin views over what the agents log: every tool call (agent_tool_calls, the audit
 * log) and every Claude request (agent_api_calls, for cost). Covers the Agent page,
 * agent@ email and the Knowledge Assistant.
 */
class AgentActivityController extends Controller
{
    public const CHANNELS = ['command' => 'Agent page', 'email' => 'Email', 'knowledge' => 'Knowledge Assistant'];

    /** Tools that change something, for the "changes only" filter. */
    private const WRITE_TOOLS = [
        'create_customer', 'create_opportunity', 'update_opportunity', 'create_rfm', 'update_rfm',
        'attach_files', 'add_note', 'create_estimate', 'list_materials_to_order', 'create_purchase_order', 'create_stock_purchase_order', 'allocate_from_inventory', 'create_rfc', 'receive_rfc', 'undo_action', 'attach_images', 'attach_document', 'log_communication',
    ];

    /**
     * USD per million tokens: [input, output, cache read, cache write]. Estimates only;
     * Anthropic's invoice is the real number.
     */
    private const PRICES = [
        'claude-opus-5-5' => [4.00, 20.00, 0.20, 5.00],
        'claude-opus-5' => [5.00, 25.00, 0.50, 6.25],
        'claude-opus-4-8' => [5.00, 25.00, 0.50, 6.25],
        'claude-sonnet-5-5' => [2.00, 10.00, 0.10, 2.50],
    ];

    public function activity(Request $request): View
    {
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'channel' => ['nullable', 'in:' . implode(',', array_keys(self::CHANNELS))],
            'show' => ['nullable', 'in:all,changes,problems'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $calls = DB::table('agent_tool_calls as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('agent_tasks as t', 't.id', '=', 'c.agent_task_id')
            ->select('c.*', 'u.name as user_name', 't.requester_email')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('c.user_id', $id))
            ->when($filters['channel'] ?? null, fn ($q, $ch) => $q->where('c.channel', $ch))
            ->when(($filters['show'] ?? 'all') === 'changes', fn ($q) => $q->whereIn('c.tool', self::WRITE_TOOLS))
            ->when(($filters['show'] ?? 'all') === 'problems', fn ($q) => $q->where(fn ($w) => $w->where('c.is_error', true)->orWhere('c.result_summary', 'like', 'denied:%')))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('c.created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('c.created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->orderByDesc('c.id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.agent.activity', [
            'tab' => 'activity',
            'calls' => $calls,
            'filters' => $filters,
            'channels' => self::CHANNELS,
            'users' => $this->agentUsers(),
        ]);
    }

    public function usage(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $from = Carbon::parse($filters['from'] ?? now()->subDays(29))->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now())->endOfDay();

        $rows = DB::table('agent_api_calls as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->whereBetween('a.created_at', [$from, $to])
            ->selectRaw('DATE(a.created_at) as day, a.channel, a.user_id, u.name as user_name, a.model,
                COUNT(*) as requests, SUM(a.input_tokens) as input_tokens, SUM(a.output_tokens) as output_tokens,
                SUM(COALESCE(a.cache_read_tokens, 0)) as cache_read, SUM(COALESCE(a.cache_write_tokens, 0)) as cache_write')
            ->groupBy('day', 'a.channel', 'a.user_id', 'u.name', 'a.model')
            ->get()
            ->each(fn ($r) => $r->cost = $this->cost($r));

        // Agent page messages per person (what the daily limit counts)
        $messages = DB::table('agent_chat_messages as m')
            ->join('agent_chats as c', 'c.id', '=', 'm.agent_chat_id')
            ->where('m.role', 'user')
            ->whereBetween('m.created_at', [$from, $to])
            ->selectRaw('c.user_id, COUNT(*) as n')
            ->groupBy('c.user_id')
            ->pluck('n', 'c.user_id');

        $byDay = $rows->groupBy('day')->map(fn ($g, $day) => (object) [
            'day' => $day,
            'requests' => $g->sum('requests'),
            'cost' => $g->sum('cost'),
            'channels' => $g->groupBy('channel')->map(fn ($c) => $c->sum('cost')),
        ])->sortKeysDesc();

        $byPerson = $rows->groupBy(fn ($r) => $r->user_id ?? 0)->map(fn ($g) => (object) [
            'name' => $g->first()->user_name ?? 'No FM user',
            'requests' => $g->sum('requests'),
            'messages' => $messages[$g->first()->user_id] ?? 0,
            'cost' => $g->sum('cost'),
            'channels' => $g->pluck('channel')->unique()->map(fn ($c) => self::CHANNELS[$c] ?? $c)->implode(', '),
        ])->sortByDesc('cost')->values();

        $days = max(1, $from->diffInDays(min($to, now())) + 1);

        return view('admin.agent.activity', [
            'tab' => 'usage',
            'from' => $from,
            'to' => $to,
            'totals' => (object) [
                'requests' => $rows->sum('requests'),
                'input' => $rows->sum('input_tokens'),
                'output' => $rows->sum('output_tokens'),
                'cost' => $rows->sum('cost'),
                'per_day' => $rows->sum('cost') / $days,
            ],
            'byChannel' => $rows->groupBy('channel')->map(fn ($g) => $g->sum('cost')),
            'byDay' => $byDay,
            'byPerson' => $byPerson,
            'channels' => self::CHANNELS,
        ]);
    }

    private function cost(object $r): float
    {
        [$in, $out, $read, $write] = self::PRICES[$r->model] ?? self::PRICES['claude-opus-5-5'];

        return ($r->input_tokens * $in + $r->output_tokens * $out + $r->cache_read * $read + $r->cache_write * $write) / 1_000_000;
    }

    private function agentUsers()
    {
        return User::whereIn('id', DB::table('agent_tool_calls')->whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
