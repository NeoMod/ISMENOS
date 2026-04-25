<?php

namespace App\Controllers\Api;

use App\Services\StatsService;

class HistoryController extends BaseApiController
{
    public function index()
    {
        return $this->handle(function () {
            return (new StatsService())->history(
                $this->userId(),
                $this->request->getGet('start') ?: null,
                $this->request->getGet('end') ?: null,
            );
        });
    }
}
