<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pasukan', function (Blueprint $table) {
            $table->renameColumn('nama_kolej', 'negeri');
        });

        Schema::table('pemain', function (Blueprint $table) {
            $table->dropColumn([
                'alamat',
                'program',
                'no_daftar_sekolah',
                'no_giliran_peperiksaan',
                'bangsa',
                'agama',
                'jantina',
                'tarikh_lahir',
                'no_telefon_rumah',
                'no_telefon_bimbit',
                'alahan',
                'kesihatan',
                'nama_penjaga',
                'no_ic_penjaga',
                'telefon_pejabat_penjaga',
                'telefon_bimbit_penjaga',
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pemain', function (Blueprint $table) {
            $table->text('alamat')->nullable();
            $table->string('program')->nullable();
            $table->string('no_daftar_sekolah')->nullable();
            $table->string('no_giliran_peperiksaan')->nullable();
            $table->string('bangsa')->nullable();
            $table->string('agama')->nullable();
            $table->string('jantina')->nullable();
            $table->date('tarikh_lahir')->nullable();
            $table->string('no_telefon_rumah', 20)->nullable();
            $table->string('no_telefon_bimbit', 20)->nullable();
            $table->text('alahan')->nullable();
            $table->json('kesihatan')->nullable();
            $table->string('nama_penjaga')->nullable();
            $table->string('no_ic_penjaga', 12)->nullable();
            $table->string('telefon_pejabat_penjaga', 20)->nullable();
            $table->string('telefon_bimbit_penjaga', 20)->nullable();
        });

        Schema::table('pasukan', function (Blueprint $table) {
            $table->renameColumn('negeri', 'nama_kolej');
        });
    }
};
