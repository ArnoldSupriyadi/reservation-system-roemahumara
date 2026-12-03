<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\Client;
use App\Models\User;

/**
 * Klien adalah bagian dari pencatatan catering, jadi haknya mengikuti hak
 * catering — tidak ada permission klien terpisah yang perlu dibagikan admin.
 * Ability, bukan nama role (aturan #3).
 */
class ClientPolicy
{
    private function allows(User $user, Ability $ability): bool
    {
        return $user->is_active && $user->can($ability->value);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, Ability::ViewCatering);
    }

    public function view(User $user, Client $client): bool
    {
        return $this->allows($user, Ability::ViewCatering);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Ability::CreateCatering);
    }

    public function update(User $user, Client $client): bool
    {
        return $this->allows($user, Ability::UpdateCatering);
    }

    public function delete(User $user, Client $client): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, Ability::DeleteCatering);
    }
}
