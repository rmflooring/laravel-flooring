{{-- New internal message on the phone --}}
<x-mobile-layout title="New message">

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 space-y-1">
            @foreach ($errors->all() as $e)
                <p class="text-sm font-medium text-red-800">{{ $e }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('mobile.messages.store') }}" x-data="newMessage()"
          @submit="if (!to.length) { $event.preventDefault(); warn = 'Pick at least one person.'; } else { sending = true }"
          class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm p-4 space-y-4">
        @csrf
        <a href="{{ route('mobile.messages.index') }}" class="text-xs font-semibold text-blue-600">← Messages</a>

        {{-- To --}}
        <div>
            <label class="block text-xs font-bold uppercase tracking-wide text-gray-400 mb-1.5">To</label>
            <div class="flex flex-wrap gap-1.5 mb-2" x-show="to.length">
                <template x-for="(u, i) in to" :key="u.id">
                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-1 text-sm text-blue-800">
                        <input type="hidden" name="recipients[]" :value="u.id">
                        <span x-text="u.name"></span>
                        <button type="button" @click="to.splice(i, 1)" class="text-blue-500" aria-label="Remove">×</button>
                    </span>
                </template>
            </div>
            <div class="relative">
                <input type="text" x-model="userQ" @input.debounce.250ms="searchUsers()" @focus="searchUsers()" placeholder="Type a name"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-sm">
                <div x-show="users.length" x-cloak @click.outside="users = []"
                     class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-lg">
                    <template x-for="u in users" :key="u.id">
                        <button type="button" @click="addUser(u)" class="block w-full text-left px-4 py-2.5 border-b last:border-b-0 border-gray-100 dark:border-gray-700 text-sm text-gray-900 dark:text-white" x-text="u.name"></button>
                    </template>
                </div>
            </div>
            <p x-show="warn" x-cloak class="mt-1 text-sm" style="color:#b91c1c" x-text="warn"></p>
        </div>

        {{-- Subject --}}
        <div>
            <label class="block text-xs font-bold uppercase tracking-wide text-gray-400 mb-1.5">Subject</label>
            <input type="text" name="subject" required maxlength="255" value="{{ old('subject') }}"
                   class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-sm">
        </div>

        {{-- Job (optional) --}}
        <div>
            <label class="block text-xs font-bold uppercase tracking-wide text-gray-400 mb-1.5">About a job <span class="normal-case font-normal">(optional)</span></label>
            <input type="hidden" name="threadable_type" :value="job ? job.type : ''">
            <input type="hidden" name="threadable_id" :value="job ? job.id : ''">
            <div x-show="job" x-cloak class="flex items-center justify-between gap-2 rounded-lg bg-indigo-50 px-3 py-2">
                <span class="text-sm text-indigo-800" x-text="job ? job.label : ''"></span>
                <button type="button" @click="job = null" class="text-xs font-semibold text-indigo-600">Remove</button>
            </div>
            <div class="relative" x-show="!job">
                <input type="text" x-model="jobQ" @input.debounce.300ms="searchJobs()" placeholder="Job number or customer"
                       class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-sm">
                <div x-show="jobs.length" x-cloak @click.outside="jobs = []"
                     class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-lg">
                    <template x-for="j in jobs" :key="j.type + j.id">
                        <button type="button" @click="job = j; jobs = []; jobQ = ''" class="block w-full text-left px-4 py-2.5 border-b last:border-b-0 border-gray-100 dark:border-gray-700 text-sm text-gray-900 dark:text-white" x-text="j.label"></button>
                    </template>
                </div>
            </div>
        </div>

        {{-- Message --}}
        <div>
            <label class="block text-xs font-bold uppercase tracking-wide text-gray-400 mb-1.5">Message</label>
            <textarea name="body" required rows="6" maxlength="10000"
                      class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-sm">{{ old('body') }}</textarea>
        </div>

        <button type="submit" :disabled="sending" :style="sending ? 'opacity:.5' : ''"
                class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-white bg-blue-600 rounded-xl hover:bg-blue-700 shadow-sm">
            Send
        </button>
    </form>

    <script>
        function newMessage() {
            return {
                to: @json($to ? [['id' => $to->id, 'name' => $to->name]] : []),
                userQ: '', users: [], warn: '', sending: false,
                job: null, jobQ: '', jobs: [],
                async searchUsers() {
                    const r = await fetch(@json(route('mobile.messages.api.users')) + '?q=' + encodeURIComponent(this.userQ), { headers: { Accept: 'application/json' } });
                    const list = r.ok ? await r.json() : [];
                    this.users = list.filter(u => !this.to.some(t => t.id === u.id));
                },
                addUser(u) { this.to.push(u); this.users = []; this.userQ = ''; this.warn = ''; },
                async searchJobs() {
                    if (this.jobQ.trim().length < 2) { this.jobs = []; return; }
                    const r = await fetch(@json(route('mobile.messages.api.jobs')) + '?q=' + encodeURIComponent(this.jobQ), { headers: { Accept: 'application/json' } });
                    this.jobs = r.ok ? await r.json() : [];
                },
            };
        }
    </script>
</x-mobile-layout>
