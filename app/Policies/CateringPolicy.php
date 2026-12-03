<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\Catering;
use App\Models\User;

/**
 * Bentuknya persis ReservationPolicy: akun aktif DAN rolenya memuat kemampuan
 * yang diminta. Nama role tidak pernah disebut (aturan #3).
 *
 * Hak catering terpisah dari hak reservasi — termasuk CONFIRMED: orang yang
 * boleh mengonfirmasi reservasi tidak otomatis boleh mengonfirmasi catering.
 */
class CateringPolicy
{
    private function allows(User $user, Ability $ability): bool
    {
        return $user->is_active && $user->can($ability->value);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Ability::ViewCatering);
    }

    public function view(User $user, Catering $catering): bool
    {
        return $this->allows($user, Ability::ViewCatering);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Ability::CreateCatering);
    }

    public function update(User $user, Catering $catering): bool
    {
        return $this->allows($user, Ability::UpdateCatering);
    }

    public function delete(User $user, Catering $catering): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }

    public function restore(User $user, Catering $catering): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }

    public function restoreAny(User $user): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }

    /** $catering null saat CONFIRMED dipilih di form pembuatan. */
    public function confirm(User $user, ?Catering $catering = null): bool
    {
        return $this->allows($user, Ability::ConfirmCatering);
    }
}
