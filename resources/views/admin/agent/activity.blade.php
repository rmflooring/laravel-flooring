@php
    $toolLabels = [
        'find_customer' => 'Searched customers', 'find_opportunity' => 'Searched jobs',
        'list_customer_opportunities' => "Listed a customer's jobs", 'get_opportunity' => 'Looked up a job',
        'create_customer' => 'Created customer', 'create_opportunity' => 'Created job',
        'update_opportunity' => 'Changed job', 'create_rfm' => 'Booked measure', 'update_rfm' => 'Changed measure',
        'attach_files' => 'Attached files', 'add_note' => 'Added note', 'undo_action' => 'Undid a change',
        'attach_images' => 'Attached photos', 'attach_document' => 'Attached document',
        'log_communication' => 'Logged communication', 'check_status' => 'Checked status',
        'request_clarification' => 'Asked a question', 'no_actionable_intent' => 'Nothing to do',
        'search_knowledge_base' => 'Searched knowledge base',
        'search_estimate_catalog' => 'Searched price catalog', 'create_estimate' => 'Started estimate',
        'list_materials_to_order' => 'Checked materials to order', 'create_purchase_order' => 'Created purchase order',
        'search_stock_catalog' => 'Searched catalog for stock', 'create_stock_purchase_order' => 'Created stock purchase order',
        'check_material_coverage' => 'Checked material coverage', 'allocate_from_inventory' => 'Allocated stock',
        'list_returnable_material' => 'Checked returnable material', 'create_rfc' => 'Created RFC', 'receive_rfc' => 'Received RFC',
        'describe_data' => 'Looked at the data tables', 'run_query' => 'Queried the data',
    ];
    $money = fn ($v) => '$' . number_format($v, $v < 10 ? 2 : 0);
    $input = 'bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white';
@endphp
<x-app-layout>
    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Agent Activity &amp; Usage</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">What the agents did, for whom, and what it costs. Covers the Agent page, emails to the agent and the Knowledge Assistant.</p>
                </div>
                <a href="{{ route('admin.settings.agent') }}"
                   class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600 dark:hover:bg-gray-700">
                    Agent Settings
                </a>
            </div>

            <div class="flex text-sm font-medium border-b border-gray-200 dark:border-gray-700">
                @foreach (['activity' => 'Activity', 'usage' => 'Usage & cost'] as $key => $label)
                    <a href="{{ route('admin.agent.' . $key) }}"
                       class="px-4 py-2 -mb-px border-b-2 {{ $tab === $key ? 'border-blue-600 text-blue-700 dark:text-blue-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400' }}">{{ $label }}</a>
                @endforeach
            </div>

            @if ($tab === 'activity')
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">Person</label>
                        <select name="user_id" class="{{ $input }}">
                            <option value="">Everyone</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}" @selected(($filters['user_id'] ?? null) == $u->id)>{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">Where</label>
                        <select name="channel" class="{{ $input }}">
                            <option value="">Everywhere</option>
                            @foreach ($channels as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['channel'] ?? null) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">Show</label>
                        <select name="show" class="{{ $input }}">
                            <option value="all">Everything</option>
                            <option value="changes" @selected(($filters['show'] ?? null) === 'changes')>Changes only</option>
                            <option value="problems" @selected(($filters['show'] ?? null) === 'problems')>Errors and refusals</option>
                        </select>
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">From</label>
                        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">To</label>
                        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="{{ $input }}">
                    </div>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">Filter</button>
                    @if (array_filter($filters))
                        <a href="{{ route('admin.agent.activity') }}" class="px-2 py-2 text-sm text-gray-500 hover:underline">Clear</a>
                    @endif
                </form>

                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs uppercase text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="px-4 py-3">When</th>
                                <th class="px-4 py-3">Who</th>
                                <th class="px-4 py-3">Where</th>
                                <th class="px-4 py-3">What</th>
                                <th class="px-4 py-3">Details</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($calls as $call)
                                @php
                                    $denied = str_starts_with((string) $call->result_summary, 'denied:');
                                    $when = \Carbon\Carbon::parse($call->created_at);
                                @endphp
                                <tr class="align-top">
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600 dark:text-gray-300" title="{{ $when->format('Y-m-d H:i:s') }}">{{ $when->format('M j, g:i A') }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-900 dark:text-white">{{ $call->user_name ?? ($call->requester_email ?? '—') }}</td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600 dark:text-gray-300">
                                        @if ($call->channel === 'email' && $call->agent_task_id && Route::has('admin.agent.tasks.show'))
                                            <a href="{{ route('admin.agent.tasks.show', $call->agent_task_id) }}" class="text-blue-700 hover:underline dark:text-blue-400">Email task #{{ $call->agent_task_id }}</a>
                                        @else
                                            {{ $channels[$call->channel] ?? $call->channel }}{{ $call->conversation_id ? ' · chat #' . $call->conversation_id : '' }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                        <span class="text-gray-900 dark:text-white">{{ $toolLabels[$call->tool] ?? $call->tool }}</span>
                                        @if ($denied)
                                            <span class="ml-1 px-1.5 py-0.5 text-[11px] font-medium rounded" style="background:#fef3c7;color:#92400e">Refused</span>
                                        @elseif ($call->is_error)
                                            <span class="ml-1 px-1.5 py-0.5 text-[11px] font-medium rounded" style="background:#fee2e2;color:#991b1b">Error</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300 break-words" style="max-width: 32rem">{{ \Illuminate\Support\Str::limit($call->result_summary, 300) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">Nothing yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $calls->links() }}
            @else
                <form method="GET" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">From</label>
                        <input type="date" name="from" value="{{ $from->toDateString() }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-600 dark:text-gray-400">To</label>
                        <input type="date" name="to" value="{{ $to->toDateString() }}" class="{{ $input }}">
                    </div>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">Show</button>
                </form>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach ([
                        ['Estimated cost', $money($totals->cost)],
                        ['Average per day', $money($totals->per_day)],
                        ['Requests to Claude', number_format($totals->requests)],
                        ['Tokens in / out', number_format($totals->input) . ' / ' . number_format($totals->output)],
                    ] as [$label, $value])
                        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-4">
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
                            <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-white">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Estimated from token counts at list prices
                    @foreach ($byChannel as $ch => $c) · {{ $channels[$ch] ?? $ch }} {{ $money($c) }} @endforeach.
                    Anthropic's invoice is the real number.
                </p>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg overflow-x-auto">
                        <h2 class="px-4 pt-4 text-sm font-semibold text-gray-900 dark:text-white">By person</h2>
                        <table class="w-full text-sm text-left mt-2">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="px-4 py-2">Person</th>
                                    <th class="px-4 py-2 text-right">Agent page messages</th>
                                    <th class="px-4 py-2 text-right">Requests</th>
                                    <th class="px-4 py-2 text-right">Est. cost</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($byPerson as $p)
                                    <tr>
                                        <td class="px-4 py-2 text-gray-900 dark:text-white">{{ $p->name }}<span class="block text-[11px] text-gray-400">{{ $p->channels }}</span></td>
                                        <td class="px-4 py-2 text-right text-gray-700 dark:text-gray-300">{{ number_format($p->messages) }}</td>
                                        <td class="px-4 py-2 text-right text-gray-700 dark:text-gray-300">{{ number_format($p->requests) }}</td>
                                        <td class="px-4 py-2 text-right font-medium text-gray-900 dark:text-white">{{ $money($p->cost) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500">No usage in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg overflow-x-auto">
                        <h2 class="px-4 pt-4 text-sm font-semibold text-gray-900 dark:text-white">By day</h2>
                        @php $maxDay = max(0.0001, $byDay->max('cost') ?? 0); @endphp
                        <table class="w-full text-sm text-left mt-2">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="px-4 py-2">Day</th>
                                    <th class="px-4 py-2 text-right">Requests</th>
                                    <th class="px-4 py-2 text-right">Est. cost</th>
                                    <th class="px-4 py-2" style="width: 35%"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($byDay as $d)
                                    <tr>
                                        <td class="px-4 py-2 whitespace-nowrap text-gray-900 dark:text-white">{{ \Carbon\Carbon::parse($d->day)->format('D M j') }}</td>
                                        <td class="px-4 py-2 text-right text-gray-700 dark:text-gray-300">{{ number_format($d->requests) }}</td>
                                        <td class="px-4 py-2 text-right font-medium text-gray-900 dark:text-white">{{ $money($d->cost) }}</td>
                                        <td class="px-4 py-2">
                                            <div class="h-2 rounded" style="background:#3b82f6;width: {{ max(2, round($d->cost / $maxDay * 100)) }}%"
                                                 title="@foreach ($d->channels as $ch => $c){{ $channels[$ch] ?? $ch }} {{ $money($c) }} @endforeach"></div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500">No usage in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>
    </div>
</x-app-layout>
