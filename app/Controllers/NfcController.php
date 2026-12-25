<?php

namespace App\Controllers;

use App\Services\NfcService;
use Throwable;

class NfcController extends BaseController
{
    public function scan(string $token)
    {
        try {
            $service = new NfcService();
            $result = $service->scan($token);

            // Leave the scan URL: reloading it would repeat the action.
            return redirect()->to($result['redirect_url'] ?? $service->shortUrl($token) . '/' . $result['event']['id']);
        } catch (Throwable $exception) {
            return $this->errorPage($exception);
        }
    }

    public function result(string $token, int $eventId)
    {
        try {
            $result = (new NfcService())->scanResult($token, $eventId);

            if ($result['mode'] === 'silent_log') {
                return view('nfc_silent', [
                    'event'     => $result['event'],
                    'dashboard' => $this->baseUrl('/'),
                ]);
            }

            return view('nfc_confirmation', [
                'event'     => $result['event'],
                'dashboard' => $this->baseUrl('/'),
            ]);
        } catch (Throwable $exception) {
            return $this->errorPage($exception);
        }
    }

    private function errorPage(Throwable $exception)
    {
        return $this->response->setStatusCode(404)->setBody(view('nfc_error', [
            'message'   => $exception->getMessage(),
            'dashboard' => $this->baseUrl('/'),
        ]));
    }

    private function baseUrl(string $path): string
    {
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: config('App')->baseURL), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }
}
