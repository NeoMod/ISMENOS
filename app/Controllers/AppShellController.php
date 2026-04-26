<?php

namespace App\Controllers;

use Config\Security;

class AppShellController extends BaseController
{
    public function index()
    {
        helper('security');

        $path = FCPATH . 'app/index.html';
        if (! is_file($path)) {
            return $this->response
                ->setStatusCode(503)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Frontend build missing. Run frontend build first.');
        }

        $html = file_get_contents($path);
        if ($html === false) {
            return $this->response
                ->setStatusCode(500)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Unable to read frontend shell.');
        }

        $security = config(Security::class);
        $csrfMeta = implode(PHP_EOL, [
            sprintf('<meta name="ismenos-csrf-header" content="%s">', esc(csrf_header(), 'attr')),
            sprintf('<meta name="ismenos-csrf-cookie" content="%s">', esc($security->cookieName, 'attr')),
            sprintf('<meta name="ismenos-csrf-token" content="%s">', esc(csrf_hash(), 'attr')),
        ]);

        if (str_contains($html, '</head>')) {
            $html = str_replace('</head>', $csrfMeta . PHP_EOL . '</head>', $html);
        } else {
            $html = $csrfMeta . PHP_EOL . $html;
        }

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setBody($html);
    }
}
