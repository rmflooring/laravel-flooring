<x-app-layout>
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Header --}}
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">AI Agent Settings</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Choose who can use the agent and what it may do for them, who can email it, limits, and admin BCC notifications.</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('admin.agent.activity') }}"
                       class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600 dark:hover:bg-gray-700">
                        Activity &amp; Usage
                    </a>
                    @if (Route::has('admin.agent.tasks.index'))
                        <a href="{{ route('admin.agent.tasks.index') }}"
                           class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600 dark:hover:bg-gray-700">
                            Agent Tasks
                        </a>
                    @endif
                    <a href="{{ route('admin.settings') }}"
                       class="inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600 dark:hover:bg-gray-700">
                        Back
                    </a>
                </div>
            </div>

            {{-- Flash messages --}}
            @if (session('success'))
                <div class="p-4 text-green-800 bg-green-100 border border-green-200 rounded-lg flex items-center justify-between">
                    <span>{{ session('success') }}</span>
                    <button type="button" onclick="this.closest('div').remove()" class="text-green-900 text-sm font-medium">✕</button>
                </div>
            @endif
            @if (session('error'))
                <div class="p-4 text-red-800 bg-red-100 border border-red-200 rounded-lg flex items-center justify-between">
                    <span>{{ session('error') }}</span>
                    <button type="button" onclick="this.closest('div').remove()" class="text-red-900 text-sm font-medium">✕</button>
                </div>
            @endif

            {{-- Who can email the agent --}}
            @php $senderErrors = $errors->getBag('sender'); @endphp
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6 space-y-5"
                 x-data="{ editing: {{ $senderErrors->any() && old('_sender_id') ? (int) old('_sender_id') : 'null' }} }">
                <div>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Who Can Email the Agent</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Only emails sent from these addresses to {{ env('AGENT_INBOUND_MAILBOX', 'agent@rmflooring.ca') }} are processed. Everything else is ignored.
                        Turn a sender off to pause them without removing them.
                    </p>
                </div>

                @if ($senderErrors->any())
                    <div class="p-3 text-sm text-red-800 bg-red-50 border border-red-200 rounded-lg">
                        @foreach ($senderErrors->all() as $message) <div>{{ $message }}</div> @endforeach
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs uppercase text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-4">Name</th>
                                <th class="py-2 pr-4">Email</th>
                                <th class="py-2 pr-4">FM user</th>
                                <th class="py-2 pr-4">Status</th>
                                <th class="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($senders as $sender)
                                {{-- Display row --}}
                                <tr x-show="editing !== {{ $sender->id }}">
                                    <td class="py-3 pr-4 text-gray-900 dark:text-white">{{ $sender->name ?: '—' }}</td>
                                    <td class="py-3 pr-4 font-mono text-gray-700 dark:text-gray-300">{{ $sender->email }}</td>
                                    <td class="py-3 pr-4">
                                        @if ($sender->user)
                                            <span class="text-gray-700 dark:text-gray-300">{{ $sender->user->name }}</span>
                                        @else
                                            <span class="text-xs text-amber-700 dark:text-amber-400" title="No Floor Manager user has this email address">No FM account</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4">
                                        @if ($sender->is_active)
                                            <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-green-100 text-green-800">Active</span>
                                        @else
                                            <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-gray-100 text-gray-600">Off</span>
                                        @endif
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <button type="button" @click="editing = {{ $sender->id }}"
                                                class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">Edit</button>
                                        <form method="POST" action="{{ route('admin.settings.agent.senders.destroy', $sender) }}" class="inline"
                                              onsubmit="return confirm('Remove {{ $sender->email }}? They will no longer be able to email the agent.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ml-3 text-sm font-medium text-red-600 hover:underline">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                                {{-- Edit row --}}
                                <tr x-show="editing === {{ $sender->id }}" x-cloak>
                                    <td colspan="5" class="py-3">
                                        <form method="POST" action="{{ route('admin.settings.agent.senders.update', $sender) }}"
                                              class="flex flex-wrap items-center gap-3">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="_sender_id" value="{{ $sender->id }}">
                                            <input type="text" name="name" value="{{ old('_sender_id') == $sender->id ? old('name') : $sender->name }}" placeholder="Name"
                                                   class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width: 12rem">
                                            <input type="email" name="email" required value="{{ old('_sender_id') == $sender->id ? old('email') : $sender->email }}" placeholder="name@rmflooring.ca"
                                                   class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 font-mono dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width: 16rem">
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                <input type="hidden" name="is_active" value="0">
                                                <input type="checkbox" name="is_active" value="1" class="rounded" {{ $sender->is_active ? 'checked' : '' }}>
                                                Active
                                            </label>
                                            <button type="submit" class="px-3 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">Save</button>
                                            <button type="button" @click="editing = null" class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:border-gray-600">Cancel</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-4 text-sm text-gray-500 dark:text-gray-400">No one can email the agent yet. Add someone below.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Add a sender --}}
                <form method="POST" action="{{ route('admin.settings.agent.senders.store') }}"
                      class="border-t border-gray-200 dark:border-gray-700 pt-5 space-y-3"
                      x-data="{ name: @js(old('_sender_id') ? '' : old('name', '')), email: @js(old('_sender_id') ? '' : old('email', '')) }">
                    @csrf
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Add someone</h3>
                    <div class="flex flex-wrap items-center gap-3">
                        <select class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width: 14rem"
                                @change="const o = $event.target.selectedOptions[0]; if (o.value) { name = o.dataset.name; email = o.value }">
                            <option value="">Pick a staff member…</option>
                            @foreach ($staff as $user)
                                @unless ($senders->contains(fn ($s) => strtolower($s->email) === strtolower($user->email)))
                                    <option value="{{ $user->email }}" data-name="{{ $user->name }}">{{ $user->name }}</option>
                                @endunless
                            @endforeach
                        </select>
                        <span class="text-sm text-gray-400">or type it in:</span>
                        <input type="text" name="name" x-model="name" placeholder="Name"
                               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width: 12rem">
                        <input type="email" name="email" x-model="email" required placeholder="name@rmflooring.ca"
                               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg p-2 font-mono dark:bg-gray-700 dark:border-gray-600 dark:text-white" style="width: 16rem">
                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">Add</button>
                    </div>
                </form>
            </div>

            <form method="POST" action="{{ route('admin.settings.agent.update') }}" class="space-y-6">
                @csrf
                @method('PUT')

                {{-- What each role may do through the agent --}}
                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">What Each Role Can Do with the Agent</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Applies to the Agent page and to emails to the agent. A person also needs the normal Floor Manager permission
                            for the action, so the agent never does more than they could on the screens themselves.
                            "No FM permission" means a tick there has no effect until the role gets that permission in Roles.
                            Admins can always do everything. People need the first row to see the Agent page at all.
                        </p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-xs text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th class="py-2 pr-4 text-left font-medium">Action</th>
                                    @foreach ($accessRoles as $role)
                                        <th class="py-2 px-2 text-center font-medium whitespace-nowrap">
                                            {{ $role['name'] }}
                                            <span class="block font-normal text-[11px] text-gray-400">{{ $role['users'] }} {{ \Illuminate\Support\Str::plural('user', $role['users']) }}</span>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @foreach ($actions as $action => [$label, $permission])
                                    <tr>
                                        <td class="py-2.5 pr-4 text-gray-700 dark:text-gray-300">
                                            {{ $label }}
                                            <span class="block text-[11px] text-gray-400">needs "{{ $permission }}"</span>
                                        </td>
                                        @foreach ($accessRoles as $role)
                                            @php $hasPermission = in_array($permission, $role['permissions'], true); @endphp
                                            <td class="py-2.5 px-2 text-center">
                                                <input type="hidden" name="access[{{ $role['name'] }}][{{ $action }}]" value="0">
                                                <input type="checkbox" name="access[{{ $role['name'] }}][{{ $action }}]" value="1"
                                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                                       {{ ($access[$role['name']][$action] ?? false) ? 'checked' : '' }}>
                                                @unless ($hasPermission)
                                                    <span class="block text-[10px] leading-tight" style="color:#b45309">No FM permission</span>
                                                @endunless
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Notifications --}}
                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6 space-y-5">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Notifications &amp; Limits</h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Admin Notification Email</label>
                            <input type="email" name="admin_notification_email" value="{{ old('admin_notification_email', $settings->admin_notification_email) }}"
                                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white"
                                placeholder="admin@rmflooring.ca">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Where BCC copies go, for the task types enabled below.</p>
                            @error('admin_notification_email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Rate Limit (tasks / sender / hour)</label>
                            <input type="number" min="1" name="rate_limit_per_sender_per_hour" value="{{ old('rate_limit_per_sender_per_hour', $settings->rate_limit_per_sender_per_hour) }}"
                                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            @error('rate_limit_per_sender_per_hour') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Agent Page Messages / Person / Day</label>
                            <input type="number" min="1" max="10000" name="daily_messages_per_user" value="{{ old('daily_messages_per_user', $settings->daily_messages_per_user) }}"
                                placeholder="No limit"
                                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Stops a runaway conversation running up the bill. Resets at midnight. Admins aren't limited. Leave empty for no limit.</p>
                            @error('daily_messages_per_user') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                {{-- BCC matrix --}}
                <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Admin BCC per Task Type</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">When enabled, a silent BCC of the requester's confirmation email is sent to the admin notification email above. New task types default to off.</p>
                    </div>

                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($taskTypes as $taskType)
                            <div class="flex items-center justify-between py-3">
                                <span class="text-sm text-gray-700 dark:text-gray-300">{{ ucwords(str_replace('_', ' ', $taskType)) }}</span>
                                <label class="inline-flex items-center cursor-pointer gap-2">
                                    <input type="hidden" name="bcc[{{ $taskType }}]" value="0">
                                    <input type="checkbox" name="bcc[{{ $taskType }}]" value="1" class="sr-only peer"
                                        {{ old('bcc.' . $taskType, $bccEnabled[$taskType] ?? false) ? 'checked' : '' }}>
                                    <div class="relative w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600 dark:bg-gray-700 dark:peer-checked:bg-blue-600"></div>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div>
                    <button type="submit"
                        class="inline-flex items-center px-5 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                        Save Settings
                    </button>
                </div>
            </form>

        </div>
    </div>
</x-app-layout>
