<?php

namespace App\Filters;

use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminOnlyFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if ((int) ((new AuthService())->currentUser()['is_admin'] ?? 0) === 1) {
            return null;
        }

        return service('response')
            ->setStatusCode(403)
            ->setJSON([
                'ok' => false,
                'error' => [
                    'code' => 'forbidden',
                    'message' => 'Only the admin can do this.',
                ],
            ]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
