<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People to reach at a prospect (directors, 17 Dec 2026): officers found on
 * Companies House plus anyone the office adds (PA, Commercial Director, Office
 * Manager…), each with their LinkedIn profile and where the approach is up to.
 * The system never searches or messages LinkedIn itself — it prepares the search
 * and the messages; a person sends them (LinkedIn bans automated accounts).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prospect_contacts')) {
            Schema::create('prospect_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
                $table->string('name', 200);
                $table->string('role', 200)->nullable();
                $table->string('source', 24)->default('manual'); // companies_house | manual
                $table->date('appointed_on')->nullable();
                $table->string('linkedin_url', 500)->nullable();
                $table->string('status', 24)->default('to_find')->index(); // see ProspectContact::STATUSES
                $table->dateTime('last_action_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->unique(['prospect_id', 'name']);
            });
        }
        if (Schema::hasTable('prospects') && ! Schema::hasColumn('prospects', 'companies_house_number')) {
            Schema::table('prospects', function (Blueprint $table) {
                $table->string('companies_house_number', 16)->nullable()->after('website');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_contacts');
        if (Schema::hasColumn('prospects', 'companies_house_number')) {
            Schema::table('prospects', fn (Blueprint $t) => $t->dropColumn('companies_house_number'));
        }
    }
};
