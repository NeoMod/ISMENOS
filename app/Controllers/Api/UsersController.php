<?php

namespace App\Controllers\Api;

use App\Services\UserService;

class UsersController extends BaseApiController
{
    public function index()
    {
        return $this->handle(fn () => ['items' => (new UserService())->list()]);
    }

    public function create()
    {
        return $this->handle(fn () => [
            'item' => (new UserService())->create($this->userContext->currentUser(), $this->jsonInput()),
        ], 201);
    }

    public function update(int $id)
    {
        return $this->handle(fn () => ['item' => (new UserService())->update($id, $this->jsonInput())]);
    }
}
