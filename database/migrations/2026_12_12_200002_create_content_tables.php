<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('handle');                          // used in the API URL: /api/v1/content/projects
            $table->string('kind', 20)->default('collection'); // collection | singleton
            $table->jsonb('settings')->default('{}');
            $table->timestamps();
            $table->unique(['site_id', 'handle']);
        });

        Schema::create('fields', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('collection_id')->constrained()->cascadeOnDelete();
            $table->string('handle');
            $table->string('label');
            $table->string('type', 30);
            $table->jsonb('options')->default('{}');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_unique')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['collection_id', 'handle']);
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('collection_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft'); // draft | published | archived
            $table->string('slug')->nullable();
            $table->jsonb('data')->default('{}');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['collection_id', 'slug']);
            $table->index(['site_id', 'collection_id', 'status', 'published_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX entries_data_gin ON entries USING GIN (data jsonb_path_ops)');
        }

        Schema::create('entry_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('entry_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->jsonb('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('site_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 20);
            $table->string('path');
            $table->string('filename');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('entry_revisions');
        Schema::dropIfExists('entries');
        Schema::dropIfExists('fields');
        Schema::dropIfExists('collections');
    }
};
