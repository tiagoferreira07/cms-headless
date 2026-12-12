<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('site_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);                          // page.published, entry.updated…
            $table->string('subject_type', 50)->nullable();        // page, entry, media, user…
            $table->string('subject_id', 36)->nullable();
            $table->string('subject_label')->nullable();           // title at the time, so the log reads well after a delete
            $table->jsonb('changes')->default('{}');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['site_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('site_id')->constrained()->cascadeOnDelete();
            $table->string('form', 50);                            // contacto
            $table->jsonb('data');
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['site_id', 'form', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('activity_log');
    }
};
