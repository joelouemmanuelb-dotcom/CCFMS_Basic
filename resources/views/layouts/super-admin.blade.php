<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    <script>try { if (localStorage.getItem('ccfms-theme') === 'dark') document.documentElement.classList.add('dark'); } catch (_) {}</script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="h-screen overflow-hidden bg-[#f3f6fb] text-slate-900 antialiased">
    <div class="flex h-dvh min-h-0 flex-col overflow-hidden lg:flex-row">
        <aside id="staff-navigation" inert aria-hidden="true" class="fixed inset-y-0 left-0 z-50 flex h-dvh max-h-dvh w-[min(20rem,calc(100vw-3rem))] -translate-x-full flex-col overflow-y-auto overscroll-contain border-r border-slate-200 bg-white text-slate-800 shadow-xl transition-transform duration-200 ease-out lg:static lg:z-auto lg:h-dvh lg:max-h-none lg:w-64 lg:translate-x-0 lg:overflow-hidden lg:border-b-0 lg:border-r lg:shadow-none">
            <div class="flex shrink-0 items-center justify-between border-b border-slate-100 px-6 py-5 lg:block lg:px-6 lg:py-6">
                <div class="min-w-0">
                    <p class="text-xs font-bold tracking-[0.18em] text-blue-700">CCFMS</p>
                    <h1 class="mt-1 truncate text-lg font-semibold tracking-tight">{{ auth()->user()->role === \App\Enums\StaffRole::Cr ? 'Customer Relations' : (auth()->user()->role === \App\Enums\StaffRole::DepartmentStaff ? 'Department workspace' : 'Administration') }}</h1>
                </div>
                <button type="button" data-navigation-close aria-label="Close navigation menu" class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500 lg:hidden">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-5"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <nav aria-label="Staff administration navigation" class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto px-4 py-3">
                <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Dashboard</a>
                <a href="{{ route('profile.show') }}" @if(request()->routeIs('profile.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('profile.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Profile</a>
                @if(auth()->user()->is_active)
                    <a href="{{ route('private-chat.index') }}" @if(request()->routeIs('private-chat.*')) aria-current="page" @endif class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('private-chat.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}"><span>Private Chats</span><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ app(\App\Services\PrivateChatService::class)->unreadCount(auth()->user()) }}</span></a>
                @endif
                @if(auth()->user()->is_active)<a href="{{ route('communications.index') }}" @if(request()->routeIs('communications.*')) aria-current="page" @endif class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('communications.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}"><span>Communications</span><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ app(\App\Services\SystemNotificationService::class)->activeUnreadCount(auth()->user()) }}</span></a>@endif
                @can('private-chat-oversight')<a href="{{ route('private-chat-oversight.index') }}" @if(request()->routeIs('private-chat-oversight.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('private-chat-oversight.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Chat Oversight</a>@endcan
                @can('view-system-history')
                    <a href="{{ route('system-history.index') }}" @if(request()->routeIs('system-history.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('system-history.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Unified System History</a>
                @endcan
                @if(auth()->user()->role === \App\Enums\StaffRole::SuperAdmin)
                <a href="{{ route('pending-events.index') }}" @if(request()->routeIs('pending-events.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('pending-events.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Pending Events</a>
                @endif
                @if(auth()->user()->role === \App\Enums\StaffRole::Cr)
                    @foreach ([['Review queue', 'cr.review-queue'], ['Completion reviews', 'cr.completion-reviews'], ['Resolution Reports', 'cr.resolution-reports'], ['Review history', 'cr.review-history'], ['Customer communication', 'cr.customer-communication'], ['CR department events', 'cr.department-events']] as [$label, $routeName])
                        <a href="{{ route($routeName) }}" @if(request()->routeIs($routeName)) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs($routeName) ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">{{ $label }}</a>
                    @endforeach
                @endif
                @if(auth()->user()->role === \App\Enums\StaffRole::DepartmentStaff && auth()->user()->department?->is_customer_relations)
                    @foreach ([['Review queue', 'cr.review-queue', 'review_queue'], ['Completion reviews', 'cr.completion-reviews', 'completion_reviews'], ['Resolution Reports', 'cr.resolution-reports', 'resolution_reports'], ['Review history', 'cr.review-history', 'review_history'], ['Customer communication', 'cr.customer-communication', 'customer_communication'], ['CR department events', 'cr.department-events', 'department_events']] as [$label, $routeName, $scope])
                        @can('access-cr-scope', $scope)<a href="{{ route($routeName) }}" @if(request()->routeIs($routeName)) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs($routeName) ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">{{ $label }}</a>@endcan
                    @endforeach
                @endif
                @if(in_array(auth()->user()->role, [\App\Enums\StaffRole::SuperAdmin, \App\Enums\StaffRole::Admin], true))
                <a href="{{ route('cr.dashboard') }}" @if(request()->routeIs('cr.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('cr.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Customer Relations</a>
                <a href="{{ route('staff.index') }}" @if(request()->routeIs('staff.*') && !request()->routeIs('staff.requests.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('staff.*') && !request()->routeIs('staff.requests.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Staff Management</a>
                <a href="{{ route('governance-requests.index') }}" @if(request()->routeIs('governance-requests.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('governance-requests.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Governance Requests</a>
                <a href="{{ route('admin-account-change-requests.index') }}" @if(request()->routeIs('admin-account-change-requests.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin-account-change-requests.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">{{ auth()->user()->role === \App\Enums\StaffRole::SuperAdmin ? 'Admin Change Review' : 'My Admin Change Requests' }}</a>
                <a href="{{ route('admin-messages.inbox') }}" @if(request()->routeIs('admin-messages.*')) aria-current="page" @endif class="flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('admin-messages.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}"><span>Messages</span><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ \Illuminate\Support\Facades\Schema::hasTable('admin_message_recipients') ? \App\Models\AdminMessageRecipient::query()->where('user_id', auth()->id())->whereNull('read_at')->whereNull('archived_at')->count() : 0 }}</span></a>
                @endif
                @if(auth()->user()->role === \App\Enums\StaffRole::SuperAdmin)
                <a href="{{ route('departments.index') }}" @if(request()->routeIs('departments.*')) aria-current="page" @endif class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('departments.*') ? 'bg-blue-50 text-blue-800' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-950' }}">Departments</a>
                @endif
            </nav>

            <div class="mt-auto border-t border-slate-100 px-5 py-5">
                <button type="button" data-theme-toggle aria-pressed="false" aria-label="Switch to dark theme" class="mb-4 flex w-full items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-left text-sm font-medium text-slate-600 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500"><span>Appearance</span><span data-theme-label>Light mode</span></button>
                <p class="truncate text-sm font-semibold text-slate-900">{{ auth()->user()->name }}</p>
                <p class="mt-1 truncate text-xs text-slate-500">{{ auth()->user()->username }} · {{ str(auth()->user()->role->value)->replace('_', ' ')->title() }}</p>
                <form method="POST" action="{{ route('logout') }}" class="mt-4">
                    @csrf
                    <button type="submit" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-left text-sm font-medium text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-950">Sign out</button>
                </form>
            </div>
        </aside>

        <button type="button" data-navigation-backdrop aria-label="Close navigation menu" class="fixed inset-0 z-40 hidden bg-slate-950/50 lg:hidden"></button>

        <main class="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto px-4 py-6 sm:px-6 lg:px-10 lg:py-9">
            <header class="mb-6 flex min-w-0 items-center gap-3 lg:hidden">
                <button type="button" data-navigation-toggle aria-controls="staff-navigation" aria-expanded="false" aria-label="Open navigation menu" class="inline-flex size-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-5"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="flex min-w-0 items-baseline gap-2">
                    <span class="shrink-0 text-xs font-bold tracking-[0.14em] text-blue-700">CCFMS</span>
                    <span class="truncate text-sm font-semibold text-slate-900">{{ auth()->user()->role === \App\Enums\StaffRole::Cr ? 'Customer Relations' : (auth()->user()->role === \App\Enums\StaffRole::DepartmentStaff ? 'Department workspace' : 'Administration') }}</span>
                </div>
            </header>
            <div data-page-content>
                @if(auth()->user()->is_active)<div class="mx-auto mb-4 flex max-w-7xl justify-end"><a href="{{ route('communications.index') }}#system-notifications" aria-label="System notifications, {{ app(\App\Services\SystemNotificationService::class)->activeUnreadCount(auth()->user()) }} unread" class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-2 text-sm font-medium shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900"><span aria-hidden="true">♧</span><span>Notifications</span><span class="rounded-full bg-blue-700 px-2 py-0.5 text-xs text-white">{{ app(\App\Services\SystemNotificationService::class)->activeUnreadCount(auth()->user()) }}</span></a></div>@endif
                @if(session('status'))
                    <div role="status" class="mx-auto mb-6 max-w-7xl rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div role="alert" class="mx-auto mb-6 max-w-7xl rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        <p class="font-semibold">Please review the highlighted fields.</p>
                        <ul class="mt-2 list-inside list-disc space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
@stack('scripts')
</body>
</html>
