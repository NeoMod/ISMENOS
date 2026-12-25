<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RateLimitFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $bucket = $arguments[0] ?? 'default';
        $limit = (int) ($arguments[1] ?? 60);
        $seconds = (int) ($arguments[2] ?? 60);
        $ip = $request->getIPAddress();
        $key = $this->throttleKey((string) $bucket, (string) $ip);

        if (! service('throttler')->check($key, $limit, $seconds)) {
            return $this->blockedResponse();
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    protected function blockedResponse(): ResponseInterface
    {
        return service('response')
            ->setStatusCode(429)
            ->setJSON([
                'ok'    => false,
                'error' => [
                    'code'    => 'rate_limited',
                    'message' => 'Too many requests. Try again later.',
                ],
            ]);
    }

    protected function throttleKey(string $bucket, string $ip): string
    {
        $safeBucket = preg_replace('/[^A-Za-z0-9_.-]/', '_', $bucket) ?: 'default';

        return sprintf('rate_%s_%s', $safeBucket, sha1($ip));
    }
}
