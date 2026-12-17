{{-- Internal messages inbox on the phone (same threads as /pages/messages) --}}
<x-mobile-layout title="Messages">

    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3">
            <span class="text-sm font-medium text-green-800">{{ session('success') }}</span>
        </div>
    @endif

    <a href="{{ route('mobile.messages.create') }}"
       class="flex items-center justify-center w-full gap-2 px-6 py-3.5 text-base font-semibold text-white bg-blue-600 rounded-xl hover:bg-blue-700 shadow-sm">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
        New message
    </a>

    @forelse ($threads as $thread)
        @php
            $unread = $thread->unreadCountFor(auth()->id());
            $last   = $thread->latestMessage;
            $others = $thread->participants->where('id', '<>', auth()->id())->pluck('name');
        @endphp
        <a href="{{ route('mobile.messages.show', $thread) }}"
           class="block rounded-xl border bg-white dark:bg-gray-800 shadow-sm px-4 py-3 active:bg-gray-50 {{ $unread ? 'border-blue-300' : 'border-gray-200 dark:border-gray-700' }}">
            <div class="flex items-start justify-between gap-3">
                <p class="min-w-0 text-sm {{ $unread ? 'font-bold' : 'font-semibold' }} text-gray-900 dark:text-white truncate">{{ $thread->subject ?: '(no subject)' }}</p>
                <div class="flex items-center gap-2 shrink-0">
                    <span class="text-xs text-gray-400">{{ ($last?->created_at ?? $thread->created_at)->diffForHumans(null, true, true) }}</span>
                    @if ($unread)
                        <span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" style="background:#2563eb">{{ $unread }}</span>
                    @endif
                </div>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">With {{ $others->implode(', ') ?: 'just you' }}</p>
            @if ($last)
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300 truncate">
                    <span class="text-gray-400">{{ $last->sender_id === auth()->id() ? 'You' : ($last->sender?->name ? explode(' ', $last->sender->name)[0] : '') }}:</span>
                    {{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $last->body), 90) }}
                </p>
            @endif
            @if ($thread->context_label)
                <div class="mt-1.5">@include('mobile.messages._context', ['thread' => $thread, 'link' => false])</div>
            @endif
        </a>
    @empty
        <div class="text-center py-10 text-gray-400 dark:text-gray-500">
            <p class="text-sm">No messages yet.</p>
        </div>
    @endforelse

</x-mobile-layout>
