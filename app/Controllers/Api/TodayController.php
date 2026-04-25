<?php

namespace App\Controllers\Api;

use App\Services\StatsService;

class TodayController extends BaseApiController
{
    public function index()
    {
        return $this->handle(fn () => (new StatsService())->today($this->userId()));
    }
}
