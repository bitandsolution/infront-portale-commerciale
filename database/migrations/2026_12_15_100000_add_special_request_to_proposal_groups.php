<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Special request of a group of variants (D-532; slice F10-02): the tick "Richiesta speciale" and the
 * free text of the agent (at most 2,000 characters), one for the group, shown in evidence to whoever
 * approves (D-534). The text stays when the tick is removed, so ticking it again brings it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_groups', function (Blueprint $table): void {
            $table->boolean('has_special_request')->default(false)->after('excluded_slide_ids');
            $table->text('special_request')->nullable()->after('has_special_request');
            $table->index('has_special_request');
        });
    }

    public function down(): void
    {
        Schema::table('proposal_groups', function (Blueprint $table): void {
            $table->dropIndex(['has_special_request']);
            $table->dropColumn(['has_special_request', 'special_request']);
        });
    }
};
