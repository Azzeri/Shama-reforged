<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Films and series: the shared library, the streaming services with the subscribed ones
 * ticked, which library titles are on those services (to tell when one newly appears), the
 * cached recommendations and the titles dismissed from them for good. A title is identified
 * by its TMDB id and its type (TMDB numbers films and series separately).
 *
 * Each of the two viewers has an own state per title (wants to watch, watched or none);
 * a title nobody has a state for is "to check".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movie_titles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tmdb_id');
            $table->string('media_type', 10);
            $table->string('imdb_id', 20)->nullable();
            $table->string('title');
            $table->string('original_title')->nullable();
            $table->date('release_date')->nullable();
            $table->text('overview')->nullable();
            $table->string('poster_path')->nullable();
            $table->string('trailer_key', 40)->nullable();
            $table->json('genres')->nullable();
            $table->unsignedSmallInteger('runtime')->nullable();
            $table->unsignedSmallInteger('seasons')->nullable();
            $table->unsignedSmallInteger('episodes')->nullable();
            $table->json('ratings')->nullable();
            $table->json('providers')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->string('state_me', 10)->nullable();
            $table->string('state_partner', 10)->nullable();
            $table->date('watched_on')->nullable();
            $table->unsignedTinyInteger('rating_me')->nullable();
            $table->unsignedTinyInteger('rating_partner')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tmdb_id', 'media_type']);
        });

        Schema::create('movie_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('provider_id')->unique();
            $table->string('name');
            $table->string('logo_path')->nullable();
            $table->unsignedInteger('priority')->default(0);
            $table->boolean('subscribed')->default(false);
            $table->timestamps();
        });

        Schema::create('movie_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movie_title_id')->constrained('movie_titles')->cascadeOnDelete();
            $table->unsignedBigInteger('provider_id');
            $table->string('provider_name');
            $table->timestamp('announced_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['movie_title_id', 'provider_id']);
        });

        Schema::create('movie_recommendations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tmdb_id');
            $table->string('media_type', 10);
            $table->string('section', 20);
            $table->float('score')->default(0);
            $table->string('title');
            $table->date('release_date')->nullable();
            $table->string('poster_path')->nullable();
            $table->text('overview')->nullable();
            $table->float('rating')->nullable();
            $table->json('seeds')->nullable();
            $table->json('providers')->nullable();
            $table->timestamp('computed_at');

            $table->unique(['tmdb_id', 'media_type', 'section']);
        });

        Schema::create('movie_dismissals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tmdb_id');
            $table->string('media_type', 10);
            $table->string('title');
            $table->timestamps();

            $table->unique(['tmdb_id', 'media_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movie_dismissals');
        Schema::dropIfExists('movie_recommendations');
        Schema::dropIfExists('movie_availabilities');
        Schema::dropIfExists('movie_services');
        Schema::dropIfExists('movie_titles');
    }
};
