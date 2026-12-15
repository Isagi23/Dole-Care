<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'recovery_code_hash')) {
                $table->string('recovery_code_hash')->nullable()->after('must_reset_password');
            }
            if (! Schema::hasColumn('users', 'recovery_code_expires_at')) {
                $table->timestamp('recovery_code_expires_at')->nullable()->after('recovery_code_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'recovery_code_expires_at')) {
                $table->dropColumn('recovery_code_expires_at');
            }
            if (Schema::hasColumn('users', 'recovery_code_hash')) {
                $table->dropColumn('recovery_code_hash');
            }
        });
    }
};
