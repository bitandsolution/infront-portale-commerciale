<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed texts of the layouts (D-124, D-202, D-518; progettazione-tecnica §5.3.5; slice F7-01): one row
 * per layout, key and language, with the text written in the documents (VAT note, note on the
 * relegated teams, sentences of the KPI layouts, "n.d."). The rows come from the system data
 * (ContentSystemDataSeeder) and admin and manager change them from "Contenuti › Testi dei layout";
 * a missing row means the default text of lang/it/documents.php. Only Italian in release 1.0 (D-124).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('layout_texts', function (Blueprint $table): void {
            $table->id();
            $table->string('layout_code', 32);
            $table->string('key', 64);
            $table->string('language', 8)->default('it');
            $table->string('body', 500);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['layout_code', 'key', 'language'], 'layout_texts_layout_key_language_unique');
        });

        DB::statement('ALTER TABLE layout_texts ADD CONSTRAINT layout_texts_body_filled CHECK (CHAR_LENGTH(TRIM(body)) > 0)');
        DB::statement("ALTER TABLE layout_texts ADD CONSTRAINT layout_texts_language_valid CHECK (language IN ('it', 'en'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('layout_texts');
    }
};
