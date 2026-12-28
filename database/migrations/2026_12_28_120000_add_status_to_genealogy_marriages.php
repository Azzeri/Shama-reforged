<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What kind of couple two people are: married, divorced or partners who never married.
     * The end year stays and means the year the couple ended.
     */
    public function up(): void
    {
        Schema::table('genealogy_marriages', function (Blueprint $table) {
            $table->string('status', 16)->default('married')->after('end_year');
        });
    }

    public function down(): void
    {
        Schema::table('genealogy_marriages', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
