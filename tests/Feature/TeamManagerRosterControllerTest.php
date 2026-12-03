<?php

namespace Tests\Feature;

use App\Models\Jurulatih;
use App\Models\Pasukan;
use App\Models\Pemain;
use App\Models\PencapaianPemain;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamManagerRosterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_dashboard_links_to_team_view_instead_of_tournament_statistics(): void
    {
        $manager = $this->createManager('dashboard-manager@example.test');
        $this->createTeam($manager, 'Alpha FC');

        $this->actingAs($manager)
            ->get(route('team-manager.dashboard'))
            ->assertOk()
            ->assertSee('Team View')
            ->assertSee('href="'.route('team-manager.team-view').'"', false)
            ->assertDontSee('Tournament Statistics');
    }

    public function test_manager_can_view_and_manage_only_their_assigned_team(): void
    {
        $manager = $this->createManager('manager-one@example.test');
        $otherManager = $this->createManager('manager-two@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $otherTeam = $this->createTeam($otherManager, 'Bravo FC');
        $this->createPlayer($team, 'Alpha Player');
        $otherPlayer = $this->createPlayer($otherTeam, 'Bravo Player');
        $team->jurulatih()->create(['nama' => 'Alpha Coach', 'umur' => 42]);
        $otherTeam->jurulatih()->create(['nama' => 'Bravo Coach', 'umur' => 43]);

        $this->actingAs($manager)
            ->get(route('team-manager.team-view'))
            ->assertOk()
            ->assertSee('Alpha FC')
            ->assertDontSee('Bravo FC')
            ->assertSee('href="'.route('team-manager.players.index').'"', false)
            ->assertSee('href="'.route('team-manager.coaches.index').'"', false);

        $this->get(route('team-manager.players.index'))
            ->assertOk()
            ->assertSee('Alpha Player')
            ->assertDontSee('Alpha Coach')
            ->assertDontSee('Bravo Player')
            ->assertDontSee('Bravo FC');

        $this->get(route('team-manager.coaches.index'))
            ->assertOk()
            ->assertSee('Alpha Coach')
            ->assertDontSee('Alpha Player')
            ->assertDontSee('Bravo Coach')
            ->assertDontSee('Bravo FC');

        $this->get(route('team-manager.players.edit', $otherPlayer))
            ->assertNotFound();

        $this->put(route('team-manager.players.update', $otherPlayer), [
            'name' => 'Changed by another team',
            'national_id' => $otherPlayer->no_ic,
            'jersey_number' => 12,
            'age' => 20,
            'role' => 'Player',
            'position' => 'Forward',
        ])->assertNotFound();

        $this->assertSame('Bravo Player', $otherPlayer->refresh()->nama);
        $this->assertDatabaseHas('pasukan', [
            'id' => $otherTeam->id,
            'id_pengurus' => $otherManager->id,
        ]);
    }

    public function test_manager_can_create_and_update_a_player_with_a_profile_picture(): void
    {
        Storage::fake('public');
        $manager = $this->createManager('manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');

        $this->actingAs($manager)
            ->post(route('team-manager.players.store'), [
                'player_name' => 'New Player',
                'player_national_id' => '123456789012',
                'player_jersey_number' => 12,
                'player_age' => 21,
                'player_role' => 'Captain',
                'player_position' => 'Midfielder',
                'player_image' => $this->pngUpload('player.png'),
            ])
            ->assertRedirect(route('team-manager.players.index'));

        $player = Pemain::query()->where('no_ic', '123456789012')->firstOrFail();
        $oldPicture = Str::after($player->gambar, 'storage/');
        Storage::disk('public')->assertExists($oldPicture);

        $this->get(route('team-manager.players.edit', $player))
            ->assertOk()
            ->assertSee('name="role"', false)
            ->assertSee('Vice Captain')
            ->assertDontSee('Demo Player');

        $this->put(route('team-manager.players.update', $player), [
            'name' => 'Updated Player',
            'national_id' => '123456789012',
            'jersey_number' => 8,
            'age' => 22,
            'role' => 'Vice Captain',
            'position' => 'Goalkeeper',
            'player_image' => $this->pngUpload('updated-player.png'),
            'achievements' => [
                ['name' => 'Cup Winner', 'year' => 2025, 'level' => 'National'],
            ],
        ])
            ->assertRedirect(route('team-manager.players.edit', $player))
            ->assertSessionHas('status', 'Player details updated successfully.');

        $player->refresh();
        $newPicture = Str::after($player->gambar, 'storage/');
        Storage::disk('public')->assertMissing($oldPicture);
        Storage::disk('public')->assertExists($newPicture);
        $this->assertDatabaseHas('pemain', [
            'id' => $player->id,
            'id_pasukan' => $team->id,
            'nama' => 'Updated Player',
            'role_pemain' => 'Vice Captain',
        ]);
        $this->assertDatabaseHas('pencapaian_pemain', [
            'id_pemain' => $player->id,
            'nama_pencapaian' => 'Cup Winner',
            'tahun' => 2025,
        ]);
    }

    public function test_manager_cannot_register_a_player_with_a_role_outside_the_three_choices(): void
    {
        $manager = $this->createManager('invalid-role@example.test');
        $this->createTeam($manager, 'Alpha FC');

        $this->actingAs($manager)
            ->from(route('team-manager.team-view'))
            ->post(route('team-manager.players.store'), [
                'player_name' => 'Invalid Role Player',
                'player_national_id' => '987654321012',
                'player_jersey_number' => 7,
                'player_role' => 'Demo Player',
                'player_position' => 'Forward',
            ])
            ->assertSessionHasErrors('player_role');

        $this->assertDatabaseCount('pemain', 0);
    }

    public function test_manager_can_create_update_and_delete_a_coach_with_achievements_and_picture(): void
    {
        Storage::fake('public');
        $manager = $this->createManager('coach-manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');

        $this->actingAs($manager)
            ->post(route('team-manager.coaches.store'), [
                'coach_name' => 'New Coach',
                'coach_age' => 42,
                'coach_achievements' => 'Regional champion',
                'coach_image' => $this->pngUpload('coach.png'),
            ])
            ->assertRedirect(route('team-manager.coaches.index'));

        $coach = Jurulatih::query()->where('id_pasukan', $team->id)->firstOrFail();
        $oldPicture = Str::after($coach->gambar, 'storage/');
        Storage::disk('public')->assertExists($oldPicture);

        $this->put(route('team-manager.coaches.update', $coach), [
            'coach_name' => 'Updated Coach',
            'coach_age' => 44,
            'coach_achievements' => 'National finalist',
            'coach_image' => $this->pngUpload('updated-coach.png'),
        ])
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', 'Coach details updated successfully.');

        $coach->refresh();
        $newPicture = Str::after($coach->gambar, 'storage/');
        Storage::disk('public')->assertMissing($oldPicture);
        Storage::disk('public')->assertExists($newPicture);
        $this->assertSame('Updated Coach', $coach->nama);
        $this->assertSame('National finalist', $coach->pencapaian);

        $this->delete(route('team-manager.coaches.destroy', $coach))
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', 'Coach deleted successfully.');

        $this->assertModelMissing($coach);
        Storage::disk('public')->assertMissing($newPicture);
    }

    public function test_manager_can_delete_individual_and_all_roster_records(): void
    {
        $manager = $this->createManager('delete-manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $player = $this->createPlayer($team, 'Player to delete');
        $achievement = PencapaianPemain::create([
            'id_pemain' => $player->id,
            'nama_pencapaian' => 'Team award',
            'tahun' => 2024,
            'peringkat' => 'Regional',
        ]);
        $coach = $team->jurulatih()->create([
            'nama' => 'Coach to delete',
            'umur' => 41,
        ]);

        $this->actingAs($manager)
            ->get(route('team-manager.players.index'))
            ->assertOk()
            ->assertSee('Delete All Players')
            ->assertDontSee('Delete All Coaches')
            ->assertSee('confirm(', false);

        $this->get(route('team-manager.coaches.index'))
            ->assertOk()
            ->assertSee('Delete All Coaches')
            ->assertDontSee('Delete All Players');

        $this->delete(route('team-manager.players.destroy', $player))
            ->assertRedirect(route('team-manager.players.index'));
        $this->assertModelMissing($player);
        $this->assertModelMissing($achievement);

        $remainingPlayer = $this->createPlayer($team, 'Remaining Player');
        $this->delete(route('team-manager.players.destroy-all'))
            ->assertRedirect(route('team-manager.players.index'))
            ->assertSessionHas('status', 'All players deleted successfully.');
        $this->assertModelMissing($remainingPlayer);

        $this->delete(route('team-manager.coaches.destroy-all'))
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', 'All coaches deleted successfully.');
        $this->assertModelMissing($coach);
        $this->assertSame(0, $team->pemain()->count());
        $this->assertSame(0, $team->jurulatih()->count());
    }

    public function test_manager_registration_exports_include_team_data_and_are_logged(): void
    {
        $manager = $this->createManager('export-manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $player = $this->createPlayer($team, 'Export Player');
        PencapaianPemain::create([
            'id_pemain' => $player->id,
            'nama_pencapaian' => 'Cup winner',
            'tahun' => 2025,
            'peringkat' => 'National',
        ]);
        $team->jurulatih()->create([
            'nama' => 'Export Coach',
            'umur' => 45,
            'pencapaian' => 'Regional champion',
        ]);

        $this->actingAs($manager)
            ->get(route('team-manager.players.export'))
            ->assertDownload('players-registration-'.$team->id.'.csv')
            ->assertStreamedContent(
                "\xEF\xBB\xBFName,\"National ID\",\"Jersey Number\",Age,Role,Position,Achievements,\"Profile Picture\"\n".
                "\"Export Player\",{$player->no_ic},{$player->no_jersi},{$player->umur},Player,Forward,\"Cup winner - 2025 - National\",\n",
            );

        $this->get(route('team-manager.coaches.export'))
            ->assertDownload('coaches-registration-'.$team->id.'.csv')
            ->assertStreamedContent(
                "\xEF\xBB\xBFName,Age,Achievements,\"Profile Picture\"\n\"Export Coach\",45,\"Regional champion\",\n",
            );

        $this->assertDatabaseCount('eksport_excel', 2);
        $this->assertDatabaseHas('eksport_excel', [
            'id_pasukan' => $team->id,
            'id_pengurus' => $manager->id,
            'nama_fail_excel' => 'players-registration-'.$team->id.'.csv',
        ]);
    }

    public function test_manager_role_is_required_and_managers_cannot_own_two_teams(): void
    {
        $manager = $this->createManager('single-team@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $official = User::factory()->create(['role' => User::ROLE_TECHNICAL_OFFICIAL]);

        $this->get(route('team-manager.team-view'))
            ->assertRedirect(route('login'));
        $this->get(route('team-manager.players.index'))
            ->assertRedirect(route('login'));
        $this->get(route('team-manager.coaches.index'))
            ->assertRedirect(route('login'));

        $this->actingAs($official)
            ->get(route('team-manager.team-view'))
            ->assertForbidden();
        $this->get(route('team-manager.players.index'))
            ->assertForbidden();
        $this->get(route('team-manager.coaches.index'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('team-manager.team-view'))
            ->assertOk()
            ->assertSee($team->nama_pasukan);

        $unassignedManager = $this->createManager('unassigned@example.test');
        $this->actingAs($unassignedManager)
            ->get(route('team-manager.team-view'))
            ->assertNotFound();
        $this->get(route('team-manager.players.index'))
            ->assertNotFound();
        $this->get(route('team-manager.coaches.index'))
            ->assertNotFound();

        $this->expectException(QueryException::class);
        $this->createTeam($manager, 'Second team');
    }

    private function createManager(string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role' => User::ROLE_TEAM_MANAGER,
        ]);
    }

    private function createTeam(User $manager, string $name): Pasukan
    {
        return Pasukan::create([
            'nama_pasukan' => $name,
            'nama_kolej' => 'Melaka',
            'id_pengurus' => $manager->id,
        ]);
    }

    private function createPlayer(Pasukan $team, string $name): Pemain
    {
        return $team->pemain()->create([
            'nama' => $name,
            'no_ic' => fake()->unique()->numerify('############'),
            'no_jersi' => fake()->numberBetween(1, 99),
            'umur' => 20,
            'role_pemain' => 'Player',
            'position' => 'Forward',
        ]);
    }

    private function pngUpload(string $name): UploadedFile
    {
        $content = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jXtgAAAAASUVORK5CYII=',
            true,
        );

        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
