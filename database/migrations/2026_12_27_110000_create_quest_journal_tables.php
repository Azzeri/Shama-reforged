<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quest Journal: quest lists taken from UESP, the progress marked on them and
 * the copies made before every update and import.
 *
 * Times are kept as the ISO strings the old app wrote ("2026-11-03T15:53:13Z"),
 * so an exported progress file reads back exactly as it was written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quest_sources', function (Blueprint $table) {
            $table->string('source', 16)->primary();
            $table->string('list_updated_at', 32)->nullable();
            $table->unsignedBigInteger('list_rev')->nullable();
            $table->json('last_update')->nullable();
        });

        Schema::create('quest_quests', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $table->unsignedInteger('position');
            $this->key($table->string('quest_key', 500));
            $table->string('page', 500);
            $table->string('section');
            $table->string('group_name');
            $table->string('header', 500);
            $table->string('giver');
            $table->string('place');
            $table->string('name', 500);
            $table->text('description');
            $table->string('url', 1000);
            $table->unsignedBigInteger('rev')->nullable();
            $table->string('first_seen', 32)->nullable();

            $table->unique(['source', 'quest_key']);
            $table->index(['source', 'position']);
        });

        Schema::create('quest_progress', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $this->key($table->string('quest_key', 500));
            $table->string('state', 16);
            $table->string('marked_at', 32);
            $table->unsignedBigInteger('rev')->nullable();
            $table->string('page', 500);
            $table->string('name', 500);
            $table->string('url', 1000);
            $table->string('section');
            $table->string('group_name');
            $table->string('header', 500);
            $table->text('description');

            $table->unique(['source', 'quest_key']);
        });

        Schema::create('quest_backups', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $table->string('reason', 16);
            $table->string('made_at', 32);
            $table->longText('list');
            $table->longText('progress');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quest_backups');
        Schema::dropIfExists('quest_progress');
        Schema::dropIfExists('quest_quests');
        Schema::dropIfExists('quest_sources');
    }

    /**
     * Quest keys are wiki page names: on MySQL they must compare byte by byte,
     * the default collation would treat "Cafe" and "Café" as the same key.
     */
    private function key(ColumnDefinition $column): void
    {
        if (DB::getDriverName() === 'mysql') {
            $column->collation('utf8mb4_bin');
        }
    }
};
