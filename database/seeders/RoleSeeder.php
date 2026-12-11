<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()['cache']->forget('spatie.permission.cache');

        // Create super_admin role
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin']);
        $superAdmin->syncPermissions(Permission::all());

        // Create owner role (tenant owner)
        $owner = Role::firstOrCreate(['name' => 'owner']);
        // Owner toko tidak mengelola peran: peran berlaku global untuk semua tenant
        $owner->syncPermissions(Permission::where('name', 'not like', '%:Role')->get());

        // Create panel_user role
        $panelUser = Role::firstOrCreate(['name' => 'panel_user']);

        // Hanya saat pemasangan awal: kalau belum ada super_admin, user pertama jadi pemilik aplikasi
        if (! User::role('super_admin')->exists()) {
            User::query()->orderBy('id')->first()?->assignRole('super_admin');
        }

        $this->command->info('Shield roles created.');
    }
}
