<?php

namespace App\Controllers;

class DashboardController extends BaseController
{
    public function index()
    {
        $role = session()->get('user_role');

        $destination = match ($role) {
            'admin'           => 'admin',
            'doctor', 'staff' => 'doctor',
            'patient'         => 'patient',
            default           => null,
        };

        if ($destination === null) {
            return $this->response
                ->setStatusCode(403)
                ->setBody(view('errors/forbidden'));
        }

        // Preserve login success message across redirects.
        session()->keepFlashdata('success');

        return redirect()->to('/' . $destination);
    }

    public function admin()
    {
        return $this->renderDashboard(
            'Admin Dashboard',
            'Manage users, consultations and platform settings.'
        );
    }

    public function doctor()
    {
        return session('user_role') === 'doctor'
            ? $this->renderDashboard('Doctor Dashboard', 'Publish availability and review your daily schedule.')
            : $this->renderDashboard('Staff Dashboard', 'Doctors manage their own consultation schedules.');
    }

    public function patient()
    {
        return $this->renderDashboard(
            'Patient Dashboard',
            'Browse doctors and check available consultation times.'
        );
    }

    private function renderDashboard(
        string $title,
        string $description
    ) {
        return view('dashboard/index', [
            'title'       => $title,
            'description' => $description,
            'name'        => session()->get('user_name'),
            'email'       => session()->get('user_email'),
            'role'        => session()->get('user_role'),
        ]);
    }
}
