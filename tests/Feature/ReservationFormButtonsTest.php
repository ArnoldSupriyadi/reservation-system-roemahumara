<?php

namespace Tests\Feature;

use App\Filament\Resources\Reservations\Pages\CreateReservation;
use App\Filament\Resources\Reservations\Pages\EditReservation;
use App\Models\Area;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Wizard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Tombol Batal dan Sebelumnya harus terlihat sebagai tombol.
 *
 * Bawaan Filament keduanya abu-abu tanpa garis tepi, dan di samping tombol
 * Berikutnya/Simpan yang berwarna penuh keduanya tidak terbaca sebagai tombol.
 * Warna akhirnya tetap harus dilihat di peramban; yang dijaga di sini adalah
 * pengaturannya, supaya tidak kembali ke bawaan diam-diam.
 */
class ReservationFormButtonsTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(MasterSeeder::class);
        Filament::setCurrentPanel('cms');

        $this->staf = User::factory()->create();
        $this->staf->assignRole('staff');
        $this->actingAs($this->staf);
    }

    private function tombolBatal(object $halaman): Action
    {
        $method = new ReflectionMethod($halaman, 'getCancelFormAction');

        return $method->invoke($halaman);
    }

    public function test_the_cancel_button_on_create_is_outlined_red(): void
    {
        $batal = $this->tombolBatal(Livewire::test(CreateReservation::class)->instance());

        $this->assertSame('danger', $batal->getColor());
        $this->assertTrue($batal->isOutlined());
    }

    /** Create dan Edit memakai tombol Batal yang sama — satu trait, bukan dua salinan. */
    public function test_the_cancel_button_on_edit_is_outlined_red_too(): void
    {
        $reservasi = Reservation::factory()->create([
            'area_id' => Area::where('name', 'FOYE')->sole()->id,
            'pic_id' => $this->staf->id,
        ]);

        $batal = $this->tombolBatal(
            Livewire::test(EditReservation::class, ['record' => $reservasi->getKey()])->instance()
        );

        $this->assertSame('danger', $batal->getColor());
        $this->assertTrue($batal->isOutlined());
    }

    public function test_the_previous_button_in_the_wizard_is_outlined_primary(): void
    {
        /** @var Wizard $wizard */
        $wizard = Livewire::test(CreateReservation::class)->instance()->getWizardComponent();

        $sebelumnya = $wizard->getPreviousAction();

        $this->assertSame('primary', $sebelumnya->getColor());
        $this->assertTrue($sebelumnya->isOutlined());
    }

    /**
     * CSS langkah aktif dimuat, dan pemilihnya dibatasi ke resource Reservasi —
     * wizard lain yang dibuat nanti tidak ikut berubah.
     */
    public function test_the_active_step_style_is_loaded_and_scoped(): void
    {
        $this->get('/cms/reservations/create')
            ->assertOk()
            ->assertSee('.fi-resource-reservations .fi-sc-wizard-header-step.fi-active', false);
    }
}
