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
        Schema::table('pemain', function (Blueprint $table) {
            $table->renameColumn('no_telefon_bimbut', 'no_telefon_bimbit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pemain', function (Blueprint $table) {
            $table->renameColumn('no_telefon_bimbit', 'no_telefon_bimbut');
        });
    }
};
