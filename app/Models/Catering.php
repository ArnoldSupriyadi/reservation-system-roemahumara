<?php

namespace App\Models;

use App\Casts\JamCast;
use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pesanan catering — acara di luar venue, bernomor UCR-n.
 *
 * Sengaja BUKAN Reservation: tidak punya area, tidak dicek bentrok, jeda, atau
 * jam operasional venue. Penyimpanannya wajib lewat CateringWriter (sepadan
 * dengan aturan #5).
 */
class Catering extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public const NUMBER_PREFIX = 'UCR-';

    /**
     * Satu-satunya daftar kolom yang boleh dimuat permukaan publik catering
     * (/kalender-ucr). phone, email, dan contact_person sengaja tidak ada:
     * kontak pribadi klien tidak pernah dimuat, bukan sekadar tidak ditulis di
     * Blade (semangat aturan #10). Menambah kolom ke publik cukup di sini.
     * Nama klien lewat relasi `client:id,name` — kontak di tabel clients juga
     * tidak pernah dimuat.
     */
    public const KOLOM_PUBLIK = [
        'id',
        'catering_number',
        'event_date',
        'start_time',
        'end_time',
        'client_id',
        'location',
        'pax',
        'pax_max',
        'pic_id',
        'status',
        'remark',
    ];

    protected $fillable = [
        'event_date',
        'start_time',
        'end_time',
        'client_id',
        'contact_person',
        'phone',
        'email',
        'location',
        'pax',
        'pax_max',
        'pic_id',
        'status',
        'remark',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'start_time' => JamCast::class,
            'end_time' => JamCast::class,
            'status' => ReservationStatus::class,
            'pax' => 'integer',
            'pax_max' => 'integer',
            'version' => 'integer',
        ];
    }

    /** "50" atau "10–14" — perilaku sama dengan Reservation::paxLabel(). */
    public function paxLabel(): string
    {
        if ($this->pax_max === null || $this->pax_max <= $this->pax) {
            return (string) $this->pax;
        }

        return $this->pax.'–'.$this->pax_max;
    }

    /** Batas ATAS untuk dapur, sama seperti Reservation::paxUntukDapur(). */
    public function paxUntukDapur(): int
    {
        return max($this->pax, $this->pax_max ?? 0);
    }

    /**
     * Nama klien satu sumber. Kontak klien adalah kontak bawaan; kontak yang
     * dipakai pesanan ini ada di kolomnya sendiri (contact_person, phone, email).
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class)->withPivot('pax', 'remark');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('catering');
    }
}
