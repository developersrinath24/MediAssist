<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class ApiAuthFilter implements FilterInterface
{
    public function before(
        RequestInterface $request,
        $arguments = null
    ) {
        $authorization = trim(
            $request->getHeaderLine('Authorization')
        );

        if (
            strlen($authorization) > 8192
            || !preg_match(
                '/^Bearer[ ]+([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/iD',
                $authorization,
                $matches
            )
        ) {
            return $this->unauthorized();
        }

        $token = $matches[1];

        $jwtService = service('jwtService');

        $user = $jwtService->authenticate($token);

        if (!$user) {
            return $this->unauthorized();
        }

        // Check role-based permissions.
        if (
            !empty($arguments)
            && !in_array($user['role'], $arguments, true)
        ) {
            return service('response')
                ->setStatusCode(403)
                ->setHeader('Cache-Control', 'no-store')
                ->setJSON([
                    'success' => false,
                    'code' => 'FORBIDDEN',
                    'message' => 'Access denied.',
                ]);
        }

        return null;
    }

    private function unauthorized(): ResponseInterface
    {
        return service('response')
            ->setStatusCode(401)
            ->setHeader('WWW-Authenticate', 'Bearer')
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success' => false,
                'code' => 'UNAUTHENTICATED',
                'message' => 'Invalid or expired access token.',
            ]);
    }

    public function after(
        RequestInterface $request,
        ResponseInterface $response,
        $arguments = null
    ) {
        $response->setHeader(
            'Cache-Control',
            'no-store'
        );
    }
}
