<?php

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Models\UserModel;
use RuntimeException;

class UserContext
{
    public function currentUser(): array
    {
        $model = new UserModel();
        $userId = (int) session(AuthService::SESSION_USER_ID);
        $isAdmin = session(AuthService::SESSION_IS_ADMIN) === true;

        if ($userId < 1 || ! $isAdmin) {
            throw new RuntimeException('Authentication required.');
        }

        $user = $model->find($userId);
        if ($user === null) {
            throw new NotFoundException('Authenticated user not found.');
        }

        return $user;
    }

    public function currentUserId(): int
    {
        return (int) $this->currentUser()['id'];
    }
}
