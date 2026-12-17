{{-- One internal message conversation on the phone --}}
<x-mobile-layout :title="$thread->subject ?: 'Message'">

    <div class="rounded-xl border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700 shadow-sm px-4 py-3">
        <a href="{{ route('mobile.messages.index') }}" class="text-xs font-semibold text-blue-600">← Messages</a>
        <h1 class="mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ $thread->subject ?: '(no subject)' }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">With {{ $thread->participants->where('id', '<>', auth()->id())->pluck('name')->implode(', ') ?: 'just you' }}</p>
        @if ($thread->context_label)
            <div class="mt-1.5">@include('mobile.messages._context', ['thread' => $thread])</div>
        @endif
    </div>

    <div class="space-y-3" style="padding-bottom:150px">
        @foreach ($thread->messages as $message)
            @php $isMine = $message->sender_id === auth()->id(); @endphp
            <div class="flex {{ $isMine ? 'justify-end' : 'justify-start' }}">
                <div style="max-width:85%">
                    <div class="rounded-2xl px-4 py-2.5 shadow-sm {{ $isMine ? 'bg-blue-600 text-white' : 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-100' }}">
                        <p class="whitespace-pre-wrap text-sm" style="overflow-wrap:anywhere">{{ $message->body }}</p>
                    </div>
                    <p class="mt-1 text-xs text-gray-400 {{ $isMine ? 'text-right' : '' }}">
                        {{ $isMine ? 'You' : $message->sender?->name }} · {{ $message->created_at->diffForHumans() }}
                    </p>
                </div>
            </div>
        @endforeach
        <div id="latest"></div>
    </div>

    {{-- Reply, pinned to the bottom --}}
    <form method="POST" action="{{ route('mobile.messages.reply', $thread) }}"
          class="fixed left-0 right-0 bottom-0 z-10 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 pt-2"
          style="padding-bottom:calc(env(safe-area-inset-bottom) + 8px)"
          x-data="{ sending: false }" @submit="sending = true">
        @csrf
        <div class="flex items-end gap-2 max-w-lg mx-auto">
            <textarea name="body" required rows="2" placeholder="Reply…"
                      class="flex-1 resize-none rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-white text-sm"></textarea>
            <button type="submit" :disabled="sending" :style="sending ? 'opacity:.5' : ''"
                    class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white">Send</button>
        </div>
    </form>

    <script>document.addEventListener('DOMContentLoaded', () => document.getElementById('latest')?.scrollIntoView());</script>
</x-mobile-layout>
