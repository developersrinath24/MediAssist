<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(
        RequestInterface $request,
        $arguments = null
    ) {
        $session = session();

        $userId = $session->get('user_id');

        if (!$userId) {
            return redirect()->to('/login')
                ->with('error', 'Please log in to continue.');
        }

        // Enforce inactivity on the server even before session garbage collection.
        $timeout = config('Session')->expiration;
        $lastActivity = $session->get('last_activity') ?? $session->get('login_at');

        if (!$lastActivity || ($timeout > 0 && time() - $lastActivity >= $timeout)) {
            $session->destroy();

            return redirect()->to('/login');
        }

        $userModel = new UserModel();

        $user = $userModel
            ->select('id, name, email, role, status')
            ->find($userId);

        if (!$user || $user['status'] !== 'active') {
            $session->destroy();

            return redirect()->to('/login');
        }

        // Refresh current user information on protected requests.
        $session->set([
            'last_activity' => time(),
            'user_name'  => $user['name'],
            'user_email' => $user['email'],
            'user_role'  => $user['role'],
        ]);

        return null;
    }

    public function after(
        RequestInterface $request,
        ResponseInterface $response,
        $arguments = null
    ) {
        $response->setHeader(
            'Cache-Control',
            'no-store, no-cache, must-revalidate'
        );
    }
}
