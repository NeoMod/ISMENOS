<?php

namespace App\Services;

use App\Models\UserModel;

class UserContext
{
    public function currentUser(): array
    {
        $model = new UserModel();
        $user = $model->orderBy('id', 'ASC')->first();

        if ($user !== null) {
            return $user;
        }

        $id = $model->insert([
            'display_name'    => 'Ismenos User',
            'timezone'        => 'UTC',
            'daily_target_ml' => 2000,
            'preferred_unit'  => 'ml',
            'theme'           => 'system',
        ], true);

        return $model->find($id);
    }

    public function currentUserId(): int
    {
        return (int) $this->currentUser()['id'];
    }
}
