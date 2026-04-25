<?php

namespace App\Controllers;

use App\Services\NfcTagService;
use Throwable;

class NfcController extends BaseController
{
    public function scan(string $token)
    {
        try {
            $result = (new NfcTagService())->scan($token);

            if (isset($result['redirect_url'])) {
                return redirect()->to($result['redirect_url']);
            }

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
            return $this->response->setStatusCode(404)->setBody(view('nfc_error', [
                'message'   => $exception->getMessage(),
                'dashboard' => $this->baseUrl('/'),
            ]));
        }
    }

    private function baseUrl(string $path): string
    {
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: config('App')->baseURL), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }
}
