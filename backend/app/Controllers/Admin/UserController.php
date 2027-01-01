<?php

namespace App\Controllers\Admin;
use App\Services\UserExportService;
use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Database\Exceptions\DatabaseException;

class UserController extends BaseController
{
    public function index()
    {
        return view('admin/users/index');
    }

    public function exportExcel()
    {
        return $this->downloadExport('excel');
    }

    public function exportPdf()
    {
        return $this->downloadExport('pdf');
    }

    private function downloadExport(string $format)
    {
        $service = new UserExportService();

        $filters = $this->getFilters();

        // Export all matching records.
        unset(
            $filters['page'],
            $filters['per_page']
        );

        try {

            $export = $service->generate(
                $format,
                $filters
            );

            register_shutdown_function(
                static function () use ($service, $export) {

                    $service->cleanup(
                        $export['directory']
                    );

                }
            );

            return $this->response
                ->download(
                    $export['path'],
                    null,
                    true
                )
                ->setFileName(
                    $export['filename']
                )
                ->setHeader(
                    'X-Content-Type-Options',
                    'nosniff'
                );

        } catch (\Throwable $exception) {

            log_message(
                'error',
                'User export failed. Format: {format}. Exception: {type}',
                [
                    'format' => $format,
                    'type' => get_class($exception),
                ]
            );

            return redirect()->to('/admin/users')
                ->with(
                    'error',
                    'Unable to generate report. Please try again.'
                );
        }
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
    private function findUser(int $id): array
    {
        $userModel = new UserModel();

        $user = $userModel->getUserDetails($id);

        if (!$user) {
            throw PageNotFoundException::forPageNotFound(
                'User not found.'
            );
        }

        return $user;
    }
    private function isOwnAccount(int $id): bool
    {
        return (int) session()->get('user_id') === $id;
    }
    private function validVersion(array $user): bool
    {
        $version = $this->request->getPost('session_version');

        return is_string($version)
            && ctype_digit($version)
            && (int) $version === (int) $user['session_version'];
    }
    private function userResponse(
        int $id,
        string $message,
        bool $success = true
    ) {
        return redirect()->to('/admin/users/' . $id)
            ->withCookies()
            ->with(
                $success ? 'success' : 'error',
                $message
            );
    }

    public function show(int $id)
    {
        $user = $this->findUser($id);

        return view('admin/users/show', [
            'user' => $user,

            'isOwnAccount' => $this->isOwnAccount($id),
        ]);
    }

    public function edit(int $id)
    {
        $user = $this->findUser($id);

        if ($this->isOwnAccount($id)) {
            return $this->userResponse(
                $id,
                'You cannot edit your own account here.',
                false
            );
        }

        if ($user['deleted_at'] !== null) {
            return $this->userResponse(
                $id,
                'Restore this account before editing.',
                false
            );
        }

        return view('admin/users/edit', [
            'user' => $user,
        ]);
    }


    public function update(int $id)
    {
        $user = $this->findUser($id);

        if (
            $this->isOwnAccount($id) ||
            $user['deleted_at'] !== null
        ) {
            return $this->userResponse(
                $id,
                'This account cannot be edited.',
                false
            );
        }

        if (!$this->validVersion($user)) {
            return $this->userResponse(
                $id,
                'Account details have changed. Please try again.',
                false
            );
        }

        $userModel = new UserModel();

        $data = [];

        foreach ([
            'first_name',
            'last_name',
            'email',
            'dob',
            'gender',
            'address',
            'role',
        ] as $field) {

            $value = $this->request->getPost($field);

            $data[$field] = is_string($value)
                ? trim($value)
                : '';
        }

        $data['email'] = strtolower($data['email']);

        $rules = [
            'first_name' => 'required|min_length[2]|max_length[75]',

            'last_name' => 'required|min_length[2]|max_length[75]',

            'email' => 'required|valid_email|max_length[191]',

            'dob' => 'permit_empty|valid_date[Y-m-d]',

            'gender' => 'permit_empty|in_list[male,female,other]',

            'address' => 'permit_empty|max_length[500]',

            'role' => 'required|in_list[admin,doctor,staff,patient]',
        ];

        // Patient profiles require complete registration details.
        if ($data['role'] === 'patient') {
            $rules['dob'] = 'required|valid_date[Y-m-d]';

            $rules['gender'] = 'required|in_list[male,female,other]';

            $rules['address'] = 'required|min_length[5]|max_length[500]';
        }

        $errors = [];

        if (!$this->validateData($data, $rules)) {
            $errors = $this->validator->getErrors();
        }

        if (
            !isset($errors['email']) &&
            $userModel->emailExistsForOtherUser(
                $data['email'],
                $id
            )
        ) {
            $errors['email'] = 'Email is already registered.';
        }

        if (
            $data['dob'] !== '' &&
            !isset($errors['dob'])
        ) {
            $dob = new \DateTimeImmutable($data['dob']);

            $today = new \DateTimeImmutable('today');

            if (
                $dob > $today ||
                $dob->diff($today)->y < 18
            ) {
                $errors['dob'] = 'User must be at least 18 years old.';
            }
        }

        $fullName = $data['first_name']
            . ' '
            . $data['last_name'];

        if (mb_strlen($fullName) > 150) {
            $errors['name'] = 'Full name cannot exceed 150 characters.';
        }

        if (!empty($errors)) {

            return view('admin/users/edit', [
                'user' => array_merge($user, $data),
                'errors' => $errors,
            ]);
        }

        $data['name'] = $fullName;

        $data['dob'] = $data['dob'] ?: null;

        $data['gender'] = $data['gender'] ?: null;

        $data['address'] = $data['address'] ?: null;

        try {

            $updated = $userModel->updateManagedUser(
                $id,
                $data,
                (int) $user['session_version']
            );

        } catch (DatabaseException $e) {

            log_message('error', 'Admin user update failed.');

            return $this->userResponse(
                $id,
                'Unable to update user. Check the email address.',
                false
            );
        }

        return $this->userResponse(
            $id,
            $updated
                ? 'User updated successfully.'
                : 'Account changed. Refresh and try again.',
            $updated
        );
    }

    public function changeStatus(int $id)
    {
        $user = $this->findUser($id);

        if ($this->isOwnAccount($id)) {

            return $this->userResponse(
                $id,
                'You cannot change your own account status.',
                false
            );
        }

        if ($user['deleted_at'] !== null) {

            return $this->userResponse(
                $id,
                'Restore this user before changing the status.',
                false
            );
        }

        if (!$this->validVersion($user)) {

            return $this->userResponse(
                $id,
                'Account changed. Please try again.',
                false
            );
        }

        $status = $this->request->getPost('status');

        if (!in_array($status, ['active', 'inactive'], true)) {

            return $this->userResponse(
                $id,
                'Invalid account status.',
                false
            );
        }

        $userModel = new UserModel();

        $updated = $userModel->updateManagedUser(
            $id,
            ['status' => $status],
            (int) $user['session_version']
        );

        return $this->userResponse(
            $id,
            $updated
                ? 'Account status updated successfully.'
                : 'Unable to update account status.',
            $updated
        );
    }

    public function delete(int $id)
    {
        $user = $this->findUser($id);

        if ($this->isOwnAccount($id)) {

            return $this->userResponse(
                $id,
                'You cannot delete your own account.',
                false
            );
        }

        if ($user['deleted_at'] !== null) {

            return $this->userResponse(
                $id,
                'This account is already deleted.',
                false
            );
        }

        if (!$this->validVersion($user)) {

            return $this->userResponse(
                $id,
                'Account changed. Please try again.',
                false
            );
        }

        $userModel = new UserModel();

        $deleted = $userModel->updateManagedUser(
            $id,
            [
                'status' => 'inactive',

                'deleted_at' => date('Y-m-d H:i:s'),
            ],
            (int) $user['session_version']
        );

        return $this->userResponse(
            $id,
            $deleted
                ? 'User deleted successfully.'
                : 'Unable to delete user.',
            $deleted
        );
    }

    public function restore(int $id)
    {
        $user = $this->findUser($id);

        if ($user['deleted_at'] === null) {

            return $this->userResponse(
                $id,
                'This account is not deleted.',
                false
            );
        }

        if (!$this->validVersion($user)) {

            return $this->userResponse(
                $id,
                'Account changed. Please try again.',
                false
            );
        }

        $userModel = new UserModel();

        $restored = $userModel->updateManagedUser(
            $id,
            [
                'deleted_at' => null,
                'status' => 'inactive',
            ],
            (int) $user['session_version'],
            true
        );

        return $this->userResponse(
            $id,
            $restored
                ? 'User restored. Activate the account to allow login.'
                : 'Unable to restore user.',
            $restored
        );
    }

    public function picture(int $id)
    {
        $user = $this->findUser($id);

        $fileName = $user['profile_picture'];

        if (
            !$fileName ||
            !preg_match(
                '/\A[a-f0-9]{32}\.(jpg|jpeg|png)\z/i',
                $fileName
            )
        ) {
            throw PageNotFoundException::forPageNotFound();
        }

        $directory = WRITEPATH . 'uploads/profiles';

        $path = $directory
            . DIRECTORY_SEPARATOR
            . $fileName;

        if (!is_file($path) || !is_readable($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->download($path, null, true)
            ->inline()
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff');
    }

}