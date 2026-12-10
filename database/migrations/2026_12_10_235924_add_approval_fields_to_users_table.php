<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('approval_status', 20)->default('approved')->after('is_active');
            $table->string('requested_role', 30)->nullable()->after('approval_status');
            $table->foreignId('approved_by')->nullable()->after('requested_role')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('rejection_reason', 255)->nullable()->after('approved_at');

            $table->index('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['approval_status']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'approval_status',
                'requested_role',
                'approved_at',
                'rejection_reason',
            ]);
        });
    }
};
