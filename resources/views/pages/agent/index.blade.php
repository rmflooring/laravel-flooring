<x-app-layout>
    <div class="py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Agent</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Ask about a customer or job in plain words, ask it to create a customer or opportunity,
                    update a job, book and change measures (RFMs), attach photos and documents, add a note, or start a draft estimate.
                    Changes happen straight away and each one has an Undo button.
                </p>
            </div>

            <div x-data="agentChat(@js($messages->values()), @js($active), @js($chats->values()), @js($showArchived))" x-init="init()"
                 class="flex flex-col lg:flex-row gap-4">

                {{-- Chat list --}}
                <aside class="lg:w-64 shrink-0 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm flex flex-col lg:h-[70vh]">
                    <div class="p-3 border-b border-gray-200 dark:border-gray-700 space-y-2">
                        <a href="{{ route('pages.agent.index') }}"
                           class="flex items-center justify-center gap-1.5 w-full px-3 py-2 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800">
                            <span class="text-base leading-none">+</span> New chat
                        </a>
                        <div class="flex text-xs font-medium rounded-lg bg-gray-100 dark:bg-gray-700 p-0.5">
                            <a href="{{ route('pages.agent.index') }}"
                               class="flex-1 text-center rounded-md py-1 {{ $showArchived ? 'text-gray-500 dark:text-gray-400' : 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white' }}">Chats</a>
                            <a href="{{ route('pages.agent.index', ['archived' => 1]) }}"
                               class="flex-1 text-center rounded-md py-1 {{ $showArchived ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">Archived</a>
                        </div>
                    </div>

                    <nav class="flex-1 overflow-y-auto p-2 space-y-0.5 max-h-48 lg:max-h-none">
                        <template x-if="chats.length === 0">
                            <p class="text-xs text-gray-400 text-center py-4" x-text="showArchived ? 'No archived chats.' : 'No chats yet.'"></p>
                        </template>
                        <template x-for="c in chats" :key="c.id">
                            <a :href="c.url"
                               class="block rounded-md px-2.5 py-2 text-sm"
                               :class="c.id === chatId
                                   ? 'bg-blue-50 text-blue-800 dark:bg-gray-700 dark:text-white'
                                   : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700'">
                                <span class="block truncate" x-text="c.title"></span>
                                <span class="block text-[11px] text-gray-400" x-text="c.updated"></span>
                            </a>
                        </template>
                    </nav>
                </aside>

                {{-- Active chat --}}
                <div class="relative flex-1 min-w-0 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-sm flex flex-col" style="height: 70vh;"
                     @dragover.prevent="dragging = true" @dragleave.self="dragging = false" @drop.prevent="dragging = false; addFiles($event.dataTransfer.files)">
                    <div x-show="dragging" x-cloak class="absolute inset-0 z-10 flex items-center justify-center rounded-lg pointer-events-none"
                         style="background:rgba(219,234,254,.85);border:2px dashed #3b82f6">
                        <p class="text-sm font-medium" style="color:#1e40af">Drop files to send them with your message</p>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-6 py-3 border-b border-gray-200 dark:border-gray-700">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate" x-text="title || 'New chat'"></p>
                            <p x-show="archived" class="text-[11px] text-amber-600 dark:text-amber-400">Archived — sending a message here moves it back to Chats.</p>
                        </div>
                        <template x-if="chatId">
                            <button type="button" @click="toggleArchive()" :disabled="archiving"
                                class="shrink-0 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 disabled:opacity-50"
                                x-text="archived ? 'Unarchive' : 'Archive'"></button>
                        </template>
                    </div>

                    <div x-ref="messages" class="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                        <template x-if="messages.length === 0">
                            <div class="mt-6 text-center">
                                <p class="text-sm text-gray-500 dark:text-gray-400">Try one of these, or type your own:</p>
                                <div class="mt-3 flex flex-wrap justify-center gap-2">
                                    <template x-for="ex in examples" :key="ex">
                                        <button type="button" @click="input = ex; $nextTick(() => $refs.input.focus())"
                                            class="px-3 py-1.5 text-xs rounded-full border border-gray-300 text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700"
                                            x-text="ex"></button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <template x-for="msg in messages" :key="msg.id">
                            <div class="flex" :class="msg.role === 'user' ? 'justify-end' : 'justify-start'">
                                <div class="max-w-[85%] space-y-2">
                                    <div class="rounded-lg px-4 py-2 text-sm"
                                         :class="msg.role === 'user'
                                             ? 'bg-blue-600 text-white'
                                             : (msg.is_error ? 'bg-red-50 text-red-800 dark:bg-red-900/30 dark:text-red-200' : 'bg-gray-100 text-gray-900 dark:bg-gray-700 dark:text-gray-100')">
                                        <p class="whitespace-pre-line" x-text="msg.text"></p>
                                    </div>

                                    {{-- Files sent with the message --}}
                                    <template x-if="msg.files && msg.files.length">
                                        <div class="flex flex-wrap gap-1.5" :class="msg.role === 'user' ? 'justify-end' : ''">
                                            <template x-for="f in msg.files" :key="f.id || f.name">
                                                <a :href="f.url || null" target="_blank"
                                                   class="inline-flex items-center gap-1 max-w-[14rem] rounded-md border border-gray-200 bg-white px-2 py-1 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                                                   :class="f.url ? 'hover:bg-gray-50 dark:hover:bg-gray-700' : ''">
                                                    <span x-text="f.is_image ? '🖼' : '📄'"></span>
                                                    <span class="truncate" x-text="f.name"></span>
                                                    <span class="shrink-0 text-gray-400" x-text="f.removed ? 'removed' : f.size"
                                                          :title="f.removed ? 'Chat files are deleted after {{ \App\Services\Agent\Command\AgentChatFileService::KEEP_DAYS }} days. Anything attached to a job is still on the job.' : ''"></span>
                                                </a>
                                            </template>
                                        </div>
                                    </template>

                                    {{-- Record cards --}}
                                    <template x-if="msg.cards && msg.cards.length">
                                        <div class="grid gap-2 sm:grid-cols-2">
                                            <template x-for="card in msg.cards" :key="card.type + card.id">
                                                <div class="rounded-lg border bg-white p-3 text-sm shadow-sm dark:bg-gray-800"
                                                     :style="card.action ? (card.action.undone ? 'border-color:#d1d5db;opacity:.6' : 'border-color:#86efac') : 'border-color:#e5e7eb'">
                                                    <template x-if="card.action">
                                                        <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide"
                                                           :style="card.action.undone ? 'color:#6b7280' : 'color:#15803d'"
                                                           x-text="card.action.undone ? card.action.label + ' — undone' : card.action.label"></p>
                                                    </template>
                                                    <div class="flex items-start justify-between gap-2">
                                                        <p class="font-semibold text-gray-900 dark:text-white" x-text="card.title"></p>
                                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium"
                                                              :style="({opportunity: 'background:#dbeafe;color:#1e40af', rfm: 'background:#fef3c7;color:#92400e', files: 'background:#ede9fe;color:#5b21b6', note: 'background:#dcfce7;color:#166534', estimate: 'background:#e0e7ff;color:#3730a3', purchase_order: 'background:#ffedd5;color:#9a3412', sale: 'background:#ccfbf1;color:#115e59', rfc: 'background:#fce7f3;color:#9d174d'})[card.type] || 'background:#f3f4f6;color:#374151'"
                                                              x-text="card.badge"></span>
                                                    </div>
                                                    <template x-for="(line, i) in card.lines" :key="i">
                                                        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300" x-text="line"></p>
                                                    </template>
                                                    <div class="mt-2 flex items-center gap-3">
                                                        <template x-if="card.url">
                                                            <a :href="card.url" target="_blank" class="text-xs font-medium text-blue-700 hover:underline dark:text-blue-400">Open ↗</a>
                                                        </template>
                                                        <template x-if="card.action && !card.action.undone && card.action.can_undo">
                                                            <button type="button" @click="undo(card)" :disabled="card.undoing"
                                                                class="text-xs font-medium rounded-md px-2 py-1 border border-gray-300 text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700 disabled:opacity-50">Undo</button>
                                                        </template>
                                                        <template x-if="card.action && !card.action.undone && !card.action.can_undo && card.action.blocked">
                                                            <span class="text-[11px] text-gray-400" :title="card.action.blocked">Can't undo now</span>
                                                        </template>
                                                        <template x-if="card.pickable && msg.id === lastAgentId">
                                                            <button type="button" @click="useCard(card)" :disabled="loading"
                                                                class="text-xs font-medium rounded-md px-2 py-1 text-white bg-blue-700 hover:bg-blue-800 disabled:opacity-50">Use this</button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <div x-show="loading" class="flex justify-start">
                            <div class="rounded-lg px-4 py-2 text-sm bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400">
                                Working on it…
                            </div>
                        </div>
                    </div>

                    <form @submit.prevent="send()" class="border-t border-gray-200 dark:border-gray-700 p-4 space-y-2">
                        {{-- Files waiting to be sent --}}
                        <template x-if="pending.length">
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="(f, i) in pending" :key="i + f.name">
                                    <span class="inline-flex items-center gap-1 max-w-[14rem] rounded-md border border-gray-300 bg-gray-50 px-2 py-1 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200">
                                        <span x-text="f.type.startsWith('image/') ? '🖼' : '📄'"></span>
                                        <span class="truncate" x-text="f.name"></span>
                                        <span class="shrink-0 text-gray-400" x-text="sizeLabel(f.size)"></span>
                                        <button type="button" @click="pending.splice(i, 1)" class="ml-0.5 text-gray-400 hover:text-gray-700 dark:hover:text-white" title="Remove">✕</button>
                                    </span>
                                </template>
                            </div>
                        </template>

                        <div class="flex items-end gap-3">
                            <input type="file" multiple x-ref="fileInput" class="hidden"
                                   @change="addFiles($event.target.files); $event.target.value = ''">
                            <button type="button" @click="$refs.fileInput.click()" :disabled="loading" title="Attach photos or documents"
                                class="shrink-0 inline-flex items-center justify-center w-10 h-10 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 disabled:opacity-50">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/>
                                </svg>
                            </button>
                            <textarea x-ref="input" x-model="input" rows="2"
                                @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $el.closest('form').requestSubmit(); }"
                                @paste="if ($event.clipboardData.files.length) { $event.preventDefault(); addFiles($event.clipboardData.files); }"
                                placeholder="e.g. Where is the Smith job on Oak St at?  (Shift+Enter for a new line)"
                                class="flex-1 resize-none bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
                            <button type="submit" :disabled="loading || (!input.trim() && !pending.length)"
                                class="inline-flex items-center justify-center px-5 py-2.5 text-sm font-medium text-white bg-blue-700 rounded-lg hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300 disabled:opacity-50 disabled:cursor-not-allowed">
                                Send
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <script>
        function agentChat(initialMessages, active, chats, showArchived) {
            return {
                messages: [],
                input: '',
                loading: false,
                archiving: false,
                chatId: active ? active.id : null,
                title: active ? active.title : '',
                archived: active ? active.archived : false,
                chats: chats || [],
                showArchived: showArchived,
                localIdSeq: 0,
                pending: [],
                dragging: false,
                maxFiles: {{ \App\Services\Agent\Command\AgentChatFileService::MAX_FILES }},
                maxBytes: {{ \App\Services\Agent\Command\AgentChatFileService::MAX_KB * 1024 }},
                examples: [
                    'Where is the job at 123 Main St at?',
                    'What jobs do we have for First Onsite?',
                    'New First Onsite job for Jane Smith, 604-555-1234, 12 Oak St Surrey, claim 00123456',
                    'New customer Bob Lee, bob@example.com, wants a quote for his kitchen',
                    'Mark job 00738382 as lost, customer went with another company',
                    'Book a measure for job 00738382 Thursday at 10am, carpet and LVP',
                    'Log a call on job 00738382: Jane wants the install moved to next week',
                    'Start an estimate for job 00738382: kitchen 320 sf of Everwood LVP with install',
                ],

                get lastAgentId() {
                    const agent = this.messages.filter((m) => m.role === 'assistant');
                    return agent.length ? agent[agent.length - 1].id : null;
                },

                nextLocalId(prefix) {
                    this.localIdSeq += 1;
                    return prefix + '-local-' + this.localIdSeq;
                },

                // Never push the same id twice: a duplicate x-for key breaks Alpine's list rendering.
                pushMessage(msg) {
                    if (this.messages.some((m) => m.id === msg.id)) return;
                    this.messages.push(msg);
                },

                init() {
                    (initialMessages || []).forEach((m) => this.pushMessage(m));
                    this.$nextTick(() => this.scrollDown());
                },

                async undo(card) {
                    if (!card.action || card.undoing) return;
                    if (!confirm(card.action.label + ': undo this?')) return;
                    card.undoing = true;
                    try {
                        const res = await fetch(card.action.undo_url, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            },
                        });
                        const data = await res.json();
                        if (res.ok) {
                            card.action.undone = true;
                        } else {
                            alert(data.error || 'Could not undo that.');
                        }
                    } catch (e) {
                        alert('Could not undo that — please try again.');
                    }
                    card.undoing = false;
                },

                addFiles(list) {
                    const errors = [];
                    Array.from(list || []).forEach((f) => {
                        if (this.pending.length >= this.maxFiles) {
                            errors.push(`Up to ${this.maxFiles} files per message.`);
                        } else if (f.size > this.maxBytes) {
                            errors.push(`${f.name} is too big (max ${Math.round(this.maxBytes / 1048576)} MB).`);
                        } else {
                            this.pending.push(f);
                        }
                    });
                    if (errors.length) alert([...new Set(errors)].join('\n'));
                },

                sizeLabel(bytes) {
                    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
                },

                useCard(card) {
                    this.input = `Use ${card.type} #${card.id} (${card.title})`;
                    this.send();
                },

                async send() {
                    const text = this.input.trim();
                    const files = this.pending.slice();
                    if ((!text && !files.length) || this.loading) return;

                    this.loading = true;
                    const local = {
                        id: this.nextLocalId('u'), role: 'user', cards: [],
                        text: text || (files.length === 1 ? '(sent a file)' : `(sent ${files.length} files)`),
                        files: files.map((f) => ({ name: f.name, size: this.sizeLabel(f.size), is_image: f.type.startsWith('image/') })),
                    };
                    this.pushMessage(local);
                    this.input = '';
                    this.pending = [];
                    this.$nextTick(() => this.scrollDown());

                    const body = new FormData();
                    body.append('message', text);
                    if (this.chatId) body.append('chat_id', this.chatId);
                    files.forEach((f) => body.append('files[]', f));

                    try {
                        const res = await fetch("{{ route('pages.agent.send') }}", {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            },
                            body,
                        });
                        const data = await res.json();

                        if (data.chat) this.syncChat(data.chat);

                        if (!res.ok) {
                            // A validation error (e.g. a file too big) or the daily limit: put the message back
                            if (res.status === 422 || res.status === 429) {
                                this.messages = this.messages.filter((m) => m.id !== local.id);
                                this.input = text;
                                this.pending = files;
                            }
                            const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
                            this.pushMessage({ id: this.nextLocalId('a'), role: 'assistant', text: firstError || data.error || data.message || 'Something went wrong.', cards: [], is_error: true });
                        } else {
                            if (data.sent && data.sent.length) {
                                const mine = this.messages.find((m) => m.id === local.id);
                                if (mine) mine.files = data.sent;
                            }
                            this.pushMessage(data.message);
                        }
                    } catch (e) {
                        console.error('[agent] send() failed', e);
                        this.pushMessage({ id: this.nextLocalId('a'), role: 'assistant', text: 'Something went wrong — please try again.', cards: [], is_error: true });
                    }

                    this.loading = false;
                    this.$nextTick(() => this.scrollDown());
                },

                // A new chat gets its own URL so a refresh lands back on it.
                syncChat(chat) {
                    const isNew = this.chatId !== chat.id;
                    this.chatId = chat.id;
                    this.title = chat.title;
                    this.archived = chat.archived;
                    if (isNew) history.replaceState(null, '', chat.url);

                    this.chats = this.chats.filter((c) => c.id !== chat.id);
                    if (!this.showArchived) this.chats.unshift(chat);
                },

                async toggleArchive() {
                    if (!this.chatId || this.archiving) return;
                    this.archiving = true;

                    const action = this.archived ? 'unarchive' : 'archive';
                    const res = await fetch(`/pages/agent/chats/${this.chatId}/${action}`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        },
                    });

                    if (!res.ok) {
                        this.archiving = false;
                        alert('Could not ' + action + ' this chat — please try again.');
                        return;
                    }

                    window.location = action === 'archive'
                        ? "{{ route('pages.agent.index') }}"
                        : `/pages/agent/chats/${this.chatId}`;
                },

                scrollDown() {
                    const el = this.$refs.messages;
                    if (el) el.scrollTop = el.scrollHeight;
                },
            };
        }
    </script>
</x-app-layout>
