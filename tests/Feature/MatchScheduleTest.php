<?php

namespace Tests\Feature;

use App\Models\JaringanGol;
use App\Models\Kumpulan;
use App\Models\Pasukan;
use App\Models\Pemain;
use App\Models\Perlawanan;
use App\Models\RekodDisiplin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatchScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_displays_real_fixtures_and_filters_matches_by_day(): void
    {
        $manager = User::factory()->create();
        $groupA = Kumpulan::create(['nama_kumpulan' => 'Kumpulan A']);
        $groupB = Kumpulan::create(['nama_kumpulan' => 'Kumpulan B']);
        $alpha = $this->createTeam('KV Alpha', $groupA, $manager, 'images/alpha.png');
        $bravo = $this->createTeam('KV Bravo', $groupA, $manager);
        $charlie = $this->createTeam('KV Charlie', $groupB, $manager);
        $delta = $this->createTeam('KV Delta', $groupB, $manager);

        $completedMatch = $this->createMatch($groupA, $alpha, $bravo, '2026-11-13', 2, 1);
        $upcomingMatch = $this->createMatch($groupB, $charlie, $delta, '2026-11-14');

        $response = $this->get(route('schedule'))->assertOk();

        $response->assertSee(__('Schedule'))
            ->assertDontSee('KickHub tournament centre')
            ->assertDontSee('Scheduled matches')
            ->assertSee('KV Alpha')
            ->assertSee('KV Bravo')
            ->assertSee('KV Charlie')
            ->assertSee('Kumpulan A')
            ->assertSee('Kumpulan B')
            ->assertSee(__('Completed'))
            ->assertSee(__('Upcoming'))
            ->assertSee('2 - 1')
            ->assertSee('VS')
            ->assertSee('Test Stadium')
            ->assertSee(asset('images/alpha.png'))
            ->assertSee(route('matches.show', $completedMatch))
            ->assertSee(route('matches.show', $upcomingMatch))
            ->assertSee(route('ai-chat'))
            ->assertSee('data-match-day="1"', false)
            ->assertSee('data-match-day="2"', false)
            ->assertSee('bg-blue-900 text-white shadow-sm', false)
            ->assertSee('hover:bg-gray-50', false)
            ->assertSee('activeDay', false)
            ->assertSee('aria-pressed', false)
            ->assertSee('aria-label="Inisial KV Bravo"', false)
            ->assertSee('BR');
    }

    public function test_default_match_numbers_start_at_one_and_close_gaps_after_deletion(): void
    {
        $manager = User::factory()->create();
        $group = Kumpulan::create(['nama_kumpulan' => 'Kumpulan A']);
        $alpha = $this->createTeam('KV Alpha', $group, $manager);
        $bravo = $this->createTeam('KV Bravo', $group, $manager);
        $firstMatch = $this->createMatch($group, $alpha, $bravo, '2026-11-13');
        $deletedMatch = $this->createMatch($group, $alpha, $bravo, '2026-11-14');
        $lastMatch = $this->createMatch($group, $alpha, $bravo, '2026-11-15');

        $deletedMatch->delete();

        $this->assertSame(2, $lastMatch->displayNumber());
        $this->get(route('schedule'))
            ->assertOk()
            ->assertSeeInOrder(['Perlawanan #1', 'Perlawanan #2'])
            ->assertDontSee('Perlawanan #3');
        $this->get(route('matches.show', $lastMatch))
            ->assertOk()
            ->assertSee('Perlawanan #2');

        $newMatch = $this->createMatch($group, $alpha, $bravo, '2026-11-16');

        $this->get(route('schedule'))
            ->assertOk()
            ->assertSeeInOrder(['Perlawanan #1', 'Perlawanan #2', 'Perlawanan #3']);
        $this->assertModelExists($firstMatch);
        $this->assertModelExists($newMatch);
    }

    public function test_schedule_shows_match_management_link_only_to_technical_officials(): void
    {
        $this->get(route('schedule'))
            ->assertOk()
            ->assertDontSee(route('technical-official.matches.index'), false);

        $teamManager = User::factory()->create(['role' => User::ROLE_TEAM_MANAGER]);

        $this->actingAs($teamManager)
            ->get(route('schedule'))
            ->assertOk()
            ->assertDontSee(route('technical-official.matches.index'), false);

        $technicalOfficial = User::factory()->create(['role' => User::ROLE_TECHNICAL_OFFICIAL]);

        $this->actingAs($technicalOfficial)
            ->get(route('schedule'))
            ->assertOk()
            ->assertSee(__('Manage Matches'))
            ->assertSee(route('technical-official.matches.index'), false);
    }

    public function test_match_details_show_recorded_scores_scorers_and_events_in_chronological_order(): void
    {
        $manager = User::factory()->create();
        $group = Kumpulan::create(['nama_kumpulan' => 'Kumpulan A']);
        $alpha = $this->createTeam('KV Alpha', $group, $manager);
        $bravo = $this->createTeam('KV Bravo', $group, $manager);
        $topScorer = $this->createPlayer($alpha, 'Top Scorer', 1);
        $otherScorer = $this->createPlayer($bravo, 'Other Scorer', 2);
        $match = $this->createMatch($group, $alpha, $bravo, '2026-11-13', 2, 1);

        foreach ([$topScorer, $topScorer, $otherScorer] as $player) {
            JaringanGol::create([
                'id_perlawanan' => $match->id,
                'id_pemain' => $player->id,
            ]);
        }
        RekodDisiplin::create([
            'id_perlawanan' => $match->id,
            'id_pemain' => $topScorer->id,
            'jenis_kad' => 'merah',
            'minit' => 70,
        ]);
        RekodDisiplin::create([
            'id_perlawanan' => $match->id,
            'id_pemain' => $otherScorer->id,
            'jenis_kad' => 'kuning',
            'minit' => 15,
        ]);

        $response = $this->get(route('matches.show', $match))->assertOk();

        $response->assertSee(__('Match Details'))
            ->assertSee(__('Back to Schedule'))
            ->assertSee(route('schedule'))
            ->assertSee('2 - 1')
            ->assertSee(__('Completed'))
            ->assertSee('Kumpulan A')
            ->assertSee(__('Goal Scorers'))
            ->assertSee('Other Scorer')
            ->assertSee('2 jaringan')
            ->assertSee('1 jaringan')
            ->assertSee(__('Goal minute not recorded'))
            ->assertSee(__('Yellow card'))
            ->assertSee(__('Red card'))
            ->assertSeeInOrder([
                'data-match-minute="15"',
                'data-match-minute="70"',
                'data-match-minute="unknown"',
            ], false);
    }

    public function test_upcoming_match_details_show_no_fabricated_score_or_events(): void
    {
        $manager = User::factory()->create();
        $group = Kumpulan::create(['nama_kumpulan' => 'Kumpulan B']);
        $alpha = $this->createTeam('KV Alpha', $group, $manager);
        $bravo = $this->createTeam('KV Bravo', $group, $manager);
        $match = $this->createMatch($group, $alpha, $bravo, '2026-11-14');

        $this->get(route('matches.show', $match))
            ->assertOk()
            ->assertSee('VS')
            ->assertSee(__('Upcoming'))
            ->assertSee(__('No goals have been recorded for this match.'))
            ->assertSee(__('No match events have been recorded.'))
            ->assertDontSee('0 - 0');
    }

    public function test_missing_match_details_return_not_found(): void
    {
        $this->get(route('matches.show', 999999))->assertNotFound();
    }

    private function createTeam(string $name, Kumpulan $group, User $manager, ?string $logo = null): Pasukan
    {
        if (Pasukan::query()->where('id_pengurus', $manager->id)->exists()) {
            $manager = User::factory()->create();
        }

        return Pasukan::create([
            'nama_pasukan' => $name,
            'negeri' => 'Melaka',
            'id_pengurus' => $manager->id,
            'id_kumpulan' => $group->id,
            'logo' => $logo,
        ]);
    }

    private function createPlayer(Pasukan $team, string $name, int $number): Pemain
    {
        return Pemain::create([
            'id_pasukan' => $team->id,
            'nama' => $name,
            'no_ic' => sprintf('%012d', $number),
            'no_jersi' => $number,
            'umur' => 20,
            'position' => 'Forward',
        ]);
    }

    private function createMatch(
        Kumpulan $group,
        Pasukan $team1,
        Pasukan $team2,
        string $date,
        ?int $score1 = null,
        ?int $score2 = null,
    ): Perlawanan {
        return Perlawanan::create([
            'id_kumpulan' => $group->id,
            'id_pasukan_1' => $team1->id,
            'id_pasukan_2' => $team2->id,
            'tarikh' => $date,
            'masa' => '10:00:00',
            'tempat' => 'Test Stadium',
            'skor_pasukan_1' => $score1,
            'skor_pasukan_2' => $score2,
        ]);
    }
}
