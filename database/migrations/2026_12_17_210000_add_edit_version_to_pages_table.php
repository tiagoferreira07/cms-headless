<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A counter that goes up on every change to a page. The editor sends the one it opened with "Gravar"; when another
 * person saved the page in the meantime, the counters differ and the save is refused (409) instead of overwriting
 * their work (App\Actions\SavePage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->unsignedInteger('edit_version')->default(0)->after('draft');
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('edit_version');
        });
    }
};
