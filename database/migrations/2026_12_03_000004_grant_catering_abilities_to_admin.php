<?php

use App\Enums\Ability;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Lima hak catering untuk server yang sudah hidup — deploy menjalankan migrate,
 * tidak pernah db:seed. Pemasangan baru mendapatkannya dari RolePermissionSeeder.
 *
 * givePermissionTo, BUKAN syncPermissions: admin di server bisa saja sudah
 * diatur ulang lewat /cms/roles, dan migrasi ini tidak boleh mencabut apa pun.
 * Role lain tidak disentuh; admin yang membagikan hak catering lewat panel.
 */
return new class extends Migration
{
    private const HAK = [
        Ability::ViewCatering,
        Ability::CreateCatering,
        Ability::UpdateCatering,
        Ability::DeleteCatering,
        Ability::ConfirmCatering,
    ];

    public function up(): void
    {
        $this->berikan();
    }

    /** Dipisah dari up() supaya bisa diuji tanpa menjalankan migrasi (aturan #21). */
    public function berikan(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $nama = array_map(fn (Ability $hak) => $hak->value, self::HAK);

        foreach ($nama as $n) {
            Permission::findOrCreate($n, 'web');
        }

        // Aturan #8: tanpa ini givePermissionTo membaca cache lama dan melempar
        // PermissionDoesNotExist untuk hak yang baru saja dibuat.
        $registrar->forgetCachedPermissions();

        Role::query()->where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo($nama);

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::HAK as $hak) {
            Permission::query()->where('name', $hak->value)->where('guard_name', 'web')->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
