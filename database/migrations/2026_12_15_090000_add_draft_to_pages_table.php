<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The working copy of a published page: "Gravar" keeps the title, layout, blocks and SEO here, and the site goes on
 * showing the published ones until "Publicar" (App\Actions\SavePage). Null when there is nothing waiting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->jsonb('draft')->nullable()->after('seo'); // {title, template, blocks, seo, saved_at, saved_by}
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('draft');
        });
    }
};
