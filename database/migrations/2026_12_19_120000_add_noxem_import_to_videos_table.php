<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->string('cover_path')->nullable()->change();
            $table->boolean('noxem_imported')->default(false)->after('noxem_error');
        });
    }

    public function down(): void
    {
        DB::table('videos')->whereNull('cover_path')->update(['cover_path' => '']);

        Schema::table('videos', function (Blueprint $table) {
            $table->string('cover_path')->nullable(false)->change();
            $table->dropColumn('noxem_imported');
        });
    }
};
