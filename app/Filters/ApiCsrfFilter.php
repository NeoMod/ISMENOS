<?php

namespace App\Filters;

use App\Controllers\Api\BaseApiController;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;

class ApiCsrfFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        /** @var Security $security */
        $security = service('security');

        try {
            $security->verify($request);
        } catch (SecurityException $exception) {
            helper('security');

            return service('response')
                ->setStatusCode(403)
                ->setHeader(BaseApiController::CSRF_REFRESH_HEADER, csrf_hash())
                ->setHeader('X-ISMENOS-CSRF-HEADER', csrf_header())
                ->setJSON([
                    'ok' => false,
                    'error' => [
                        'code' => 'csrf_failed',
                        'message' => 'CSRF token invalid or missing.',
                    ],
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
