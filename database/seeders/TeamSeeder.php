<?php

namespace Database\Seeders;

use App\Models\Kumpulan;
use App\Models\Pasukan;
use App\Models\User;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call(TeamManagerSeeder::class);

        $managerEmails = [
            'user@gmail.com',
            'manager2@kickhub.local',
            'manager3@kickhub.local',
            'manager4@kickhub.local',
            'manager5@kickhub.local',
            'manager6@kickhub.local',
            'manager7@kickhub.local',
            'manager8@kickhub.local',
        ];
        $managers = User::query()
            ->whereIn('email', $managerEmails)
            ->get()
            ->keyBy('email');

        $groups = [
            'Kumpulan A' => Kumpulan::firstOrCreate(['nama_kumpulan' => 'Kumpulan A']),
            'Kumpulan B' => Kumpulan::firstOrCreate(['nama_kumpulan' => 'Kumpulan B']),
        ];

        $teams = [
            'Kumpulan A' => [
                'KV Datuk Seri Abu Zahar Isnin' => 'Melaka',
                'KV Kuala Klawang' => 'Negeri Sembilan',
                'KV Port Dickson' => 'Negeri Sembilan',
                'KV Melaka Tengah' => 'Melaka',
            ],
            'Kumpulan B' => [
                'KV Ampangan' => 'Negeri Sembilan',
                'KV Datuk Seri Mohd Zain' => 'Melaka',
                'KV Datuk Lela Maharaja' => 'Negeri Sembilan',
                'KV Juaseh' => 'Negeri Sembilan',
            ],
        ];

        $teamLogos = [
            'KV Datuk Seri Abu Zahar Isnin' => 'images/kvdsazi.jpg',
            'KV Kuala Klawang' => null,
            'KV Port Dickson' => null,
            'KV Melaka Tengah' => null,
            'KV Ampangan' => null,
            'KV Datuk Seri Mohd Zain' => null,
            'KV Datuk Lela Maharaja' => null,
            'KV Juaseh' => null,
        ];

        $managerIndex = 0;

        foreach ($teams as $groupName => $teamsInGroup) {
            foreach ($teamsInGroup as $teamName => $state) {
                Pasukan::updateOrCreate(
                    ['nama_pasukan' => $teamName],
                    [
                        'nama_kolej' => $state,
                        'id_pengurus' => $managers[$managerEmails[$managerIndex++]]->id,
                        'id_kumpulan' => $groups[$groupName]->id,
                        'logo' => $teamLogos[$teamName] ?? null,
                    ],
                );
            }
        }
    }
}
