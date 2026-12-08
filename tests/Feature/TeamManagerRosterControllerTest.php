<?php

namespace Tests\Feature;

use App\Models\Pasukan;
use App\Models\Pemain;
use App\Models\PencapaianPemain;
use App\Models\User;
use Illuminate\Contracts\Process\ProcessResult as ProcessResultContract;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\TemplateProcessor;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;
use ZipArchive;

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
            ->assertSee(__('Team View'))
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
            ->assertSee(__('Export Borang'))
            ->assertSee('1. V01-Borang Pendaftaran Individu')
            ->assertSee('2. Borang Perakuan Kesihatan')
            ->assertSee('3. Borang Akuan Rakaman')
            ->assertSee('href="'.route('team-manager.players.export', ['form' => 'registration']).'"', false)
            ->assertSee('href="'.route('team-manager.players.export', ['form' => 'health']).'"', false)
            ->assertSee('href="'.route('team-manager.players.export', ['form' => 'recording']).'"', false)
            ->assertDontSee('Alpha Coach')
            ->assertDontSee('Bravo Player')
            ->assertDontSee('Bravo FC');

        $this->get(route('team-manager.coaches.index'))
            ->assertOk()
            ->assertSee('Alpha Coach')
            ->assertDontSee('Export coach registration form')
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

    public function test_manager_can_update_a_player_with_a_profile_picture(): void
    {
        Storage::fake('public');
        $manager = $this->createManager('manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $player = $this->createPlayer($team, 'Existing Player');
        $oldPicture = $this->pngUpload('player.png')->storePublicly('rosters/players', 'public');
        $player->update(['gambar' => 'storage/'.$oldPicture]);

        Storage::disk('public')->assertExists($oldPicture);

        $this->actingAs($manager)
            ->get(route('team-manager.players.edit', $player))
            ->assertOk()
            ->assertSee('name="role"', false)
            ->assertSee(__('Vice Captain'))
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
            ->assertSessionHas('status', __('Player details updated successfully.'));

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

    public function test_manager_cannot_add_players_or_coaches(): void
    {
        $manager = $this->createManager('no-add-manager@example.test');
        $this->createTeam($manager, 'Alpha FC');

        $this->actingAs($manager)
            ->get(route('team-manager.players.index'))
            ->assertOk()
            ->assertDontSee('Add players')
            ->assertDontSee('Add one player');

        $this->get(route('team-manager.coaches.index'))
            ->assertOk()
            ->assertDontSee('Add coaches')
            ->assertDontSee('Add one coach');

        $this->post('/team-manager/team-view/players')
            ->assertMethodNotAllowed();
        $this->post('/team-manager/team-view/coaches')
            ->assertMethodNotAllowed();

        $this->assertDatabaseCount('pemain', 0);
        $this->assertDatabaseCount('jurulatih', 0);
    }

    public function test_manager_can_update_and_delete_a_coach_with_achievements_and_picture(): void
    {
        Storage::fake('public');
        $manager = $this->createManager('coach-manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $coach = $team->jurulatih()->create([
            'nama' => 'Existing Coach',
            'umur' => 42,
            'pencapaian' => 'Regional champion',
        ]);
        $oldPicture = $this->pngUpload('coach.png')->storePublicly('rosters/coaches', 'public');
        $coach->update(['gambar' => 'storage/'.$oldPicture]);
        Storage::disk('public')->assertExists($oldPicture);

        $this->actingAs($manager)
            ->put(route('team-manager.coaches.update', $coach), [
                'coach_name' => 'Updated Coach',
                'coach_age' => 44,
                'coach_achievements' => 'National finalist',
                'coach_image' => $this->pngUpload('updated-coach.png'),
            ])
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', __('Coach details updated successfully.'));

        $coach->refresh();
        $newPicture = Str::after($coach->gambar, 'storage/');
        Storage::disk('public')->assertMissing($oldPicture);
        Storage::disk('public')->assertExists($newPicture);
        $this->assertSame('Updated Coach', $coach->nama);
        $this->assertSame('National finalist', $coach->pencapaian);

        $this->delete(route('team-manager.coaches.destroy', $coach))
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', __('Coach deleted successfully.'));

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
            ->assertSee(__('Delete All Players'))
            ->assertDontSee('Delete All Coaches')
            ->assertSee('confirm(', false);

        $this->get(route('team-manager.coaches.index'))
            ->assertOk()
            ->assertSee(__('Delete All Coaches'))
            ->assertDontSee('Delete All Players');

        $this->delete(route('team-manager.players.destroy', $player))
            ->assertRedirect(route('team-manager.players.index'));
        $this->assertModelMissing($player);
        $this->assertModelMissing($achievement);

        $remainingPlayer = $this->createPlayer($team, 'Remaining Player');
        $this->delete(route('team-manager.players.destroy-all'))
            ->assertRedirect(route('team-manager.players.index'))
            ->assertSessionHas('status', __('All players deleted successfully.'));
        $this->assertModelMissing($remainingPlayer);

        $this->delete(route('team-manager.coaches.destroy-all'))
            ->assertRedirect(route('team-manager.coaches.index'))
            ->assertSessionHas('status', __('All coaches deleted successfully.'));
        $this->assertModelMissing($coach);
        $this->assertSame(0, $team->pemain()->count());
        $this->assertSame(0, $team->jurulatih()->count());
    }

    public function test_manager_can_export_each_registration_form_and_log_downloads(): void
    {
        $manager = $this->createManager('export-manager@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $player = $this->createPlayer($team, 'Export Player');
        $processAttempts = 0;

        Process::fake(function (PendingProcess $process) use ($player, $team, &$processAttempts): ProcessResultContract {
            $processAttempts++;

            if ($processAttempts === 1) {
                return Process::result('', 'Error: source file could not be loaded', 1);
            }

            $command = $process->command;
            $docxPath = $command[7];
            $outputDirectory = $command[6];
            $docx = new ZipArchive;
            $this->assertTrue($docx->open($docxPath));
            $xml = $docx->getFromName('word/document.xml');
            $docx->close();
            $this->assertIsString($xml);

            if (str_contains($docxPath, 'V01-')) {
                $this->assertStringContainsString($player->nama, $xml);
                $this->assertStringContainsString($player->no_ic, $xml);
                $this->assertStringNotContainsString('${nama}', $xml);
                $this->assertStringNotContainsString('${no_ic}', $xml);
                $this->assertStringNotContainsString('${gambar}', $xml);
            } elseif (str_contains($docxPath, 'BORANG PERAKUAN KESIHATAN')) {
                $this->assertStringContainsString($player->nama, $xml);
                $this->assertStringContainsString($player->no_ic, $xml);
                $this->assertStringContainsString((string) $player->umur, $xml);
                $this->assertStringContainsString($team->nama_pasukan, $xml);
                $this->assertStringNotContainsString('${nama_pasukan}', $xml);
            } else {
                $this->assertSame([], (new TemplateProcessor($docxPath))->getVariables());
            }

            $pdf = new Fpdi;
            $pdf->AddPage();
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(0, 10, basename($docxPath));
            $pdf->Output(
                'F',
                $outputDirectory.DIRECTORY_SEPARATOR.pathinfo($docxPath, PATHINFO_FILENAME).'.pdf',
            );

            return Process::result();
        });

        $forms = [
            'registration' => 'V01- BORANG PENDAFTARAN INDIVIDU SUKOV ZON MELAKA DAN NEGERI SEMBILAN.pdf',
            'health' => 'BORANG PERAKUAN KESIHATAN SUKOV.pdf',
            'recording' => 'BORANG AKUAN RAKAMAN UNTUK SUKOV.pdf',
        ];
        $downloadPaths = [];

        $this->actingAs($manager);

        foreach ($forms as $formType => $filename) {
            $response = $this->get(route('team-manager.players.export', ['form' => $formType]))
                ->assertOk()
                ->assertDownload($filename)
                ->assertHeader('content-type', 'application/pdf');
            $downloadPaths[] = $response->baseResponse->getFile()->getPathname();

            $this->assertDatabaseHas('eksport_excel', [
                'id_pasukan' => $team->id,
                'id_pengurus' => $manager->id,
                'nama_fail_excel' => $filename,
            ]);
        }

        $this->get(route('team-manager.players.export', ['form' => 'invalid']))
            ->assertSessionHasErrors('form');

        Process::assertRanTimes(
            fn (PendingProcess $process): bool => is_array($process->command)
                && in_array('--convert-to', $process->command, true),
            4,
        );

        foreach ($downloadPaths as $path) {
            File::delete($path);
        }

        $this->assertDatabaseCount('eksport_excel', 3);
    }

    public function test_manager_cannot_export_registration_pdf_without_players(): void
    {
        $manager = $this->createManager('empty-export-manager@example.test');
        $this->createTeam($manager, 'Empty FC');

        $this->actingAs($manager)
            ->get(route('team-manager.players.index'))
            ->assertOk()
            ->assertDontSee('Export Borang');

        $this->get(route('team-manager.players.export'))
            ->assertNotFound();

        $this->assertDatabaseCount('eksport_excel', 0);
    }

    public function test_manager_export_surfaces_libreoffice_error_after_retry(): void
    {
        $manager = $this->createManager('failed-export-manager@example.test');
        $team = $this->createTeam($manager, 'Failed Export FC');
        $this->createPlayer($team, 'Failed Export Player');

        Process::fake(fn (PendingProcess $process): ProcessResultContract => Process::result(
            '',
            'Error: source file could not be loaded',
            1,
        ));

        $this->actingAs($manager)
            ->get(route('team-manager.players.export', ['form' => 'registration']))
            ->assertServerError();

        Process::assertRanTimes(
            fn (PendingProcess $process): bool => is_array($process->command)
                && in_array('--convert-to', $process->command, true),
            2,
        );
        $this->assertDatabaseCount('eksport_excel', 0);
    }

    public function test_manager_role_is_required_and_managers_cannot_own_two_teams(): void
    {
        $manager = $this->createManager('single-team@example.test');
        $team = $this->createTeam($manager, 'Alpha FC');
        $official = User::factory()->create(['role' => User::ROLE_TECHNICAL_OFFICIAL]);

        $this->get(route('team-manager.team-view'))
            ->assertRedirect(route('login'));
        $this->get(route('team-manager.players.export'))
            ->assertRedirect(route('login'));
        $this->get(route('team-manager.players.index'))
            ->assertRedirect(route('login'));
        $this->get(route('team-manager.coaches.index'))
            ->assertRedirect(route('login'));

        $this->actingAs($official)
            ->get(route('team-manager.team-view'))
            ->assertForbidden();
        $this->get(route('team-manager.players.export'))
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
        $this->get(route('team-manager.players.export'))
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
            'negeri' => 'Melaka',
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
