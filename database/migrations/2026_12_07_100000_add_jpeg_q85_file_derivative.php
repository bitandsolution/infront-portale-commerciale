<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JPEG q85 of the slides for the PDF (D-310; slice F7-05b): stored_file_derivatives accepts the new
 * kind "jpeg_q85" next to the thumbnail (D-420). Only the CHECK on the kind changes; the table and its
 * insert-only trigger stay as they are.
 *
 * Going back works only while no JPEG q85 exists: the derivatives are never deleted (trigger), so
 * the old CHECK would refuse the rows already written.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stored_file_derivatives DROP CONSTRAINT stored_file_derivatives_kind_valid');
        DB::statement("ALTER TABLE stored_file_derivatives ADD CONSTRAINT stored_file_derivatives_kind_valid CHECK (kind IN ('thumbnail', 'jpeg_q85'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stored_file_derivatives DROP CONSTRAINT stored_file_derivatives_kind_valid');
        DB::statement("ALTER TABLE stored_file_derivatives ADD CONSTRAINT stored_file_derivatives_kind_valid CHECK (kind IN ('thumbnail'))");
    }
};
