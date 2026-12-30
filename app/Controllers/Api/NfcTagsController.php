<?php

namespace App\Controllers\Api;

use App\Services\NfcService;

class NfcTagsController extends BaseApiController
{
    public function index()
    {
        return $this->handle(fn () => ['items' => (new NfcService())->listForUser($this->userId())]);
    }

    public function create()
    {
        return $this->handle(fn () => ['item' => (new NfcService())->create($this->userId(), $this->jsonInput())], 201);
    }

    public function update(int $id)
    {
        return $this->handle(fn () => ['item' => (new NfcService())->update($this->userId(), $id, $this->jsonInput())]);
    }

    public function replaceAddress(int $id)
    {
        return $this->handle(fn () => ['item' => (new NfcService())->replaceAddress($this->userId(), $id)]);
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            (new NfcService())->delete($this->userId(), $id);

            return ['deleted' => true];
        });
    }
}
