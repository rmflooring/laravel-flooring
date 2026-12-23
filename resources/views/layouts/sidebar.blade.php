@php
    use App\Support\Roles;

    $user = auth()->user();

    // Role-based (still fine to keep)
    $isAdminRole = auth()->check() && $user->hasRole(Roles::ADMIN);

    // Permission-based (more resilient)
    $canManageUsers  = auth()->check() && $user->can('manage users');
    $canManageRoles  = auth()->check() && $user->can('manage roles');
    $canEditSettings = auth()->check() && $user->can('edit settings');
    $canViewReports  = auth()->check() && $user->hasAnyPermission([
        'view reports', 'view sales report', 'view invoices report',
        'view revenue report', 'view purchase orders report', 'view aging estimates report',
    ]);

    // Treat as "admin nav" if they have core admin permissions OR admin role
    $showAdminNav = $isAdminRole || $canManageUsers || $canManageRoles || $canEditSettings || $canViewReports;
@endphp

<div class="flex">
    <aside id="app-sidebar"
    class="fixed left-0 top-0 z-40 h-screen -translate-x-full border-r border-gray-200 bg-white transition-transform transition-all duration-200 sm:translate-x-0 dark:border-gray-700 dark:bg-gray-900"
    aria-label="Sidebar">
        <div class="relative h-full px-3 py-4 flex flex-col">
			<!-- Desktop: collapse sidebar (inside sidebar) -->
<button
    type="button"
    id="sidebar-collapse-btn"
    class="hidden sm:inline-flex absolute top-3 right-3 items-center rounded-lg p-2 text-sm text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-800 dark:focus:ring-gray-600"
>
    <span class="sr-only">Collapse sidebar</span>
    <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
        <path stroke="currentColor" stroke-linecap="round" stroke-width="2" d="M9 18l6-6-6-6"/>
    </svg>
</button>


            <!-- Logo -->
            <a href="{{ route('dashboard') }}" class="mb-6 flex items-center space-x-3 rtl:space-x-reverse flex-shrink-0">
                <x-application-logo class="block h-8 w-auto fill-current text-gray-800 dark:text-white" />
                <span class="sidebar-label self-center whitespace-nowrap text-lg font-semibold text-gray-900 dark:text-white">
                    {{ config('app.name', 'Floor Manager') }}
                </span>
            </a>

            <ul class="space-y-1 font-medium flex-1 overflow-y-auto min-h-0">

                {{-- MAIN --}}
                <li class="px-2 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 sidebar-label">
                    Main
                </li>

                {{-- Dashboard --}}
                <li>
                    <a href="{{ route('dashboard') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 22 21">
                            <path d="M16.975 11H10V4.025a1 1 0 0 1 1.066-.998 8.5 8.5 0 1 1 5.91 7.973Z"/>
                            <path d="M9 18.975V11H1.025A1 1 0 0 1 .027 9.934 8.5 8.5 0 0 1 9 1.026a1 1 0 0 1 1 .999V9H18.975a1 1 0 0 1 .999 1A8.5 8.5 0 0 1 10 19.973a1 1 0 0 1-1-.998Z"/>
                        </svg>
                        <span class="sidebar-label">Dashboard</span>
                    </a>
                </li>

                {{-- Time clock (only for employees an admin has set to track time) --}}
                @php
                    $sbClock    = app(\App\Services\TimeClockService::class);
                    $sbEmployee = $sbClock->employeeFor(auth()->user());
                    $sbOpen     = $sbEmployee ? $sbClock->openEntry($sbEmployee) : null;
                @endphp
                @if ($sbEmployee)
                    <li>
                        <div class="flex items-center gap-2 rounded-lg px-3 py-2">
                            <a href="{{ route('pages.time-clock.my-hours') }}" class="flex items-center gap-3 flex-1 min-w-0 text-gray-700 hover:text-gray-900 dark:text-gray-200" title="My hours">
                                <svg class="h-5 w-5 flex-shrink-0" style="color:{{ $sbOpen ? '#16a34a' : '#6b7280' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                                </svg>
                                <span class="sidebar-label text-sm truncate">
                                    {{ $sbOpen ? 'In since ' . $sbOpen->clock_in_at->format('g:i A') : 'My Hours' }}
                                </span>
                            </a>
                            <form method="POST" action="{{ route($sbOpen ? 'pages.time-clock.out' : 'pages.time-clock.in') }}" class="sidebar-label" onsubmit="this.querySelector('button').disabled = true">
                                @csrf
                                <button type="submit" class="rounded-md px-2 py-1 text-xs font-bold text-white whitespace-nowrap" style="background:{{ $sbOpen ? '#dc2626' : '#16a34a' }};">
                                    {{ $sbOpen ? 'Clock Out' : 'Clock In' }}
                                </button>
                            </form>
                        </div>
                    </li>
                @endif

                {{-- Calendar --}}
                <li>
                    <a href="{{ route('pages.calendar.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M5 4a1 1 0 0 0-2 0v1H2a2 2 0 0 0-2 2v2h20V7a2 2 0 0 0-2-2h-1V4a1 1 0 1 0-2 0v1H5V4Z"/>
                            <path d="M20 11H0v7a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-7Z"/>
                        </svg>
                        <span class="sidebar-label">Calendar</span>
                    </a>
                </li>

                {{-- Messages --}}
                <li>
                    <a href="{{ route('pages.messages.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.messages.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.068.157 2.148.279 3.238.364.466.037.893.281 1.153.671L12 21l2.652-3.978c.26-.39.687-.634 1.153-.671 1.09-.085 2.17-.207 3.238-.364 1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Messages</span>
                        <span id="sidebar-msg-badge" class="sidebar-label hidden rounded-full bg-blue-600 px-2 py-0.5 text-xs font-semibold text-white"></span>
                    </a>
                </li>

                {{-- Agent --}}
                @if (auth()->user() && app(\App\Services\Agent\AgentAccessGate::class)->can(auth()->user(), 'look_up'))
                <li>
                    <a href="{{ route('pages.agent.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.agent.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 0 0 2.25-2.25V6.75a2.25 2.25 0 0 0-2.25-2.25H6.75A2.25 2.25 0 0 0 4.5 6.75v10.5a2.25 2.25 0 0 0 2.25 2.25Zm.75-12h9v9h-9v-9Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Agent</span>
                    </a>
                </li>
                @endif

                {{-- Knowledge Assistant --}}
                <li>
                    <a href="{{ route('pages.knowledge-chat.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.knowledge-chat.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Knowledge Assistant</span>
                    </a>
                </li>

                {{-- SMS Inbox --}}
                @can('view sms inbox')
                <li>
                    <a href="{{ route('pages.sms.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.sms.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">SMS Inbox</span>
                        <span id="sidebar-sms-badge" class="sidebar-label hidden rounded-full bg-blue-600 px-2 py-0.5 text-xs font-semibold text-white"></span>
                    </a>
                </li>
                @endcan

                {{-- Leads --}}
                @can('view leads')
                <li>
                    @php $pendingLeadsCount = \App\Models\IncomingLead::where('status', 'pending')->count(); @endphp
                    <a href="{{ route('pages.leads.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.leads.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3M-1.5 9A9 9 0 1 1 18 9M3 10.5a6.75 6.75 0 1 0 13.5 0 6.75 6.75 0 0 0-13.5 0Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Leads</span>
                        @if ($pendingLeadsCount > 0)
                            <span class="sidebar-label inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300">
                                {{ $pendingLeadsCount }}
                            </span>
                        @endif
                    </a>
                </li>
                @endcan

                {{-- Review Requests --}}
                @can('view reviews')
                <li>
                    @php $needsFollowupReviewsCount = \App\Models\ReviewRequest::whereNotNull('submitted_at')->where('rating', '<=', 3)->count(); @endphp
                    <a href="{{ route('pages.review-requests.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.review-requests.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.563.563 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Review Requests</span>
                        @if ($needsFollowupReviewsCount > 0)
                            <span class="sidebar-label inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 text-xs font-semibold rounded-full bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300">
                                {{ $needsFollowupReviewsCount }}
                            </span>
                        @endif
                    </a>
                </li>
                @endcan

                {{-- Opportunities --}}
                <li>
                    <a href="{{ route('pages.opportunities.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 18 20">
                            <path d="M1 18h16a1 1 0 0 0 1-1v-6H0v6a1 1 0 0 0 1 1Z"/>
                            <path d="M0 9h18V7a2 2 0 0 0-2-2h-3V4a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v1H2a2 2 0 0 0-2 2v2Z"/>
                        </svg>
                        <span class="sidebar-label">Opportunities</span>
                    </a>
                </li>

                {{-- RFMs --}}
                <li>
                    <a href="{{ route('pages.rfms.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 20.25H5.25A2.25 2.25 0 0 1 3 18V6a2.25 2.25 0 0 1 2.25-2.25H15a2.25 2.25 0 0 1 2.25 2.25v3M13.5 9l3 3m0 0-3 3m3-3H9"/>
                        </svg>
                        <span class="sidebar-label">RFMs</span>
                    </a>
                </li>

                {{-- Showroom Visits --}}
                @can('view showroom visits')
                @php $showroomChangeRequests = \App\Models\ShowroomVisit::where('status', 'change_requested')->count(); @endphp
                <li>
                    <a href="{{ route('pages.showroom-visits.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Showroom Visits</span>
                        @if ($showroomChangeRequests > 0)
                            <span class="sidebar-label inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 text-xs font-semibold rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300"
                                  title="Customers asking to change their visit">
                                {{ $showroomChangeRequests }}
                            </span>
                        @endif
                    </a>
                </li>
                @endcan

                {{-- Estimates --}}
                <li>
                    <a href="{{ route('pages.estimates.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 18 20">
                            <path d="M5 1a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V6.414A2 2 0 0 0 14.414 5L11 1.586A2 2 0 0 0 9.586 1H5Z"/>
                        </svg>
                        <span class="sidebar-label">Estimates</span>
                    </a>
                </li>

			    {{-- Sales --}}
                <li x-data="{ open: {{ request()->routeIs('pages.sales.*') || request()->routeIs('pages.quick-sales.*') || request()->routeIs('pages.quick-returns.*') || request()->routeIs('pages.web-orders.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 text-left">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400"
                             xmlns="http://www.w3.org/2000/svg"
                             fill="none"
                             viewBox="0 0 24 24"
                             stroke="currentColor"
                             stroke-width="1.5">
                            <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"/>
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M12 8c-1.657 0-3 1.12-3 2.5S10.343 13 12 13s3 1.12 3 2.5S13.657 18 12 18m0-10v10" />
                        </svg>
                        <span class="sidebar-label flex-1">Sales</span>
                        <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <ul x-show="open" x-cloak class="mt-1 ml-8 space-y-1">
                        <li>
                            <a href="{{ route('pages.sales.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.sales.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                All Sales
                            </a>
                        </li>
                        @can('view sales')
                        @php $openWebOrders = \App\Models\Sale::where('channel', 'web')->whereIn('web_status', ['new', 'confirmed', 'ready'])->count(); @endphp
                        <li>
                            <a href="{{ route('pages.web-orders.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.web-orders.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Web Orders
                                @if ($openWebOrders)
                                    <span class="ml-auto inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full text-xs font-semibold" style="background:#f97316;color:#fff">{{ $openWebOrders }}</span>
                                @endif
                            </a>
                        </li>
                        @endcan
                        @can('create sales')
                        <li>
                            <a href="{{ route('pages.quick-sales.create') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.quick-sales.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Quick Sale
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('pages.quick-returns.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.quick-returns.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Quick Returns
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>

                {{-- Accounts Receivable --}}
                @can('view invoices')
                <li x-data="{ open: {{ request()->routeIs('pages.ar.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 text-left">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                        </svg>
                        <span class="sidebar-label flex-1">Accounts Receivable</span>
                        <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <ul x-show="open" x-cloak class="mt-1 ml-8 space-y-1">
                        <li>
                            <a href="{{ route('pages.ar.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.ar.index') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Invoices / Receivables
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('pages.ar.aging') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.ar.aging') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                AR Aging
                            </a>
                        </li>
                    </ul>
                </li>
                @endcan

                {{-- Samples --}}
                @can('view samples')
                <li>
                    <a href="{{ route('pages.samples.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L9.568 3Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z"/>
                        </svg>
                        <span class="sidebar-label">Samples</span>
                    </a>
                </li>
                @endcan

                @can('manage signing requests')
                @if (Route::has('admin.signing-requests.index'))
                <li>
                    <a href="{{ route('admin.signing-requests.index') }}"
                       class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.signing-requests.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/>
                        </svg>
                        <span class="sidebar-label">Signing Requests</span>
                    </a>
                </li>
                @endif
                @endcan

                {{-- Customers accordion --}}
                <li x-data="{ open: false }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <div class="flex items-center gap-3">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 19">
                                <path d="M10 0a5 5 0 1 1 0 10A5 5 0 0 1 10 0Z"/>
                                <path d="M0 19a10 10 0 0 1 20 0H0Z"/>
                            </svg>
                            <span class="sidebar-label">Customers</span>
                        </div>
                        <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                    <ul x-show="open" class="mt-1 space-y-1 pl-10">
                        <li>
                            <a href="{{ route('admin.customers.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Customers
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('admin.project_managers.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Project Managers
                            </a>
                        </li>
                    </ul>
                </li>

                {{-- Vendors accordion --}}
                <li x-data="{ open: false }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <div class="flex items-center gap-3">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M6 2a2 2 0 0 0-2 2v14h12V4a2 2 0 0 0-2-2H6Z"/>
                                <path d="M2 6H1a1 1 0 0 0-1 1v11a2 2 0 0 0 2 2h2V6H2Z"/>
                                <path d="M18 6h1a1 1 0 0 1 1 1v11a2 2 0 0 1-2 2h-2V6h2Z"/>
                            </svg>
                            <span class="sidebar-label">Vendors</span>
                        </div>
                        <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                    <ul x-show="open" class="mt-1 space-y-1 pl-10">
                        <li>
                            <a href="{{ route('admin.vendors.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Vendors
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('admin.installers.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Installers
                            </a>
                        </li>
						<li>
                            <a href="{{ route('admin.vendor_reps.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Vendor Reps
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('pages.purchase-orders.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Purchase Orders
                            </a>
                        </li>
                    </ul>
                </li>

                {{-- Products accordion --}}
                <li x-data="{ open: false }">
                    <div class="flex items-center">
                        <a href="{{ route('admin.products.index') }}"
                           class="sidebar-link flex flex-1 items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M10 0 0 5l10 5 10-5L10 0Z"/>
                                <path d="M0 7l10 5 10-5v8l-10 5L0 15V7Z"/>
                            </svg>
                            <span class="sidebar-label">Products</span>
                        </a>
                        <button @click="open = !open"
                                class="sidebar-label p-2 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-gray-800">
                            <svg :class="open ? 'rotate-90' : ''" class="h-4 w-4 flex-shrink-0 transition-transform" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                    <ul x-show="open" class="mt-1 space-y-1 pl-10">
                        <li>
                            <a href="{{ route('admin.product_types.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Product Types
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('admin.product_lines.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Product Lines
                            </a>
                        </li>
                    </ul>
                </li>

                {{-- Labour accordion --}}
                <li x-data="{ open: false }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                        <div class="flex items-center gap-3">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M6 2a2 2 0 0 0-2 2v2H2a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h6v-6a2 2 0 0 1 2-2h6V8a2 2 0 0 0-2-2h-2V4a2 2 0 0 0-2-2H6Z"/>
                                <path d="M20 14h-6a1 1 0 0 0-1 1v5h6a2 2 0 0 0 2-2v-3a1 1 0 0 0-1-1Z"/>
                            </svg>
                            <span class="sidebar-label">Labour</span>
                        </div>
                        <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                    <ul x-show="open" class="mt-1 space-y-1 pl-10">
                        <li>
                            <a href="{{ route('admin.labour_types.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Labour Types
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('admin.labour_items.index') }}"
                               class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                Labour Items
                            </a>
                        </li>
                    </ul>
                </li>

                {{-- Freight --}}
                <li>
                    <a href="{{ route('admin.freight_items.index') }}"
					   class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
					<svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400"
						 xmlns="http://www.w3.org/2000/svg"
						 fill="none"
						 viewBox="0 0 24 24"
						 stroke="currentColor"
						 stroke-width="1.5">
						<path stroke-linecap="round"
							  stroke-linejoin="round"
							  d="M3 7.5h11.25M3 12h11.25m-11.25 4.5h11.25M16.5 8.25h2.25l2.25 2.25v4.5h-4.5M6.75 17.25a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z"/>
					</svg>
					<span class="sidebar-label">Freight</span>
				</a>
                </li>

                {{-- Inventory --}}
                <li x-data="{ open: {{ request()->routeIs('pages.inventory.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 text-left">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        <span class="sidebar-label flex-1">Inventory</span>
                        <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <ul x-show="open" x-cloak class="mt-1 ml-8 space-y-1">
                        <li>
                            <a href="{{ route('pages.inventory.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.inventory.index') || request()->routeIs('pages.inventory.show') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Records
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('pages.inventory.summary') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.inventory.summary') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Stock Summary
                            </a>
                        </li>
                        @can('view rfcs')
                        <li>
                            <a href="{{ route('pages.inventory.rfc.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.inventory.rfc.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                RFC
                            </a>
                        </li>
                        @endcan
                        @can('view rtvs')
                        <li>
                            <a href="{{ route('pages.inventory.rtv.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.inventory.rtv.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                RTV
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>

                {{-- Warehouse --}}
                @can('view pick tickets')
                <li x-data="{ open: {{ request()->routeIs('pages.warehouse.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link flex w-full items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 text-left">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z" />
                        </svg>
                        <span class="sidebar-label flex-1">Warehouse</span>
                        <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <ul x-show="open" x-cloak class="mt-1 ml-8 space-y-1">
                        <li>
                            <a href="{{ route('pages.warehouse.pick-tickets.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.warehouse.pick-tickets.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Pick Tickets
                            </a>
                        </li>
                        @can('view purchase orders')
                        <li>
                            <a href="{{ route('pages.warehouse.pickups.index') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.warehouse.pickups.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Pickups &amp; Deliveries
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('pages.warehouse.receive') }}"
                               class="sidebar-link flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('pages.warehouse.receive') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                Receive Inventory
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcan


                {{-- ADMIN --}}
                @if ($showAdminNav)
                    <li class="mt-4 px-2 pt-4 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 sidebar-label border-t border-gray-200 dark:border-gray-700">
                        Admin
                    </li>

                    {{-- Admin Settings --}}
                    @if ($canEditSettings)
                        <li>
                            <a href="{{ route('admin.settings') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M11.983 1.5a1 1 0 0 0-1.966 0l-.216 1.46a6.99 6.99 0 0 0-1.43.59L7.08 2.8a1 1 0 0 0-1.39 1.39l.75 1.29a6.99 6.99 0 0 0-.59 1.43L4.39 7.12a1 1 0 0 0 0 1.966l1.46.216c.12.5.32.98.59 1.43l-.75 1.29a1 1 0 0 0 1.39 1.39l1.29-.75c.45.27.93.47 1.43.59l.216 1.46a1 1 0 0 0 1.966 0l.216-1.46c.5-.12.98-.32 1.43-.59l1.29.75a1 1 0 0 0 1.39-1.39l-.75-1.29c.27-.45.47-.93.59-1.43l1.46-.216a1 1 0 0 0 0-1.966l-1.46-.216a6.99 6.99 0 0 0-.59-1.43l.75-1.29a1 1 0 0 0-1.39-1.39l-1.29.75a6.99 6.99 0 0 0-1.43-.59L11.983 1.5Z"/>
                                    <path d="M10 13a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z"/>
                                </svg>
                                <span class="sidebar-label">Admin Settings</span>
                            </a>
                        </li>
                    @endif

                    {{-- Agent Tasks --}}
                    @if ($isAdminRole && Route::has('admin.agent.tasks.index'))
                        <li>
                            <a href="{{ route('admin.agent.tasks.index') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.agent.tasks.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z"/>
                                </svg>
                                <span class="sidebar-label">Agent Tasks</span>
                            </a>
                        </li>
                    @endif

                    {{-- Agent activity & usage --}}
                    @if ($isAdminRole && Route::has('admin.agent.activity'))
                        <li>
                            <a href="{{ route('admin.agent.activity') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.agent.activity', 'admin.agent.usage') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/>
                                </svg>
                                <span class="sidebar-label">Agent Activity</span>
                            </a>
                        </li>
                    @endif

                    {{-- People accordion --}}
                    <li x-data="{ open: false }">
                        <button @click="open = !open"
                                class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <div class="flex items-center gap-3">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M10 0a4 4 0 1 1 0 8 4 4 0 0 1 0-8Z"/>
                                    <path d="M2 20a8 8 0 0 1 16 0H2Z"/>
                                </svg>
                                <span class="sidebar-label">People</span>
                            </div>
                            <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                        <ul x-show="open" class="mt-1 space-y-1 pl-10">
                            @if ($canManageUsers)
                                <li>
                                    <a href="{{ route('admin.users.index') }}"
                                       class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                        Users
                                    </a>
                                </li>
                            @endif
                            <li>
                                <a href="{{ route('admin.employees.index') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Employees
                                </a>
                            </li>
                            @role('admin')
                                <li>
                                    <a href="{{ route('admin.time-tracking.index') }}"
                                       class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                        Time Tracking
                                    </a>
                                </li>
                            @endrole
                            <li>
                                <a href="{{ url('/admin/project-managers') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Project Managers
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/admin/vendor-reps') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Vendor Reps
                                </a>
                            </li>
                        </ul>
                    </li>

                    {{-- Manage Roles --}}
                    @if ($canManageRoles)
                        <li>
                            <a href="{{ route('admin.roles.index') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M4 3a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V3Z"/>
                                </svg>
                                <span class="sidebar-label">Manage Roles</span>
                            </a>
                        </li>
                    @endif

                    {{-- Unit Measures --}}
                    <li>
                        <a href="{{ route('admin.unit_measures.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M4 3a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V3Z"/>
                            </svg>
                            <span class="sidebar-label">Unit Measures</span>
                        </a>
                    </li>

                    {{-- Reports --}}
                    @if ($canViewReports || $isAdminRole)
                        <li>
                            <a href="{{ route('admin.reports.index') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.reports.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/>
                                </svg>
                                <span class="sidebar-label">Reports</span>
                            </a>
                        </li>
                    @endif

                    {{-- Payments Received --}}
                    <li>
                        <a href="{{ route('admin.payments.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.payments.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                            </svg>
                            <span class="sidebar-label">Payments Received</span>
                        </a>
                    </li>

                    {{-- Audit Log --}}
                    <li>
                        <a href="{{ route('admin.audits.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800 {{ request()->routeIs('admin.audits.*') ? 'bg-gray-100 font-medium dark:bg-gray-800' : '' }}">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/>
                            </svg>
                            <span class="sidebar-label">Audit Log</span>
                        </a>
                    </li>

                    {{-- Document Templates --}}
                    <li>
                        <a href="{{ route('admin.document-templates.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/>
                            </svg>
                            <span class="sidebar-label">Document Templates</span>
                        </a>
                    </li>

                    {{-- Payment Terms --}}
                    <li>
                        <a href="{{ route('admin.payment-terms.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 8h8M8 12h8M8 16h4M4 4h16a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z"/>
                            </svg>
                            <span class="sidebar-label">Payment Terms</span>
                        </a>
                    </li>

                    {{-- Conditions --}}
                    <li>
                        <a href="{{ route('admin.conditions.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z"/>
                            </svg>
                            <span class="sidebar-label">Conditions</span>
                        </a>
                    </li>

                    {{-- Document Labels --}}
                    <li>
                        <a href="{{ route('admin.opportunity_document_labels.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h10M7 11h10M7 15h4m-7 5h14a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1Z"/>
                            </svg>
                            <span class="sidebar-label">Document Labels</span>
                        </a>
                    </li>

                    {{-- Document Tags --}}
                    <li>
                        <a href="{{ route('admin.opportunity_document_tags.index') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.807 2.607.267a18.106 18.106 0 005.407-5.407c.54-.827.432-1.908-.267-2.607L11.16 3.66A2.25 2.25 0 009.568 3z M6.75 6.75h.008v.008H6.75V6.75z"/>
                            </svg>
                            <span class="sidebar-label">Document Tags</span>
                        </a>
                    </li>

                    {{-- Storage Settings --}}
                    <li>
                        <a href="{{ route('admin.settings.storage') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.25 14.25h13.5m-13.5 0a3 3 0 01-3-3m3 3a3 3 0 100 6h13.5a3 3 0 100-6m-16.5-3a3 3 0 013-3h13.5a3 3 0 013 3m-19.5 0a4.5 4.5 0 01.9-2.7L5.737 5.1a3.375 3.375 0 012.7-1.35h7.126c1.062 0 2.062.5 2.7 1.35l2.587 3.45a4.5 4.5 0 01.9 2.7m0 0a3 3 0 01-3 3m0 3h.008v.008h-.008v-.008zm0-6h.008v.008h-.008v-.008zm-3 6h.008v.008h-.008v-.008zm0-6h.008v.008h-.008v-.008z"/>
                            </svg>
                            <span class="sidebar-label">Storage Settings</span>
                        </a>
                    </li>

                    {{-- Label Printer --}}
                    <li>
                        <a href="{{ route('admin.settings.label-printer') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                            </svg>
                            <span class="sidebar-label">Label Printer</span>
                        </a>
                    </li>

                    {{-- Calendar Settings --}}
                    @if (Route::has('admin.calendar.settings'))
                        <li>
                            <a href="{{ route('admin.calendar.settings') }}"
                               class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M5 4a1 1 0 0 0-2 0v1H2a2 2 0 0 0-2 2v2h20V7a2 2 0 0 0-2-2h-1V4a1 1 0 1 0-2 0v1H5V4Z"/>
                                    <path d="M20 11H0v7a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-7Z"/>
                                </svg>
                                <span class="sidebar-label">Calendar Settings</span>
                            </a>
                        </li>
                    @endif

                    {{-- QuickBooks Online --}}
                    <li>
                        <a href="{{ route('admin.settings.quickbooks') }}"
                           class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                            </svg>
                            <span class="sidebar-label">QuickBooks Online</span>
                        </a>
                    </li>

                    {{-- Accounts Payable accordion --}}
                    @can('view bills')
                    <li x-data="{ open: false }">
                        <button @click="open = !open"
                                class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <div class="flex items-center gap-3">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"/>
                                </svg>
                                <span class="sidebar-label">Accounts Payable</span>
                            </div>
                            <svg class="h-4 w-4 flex-shrink-0 transition-transform duration-200" :class="open ? 'rotate-90' : ''" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/>
                            </svg>
                        </button>
                        <ul x-show="open" class="ml-8 mt-1 space-y-1">
                            <li>
                                <a href="{{ route('admin.bills.index') }}"
                                   class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                    <span class="sidebar-label">Bills / Payables</span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('admin.bills.aging') }}"
                                   class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                    <span class="sidebar-label">AP Aging</span>
                                </a>
                            </li>
                            @can('view vendor credits')
                            <li>
                                <a href="{{ route('admin.vendor-credits.index') }}"
                                   class="sidebar-link flex items-center gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                                    <span class="sidebar-label">Vendor Credits</span>
                                </a>
                            </li>
                            @endcan
                        </ul>
                    </li>
                    @endcan

                    {{-- Chart of Accounts accordion --}}
                    <li x-data="{ open: false }">
                        <button @click="open = !open"
                                class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <div class="flex items-center gap-3">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M10 0 0 5l10 5 10-5L10 0Z"/>
                                    <path d="M0 7l10 5 10-5v8l-10 5L0 15V7Z"/>
                                </svg>
                                <span class="sidebar-label">Chart of Accounts</span>
                            </div>
                            <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                        <ul x-show="open" class="mt-1 space-y-1 pl-10">
                            <li>
                                <a href="{{ route('admin.account_types.index') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Account Types
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('admin.detail_types.index') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Detail Types
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('admin.gl_accounts.index') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    GL Accounts
                                </a>
                            </li>
                        </ul>
                    </li>

                    {{-- Tax Management accordion --}}
                    <li x-data="{ open: false }">
                        <button @click="open = !open"
                                class="sidebar-link flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-gray-700 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
                            <div class="flex items-center gap-3">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-500 dark:text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M3 3a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3Z"/>
                                    <path d="M6 6h8M6 10h8M6 14h5" stroke="currentColor" stroke-width="2" fill="none"/>
                                </svg>
                                <span class="sidebar-label">Tax Management</span>
                            </div>
                            <svg :class="open ? 'rotate-90' : ''" class="sidebar-label h-4 w-4 flex-shrink-0 text-gray-500 transition-transform dark:text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                        <ul x-show="open" class="mt-1 space-y-1 pl-10">
                            <li>
                                <a href="{{ route('admin.tax.index') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Tax Overview
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/admin/tax-agencies') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Tax Agencies
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/admin/tax-rates') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-300 dark:hover:bg-gray-800">
                                    Tax Rates
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/admin/tax-groups') }}"
                                   class="block rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800">
                                    Tax Groups
                                </a>
                            </li>
                        </ul>
                    </li>

                @endif

            </ul>
        </div>
    </aside>

    <div id="app-shell" class="w-full sm:ml-64 transition-all duration-200">
        <header class="sticky top-0 z-30 border-b border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
            <div class="flex items-center justify-between px-4 py-3">

                <div class="flex items-center gap-2">
                    <!-- Mobile: open drawer -->
                    <button
                        type="button"
                        class="inline-flex items-center rounded-lg p-2 text-sm text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-gray-200 sm:hidden dark:text-gray-400 dark:hover:bg-gray-800 dark:focus:ring-gray-600"
                        data-drawer-target="app-sidebar"
                        data-drawer-toggle="app-sidebar"
                        aria-controls="app-sidebar"
                    >
                        <span class="sr-only">Open sidebar</span>
                        <svg class="h-6 w-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <path stroke="currentColor" stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>

                    <span class="text-sm font-semibold text-gray-900 dark:text-white sidebar-label">
                        {{ config('app.name', 'Floor Manager') }}
                    </span>
                </div>

                <!-- User dropdown -->
                <div class="relative flex items-center gap-3">
                    {{-- Messages shortcut with unread badge --}}
                    <a id="nav-msg-icon" href="{{ route('pages.messages.index') }}"
                       class="relative text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.068.157 2.148.279 3.238.364.466.037.893.281 1.153.671L12 21l2.652-3.978c.26-.39.687-.634 1.153-.671 1.09-.085 2.17-.207 3.238-.364 1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z"/>
                        </svg>
                        <span id="nav-msg-badge"
                              class="absolute -right-1.5 -top-1.5 hidden min-w-[1.1rem] rounded-full bg-blue-600 px-1 py-0.5 text-center text-[10px] font-bold leading-none text-white"></span>
                    </a>

                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                    <button
                        type="button"
                        class="flex rounded-full text-sm focus:outline-none focus:ring-4 focus:ring-gray-200 dark:focus:ring-gray-700"
                        @click="open = !open"
                        :aria-expanded="open"
                    >
                        <span class="sr-only">Open user menu</span>
                        <div id="user-avatar-btn" class="flex h-9 w-9 items-center justify-center rounded-full bg-gray-200 font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                            {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 1)) }}
                        </div>
                    </button>

                    <div
                        x-show="open"
                        x-cloak
                        x-transition
                        class="absolute right-0 z-50 mt-2 w-48 list-none divide-y divide-gray-100 rounded-lg bg-white text-base shadow dark:divide-gray-600 dark:bg-gray-700"
                    >
                        <div class="px-4 py-3">
                            <span class="block text-sm text-gray-900 dark:text-white">{{ Auth::user()->name }}</span>
                            <span class="block truncate text-sm text-gray-500 dark:text-gray-300">{{ Auth::user()->email }}</span>
                        </div>
                        <ul class="py-2">
                            <li>
                                <a href="{{ route('profile.edit') }}"
                                   class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-600">
                                    Profile
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('pages.settings.email-templates.index') }}"
                                   class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-600">
                                    Email Templates
                                </a>
                            </li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit"
                                            class="block w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-600">
                                        Log Out
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
                </div>{{-- end messages+avatar wrapper --}}

            </div>
        </header>
    </div>
</div>
