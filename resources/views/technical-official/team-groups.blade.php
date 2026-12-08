<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:py-12">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('technical-official.dashboard') }}" class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-blue-100 bg-white/80 px-3 text-sm font-bold text-blue-900 shadow-sm transition hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
                <span aria-hidden="true">&larr;</span> {{ __('Technical Official Dashboard') }}
            </a>
            <a href="{{ route('league-standings') }}" class="text-sm font-semibold text-blue-900 underline decoration-blue-200 underline-offset-4 hover:text-blue-700">{{ __('View League Standings') }}</a>
        </div>

        <section class="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-[#0b1236] via-[#172b67] to-[#3157a4] px-6 py-8 text-white shadow-xl sm:px-9 sm:py-10">
            <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-amber-300">{{ __('KICKHUB · TOURNAMENT SETUP') }}</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight sm:text-4xl">{{ __('Manage Team Groups') }}</h1>
            <p class="mt-2 max-w-2xl text-blue-100">{{ __('Select up to four teams for each group. Saving moves selected teams into that group.') }}</p>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if (session('status'))
            <div role="status" class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-semibold text-green-800">
                {{ session('status') }}
            </div>
        @endif

        <section class="grid gap-5 lg:grid-cols-2" aria-label="{{ __('Group team assignments') }}">
            @foreach ($groups as $group)
                <section id="group-{{ $group->id }}-team-selection" class="overflow-hidden rounded-2xl border border-white bg-white/95 shadow-lg shadow-blue-950/5">
                    <form
                        method="POST"
                        action="{{ route('technical-official.league-standings.groups.teams.update', $group) }}"
                        x-data="{ teamIds: @js($assignedTeamIdsByGroup[$group->id] ?? []) }"
                    >
                        @csrf
                        @method('PATCH')
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-blue-100 bg-gradient-to-r from-blue-50 to-white px-5 py-4">
                            <h2 class="text-lg font-extrabold text-[#111b48]">{{ __('Group :group', ['group' => str_replace('Kumpulan ', '', $group->nama_kumpulan)]) }}</h2>
                            <span class="rounded-full bg-blue-100 px-3 py-1 text-xs font-extrabold text-blue-900">
                                <span x-text="teamIds.length">{{ count($assignedTeamIdsByGroup[$group->id] ?? []) }}</span> / 4 {{ __('selected') }}
                            </span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[320px] divide-y divide-gray-100 text-left text-sm">
                                <thead class="bg-gray-50 text-xs font-bold uppercase tracking-wider text-gray-600">
                                    <tr>
                                        <th scope="col" class="px-5 py-3">{{ __('Team') }}</th>
                                        <th scope="col" class="px-5 py-3 text-center">{{ __('Select') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($teams as $team)
                                        <tr class="hover:bg-blue-50/50">
                                            <th scope="row" class="px-5 py-3 font-semibold text-gray-900">{{ $team->nama_pasukan }}</th>
                                            <td class="px-5 py-3 text-center">
                                                <input
                                                    type="checkbox"
                                                    name="team_ids[]"
                                                    value="{{ $team->id }}"
                                                    x-model="teamIds"
                                                    x-bind:disabled="teamIds.length >= 4 && !teamIds.includes('{{ $team->id }}')"
                                                    @checked($team->id_kumpulan === $group->id)
                                                    aria-label="{{ __('Select :team for :group', ['team' => $team->nama_pasukan, 'group' => $group->nama_kumpulan]) }}"
                                                    class="rounded border-gray-300 text-blue-900 shadow-sm focus:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                                                >
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="2" class="px-5 py-8 text-center text-sm text-gray-500">{{ __('No teams are available to assign.') }}</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-4">
                            <p class="text-xs text-gray-500">{{ __('Unselected teams in this group will become unassigned.') }}</p>
                            <button type="submit" class="inline-flex min-h-10 items-center rounded-lg bg-blue-900 px-4 text-sm font-bold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-700 focus:ring-offset-2">
                                {{ __('Save :group', ['group' => str_replace('Kumpulan ', '', $group->nama_kumpulan)]) }}
                            </button>
                        </div>
                    </form>
                </section>
            @endforeach
        </section>
    </div>
</x-app-layout>
