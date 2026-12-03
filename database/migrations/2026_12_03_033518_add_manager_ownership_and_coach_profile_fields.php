<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $teams = DB::table('pasukan')->orderBy('id')->get();

        if ($teams->isNotEmpty()) {
            $managerIds = DB::table('users')
                ->where('role', 'team_manager')
                ->orderBy('id')
                ->pluck('id')
                ->all();
            $targetManagerCount = max(8, $teams->count());

            $legacyManager = DB::table('users')
                ->where('email', 'user@gmail.com')
                ->where('role', 'team_manager')
                ->first();

            if ($legacyManager !== null) {
                $password = Str::password(32);
                DB::table('users')->where('id', $legacyManager->id)->update([
                    'password' => Hash::make($password),
                    'updated_at' => now(),
                ]);
                fwrite(STDOUT, "Team manager user@gmail.com | generated password: {$password}\n");
            }

            while (count($managerIds) < $targetManagerCount) {
                $number = count($managerIds) + 1;
                $email = $number === 1 ? 'user@gmail.com' : "manager{$number}@kickhub.local";

                while (DB::table('users')->where('email', $email)->exists()) {
                    $number++;
                    $email = "manager{$number}@kickhub.local";
                }

                $password = Str::password(32);
                $managerIds[] = DB::table('users')->insertGetId([
                    'name' => 'Team Manager '.$number,
                    'email' => $email,
                    'email_verified_at' => now(),
                    'password' => Hash::make($password),
                    'role' => 'team_manager',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                fwrite(STDOUT, "Created team manager {$email}; generated password: {$password}\n");
            }

            $usedManagerIds = [];
            $nextManagerIndex = 0;

            foreach ($teams as $team) {
                $ownerIsAvailable = in_array($team->id_pengurus, $managerIds, true)
                    && ! in_array($team->id_pengurus, $usedManagerIds, true);

                if ($ownerIsAvailable) {
                    $managerId = $team->id_pengurus;
                } else {
                    while (in_array($managerIds[$nextManagerIndex], $usedManagerIds, true)) {
                        $nextManagerIndex++;
                    }

                    $managerId = $managerIds[$nextManagerIndex++];
                    DB::table('pasukan')->where('id', $team->id)->update(['id_pengurus' => $managerId]);
                }

                $usedManagerIds[] = $managerId;
            }
        }

        Schema::table('pasukan', function (Blueprint $table): void {
            $table->unique('id_pengurus');
        });

        Schema::table('jurulatih', function (Blueprint $table): void {
            $table->string('gambar')->nullable();
            $table->text('pencapaian')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jurulatih', function (Blueprint $table): void {
            $table->dropColumn(['gambar', 'pencapaian']);
        });

        Schema::table('pasukan', function (Blueprint $table): void {
            $table->dropUnique(['id_pengurus']);
        });
    }
};
