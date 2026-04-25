<?php

namespace App\Controllers\Api;

use App\Services\IntakeService;

class IntakeController extends BaseApiController
{
    public function create()
    {
        return $this->handle(function () {
            $event = (new IntakeService())->logIntake($this->userId(), $this->jsonInput());

            return ['event' => $event];
        }, 201);
    }

    public function update(int $id)
    {
        return $this->handle(function () use ($id) {
            $event = (new IntakeService())->updateNote($this->userId(), $id, $this->jsonInput());

            return ['event' => $event];
        });
    }

    public function undo(int $id)
    {
        return $this->handle(function () use ($id) {
            $event = (new IntakeService())->undo($this->userId(), $id);

            return ['event' => $event];
        });
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            $event = (new IntakeService())->softDeleteAsUndo($this->userId(), $id);

            return ['event' => $event];
        });
    }
}
