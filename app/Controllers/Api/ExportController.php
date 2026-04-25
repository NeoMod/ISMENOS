<?php

namespace App\Controllers\Api;

use App\Services\ExportService;

class ExportController extends BaseApiController
{
    public function json()
    {
        $payload = (new ExportService())->json(
            $this->userId(),
            $this->request->getGet('start') ?: null,
            $this->request->getGet('end') ?: null,
        );

        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="ismenos-export.json"')
            ->setJSON($payload);
    }

    public function csv()
    {
        $csv = (new ExportService())->csv(
            $this->userId(),
            $this->request->getGet('start') ?: null,
            $this->request->getGet('end') ?: null,
        );

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="ismenos-export.csv"')
            ->setBody($csv);
    }
}
