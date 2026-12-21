<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Exceptions\NotFoundException;
use App\Services\UserContext;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Throwable;

abstract class BaseApiController extends BaseController
{
    public const CSRF_REFRESH_HEADER = 'X-ISMENOS-CSRF-TOKEN';

    protected UserContext $userContext;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->userContext = new UserContext();
    }

    protected function userId(): int
    {
        return $this->userContext->currentUserId();
    }

    protected function jsonInput(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json)) {
            return $json;
        }

        return $this->request->getPost() ?: [];
    }

    protected function ok(array $data = [], int $status = 200)
    {
        return $this->withCsrfHeaders(
            $this->response->setStatusCode($status)->setJSON([
                'ok'   => true,
                'data' => $data,
            ]),
        );
    }

    protected function error(string $code, string $message, int $status = 400)
    {
        return $this->withCsrfHeaders(
            $this->response->setStatusCode($status)->setJSON([
                'ok'    => false,
                'error' => [
                    'code'    => $code,
                    'message' => $message,
                ],
            ]),
        );
    }

    protected function withCsrfHeaders(ResponseInterface $response): ResponseInterface
    {
        helper('security');

        return $response
            ->setHeader(self::CSRF_REFRESH_HEADER, csrf_hash())
            ->setHeader('X-ISMENOS-CSRF-HEADER', csrf_header());
    }

    protected function handle(callable $callback, int $status = 200)
    {
        try {
            $result = $callback();

            return $this->ok(is_array($result) ? $result : ['result' => $result], $status);
        } catch (InvalidArgumentException $exception) {
            return $this->error('validation_error', $exception->getMessage(), 422);
        } catch (NotFoundException $exception) {
            return $this->error('not_found', $exception->getMessage(), 404);
        } catch (Throwable $exception) {
            log_message('error', $exception->getMessage());

            return $this->error('server_error', 'Unexpected server error.', 500);
        }
    }
}
