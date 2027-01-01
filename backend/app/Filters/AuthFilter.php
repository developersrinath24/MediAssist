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