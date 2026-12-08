<nav x-data="{ open: false }" class="site-navigation sticky top-4 z-40 mx-auto mt-4 w-[calc(100%-1.5rem)] max-w-7xl rounded-2xl backdrop-blur-xl">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex h-[4.5rem] justify-between">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ url('/') }}">
                        <img src="{{ asset('images/Logo.png') }}" alt="{{ __('KickHub logo') }}" class="block h-14 w-auto">
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden items-center gap-2 lg:ms-8 lg:flex">
                    <x-nav-link :href="url('/')" :active="request()->is('/') || request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('schedule')" :active="request()->routeIs('schedule', 'matches.show')">
                        {{ __('Schedule') }}
                    </x-nav-link>
                    <x-nav-link :href="route('league-table')" :active="request()->routeIs('league-table', 'league-standings')">
                        {{ __('League Table') }}
                    </x-nav-link>
                    <x-nav-link :href="route('statistics')" :active="request()->routeIs('statistics*')">
                        {{ __('Statistics') }}
                    </x-nav-link>
                    <x-nav-link :href="route('ai-chat')" :active="request()->routeIs('ai-chat')">
                        {{ __('AI Chat') }}
                    </x-nav-link>
                    @auth
                        @if (Auth::user()->role === \App\Models\User::ROLE_TEAM_MANAGER)
                            <x-nav-link :href="route('team-manager.dashboard')" :active="request()->routeIs('team-manager.dashboard')">
                                {{ __('Team Manager') }}
                            </x-nav-link>
                        @elseif (Auth::user()->role === \App\Models\User::ROLE_TECHNICAL_OFFICIAL)
                            <x-nav-link :href="route('technical-official.dashboard')" :active="request()->routeIs('technical-official.dashboard')">
                                {{ __('Technical Official') }}
                            </x-nav-link>
                        @endif
                    @endauth
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden lg:ms-6 lg:flex lg:items-center">
                @auth
                    <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-sm font-semibold text-slate-100 shadow-sm transition hover:border-white/20 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-[#181d22]">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                    </x-dropdown>
                @else
                    <div class="flex items-center gap-4">
                        <a href="{{ route('login') }}" class="inline-flex items-center rounded-xl bg-[#00c96b] px-4 py-2.5 text-sm font-extrabold text-[#07120b] shadow-lg shadow-emerald-950/30 transition hover:-translate-y-0.5 hover:bg-[#16d879] focus:outline-none focus:ring-2 focus:ring-emerald-300 focus:ring-offset-2 focus:ring-offset-[#181d22]">
                            {{ __('Log in') }}
                        </a>
                    </div>
                @endauth
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center lg:hidden">
                <button @click="open = ! open" :aria-expanded="open" aria-label="{{ __('Toggle navigation') }}" class="inline-flex items-center justify-center rounded-xl p-2 text-slate-100 transition hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-[#181d22]">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden rounded-b-2xl border-t border-white/10 bg-transparent px-2 pb-3 lg:hidden">
        <div class="space-y-1 pt-3">
            <x-responsive-nav-link :href="url('/')" :active="request()->is('/') || request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('schedule')" :active="request()->routeIs('schedule', 'matches.show')">
                {{ __('Schedule') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('league-table')" :active="request()->routeIs('league-table', 'league-standings')">
                {{ __('League Table') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('statistics')" :active="request()->routeIs('statistics*')">
                {{ __('Statistics') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('ai-chat')" :active="request()->routeIs('ai-chat')">
                {{ __('AI Chat') }}
            </x-responsive-nav-link>
            @auth
                @if (Auth::user()->role === \App\Models\User::ROLE_TEAM_MANAGER)
                    <x-responsive-nav-link :href="route('team-manager.dashboard')" :active="request()->routeIs('team-manager.dashboard')">
                        {{ __('Team Manager') }}
                    </x-responsive-nav-link>
                @elseif (Auth::user()->role === \App\Models\User::ROLE_TECHNICAL_OFFICIAL)
                    <x-responsive-nav-link :href="route('technical-official.dashboard')" :active="request()->routeIs('technical-official.dashboard')">
                        {{ __('Technical Official') }}
                    </x-responsive-nav-link>
                @endif
            @endauth
        </div>

        <!-- Responsive Settings Options -->
    @auth
        <div class="border-t border-white/10 pt-4 pb-1">
        <div class="px-4">
            <div class="text-base font-semibold text-slate-100">{{ Auth::user()->name }}</div>
            <div class="text-sm font-medium text-slate-400">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
            </div>
        @else
            <div class="border-t border-white/10 pt-4 pb-1">
                <div class="mt-3 space-y-1">
                    <x-responsive-nav-link :href="route('login')">
                        {{ __('Log in') }}
                    </x-responsive-nav-link>
                </div>
            </div>
        @endauth
    </div>
</nav>
