<?php

namespace App\Controllers\Api;

use App\Services\StatsService;

class StatsController extends BaseApiController
{
    public function weekly()
    {
        return $this->handle(fn () => (new StatsService())->weekly($this->userId()));
    }

    public function monthly()
    {
        return $this->handle(fn () => (new StatsService())->monthly($this->userId(), $this->request->getGet('month') ?: null));
    }
}
