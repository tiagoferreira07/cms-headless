<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the file of a trashed media row leaves the disk ("Apagar de vez", or cms:media-purge after 30 days)
 * while a page, an entry or the settings still name it, the row stays so that content drops the id the next
 * time it is saved. file_deleted_at marks those rows: they are no longer in the trash and cannot be restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->timestamp('file_deleted_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('file_deleted_at'));
    }
};
