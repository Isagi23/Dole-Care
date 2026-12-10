<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->string('original_filename')->nullable()->after('filename');
            $table->string('file_hash', 64)->nullable()->index()->after('original_filename');
        });
    }

    public function down(): void
    {
        Schema::table('import_logs', function (Blueprint $table) {
            $table->dropIndex(['file_hash']);
            $table->dropColumn(['original_filename', 'file_hash']);
        });
    }
};
