<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Klien catering. Kontaknya kontak BAWAAN: disalin ke pesanan saat dipilih di
 * form, dan pesanan boleh punya kontaknya sendiri.
 *
 * Kontak klien tidak pernah tampil di halaman publik — /kalender-ucr hanya
 * memuat `client:id,name`.
 */
class Client extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'address'];

    public function caterings(): HasMany
    {
        return $this->hasMany(Catering::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->fillable)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('client');
    }
}
