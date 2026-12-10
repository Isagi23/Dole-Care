<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        $validatorRole = Role::where('name', 'Validator')->first();
        if (! $validatorRole) {
            return;
        }

        $encoderRole = Role::firstOrCreate([
            'name' => 'Encoder',
            'guard_name' => $validatorRole->guard_name,
        ]);

        // Reassign any existing users with the Validator role to Encoder before deleting Validator
        if (Schema::hasTable('model_has_roles')) {
            $assignments = DB::table('model_has_roles')
                ->where('role_id', $validatorRole->id)
                ->get();

            foreach ($assignments as $assignment) {
                $alreadyHasEncoder = DB::table('model_has_roles')
                    ->where('role_id', $encoderRole->id)
                    ->where('model_type', $assignment->model_type)
                    ->where('model_id', $assignment->model_id)
                    ->exists();

                if (! $alreadyHasEncoder) {
                    DB::table('model_has_roles')->insert([
                        'role_id' => $encoderRole->id,
                        'model_type' => $assignment->model_type,
                        'model_id' => $assignment->model_id,
                    ]);
                }
            }

            DB::table('model_has_roles')->where('role_id', $validatorRole->id)->delete();
        }

        $validatorRole->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        Role::firstOrCreate(['name' => 'Validator', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
