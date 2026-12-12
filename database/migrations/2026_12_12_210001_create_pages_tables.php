<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('site_id')->constrained()->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('title');
            $table->string('slug', 200)->default('');               // '' only for the home page
            $table->string('path', 1000);                          // full path, e.g. /servicos/web
            $table->string('template', 50)->default('default');
            $table->string('status', 20)->default('draft');        // draft | published | archived
            $table->jsonb('blocks')->default('[]');                // ordered list of {id, type, data, hidden}
            $table->jsonb('seo')->default('{}');                   // {title, description, image, noindex}
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('published_event_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['site_id', 'parent_id', 'sort_order']);
            $table->index(['site_id', 'status', 'published_at']);
        });

        Schema::table('pages', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('pages')->nullOnDelete();
        });

        // A path is unique among the pages that are not in the bin (works in SQLite and PostgreSQL).
        DB::statement('CREATE UNIQUE INDEX pages_site_id_path_unique ON pages (site_id, path) WHERE deleted_at IS NULL');

        Schema::create('page_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('page_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('title');
            $table->jsonb('blocks');
            $table->jsonb('seo');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_revisions');
        Schema::dropIfExists('pages');
    }
};
