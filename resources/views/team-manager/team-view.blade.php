<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:py-12">
        <a href="{{ route('team-manager.dashboard') }}" class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-blue-100 bg-white/80 px-3 text-sm font-bold text-blue-900 shadow-sm transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
            <span aria-hidden="true">&larr;</span> {{ __('Team Manager Dashboard') }}
        </a>

        <section class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-[#0b1236] via-[#172b67] to-[#3157a4] px-6 py-8 text-white shadow-xl sm:px-9 sm:py-10">
            <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-amber-300">{{ __('KICKHUB · TEAM WORKSPACE') }}</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight sm:text-4xl">{{ __('Team View') }}</h1>
            <p class="mt-2 text-blue-100">{{ $team->nama_pasukan }} · {{ $team->nama_kolej }}</p>
        </section>

        <section aria-labelledby="team-management-heading">
            <div class="mb-5">
                <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-blue-800">{{ __('Your team') }}</p>
                <h2 id="team-management-heading" class="mt-1 text-xl font-black text-[#111b48]">{{ __('Choose a section to manage') }}</h2>
            </div>

            <div class="grid gap-5 md:grid-cols-2">
                <a href="{{ route('team-manager.players.index') }}" class="group rounded-2xl border border-white bg-white/90 p-6 shadow-lg shadow-blue-950/5 transition hover:-translate-y-1 hover:border-blue-200 hover:shadow-xl focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-blue-50 text-blue-900" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m17-10v6m3-3h-6M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                        </svg>
                    </span>
                    <span class="mt-4 flex items-center justify-between gap-3">
                        <span>
                            <span class="block font-extrabold text-[#111b48]">{{ __('Player Management') }}</span>
                            <span class="mt-1 block text-sm text-gray-500">{{ trans_choice(':count player|:count players', $playerCount, ['count' => $playerCount]) }}</span>
                        </span>
                        <span class="text-lg text-blue-800 transition group-hover:translate-x-1" aria-hidden="true">&rarr;</span>
                    </span>
                </a>

                <a href="{{ route('team-manager.coaches.index') }}" class="group rounded-2xl border border-white bg-white/90 p-6 shadow-lg shadow-blue-950/5 transition hover:-translate-y-1 hover:border-amber-200 hover:shadow-xl focus:outline-none focus:ring-2 focus:ring-amber-600 focus:ring-offset-2">
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-amber-50 text-amber-800" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m17-10v6m3-3h-6M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" />
                        </svg>
                    </span>
                    <span class="mt-4 flex items-center justify-between gap-3">
                        <span>
                            <span class="block font-extrabold text-[#111b48]">{{ __('Coach Management') }}</span>
                            <span class="mt-1 block text-sm text-gray-500">{{ trans_choice(':count coach|:count coaches', $coachCount, ['count' => $coachCount]) }}</span>
                        </span>
                        <span class="text-lg text-blue-800 transition group-hover:translate-x-1" aria-hidden="true">&rarr;</span>
                    </span>
                </a>
            </div>
        </section>
    </div>
</x-app-layout>
