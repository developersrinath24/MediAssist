<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\UserModel;

class UserController extends BaseController
{
    public function index()
    {
        return view('admin/users/index');
    }

    public function data()
    {
        $filters = $this->getFilters();

        $userModel = new UserModel();

        $result = $userModel->getPaginatedUsers($filters);

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success'    => true,
                'users'      => $result['users'],
                'pagination' => $result['pagination'],
            ]);
    }

    private function getFilters(): array
    {
        $search = $this->getString('search');

        $role = $this->getString('role');

        $status = $this->getString('status');

        $deleted = $this->getString('deleted');

        $sortBy = $this->getString('sort_by');

        $sortOrder = $this->getString('sort_order');

        $page = $this->getString('page');

        $perPage = $this->getString('per_page');

        $allowedRoles = [
            'admin',
            'doctor',
            'staff',
            'patient',
        ];

        $allowedStatuses = [
            'active',
            'inactive',
        ];

        return [
            'search' => mb_substr($search, 0, 191),

            'role' => in_array($role, $allowedRoles, true)
                ? $role
                : '',

            'status' => in_array($status, $allowedStatuses, true)
                ? $status
                : '',

            'deleted' => $deleted === '1' ? '1' : '0',

            'sort_by' => $sortBy ?: 'id',

            'sort_order' => $sortOrder ?: 'desc',

            'page' => max(1, (int) $page),

            'per_page' => (int) $perPage ?: 10,
        ];
    }

    private function getString(string $key): string
    {
        $value = $this->request->getGet($key);

        return is_string($value)
            ? trim($value)
            : '';
    }
}