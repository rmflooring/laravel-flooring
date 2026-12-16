{{-- resources/views/mobile/agent/chat.blade.php — one Agent chat on the phone --}}
<x-mobile-layout :title="$active['title'] ?? 'New chat'">

<div x-data="mobileAgentChat(@js($messages->values()), @js($active))" x-init="init()">

    {{-- Header --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 px-4 py-3 shadow-sm">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('mobile.agent.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-blue-600 dark:text-blue-400 shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Chats
            </a>
            <p class="flex-1 min-w-0 text-center text-sm font-semibold text-gray-900 dark:text-white truncate" x-text="title || 'New chat'"></p>
            <template x-if="chatId">
                <button type="button" @click="toggleArchive()" :disabled="archiving"
                        class="shrink-0 rounded-lg border border-gray-200 dark:border-gray-600 px-2.5 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 disabled:opacity-50"
                        x-text="archived ? 'Restore' : 'Archive'"></button>
            </template>
            <template x-if="!chatId"><span class="w-12"></span></template>
        </div>
        <p x-show="archived" x-cloak class="mt-1 text-center text-[11px] text-amber-600 dark:text-amber-400">Archived. Sending a message moves it back to Chats.</p>
    </div>

    {{-- Messages --}}
    <div class="space-y-3 mt-4" style="padding-bottom: 170px;">
        <template x-if="messages.length === 0">
            <div class="text-center pt-2">
                <p class="text-sm text-gray-500 dark:text-gray-400">Ask in plain words, or try one of these:</p>
                <div class="mt-3 flex flex-col gap-2">
                    <template x-for="ex in examples" :key="ex">
                        <button type="button" @click="input = ex; $nextTick(() => $refs.input.focus())"
                                class="rounded-xl border border-gray-300 bg-white px-3 py-2 text-left text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                x-text="ex"></button>
                    </template>
                </div>
                <p class="mt-3 text-[11px] text-gray-400">Tip: tap the microphone on your keyboard to talk instead of typing.</p>
            </div>
        </template>

        <template x-for="msg in messages" :key="msg.id">
            <div class="flex" :class="msg.role === 'user' ? 'justify-end' : 'justify-start'">
                <div class="space-y-2" style="max-width: 90%;">
                    <div class="rounded-2xl px-3 py-2 text-sm"
                         :class="msg.role === 'user'
                             ? 'bg-blue-600 text-white'
                             : (msg.is_error ? 'bg-red-50 text-red-800 dark:bg-red-900/30 dark:text-red-200' : 'bg-white text-gray-900 border border-gray-200 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-100')">
                        <p class="whitespace-pre-line break-words" x-text="msg.text"></p>
                        <template x-if="msg.retry">
                            <button type="button" @click="location.reload()" class="mt-2 rounded-lg bg-white/80 px-3 py-1.5 text-xs font-semibold text-red-700 border border-red-200">Refresh</button>
                        </template>
                    </div>

                    {{-- Files sent with the message --}}
                    <template x-if="msg.files && msg.files.length">
                        <div class="flex flex-wrap gap-1.5" :class="msg.role === 'user' ? 'justify-end' : ''">
                            <template x-for="f in msg.files" :key="f.id || f.name">
                                <a :href="f.url || null"
                                   class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                                   style="max-width: 12rem;">
                                    <span x-text="f.is_image ? '🖼' : '📄'"></span>
                                    <span class="truncate" x-text="f.name"></span>
                                    <span class="shrink-0 text-gray-400" x-text="f.removed ? 'removed' : f.size"></span>
                                </a>
                            </template>
                        </div>
                    </template>

                    {{-- Record cards --}}
                    <template x-for="card in (msg.cards || [])" :key="card.type + card.id">
                        <div class="rounded-2xl border bg-white p-3 text-sm shadow-sm dark:bg-gray-800"
                             :style="card.action ? (card.action.undone ? 'border-color:#d1d5db;opacity:.6' : 'border-color:#86efac') : 'border-color:#e5e7eb'">
                            <template x-if="card.action">
                                <p class="mb-1 text-[11px] font-semibold uppercase tracking-wide"
                                   :style="card.action.undone ? 'color:#6b7280' : 'color:#15803d'"
                                   x-text="card.action.undone ? card.action.label + ' (undone)' : card.action.label"></p>
                            </template>
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-semibold text-gray-900 dark:text-white" x-text="card.title"></p>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium"
                                      :style="({opportunity: 'background:#dbeafe;color:#1e40af', rfm: 'background:#fef3c7;color:#92400e', files: 'background:#ede9fe;color:#5b21b6', note: 'background:#dcfce7;color:#166534', estimate: 'background:#e0e7ff;color:#3730a3'})[card.type] || 'background:#f3f4f6;color:#374151'"
                                      x-text="card.badge"></span>
                            </div>
                            <template x-for="(line, i) in card.lines" :key="i">
                                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-300" x-text="line"></p>
                            </template>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <template x-if="card.url">
                                    <a :href="card.url" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-300">Open</a>
                                </template>
                                <template x-if="card.action && !card.action.undone && card.action.can_undo">
                                    <button type="button" @click="undo(card)" :disabled="card.undoing"
                                            class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200 disabled:opacity-50">Undo</button>
                                </template>
                                <template x-if="card.action && !card.action.undone && !card.action.can_undo && card.action.blocked">
                                    <span class="text-[11px] text-gray-400" x-text="'Can\'t undo: ' + card.action.blocked"></span>
                                </template>
                                <template x-if="card.pickable && msg.id === lastAgentId">
                                    <button type="button" @click="useCard(card)" :disabled="loading"
                                            class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">Use this</button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <div x-show="loading" x-cloak class="flex justify-start">
            <div class="rounded-2xl px-3 py-2 text-sm bg-white border border-gray-200 text-gray-500 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400">
                <span x-text="status"></span>
            </div>
        </div>
        <div x-ref="bottom"></div>
    </div>

    {{-- Composer, fixed to the bottom of the screen --}}
    <form @submit.prevent="send()"
          class="bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 shadow-lg"
          style="position: fixed; left: 0; right: 0; bottom: 0; z-index: 20; padding: 10px 12px calc(10px + env(safe-area-inset-bottom));">
        <div class="max-w-lg mx-auto space-y-2">
            <template x-if="pending.length">
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="(f, i) in pending" :key="i + f.name">
                        <span class="inline-flex items-center gap-1 rounded-lg border border-gray-300 bg-gray-50 px-2 py-1 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200" style="max-width: 11rem;">
                            <span x-text="f.type.startsWith('image/') ? '🖼' : '📄'"></span>
                            <span class="truncate" x-text="f.name"></span>
                            <button type="button" @click="pending.splice(i, 1)" class="ml-0.5 px-1 text-gray-400">✕</button>
                        </span>
                    </template>
                </div>
            </template>

            <div class="flex items-end gap-2">
                <input type="file" accept="image/*" capture="environment" x-ref="camera" class="hidden"
                       @change="addFiles($event.target.files); $event.target.value = ''">
                <input type="file" multiple x-ref="fileInput" class="hidden"
                       @change="addFiles($event.target.files); $event.target.value = ''">

                <button type="button" @click="$refs.camera.click()" :disabled="loading || preparing" aria-label="Take a photo"
                        class="shrink-0 inline-flex items-center justify-center rounded-xl border border-gray-300 text-gray-600 dark:border-gray-600 dark:text-gray-300 disabled:opacity-50" style="width: 42px; height: 42px;">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z"/></svg>
                </button>
                <button type="button" @click="$refs.fileInput.click()" :disabled="loading || preparing" aria-label="Attach photos or files"
                        class="shrink-0 inline-flex items-center justify-center rounded-xl border border-gray-300 text-gray-600 dark:border-gray-600 dark:text-gray-300 disabled:opacity-50" style="width: 42px; height: 42px;">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/></svg>
                </button>

                <textarea x-ref="input" x-model="input" rows="1" @input="grow($el)"
                          placeholder="Message the Agent"
                          class="flex-1 resize-none bg-gray-50 border border-gray-300 text-gray-900 rounded-xl p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white"
                          style="font-size: 16px; max-height: 140px;"></textarea>

                <button type="submit" :disabled="loading || preparing || (!input.trim() && !pending.length)" aria-label="Send"
                        class="shrink-0 inline-flex items-center justify-center rounded-xl bg-blue-700 text-white disabled:opacity-40" style="width: 42px; height: 42px;">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/></svg>
                </button>
            </div>
            <p x-show="preparing" x-cloak class="text-[11px] text-gray-400">Getting photos ready…</p>
        </div>
    </form>
</div>

<script>
    function mobileAgentChat(initialMessages, active) {
        const csrf = () => document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        return {
            messages: [],
            input: '',
            loading: false,
            preparing: false,
            archiving: false,
            status: 'Working on it…',
            chatId: active ? active.id : null,
            title: active ? active.title : '',
            archived: active ? active.archived : false,
            pending: [],
            seq: 0,
            maxFiles: {{ \App\Services\Agent\Command\AgentChatFileService::MAX_FILES }},
            maxBytes: {{ \App\Services\Agent\Command\AgentChatFileService::MAX_KB * 1024 }},
            examples: [
                'Where is the Smith job on Oak St at?',
                'Book a measure for job 00738382 Thursday at 10am, carpet and LVP',
                'Attach these photos to the Anderson job on Millard',
                'Log a call on job 00738382: Jane wants the install moved to next week',
                'Start an estimate for job 00738382 from this measure sheet',
            ],

            get lastAgentId() {
                const agent = this.messages.filter((m) => m.role === 'assistant');
                return agent.length ? agent[agent.length - 1].id : null;
            },

            localId(p) { this.seq += 1; return p + '-local-' + this.seq; },

            push(msg) {
                if (this.messages.some((m) => m.id === msg.id)) return;
                this.messages.push(msg);
            },

            init() {
                (initialMessages || []).forEach((m) => this.push(m));
                this.$nextTick(() => this.scrollDown(false));
            },

            grow(el) {
                el.style.height = 'auto';
                el.style.height = Math.min(el.scrollHeight, 140) + 'px';
            },

            // Phone photos are 3-12 MB: shrink them to 2560px before sending, so uploads are
            // quick on mobile data and big batches don't time out. Anything that can't be
            // read (or isn't a photo) goes as it is.
            async shrink(file) {
                if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || file.size < 1200000) return file;
                try {
                    const url = URL.createObjectURL(file);
                    const img = await new Promise((resolve, reject) => {
                        const i = new Image();
                        i.onload = () => resolve(i);
                        i.onerror = reject;
                        i.src = url;
                    });
                    const max = 2560;
                    const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(img.naturalWidth * scale);
                    canvas.height = Math.round(img.naturalHeight * scale);
                    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                    URL.revokeObjectURL(url);
                    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
                    if (!blob || blob.size >= file.size) return file;
                    const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                    return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
                } catch (e) {
                    return file;
                }
            },

            async addFiles(list) {
                const errors = [];
                this.preparing = true;
                for (const original of Array.from(list || [])) {
                    if (this.pending.length >= this.maxFiles) { errors.push(`Up to ${this.maxFiles} files per message.`); continue; }
                    const f = await this.shrink(original);
                    if (f.size > this.maxBytes) errors.push(`${f.name} is too big (max ${Math.round(this.maxBytes / 1048576)} MB).`);
                    else this.pending.push(f);
                }
                this.preparing = false;
                if (errors.length) alert([...new Set(errors)].join('\n'));
            },

            size(bytes) {
                return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
            },

            useCard(card) {
                this.input = `Use ${card.type} #${card.id} (${card.title})`;
                this.send();
            },

            async undo(card) {
                if (!card.action || card.undoing) return;
                if (!confirm(card.action.label + ': undo this?')) return;
                card.undoing = true;
                try {
                    const res = await fetch(card.action.undo_url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                    const data = await res.json();
                    if (res.ok) card.action.undone = true;
                    else alert(data.error || 'Could not undo that.');
                } catch (e) {
                    alert('Could not undo that. Check your connection and try again.');
                }
                card.undoing = false;
            },

            async send() {
                const text = this.input.trim();
                const files = this.pending.slice();
                if ((!text && !files.length) || this.loading || this.preparing) return;

                this.loading = true;
                this.status = files.length ? 'Sending…' : 'Working on it…';
                const local = {
                    id: this.localId('u'), role: 'user', cards: [],
                    text: text || (files.length === 1 ? '(sent a file)' : `(sent ${files.length} files)`),
                    files: files.map((f) => ({ name: f.name, size: this.size(f.size), is_image: f.type.startsWith('image/') })),
                };
                this.push(local);
                this.input = '';
                this.pending = [];
                this.$nextTick(() => { this.grow(this.$refs.input); this.scrollDown(); });
                this.$refs.input.blur();

                const body = new FormData();
                body.append('message', text);
                if (this.chatId) body.append('chat_id', this.chatId);
                files.forEach((f) => body.append('files[]', f));

                // Uploads can take a while on mobile data; show progress, then "working"
                const xhrDone = new Promise((resolve) => {
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', "{{ route('mobile.agent.send') }}");
                    xhr.setRequestHeader('Accept', 'application/json');
                    xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
                    xhr.timeout = 300000;
                    if (files.length) {
                        xhr.upload.onprogress = (e) => { if (e.lengthComputable) this.status = `Sending… ${Math.round((e.loaded / e.total) * 100)}%`; };
                        xhr.upload.onload = () => { this.status = 'Working on it…'; };
                    }
                    xhr.onload = () => {
                        let data = {};
                        try { data = JSON.parse(xhr.responseText); } catch (e) {}
                        resolve({ ok: xhr.status >= 200 && xhr.status < 300, status: xhr.status, data });
                    };
                    xhr.onerror = () => resolve({ ok: false, status: 0, data: {} });
                    xhr.ontimeout = () => resolve({ ok: false, status: 0, data: {} });
                    xhr.send(body);
                });

                const { ok, status, data } = await xhrDone;
                if (data.chat) this.syncChat(data.chat);

                if (ok) {
                    if (data.sent && data.sent.length) {
                        const mine = this.messages.find((m) => m.id === local.id);
                        if (mine) mine.files = data.sent;
                    }
                    this.push(data.message);
                } else if (status === 422 || status === 429) {
                    // A file too big, or the daily limit: put the message back
                    this.messages = this.messages.filter((m) => m.id !== local.id);
                    this.input = text;
                    this.pending = files;
                    const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
                    this.push({ id: this.localId('a'), role: 'assistant', text: firstError || data.error || 'Something went wrong.', cards: [], is_error: true });
                } else if (status === 0) {
                    // Connection dropped (phone locked, signal lost): the server still finishes and saves the reply
                    this.push({ id: this.localId('a'), role: 'assistant', cards: [], is_error: true, retry: true,
                        text: 'The connection dropped. Your message was probably received and the reply saved; tap Refresh to see it before sending again.' });
                } else {
                    this.push({ id: this.localId('a'), role: 'assistant', text: data.error || 'Something went wrong. Please try again.', cards: [], is_error: true });
                }

                this.loading = false;
                this.$nextTick(() => this.scrollDown());
            },

            // A new chat gets its own address so Refresh (and coming back later) lands on it
            syncChat(chat) {
                const isNew = this.chatId !== chat.id;
                this.chatId = chat.id;
                this.title = chat.title;
                this.archived = chat.archived;
                document.title = chat.title;
                if (isNew) history.replaceState(null, '', chat.url);
            },

            async toggleArchive() {
                if (!this.chatId || this.archiving) return;
                this.archiving = true;
                const action = this.archived ? 'unarchive' : 'archive';
                const res = await fetch(`/m/agent/chats/${this.chatId}/${action}`, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                if (!res.ok) {
                    this.archiving = false;
                    alert('Could not ' + action + ' this chat. Please try again.');
                    return;
                }
                window.location = action === 'archive' ? "{{ route('mobile.agent.index') }}" : `/m/agent/chats/${this.chatId}`;
            },

            scrollDown(smooth = true) {
                const el = this.$refs.bottom;
                if (el) el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'end' });
            },
        };
    }
</script>

</x-mobile-layout>
