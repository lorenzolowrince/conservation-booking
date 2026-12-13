<?php

namespace Database\Seeders;

use App\Support\Access\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Adds the roles and permissions from App\Support\Access\Catalogue. Safe to
 * run again: new permissions are added, and a built-in role only receives its
 * default permissions when the role or the permission is new, so changes a
 * Super Admin made to role permissions are kept.
 */
class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $newPermissions = [];

        foreach (Catalogue::permissions() as $key) {
            if (! DB::table('permissions')->where('key', $key)->exists()) {
                [$module, $action] = explode('.', $key);
                DB::table('permissions')->insert(['key' => $key, 'module' => $module, 'action' => $action, 'created_at' => $now, 'updated_at' => $now]);
                $newPermissions[] = $key;
            }
        }

        foreach (Catalogue::ROLES as $key => [$name, $description, $panel]) {
            $roleId = DB::table('roles')->where('key', $key)->value('id');
            $isNewRole = ! $roleId;
            if ($isNewRole) {
                $roleId = DB::table('roles')->insertGetId([
                    'key' => $key, 'name' => $name, 'description' => $description,
                    'admin_panel' => $panel, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            $grant = array_values(array_intersect(Catalogue::defaultsFor($key), $isNewRole ? Catalogue::permissions() : $newPermissions));
            if ($grant) {
                $ids = DB::table('permissions')->whereIn('key', $grant)->pluck('id');
                DB::table('permission_role')->insertOrIgnore($ids->map(fn ($id) => ['role_id' => $roleId, 'permission_id' => $id])->all());
            }
        }
    }
}
