<?php

namespace App\Http\Controllers;

use App\Models\EksportExcel;
use App\Models\Jurulatih;
use App\Models\Pasukan;
use App\Models\Pemain;
use App\Models\User;
use App\Services\RosterSpreadsheetImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TechnicalOfficialRosterController extends Controller
{
    public function __construct(private RosterSpreadsheetImporter $importer) {}

    public function index(): View
    {
        return $this->managementIndex('players');
    }

    public function playerManagementIndex(): View
    {
        return $this->managementIndex('players');
    }

    public function coachManagementIndex(): View
    {
        return $this->managementIndex('coaches');
    }

    private function managementIndex(string $managementType): View
    {
        return view('technical-official.rosters.index', [
            'teams' => Pasukan::query()
                ->withCount($managementType === 'players' ? 'pemain' : 'jurulatih')
                ->orderBy('nama_pasukan')
                ->get(),
            'managementType' => $managementType,
        ]);
    }

    public function show(Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);

        return redirect()->route('technical-official.players.teams.show', $pasukan);
    }

    public function showPlayers(Pasukan $pasukan): View
    {
        $this->ensureTeamAccess($pasukan);

        return $this->renderTeamRoster($pasukan, false, 'players');
    }

    public function showCoaches(Pasukan $pasukan): View
    {
        $this->ensureTeamAccess($pasukan);

        return $this->renderTeamRoster($pasukan, false, 'coaches');
    }

    public function showManagedTeam(): View
    {
        $team = $this->teamForManager();

        return view('team-manager.team-view', [
            'team' => $team,
            'playerCount' => $team->pemain()->count(),
            'coachCount' => $team->jurulatih()->count(),
        ]);
    }

    public function showManagedPlayers(): View
    {
        return $this->renderTeamRoster($this->teamForManager(), true, 'players');
    }

    public function showManagedCoaches(): View
    {
        return $this->renderTeamRoster($this->teamForManager(), true, 'coaches');
    }

    private function renderTeamRoster(Pasukan $pasukan, bool $isTeamManager, ?string $managementType): View
    {
        $data = [
            'team' => $pasukan,
            'isTeamManager' => $isTeamManager,
            'managementType' => $managementType,
        ];

        if ($managementType !== 'coaches') {
            $data['players'] = $pasukan->pemain()
                ->with('pencapaian')
                ->orderBy('nama')
                ->paginate(30);
        }

        if ($managementType !== 'players') {
            $data['coaches'] = $pasukan->jurulatih()->orderBy('nama')->paginate(30);
        }

        return view('technical-official.rosters.show', $data);
    }

    public function editPlayer(Pasukan $pasukan, Pemain $pemain): View
    {
        $this->ensureTeamAccess($pasukan);
        $this->ensurePlayerBelongsToTeam($pasukan, $pemain);
        $pemain->load('pencapaian');

        return view('technical-official.rosters.edit-player', [
            'team' => $pasukan,
            'player' => $pemain,
            'isTeamManager' => auth()->user()?->role === User::ROLE_TEAM_MANAGER,
            'achievementRows' => $pemain->pencapaian
                ->map(fn ($achievement): array => [
                    'name' => $achievement->nama_pencapaian,
                    'year' => $achievement->tahun,
                    'level' => $achievement->peringkat,
                ])
                ->concat(array_fill(0, 3, ['name' => '', 'year' => '', 'level' => '']))
                ->values(),
        ]);
    }

    public function storePlayer(Request $request, Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $validated = $request->validate([
            'player_name' => ['required', 'string', 'max:255'],
            'player_national_id' => ['required', 'digits:12', Rule::unique('pemain', 'no_ic')],
            'player_jersey_number' => ['required', 'integer', 'min:1', 'max:65535'],
            'player_age' => ['nullable', 'integer', 'min:1', 'max:255'],
            'player_role' => ['required', Rule::in(['Player', 'Captain', 'Vice Captain'])],
            'player_position' => ['required', 'string', 'max:255'],
            'player_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $playerAttributes = [
            'nama' => $validated['player_name'],
            'no_ic' => $validated['player_national_id'],
            'no_jersi' => $validated['player_jersey_number'],
            'umur' => $validated['player_age'] ?? null,
            'role_pemain' => $validated['player_role'],
            'position' => $validated['player_position'],
        ];

        if ($request->hasFile('player_image')) {
            $playerAttributes['gambar'] = $this->storeProfilePicture($request, 'player_image', 'rosters/players');
        }

        $pasukan->pemain()->create($playerAttributes);

        return $this->rosterRedirect($pasukan, __('Player added successfully.'), 'players');
    }

    public function updatePlayer(Request $request, Pasukan $pasukan, Pemain $pemain): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $this->ensurePlayerBelongsToTeam($pasukan, $pemain);
        $validated = $this->validatePlayer($request, $pemain);
        $oldPicture = $pemain->gambar;

        DB::transaction(function () use ($pemain, $validated): void {
            $pemain->update($validated['player']);
            $pemain->pencapaian()->delete();
            $this->saveAchievements($pemain, $validated['achievements']);
        });

        if ($request->hasFile('player_image')) {
            $pemain->update([
                'gambar' => $this->storeProfilePicture($request, 'player_image', 'rosters/players'),
            ]);
            $this->deleteProfilePicture($oldPicture);
        }

        if (auth()->user()?->role === User::ROLE_TEAM_MANAGER) {
            return redirect()
                ->route('team-manager.players.edit', $pemain)
                ->with('status', __('Player details updated successfully.'));
        }

        return redirect()
            ->route('technical-official.rosters.players.edit', [$pasukan, $pemain])
            ->with('status', __('Player details updated successfully.'));
    }

    public function storeCoach(Request $request, Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $validated = $request->validate([
            'coach_name' => ['required', 'string', 'max:255', Rule::unique('jurulatih', 'nama')->where('id_pasukan', $pasukan->id)],
            'coach_age' => ['required', 'integer', 'min:1', 'max:255'],
            'coach_achievements' => ['nullable', 'string', 'max:5000'],
            'coach_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $coachAttributes = [
            'nama' => $validated['coach_name'],
            'umur' => $validated['coach_age'],
            'pencapaian' => $validated['coach_achievements'] ?? null,
        ];

        if ($request->hasFile('coach_image')) {
            $coachAttributes['gambar'] = $this->storeProfilePicture($request, 'coach_image', 'rosters/coaches');
        }

        $pasukan->jurulatih()->create($coachAttributes);

        return $this->rosterRedirect($pasukan, __('Coach added successfully.'), 'coaches');
    }

    public function updateCoach(Request $request, Pasukan $pasukan, Jurulatih $jurulatih): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $this->ensureCoachBelongsToTeam($pasukan, $jurulatih);
        $validated = $request->validate([
            'coach_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('jurulatih', 'nama')->where('id_pasukan', $pasukan->id)->ignore($jurulatih->id),
            ],
            'coach_age' => ['required', 'integer', 'min:1', 'max:255'],
            'coach_achievements' => ['nullable', 'string', 'max:5000'],
            'coach_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $oldPicture = $jurulatih->gambar;

        $jurulatih->update([
            'nama' => $validated['coach_name'],
            'umur' => $validated['coach_age'],
            'pencapaian' => $validated['coach_achievements'] ?? null,
        ]);

        if ($request->hasFile('coach_image')) {
            $jurulatih->update([
                'gambar' => $this->storeProfilePicture($request, 'coach_image', 'rosters/coaches'),
            ]);
            $this->deleteProfilePicture($oldPicture);
        }

        return $this->rosterRedirect($pasukan, __('Coach details updated successfully.'), 'coaches');
    }

    public function destroyPlayer(Pasukan $pasukan, Pemain $pemain): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $this->ensurePlayerBelongsToTeam($pasukan, $pemain);
        $picture = $pemain->gambar;
        $pemain->delete();
        $this->deleteProfilePicture($picture);

        return $this->rosterRedirect($pasukan, __('Player deleted successfully.'), 'players');
    }

    public function destroyAllPlayers(Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $players = $pasukan->pemain()->get();

        DB::transaction(function () use ($players): void {
            foreach ($players as $player) {
                $player->delete();
            }
        });

        foreach ($players as $player) {
            $this->deleteProfilePicture($player->gambar);
        }

        return $this->rosterRedirect($pasukan, __('All players deleted successfully.'), 'players');
    }

    public function destroyCoach(Pasukan $pasukan, Jurulatih $jurulatih): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $this->ensureCoachBelongsToTeam($pasukan, $jurulatih);
        $picture = $jurulatih->gambar;
        $jurulatih->delete();
        $this->deleteProfilePicture($picture);

        return $this->rosterRedirect($pasukan, __('Coach deleted successfully.'), 'coaches');
    }

    public function destroyAllCoaches(Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $coaches = $pasukan->jurulatih()->get();

        DB::transaction(function () use ($coaches): void {
            foreach ($coaches as $coach) {
                $coach->delete();
            }
        });

        foreach ($coaches as $coach) {
            $this->deleteProfilePicture($coach->gambar);
        }

        return $this->rosterRedirect($pasukan, __('All coaches deleted successfully.'), 'coaches');
    }

    public function exportManagedPlayers(): StreamedResponse
    {
        return $this->downloadRoster($this->teamForManager(), 'players');
    }

    public function exportManagedCoaches(): StreamedResponse
    {
        return $this->downloadRoster($this->teamForManager(), 'coaches');
    }

    public function storeManagedPlayer(Request $request): RedirectResponse
    {
        return $this->storePlayer($request, $this->teamForManager());
    }

    public function updateManagedPlayer(Request $request, Pemain $pemain): RedirectResponse
    {
        $team = $this->teamForManager();

        return $this->updatePlayer($request, $team, $pemain);
    }

    public function destroyManagedPlayer(Pemain $pemain): RedirectResponse
    {
        $team = $this->teamForManager();

        return $this->destroyPlayer($team, $pemain);
    }

    public function destroyAllManagedPlayers(): RedirectResponse
    {
        return $this->destroyAllPlayers($this->teamForManager());
    }

    public function storeManagedCoach(Request $request): RedirectResponse
    {
        return $this->storeCoach($request, $this->teamForManager());
    }

    public function updateManagedCoach(Request $request, Jurulatih $jurulatih): RedirectResponse
    {
        $team = $this->teamForManager();

        return $this->updateCoach($request, $team, $jurulatih);
    }

    public function destroyManagedCoach(Jurulatih $jurulatih): RedirectResponse
    {
        $team = $this->teamForManager();

        return $this->destroyCoach($team, $jurulatih);
    }

    public function destroyAllManagedCoaches(): RedirectResponse
    {
        return $this->destroyAllCoaches($this->teamForManager());
    }

    public function editManagedPlayer(Pemain $pemain): View
    {
        $team = $this->teamForManager();

        return $this->editPlayer($team, $pemain);
    }

    public function exportRoster(Pasukan $pasukan, string $kind): StreamedResponse
    {
        abort_unless(in_array($kind, ['players', 'coaches'], true), 404);
        $this->ensureTeamAccess($pasukan);

        return $this->downloadRoster($pasukan, $kind);
    }

    public function importPlayers(Request $request, Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $validated = $request->validate([
            'players_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,xlsx', 'max:5120'],
        ]);
        $count = $this->importer->importPlayers($pasukan, $validated['players_file']);

        return redirect()
            ->route('technical-official.players.teams.show', $pasukan)
            ->with('status', __(':count players imported successfully.', ['count' => $count]));
    }

    public function importCoaches(Request $request, Pasukan $pasukan): RedirectResponse
    {
        $this->ensureTeamAccess($pasukan);
        $validated = $request->validate([
            'coaches_file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,xlsx', 'max:5120'],
        ]);
        $count = $this->importer->importCoaches($pasukan, $validated['coaches_file']);

        return redirect()
            ->route('technical-official.coaches.teams.show', $pasukan)
            ->with('status', __(':count coaches imported successfully.', ['count' => $count]));
    }

    public function playerTemplate(): StreamedResponse
    {
        return $this->downloadTemplate(
            'player-roster-template.csv',
            "name,national_id,jersey_number,age\n",
        );
    }

    public function coachTemplate(): StreamedResponse
    {
        return $this->downloadTemplate(
            'coach-roster-template.csv',
            "name,age\n",
        );
    }

    /**
     * @return array{player: array{nama: string, no_ic: string, no_jersi: int, umur: ?int, role_pemain: string, position: string}, achievements: list<array{nama_pencapaian: string, tahun: int, peringkat: string}>}
     */
    private function validatePlayer(Request $request, ?Pemain $pemain = null): array
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'national_id' => [
                'required',
                'digits:12',
                Rule::unique('pemain', 'no_ic')->ignore($pemain?->id),
            ],
            'jersey_number' => ['required', 'integer', 'min:1', 'max:65535'],
            'age' => ['nullable', 'integer', 'min:1', 'max:255'],
            'role' => ['required', Rule::in(['Player', 'Captain', 'Vice Captain'])],
            'position' => ['required', 'string', 'max:255'],
            'player_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'achievements' => ['nullable', 'array', 'max:40'],
            'achievements.*.name' => ['nullable', 'string', 'max:255'],
            'achievements.*.year' => ['nullable', 'integer', 'min:1901', 'max:2155'],
            'achievements.*.level' => ['nullable', 'string', 'max:255'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            foreach ($request->input('achievements', []) as $index => $achievement) {
                $values = array_filter(
                    $achievement,
                    fn (mixed $value): bool => $value !== null && trim((string) $value) !== '',
                );

                if ($values !== [] && count($values) !== 3) {
                    $validator->errors()->add(
                        "achievements.{$index}.name",
                        __('Complete all fields for each achievement.'),
                    );
                }
            }
        });

        $validated = $validator->validate();
        $achievements = collect($validated['achievements'] ?? [])
            ->filter(fn (array $achievement): bool => filled($achievement['name'] ?? null))
            ->map(fn (array $achievement): array => [
                'nama_pencapaian' => $achievement['name'],
                'tahun' => $achievement['year'],
                'peringkat' => $achievement['level'],
            ])
            ->values()
            ->all();

        return [
            'player' => [
                'nama' => $validated['name'],
                'no_ic' => $validated['national_id'],
                'no_jersi' => $validated['jersey_number'],
                'umur' => $validated['age'] ?? null,
                'role_pemain' => $validated['role'],
                'position' => $validated['position'],
            ],
            'achievements' => $achievements,
        ];
    }

    /**
     * @param  list<array{nama_pencapaian: string, tahun: int, peringkat: string}>  $achievements
     */
    private function saveAchievements(Pemain $player, array $achievements): void
    {
        foreach ($achievements as $achievement) {
            $player->pencapaian()->create($achievement);
        }
    }

    private function ensurePlayerBelongsToTeam(Pasukan $pasukan, Pemain $pemain): void
    {
        abort_unless($pemain->id_pasukan === $pasukan->id, 404);
    }

    private function ensureCoachBelongsToTeam(Pasukan $pasukan, Jurulatih $jurulatih): void
    {
        abort_unless($jurulatih->id_pasukan === $pasukan->id, 404);
    }

    private function ensureTeamAccess(Pasukan $pasukan): void
    {
        $user = auth()->user();

        if ($user?->role === User::ROLE_TEAM_MANAGER) {
            abort_unless($pasukan->id_pengurus === $user->id, 404);
        }
    }

    private function teamForManager(): Pasukan
    {
        $user = auth()->user();
        abort_unless($user?->role === User::ROLE_TEAM_MANAGER, 403);

        return $user->pasukan()->firstOrFail();
    }

    private function rosterRedirect(Pasukan $pasukan, string $status, string $managementType): RedirectResponse
    {
        if (auth()->user()?->role === User::ROLE_TEAM_MANAGER) {
            return redirect()
                ->route("team-manager.{$managementType}.index")
                ->with('status', $status);
        }

        return redirect()
            ->route("technical-official.{$managementType}.teams.show", $pasukan)
            ->with('status', $status);
    }

    private function storeProfilePicture(Request $request, string $field, string $directory): string
    {
        $path = $request->file($field)->storePublicly($directory, 'public');

        return 'storage/'.$path;
    }

    private function deleteProfilePicture(?string $path): void
    {
        if ($path === null || ! str_starts_with($path, 'storage/rosters/')) {
            return;
        }

        Storage::disk('public')->delete(Str::after($path, 'storage/'));
    }

    private function downloadRoster(Pasukan $pasukan, string $kind): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user?->role === User::ROLE_TEAM_MANAGER, 403);
        $filename = $kind.'-registration-'.$pasukan->id.'.csv';

        EksportExcel::create([
            'id_pasukan' => $pasukan->id,
            'id_pengurus' => $user->id,
            'nama_fail_excel' => $filename,
            'tarikh_muat_turun' => now(),
        ]);

        $rows = $kind === 'players'
            ? $pasukan->pemain()->with('pencapaian')->orderBy('nama')->get()
            : $pasukan->jurulatih()->orderBy('nama')->get();

        return response()->streamDownload(static function () use ($kind, $rows): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new \RuntimeException('Unable to open the roster export stream.');
            }

            fwrite($output, "\xEF\xBB\xBF");

            if ($kind === 'players') {
                fputcsv($output, ['Name', 'National ID', 'Jersey Number', 'Age', 'Role', 'Position', 'Achievements', 'Profile Picture'], ',', '"', '');

                foreach ($rows as $player) {
                    $achievements = $player->pencapaian
                        ->map(fn ($achievement): string => implode(' - ', [
                            $achievement->nama_pencapaian,
                            $achievement->tahun,
                            $achievement->peringkat,
                        ]))
                        ->implode('; ');

                    fputcsv($output, array_map(self::safeCsvValue(...), [
                        $player->nama,
                        $player->no_ic,
                        $player->no_jersi,
                        $player->umur,
                        $player->role_pemain,
                        $player->position,
                        $achievements,
                        $player->gambar,
                    ]), ',', '"', '');
                }
            } else {
                fputcsv($output, ['Name', 'Age', 'Achievements', 'Profile Picture'], ',', '"', '');

                foreach ($rows as $coach) {
                    fputcsv($output, array_map(self::safeCsvValue(...), [
                        $coach->nama,
                        $coach->umur,
                        $coach->pencapaian,
                        $coach->gambar,
                    ]), ',', '"', '');
                }
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function safeCsvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[\t\r=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function downloadTemplate(string $filename, string $contents): StreamedResponse
    {
        return response()->streamDownload(
            static function () use ($contents): void {
                echo $contents;
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
