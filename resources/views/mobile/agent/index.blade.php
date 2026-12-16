{{-- resources/views/mobile/agent/index.blade.php — the Agent on the phone: chat list --}}
<x-mobile-layout title="Agent">

    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 px-4 py-3 shadow-sm">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('mobile.home') }}" class="inline-flex items-center gap-1 text-sm font-medium text-blue-600 dark:text-blue-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Home
            </a>
            <p class="text-sm font-semibold text-gray-900 dark:text-white">Agent</p>
            <span class="w-12"></span>
        </div>
    </div>

    <a href="{{ route('mobile.agent.create') }}"
       class="flex items-center justify-center gap-2 w-full rounded-2xl bg-blue-700 px-4 py-3.5 text-sm font-semibold text-white shadow-sm active:bg-blue-800">
        <span class="text-lg leading-none">+</span> New chat
    </a>

    <p class="px-1 text-xs text-gray-500 dark:text-gray-400">
        Look up jobs, create customers and jobs, book measures, attach photos, add notes or start an estimate.
        Same chats as the Agent page on the computer.
    </p>

    <div class="flex text-xs font-medium rounded-xl bg-gray-200 dark:bg-gray-700 p-1">
        <a href="{{ route('mobile.agent.index') }}"
           class="flex-1 text-center rounded-lg py-1.5 {{ $showArchived ? 'text-gray-500 dark:text-gray-400' : 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white' }}">Chats</a>
        <a href="{{ route('mobile.agent.index', ['archived' => 1]) }}"
           class="flex-1 text-center rounded-lg py-1.5 {{ $showArchived ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">Archived</a>
    </div>

    <div class="space-y-2">
        @forelse ($chats as $c)
            <a href="{{ $c['url'] }}"
               class="flex items-center gap-3 bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 px-4 py-3 shadow-sm active:bg-gray-50">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ $c['title'] }}</p>
                    <p class="text-xs text-gray-400">{{ $c['updated'] }}</p>
                </div>
                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
        @empty
            <p class="text-center text-sm text-gray-400 py-6">{{ $showArchived ? 'No archived chats.' : 'No chats yet.' }}</p>
        @endforelse
    </div>

</x-mobile-layout>
