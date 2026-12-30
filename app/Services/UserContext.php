<?php

namespace App\Services;

use RuntimeException;

class UserContext
{
    public function currentUser(): array
    {
        return (new AuthService())->currentUser() ?? throw new RuntimeException('Authentication required.');
    }

    public function currentUserId(): int
    {
        return (int) $this->currentUser()['id'];
    }
}
