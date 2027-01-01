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
        return $this->renderDashboard(
            'Doctor & Staff Dashboard',
            'Manage availability and patient consultations.'
        );
    }

    public function patient()
    {
        return $this->renderDashboard(
            'Patient Dashboard',
            'Book consultations and manage your appointments.'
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