<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Genealogy: the people of the family tree, who is whose parent and who married whom.
 *
 * Birth and death are partial dates kept as text ("1948", "1948-05", "1948-05-03").
 * Siblings are not stored: they are the people who share a parent. Deleting a person
 * takes their parent links and marriages with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('genealogy_people', function (Blueprint $table) {
            $table->id();
            $table->string('given_name')->nullable();
            $table->string('surname')->nullable();
            $table->string('maiden_name')->nullable();
            $table->string('sex', 1)->nullable();
            $table->string('birth', 10)->nullable();
            $table->string('death', 10)->nullable();
            $table->string('place')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_unknown')->default(false);
            $table->boolean('is_me')->default(false);
            $table->timestamps();
        });

        Schema::create('genealogy_parent_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('genealogy_people')->cascadeOnDelete();
            $table->foreignId('parent_id')->constrained('genealogy_people')->cascadeOnDelete();

            $table->unique(['child_id', 'parent_id']);
        });

        Schema::create('genealogy_marriages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_a_id')->constrained('genealogy_people')->cascadeOnDelete();
            $table->foreignId('person_b_id')->constrained('genealogy_people')->cascadeOnDelete();
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedSmallInteger('end_year')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('genealogy_marriages');
        Schema::dropIfExists('genealogy_parent_links');
        Schema::dropIfExists('genealogy_people');
    }
};
