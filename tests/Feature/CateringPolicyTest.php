<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Models\Catering;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CateringPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const LIMA = [
        'catering.view',
        'catering.create',
        'catering.update',
        'catering.delete',
        'catering.confirm',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function denganRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_has_all_five_catering_abilities(): void
    {
        $admin = $this->denganRole('admin');
        $catering = Catering::factory()->create();

        $this->assertTrue($admin->can('viewAny', Catering::class));
        $this->assertTrue($admin->can('view', $catering));
        $this->assertTrue($admin->can('create', Catering::class));
        $this->assertTrue($admin->can('update', $catering));
        $this->assertTrue($admin->can('delete', $catering));
        $this->assertTrue($admin->can('deleteAny', Catering::class));
        $this->assertTrue($admin->can('confirm', Catering::class));
    }

    public function test_staff_has_no_catering_ability_by_default(): void
    {
        $staff = $this->denganRole('staff');

        $this->assertFalse($staff->can('viewAny', Catering::class));
        $this->assertFalse($staff->can('create', Catering::class));
        $this->assertFalse($staff->can('confirm', Catering::class));
    }

    public function test_reservation_confirm_does_not_confirm_catering(): void
    {
        Role::findOrCreate('manajer', 'web')->givePermissionTo([
            Ability::ConfirmReservation->value,
            Ability::UpdateCatering->value,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manajer = $this->denganRole('manajer');

        $this->assertTrue($manajer->can('update', Catering::factory()->create()));
        $this->assertFalse($manajer->can('confirm', Catering::class));
    }

    public function test_inactive_user_can_do_nothing(): void
    {
        $admin = $this->denganRole('admin');
        $admin->forceFill(['is_active' => false])->save();

        $this->assertFalse($admin->can('viewAny', Catering::class));
        $this->assertFalse($admin->can('confirm', Catering::class));
    }

    public function test_grant_migration_adds_abilities_without_removing_others(): void
    {
        $admin = Role::findByName('admin', 'web');
        $admin->syncPermissions([Ability::ViewReservation->value]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $migrasi = require database_path('migrations/2026_12_03_000004_grant_catering_abilities_to_admin.php');
        $migrasi->berikan();

        $nama = $admin->fresh()->permissions->pluck('name')->all();

        $this->assertContains(Ability::ViewReservation->value, $nama);

        foreach (self::LIMA as $hak) {
            $this->assertContains($hak, $nama);
        }
    }
}
