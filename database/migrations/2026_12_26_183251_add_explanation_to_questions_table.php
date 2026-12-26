<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A line that explains the answer and a link to the page that proves it, shown after the reveal.
 * Questions without them keep all three columns empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('explanation_en', 500)->nullable()->after('difficulty');
            $table->string('explanation_el', 500)->nullable()->after('explanation_en');
            $table->string('source_url', 500)->nullable()->after('explanation_el');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn(['explanation_en', 'explanation_el', 'source_url']);
        });
    }
};
