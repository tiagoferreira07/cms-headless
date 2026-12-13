<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An entry in the trash no longer holds its slug, as a page in the trash no longer holds its path
 * (pages_site_id_path_unique). Restoring an entry whose slug was taken meanwhile gives it a free one
 * (App\Actions\RestoreTrashed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', fn (Blueprint $table) => $table->dropUnique(['collection_id', 'slug']));

        // A slug is unique among the entries that are not in the trash (works in SQLite and PostgreSQL).
        DB::statement('CREATE UNIQUE INDEX entries_collection_id_slug_unique ON entries (collection_id, slug) WHERE deleted_at IS NULL');
    }

    /** Fails if two entries of a collection (one of them in the trash) share a slug: rename or delete one first. */
    public function down(): void
    {
        Schema::table('entries', fn (Blueprint $table) => $table->dropIndex('entries_collection_id_slug_unique'));
        Schema::table('entries', fn (Blueprint $table) => $table->unique(['collection_id', 'slug']));
    }
};
