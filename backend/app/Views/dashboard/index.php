<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title><?= esc($title) ?> | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .brand {
            color: #087e75;
            font-weight: 700;
        }

        .dashboard-card {
            border: none;
            border-radius: 18px;
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<nav class="navbar bg-white shadow-sm">

    <div class="container">

        <span class="navbar-brand brand">
            MediAssist
        </span>

        <form action="<?= esc(site_url('logout'), 'attr') ?>"
              method="post">

            <?= csrf_field() ?>

            <button type="submit"
                    class="btn btn-outline-danger">

                Logout

            </button>

        </form>

    </div>

</nav>

<main class="container py-5">

    <?php if ($success = session()->getFlashdata('success')): ?>

        <div class="alert alert-success">
            <?= esc($success) ?>
        </div>

    <?php endif; ?>

    <div class="card dashboard-card shadow-sm">

        <div class="card-body p-4 p-md-5">

            <h1 class="h3 mb-3">
                <?= esc($title) ?>
            </h1>

            <p class="h5">
                Welcome, <?= esc($name) ?>!
            </p>

            <p class="text-muted">
                <?= esc($description) ?>
            </p>

            <hr>

            <div class="row g-3">

                <div class="col-md-6">

                    <small class="text-muted">
                        Email Address
                    </small>

                    <p class="fw-semibold">
                        <?= esc($email) ?>
                    </p>

                </div>

                <div class="col-md-6">

                    <small class="text-muted">
                        Account Role
                    </small>

                    <div>
                        <span class="badge text-bg-success">
                            <?= esc(ucfirst($role)) ?>
                        </span>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <?php

        $features = match ($role) {
            'admin' => [
                [
                    'title' => 'User Management',
                    'description' => 'Manage registered users and accounts.',
                ],
                [
                    'title' => 'Consultations',
                    'description' => 'Monitor booked consultations.',
                ],
                [
                    'title' => 'Reports',
                    'description' => 'View and export platform reports.',
                ],
            ],

            'doctor', 'staff' => [
                [
                    'title' => 'Availability',
                    'description' => $role === 'doctor' ? 'Publish times and manage your schedule.' : 'Only doctors can change their schedules.',
                ],
                [
                    'title' => 'Appointments',
                    'description' => 'View scheduled appointments.',
                ],
                [
                    'title' => 'Consultations',
                    'description' => 'Manage patient consultations.',
                ],
            ],

            'patient' => [
                [
                    'title' => 'Find a Doctor',
                    'description' => 'Browse available consultation slots.',
                ],
                [
                    'title' => 'My Appointments',
                    'description' => 'View your booked appointments.',
                ],
                [
                    'title' => 'AI Assistant',
                    'description' => 'Access your healthcare assistant.',
                ],
            ],

            default => [],
        };

        ?>

        <div class="row g-4 mt-2">

            <?php foreach ($features as $feature): ?>

                <div class="col-md-4">

                    <div class="card dashboard-card shadow-sm h-100">

                        <div class="card-body p-4">

                            <h2 class="h5 brand">
                                <?= esc($feature['title']) ?>
                            </h2>

                            <p class="text-muted">
                                <?= esc($feature['description']) ?>
                            </p>

                            <?php if (
                                $role === 'admin' &&
                                $feature['title'] === 'User Management'
                            ): ?>

                                <a href="<?= esc(site_url('admin/users'), 'attr') ?>"
                                class="btn btn-outline-success">

                                    Manage Users

                                </a>

                            <?php elseif ($role === 'admin' && $feature['title'] === 'Reports'): ?>
                                <a href="<?= esc(site_url('admin/reports'), 'attr') ?>" class="btn btn-outline-success">View reports</a>
                                <a href="<?= esc(site_url('admin/assistant'), 'attr') ?>" class="btn btn-outline-success">AI usage</a>
                                <a href="<?= esc(site_url('admin/knowledge'), 'attr') ?>" class="btn btn-outline-success">Knowledge base</a>
                            <?php elseif ($role === 'patient' && $feature['title'] === 'AI Assistant'): ?>
                                <a href="<?= esc(site_url('patient/assistant'), 'attr') ?>" class="btn btn-outline-success">Open assistant</a>
                            <?php elseif ($role === 'doctor' && $feature['title'] === 'Availability'): ?>
                                <a href="<?= esc(site_url('doctor/availability'), 'attr') ?>" class="btn btn-outline-success">Manage availability</a>
                            <?php elseif ($role === 'patient' && $feature['title'] === 'Find a Doctor'): ?>
                                <a href="<?= esc(site_url('patient/doctors'), 'attr') ?>" class="btn btn-outline-success">Browse doctors</a>
                            <?php elseif (($role === 'doctor' && $feature['title'] === 'Appointments') ||
                                ($role === 'patient' && $feature['title'] === 'My Appointments')): ?>
                                <a href="<?= esc(site_url($role . '/appointments'), 'attr') ?>" class="btn btn-outline-success">View appointments</a>
                            <?php elseif ($role !== 'staff' || $feature['title'] !== 'Availability'): ?>

                                <span class="badge text-bg-light">
                                    Coming soon
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

</main>

</body>

</html>
