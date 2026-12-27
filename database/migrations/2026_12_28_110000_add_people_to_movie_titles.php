<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Films and series: who made a title (directors of a film, creators of a series) and its
 * top-billed cast, as lists of names.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movie_titles', function (Blueprint $table) {
            $table->json('directors')->nullable()->after('genres');
            $table->json('cast')->nullable()->after('directors');
        });
    }

    public function down(): void
    {
        Schema::table('movie_titles', function (Blueprint $table) {
            $table->dropColumn(['directors', 'cast']);
        });
    }
};
