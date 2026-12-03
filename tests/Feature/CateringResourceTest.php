<?php

namespace Tests\Feature;

use App\Enums\Ability;
use App\Enums\ReservationStatus;
use App\Filament\Resources\Caterings\CateringResource;
use App\Filament\Resources\Caterings\Pages\CreateCatering;
use App\Filament\Resources\Caterings\Pages\EditCatering;
use App\Filament\Resources\Caterings\Pages\ListCaterings;
use App\Models\Catering;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CateringResourceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->admin = User::factory()->create(['name' => 'Ratna PIC']);
        $this->admin->assignRole('admin');
    }

    private function formData(array $lain = []): array
    {
        return array_merge([
            'event_date' => '2026-12-24',
            'start_time' => '10.00-12.00',
            'end_time' => null,
            'client_id' => Client::factory()->create(['name' => 'Pertamina'])->id,
            'contact_person' => 'Bu Rina',
            'phone' => '0812-3456-789',
            'email' => null,
            'location' => 'Gedung Pertamina, Jl. Medan Merdeka Timur 1A',
            'pax' => 100,
            'pax_max' => null,
            'pic_id' => $this->admin->id,
            'status' => null,
            'remark' => null,
            'idempotency_key' => (string) Str::uuid(),
        ], $lain);
    }

    /** Role dengan hak catering tertentu saja. */
    private function pengguna(array $hak): User
    {
        Role::findOrCreate('uji', 'web')->syncPermissions($hak);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create();
        $user->assignRole('uji');

        return $user;
    }

    public function test_user_without_view_ability_cannot_open_the_list(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('staff');

        $this->actingAs($staff)->get(CateringResource::getUrl('index'))->assertForbidden();
    }

    public function test_admin_creates_a_catering_and_returns_to_list(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData())
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(CateringResource::getUrl('index'));

        $c = Catering::sole();

        $this->assertSame('UCR-1', $c->catering_number);
        $this->assertSame('10:00', (string) $c->start_time);
        $this->assertSame('12:00', (string) $c->end_time);
        $this->assertSame('08123456789', $c->phone);
        $this->assertSame($this->admin->id, $c->created_by);
    }

    public function test_early_hour_is_accepted_in_form(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData(['start_time' => '06.00']))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('06:00', (string) Catering::sole()->start_time);
    }

    public function test_end_before_start_points_at_the_field(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData(['start_time' => '12.00-10.00']))
            ->call('create')
            ->assertHasFormErrors(['start_time']);

        $this->assertSame(0, Catering::count());
    }

    public function test_pic_is_required(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData(['pic_id' => null]))
            ->call('create')
            ->assertHasFormErrors(['pic_id' => 'required']);
    }

    public function test_confirmed_requires_catering_confirm(): void
    {
        $this->actingAs($this->pengguna([
            Ability::ViewCatering->value,
            Ability::CreateCatering->value,
            Ability::ConfirmReservation->value,
        ]));

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData(['status' => ReservationStatus::Confirmed->value]))
            ->call('create')
            ->assertHasFormErrors(['status']);

        $this->assertSame(0, Catering::count());
    }

    public function test_admin_can_confirm(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData(['status' => ReservationStatus::Confirmed->value]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(ReservationStatus::Confirmed, Catering::sole()->status);
    }

    public function test_editing_an_already_confirmed_catering_without_confirm_ability_saves(): void
    {
        $catering = Catering::factory()->create([
            'status' => ReservationStatus::Confirmed->value,
            'pic_id' => $this->admin->id,
        ]);

        $this->actingAs($this->pengguna([
            Ability::ViewCatering->value,
            Ability::UpdateCatering->value,
        ]));

        Livewire::test(EditCatering::class, ['record' => $catering->getRouteKey()])
            ->fillForm(['remark' => 'DP sudah masuk'])
            ->call('save')
            ->assertHasNoFormErrors();

        $catering->refresh();
        $this->assertSame('DP sudah masuk', $catering->remark);
        $this->assertSame(ReservationStatus::Confirmed, $catering->status);
        $this->assertSame(2, $catering->version);
    }

    public function test_edit_keeps_menus_and_number(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCatering::class)
            ->fillForm($this->formData())
            ->call('create');

        $catering = Catering::sole();

        Livewire::test(EditCatering::class, ['record' => $catering->getRouteKey()])
            ->fillForm(['pax' => 120])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('UCR-1', $catering->fresh()->catering_number);
        $this->assertSame(120, $catering->fresh()->pax);
    }

    public function test_remark_is_shown_in_full_in_the_table(): void
    {
        $remark = str_repeat('Pembayaran DP lima puluh persen via transfer. ', 7);
        Catering::factory()->create(['remark' => $remark, 'pic_id' => $this->admin->id]);

        $this->actingAs($this->admin)
            ->get(CateringResource::getUrl('index'))
            ->assertOk()
            ->assertSee(trim($remark));
    }

    public function test_list_shows_number_and_time_range(): void
    {
        $catering = Catering::factory()->create([
            'client_name' => 'Pertamina',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'pic_id' => $this->admin->id,
        ]);

        $this->actingAs($this->admin);

        Livewire::test(ListCaterings::class)
            ->assertCanSeeTableRecords([$catering])
            ->assertSee($catering->catering_number)
            ->assertSee('10:00–12:00');
    }

    public function test_caterings_do_not_appear_in_reservation_list(): void
    {
        Catering::factory()->create(['client_name' => 'Klien Catering Unik', 'pic_id' => $this->admin->id]);

        $this->actingAs($this->admin)
            ->get('/cms/reservations')
            ->assertOk()
            ->assertDontSee('Klien Catering Unik');
    }

    public function test_a_deleted_catering_cannot_be_saved_and_says_why(): void
    {
        $catering = Catering::factory()->create(['pic_id' => $this->admin->id]);
        $catering->delete();

        $this->actingAs($this->admin);

        Livewire::test(EditCatering::class, ['record' => $catering->getRouteKey()])
            ->fillForm(['remark' => 'diubah sesudah dihapus'])
            ->call('save')
            ->assertHasFormErrors(['remark']);

        $this->assertNull($catering->fresh()->remark);
    }

    public function test_the_edit_action_is_hidden_for_deleted_rows(): void
    {
        $catering = Catering::factory()->create(['pic_id' => $this->admin->id]);
        $catering->delete();

        $this->actingAs($this->admin);

        Livewire::test(ListCaterings::class)
            ->filterTable('trashed', true)
            ->assertTableActionHidden('edit', $catering);
    }
}
