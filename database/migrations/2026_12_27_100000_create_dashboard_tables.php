<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables of the Entertainment and Finance modules, moved from the personal-dashboard
 * app. Column names and value formats (ISO date strings, amounts in cents, JSON kept
 * as text) stay as they were there, because the moved code reads them unchanged.
 */
return new class extends Migration
{
    private const ENEBA_SHOP_ID = 1000;

    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->increments('id');
            $table->string('title');
            $table->string('cover_image')->nullable();
            $table->string('hero_image')->nullable();
            $table->string('developer')->nullable();
            $table->string('publisher')->nullable();
            $table->string('country')->nullable();
            $table->string('release_date', 32)->nullable();
            $table->string('status', 32);
            $table->string('priority', 32)->nullable();
            $table->integer('playing_now')->default(0);
            $table->integer('weak_hardware')->default(0);
            $table->integer('coop_together')->default(0);
            $table->string('completion', 32)->nullable();
            $table->string('badge', 32)->nullable();
            $table->text('badge_note')->nullable();
            $table->text('owned_on')->default(new Expression("('[]')"));
            $table->text('note')->nullable();
            $table->string('purchase_date', 32)->nullable();
            $table->integer('purchase_price_cents')->nullable();
            $table->string('started_at', 32)->nullable();
            $table->string('finished_at', 32)->nullable();
            $table->double('playtime_hours')->nullable();
            $table->integer('playtime_approx')->default(1);
            $table->integer('steam_score')->nullable();
            $table->string('steam_label')->nullable();
            $table->integer('critic_score')->nullable();
            $table->double('hltb_main')->nullable();
            $table->double('hltb_extra')->nullable();
            $table->double('hltb_complete')->nullable();
            $table->string('created_at', 32);
            $table->string('status_changed_at', 32);
            $table->string('updated_at', 32);
            $table->unsignedBigInteger('igdb_id')->nullable()->index();
            $table->string('steam_app_id', 32)->nullable();
            $table->longText('api_snapshot')->nullable();
            $table->unsignedInteger('sequel_of')->nullable()->index();
            $table->integer('sequel_always_show')->default(0);
            $table->foreign('sequel_of')->references('id')->on('games')->nullOnDelete();
        });

        Schema::create('genres', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100)->unique();
            $table->string('source', 32)->default('manual');
        });

        Schema::create('game_genres', function (Blueprint $table) {
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('genre_id');
            $table->primary(['game_id', 'genre_id']);
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
            $table->foreign('genre_id')->references('id')->on('genres')->cascadeOnDelete();
        });

        Schema::create('dashboard_settings', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->longText('value');
        });

        Schema::create('dlcs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('game_id')->index();
            $table->unsignedBigInteger('igdb_id')->nullable();
            $table->string('title');
            $table->string('kind', 32)->nullable();
            $table->text('image_url')->nullable();
            $table->string('release_date', 32)->nullable();
            $table->string('status', 32)->nullable();
            $table->integer('hidden')->default(0);
            $table->string('purchase_date', 32)->nullable();
            $table->integer('purchase_price_cents')->nullable();
            $table->text('note')->nullable();
            $table->string('created_at', 32);
            $table->string('updated_at', 32);
            $table->unique(['game_id', 'igdb_id']);
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
        });

        Schema::create('api_changes', function (Blueprint $table) {
            $table->unsignedInteger('game_id');
            $table->string('field', 64);
            $table->longText('api_value')->nullable();
            $table->integer('rejected')->default(0);
            $table->string('detected_at', 32);
            $table->primary(['game_id', 'field']);
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->integer('enabled')->default(0);
            $table->integer('games')->nullable();
            $table->string('last_checked_at', 32)->nullable();
            $table->text('last_error')->nullable();
            $table->string('source', 32)->default('itad');
        });

        DB::table('shops')->insert([
            'id' => self::ENEBA_SHOP_ID, 'name' => 'Eneba', 'enabled' => 1, 'games' => null, 'source' => 'eneba',
        ]);

        Schema::create('price_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('game_id')->nullable()->unique();
            $table->unsignedInteger('dlc_id')->nullable()->unique();
            $table->string('itad_id', 64)->nullable();
            $table->string('itad_title')->nullable();
            $table->string('match_state', 32)->default('new');
            $table->longText('candidates')->nullable();
            $table->string('threshold_rule', 32)->nullable();
            $table->integer('threshold_value')->nullable();
            $table->integer('history_low_cents')->nullable();
            $table->string('history_low_shop')->nullable();
            $table->integer('best_cents')->nullable();
            $table->integer('best_regular_cents')->nullable();
            $table->integer('best_cut')->nullable();
            $table->integer('best_shop_id')->nullable();
            $table->text('best_url')->nullable();
            $table->string('best_voucher')->nullable();
            $table->longText('offers')->nullable();
            $table->integer('deal')->default(0);
            $table->string('deal_since', 32)->nullable();
            $table->string('checked_at', 32)->nullable();
            $table->longText('bundles')->nullable();
            $table->longText('eneba_offer')->nullable();
            $table->string('eneba_checked_at', 32)->nullable();
            $table->string('deal_seen_at', 32)->nullable();
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
            $table->foreign('dlc_id')->references('id')->on('dlcs')->cascadeOnDelete();
        });

        Schema::create('price_history', function (Blueprint $table) {
            $table->unsignedInteger('item_id');
            $table->integer('shop_id');
            $table->integer('price_cents');
            $table->integer('regular_cents')->nullable();
            $table->integer('cut')->nullable();
            $table->string('checked_at', 32);
            $table->index(['item_id', 'checked_at']);
            $table->foreign('item_id')->references('id')->on('price_items')->cascadeOnDelete();
        });

        Schema::create('deal_reports', function (Blueprint $table) {
            $table->unsignedInteger('item_id')->primary();
            $table->string('started_at', 32);
            $table->integer('first_cents');
            $table->integer('reported_cents');
            $table->string('reported_at', 32);
            $table->string('ended_at', 32)->nullable();
            $table->foreign('item_id')->references('id')->on('price_items')->cascadeOnDelete();
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name');
            $table->bigInteger('target_cents');
            $table->string('target_date', 32);
            $table->integer('position')->default(0);
        });

        Schema::create('savings_entries', function (Blueprint $table) {
            $table->string('date', 10)->primary();
            $table->bigInteger('balance_cents');
            $table->text('note')->default(new Expression("('')"));
        });

        Schema::create('recommendations', function (Blueprint $table) {
            $table->unsignedBigInteger('igdb_id')->primary();
            $table->string('section', 32);
            $table->double('score');
            $table->text('reason')->default(new Expression("('')"));
            $table->longText('data');
            $table->string('computed_at', 32);
        });

        Schema::create('recommendation_dismissed', function (Blueprint $table) {
            $table->unsignedBigInteger('igdb_id')->primary();
            $table->string('title');
            $table->string('dismissed_at', 32);
        });

        Schema::create('sequel_suggestion_rejected', function (Blueprint $table) {
            $table->unsignedInteger('game_id');
            $table->unsignedInteger('previous_id');
            $table->primary(['game_id', 'previous_id']);
            $table->foreign('game_id')->references('id')->on('games')->cascadeOnDelete();
            $table->foreign('previous_id')->references('id')->on('games')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach ([
            'sequel_suggestion_rejected', 'recommendation_dismissed', 'recommendations', 'savings_entries',
            'savings_goals', 'deal_reports', 'price_history', 'price_items', 'shops', 'api_changes', 'dlcs',
            'dashboard_settings', 'game_genres', 'genres', 'games',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
