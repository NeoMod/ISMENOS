<?php

namespace App\Controllers;

use App\Exceptions\NotFoundException;
use App\Services\NfcService;
use InvalidArgumentException;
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
        [$status, $message] = match (true) {
            $exception instanceof NotFoundException => [404, $exception->getMessage()],
            $exception instanceof InvalidArgumentException => [422, 'This tag is not set up correctly. Check its settings in ISMENOS.'],
            default => [500, 'Something went wrong. Check the dashboard before scanning again.'],
        };

        // The page is public, so the cause goes only to the log. Unknown tags are not logged:
        // anyone could fill the log with them.
        if ($status !== 404) {
            log_message('error', 'NFC request failed: {exception}', ['exception' => $exception]);
        }

        return $this->response->setStatusCode($status)->setBody(view('nfc_error', [
            'message'   => $message,
            'dashboard' => $this->baseUrl('/'),
        ]));
    }

    private function baseUrl(string $path): string
    {
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: config('App')->baseURL), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }
}
