<?php

namespace App\Controllers\Api;

use App\Services\NfcTagService;

class NfcTagsController extends BaseApiController
{
    public function index()
    {
        return $this->handle(fn () => ['items' => (new NfcTagService())->listForUser($this->userId())]);
    }

    public function create()
    {
        return $this->handle(fn () => ['item' => (new NfcTagService())->create($this->userId(), $this->jsonInput())], 201);
    }

    public function update(int $id)
    {
        return $this->handle(fn () => ['item' => (new NfcTagService())->update($this->userId(), $id, $this->jsonInput())]);
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            (new NfcTagService())->delete($this->userId(), $id);

            return ['deleted' => true];
        });
    }
}
