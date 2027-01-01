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

        // Check authentication.
        if (!$userId) {
            if ($request->isAJAX()) {
                return $this->unauthenticated();
            }

            return redirect()->to('/login')
                ->with('error', 'Please log in to continue.');
        }

        // Check session inactivity.
        $timeout = config('Session')->expiration;

        $lastActivity = $session->get('last_activity')
            ?? $session->get('login_at');

        if (
            !$lastActivity ||
            ($timeout > 0 && time() - $lastActivity >= $timeout)
        ) {
            $session->destroy();

            return $request->isAJAX() ? $this->unauthenticated() : redirect()->to('/login');
        }

        // Fetch the latest user details.
        $userModel = new UserModel();

        $user = $userModel
            ->select('id, name, email, role, status, session_version')
            ->find($userId);

        // Reject inactive or deleted accounts.
        if (
            !$user ||
            $user['status'] !== 'active' ||
            (int) $session->get('session_version')
                !== (int) $user['session_version']
        ) {
            $session->destroy();

            return $request->isAJAX() ? $this->unauthenticated() : redirect()->to('/login');
        }

        // Refresh session information.
        $session->set([
            'last_activity' => time(),
            'user_name'     => $user['name'],
            'user_email'    => $user['email'],
            'user_role'     => $user['role'],
        ]);

        // Check role-based permissions.
        if (
            !empty($arguments) &&
            !in_array($user['role'], $arguments, true)
        ) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)
                    ->setHeader('Cache-Control', 'no-store')
                    ->setJSON(['success' => false, 'message' => 'Access denied.']);
            }

            return service('response')
                ->setStatusCode(403)
                ->setHeader('Cache-Control', 'no-store')
                ->setBody(view('errors/forbidden'));
        }

        return null;
    }

    private function unauthenticated(): ResponseInterface
    {
        return service('response')->setStatusCode(401)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON(['success' => false, 'message' => 'Please log in again.']);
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
