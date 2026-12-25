<?php

namespace App\Filters;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Same limiter, but answers the browser login form with the login page instead of JSON.
 */
class LoginRateLimitFilter extends RateLimitFilter
{
    protected function blockedResponse(): ResponseInterface
    {
        return service('response')
            ->setStatusCode(429)
            ->setBody(view('login', [
                'adminConfigured' => true,
                'error' => 'Too many login attempts. Wait a minute, then try again.',
            ]));
    }
}
