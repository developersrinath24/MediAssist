<?php

$id = (int) $user['id'];

$isDeleted = $user['deleted_at'] !== null;

$isActive = $user['status'] === 'active';

$base = 'admin/users/' . $id;

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>User Details | MediAssist</title>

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

        .profile-card {
            border: none;
            border-radius: 18px;
        }

        .profile-image {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #d6efea;
        }

        .avatar {
            width: 130px;
            height: 130px;
            border-radius: 50%;
            background: #087e75;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            margin: auto;
        }

        .detail-label {
            color: #6c757d;
            font-size: 14px;
        }
    </style>
</head>

<body>

<nav class="navbar bg-white shadow-sm">

    <div class="container">

        <a class="navbar-brand brand"
           href="<?= esc(site_url('admin'), 'attr') ?>">

            MediAssist

        </a>

        <a href="<?= esc(site_url('admin/users'), 'attr') ?>"
           class="btn btn-outline-secondary">

            Back to Users

        </a>

    </div>

</nav>

<main class="container py-5">

    <h3 class="mb-4">User Details</h3>

    <?php if ($message = session()->getFlashdata('success')): ?>

        <div class="alert alert-success">
            <?= esc($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($message = session()->getFlashdata('error')): ?>

        <div class="alert alert-danger">
            <?= esc($message) ?>
        </div>

    <?php endif; ?>

    <div class="row g-4">

        <!-- Profile -->

        <div class="col-lg-4">

            <div class="card profile-card shadow-sm">

                <div class="card-body text-center p-4">

                    <?php if (!empty($user['profile_picture'])): ?>

                        <img
                            src="<?= esc(site_url($base . '/picture'), 'attr') ?>"
                            alt="Profile picture"
                            class="profile-image">

                    <?php else: ?>

                        <div class="avatar">

                            <?= esc(
                                mb_strtoupper(
                                    mb_substr($user['name'], 0, 1)
                                )
                            ) ?>

                        </div>

                    <?php endif; ?>

                    <h4 class="mt-3">

                        <?= esc($user['name']) ?>

                    </h4>

                    <p class="text-muted text-break">

                        <?= esc($user['email']) ?>

                    </p>

                    <span class="badge text-bg-primary">

                        <?= esc(ucfirst($user['role'])) ?>

                    </span>

                    <?php if ($isDeleted): ?>

                        <span class="badge text-bg-danger">
                            Deleted
                        </span>

                    <?php elseif ($isActive): ?>

                        <span class="badge text-bg-success">
                            Active
                        </span>

                    <?php else: ?>

                        <span class="badge text-bg-warning">
                            Inactive
                        </span>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <!-- Personal details -->

        <div class="col-lg-8">

            <div class="card profile-card shadow-sm">

                <div class="card-body p-4">

                    <h5 class="mb-4">
                        Account Information
                    </h5>

                    <?php

                    $details = [
                        'User ID' => $id,

                        'First Name' => $user['first_name'],

                        'Last Name' => $user['last_name'],

                        'Date of Birth' => $user['dob'],

                        'Gender' => ucfirst(
                            $user['gender'] ?? ''
                        ),

                        'Address' => $user['address'],

                        'Registered On' => $user['created_at'],

                        'Last Updated' => $user['updated_at'],
                    ];

                    if ($isDeleted) {
                        $details['Deleted On'] = $user['deleted_at'];
                    }

                    ?>

                    <div class="row g-3">

                        <?php foreach ($details as $label => $value): ?>

                            <div class="col-md-6">

                                <div class="detail-label">

                                    <?= esc($label) ?>

                                </div>

                                <div class="fw-semibold text-break">

                                    <?= esc((string) ($value ?: '-')) ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <hr class="my-4">

                    <!-- Management actions -->

                    <?php if ($isOwnAccount): ?>

                        <div class="alert alert-info mb-0">

                            This is your own account.
                            Management actions are disabled.

                        </div>

                    <?php else: ?>

                        <div class="d-flex flex-wrap gap-2">

                            <?php if (!$isDeleted): ?>

                                <a href="<?= esc(
                                    site_url($base . '/edit'),
                                    'attr'
                                ) ?>"
                                   class="btn btn-outline-primary">

                                    Edit User

                                </a>

                                <form method="post"
                                      action="<?= esc(
                                          site_url($base . '/status'),
                                          'attr'
                                      ) ?>"
                                      onsubmit="return confirm('Change account status?')">

                                    <?= csrf_field() ?>

                                    <input type="hidden"
                                           name="session_version"
                                           value="<?= (int) $user['session_version'] ?>">

                                    <input type="hidden"
                                           name="status"
                                           value="<?= $isActive ? 'inactive' : 'active' ?>">

                                    <button type="submit"
                                            class="btn <?= $isActive
                                                ? 'btn-outline-warning'
                                                : 'btn-outline-success' ?>">

                                        <?= $isActive
                                            ? 'Deactivate'
                                            : 'Activate' ?>

                                    </button>

                                </form>

                                <form method="post"
                                      action="<?= esc(
                                          site_url($base . '/delete'),
                                          'attr'
                                      ) ?>"
                                      onsubmit="return confirm('Move this user to deleted records?')">

                                    <?= csrf_field() ?>

                                    <input type="hidden"
                                           name="session_version"
                                           value="<?= (int) $user['session_version'] ?>">

                                    <button type="submit"
                                            class="btn btn-outline-danger">

                                        Delete User

                                    </button>

                                </form>

                            <?php else: ?>

                                <form method="post"
                                      action="<?= esc(
                                          site_url($base . '/restore'),
                                          'attr'
                                      ) ?>"
                                      onsubmit="return confirm('Restore this user account?')">

                                    <?= csrf_field() ?>

                                    <input type="hidden"
                                           name="session_version"
                                           value="<?= (int) $user['session_version'] ?>">

                                    <button type="submit"
                                            class="btn btn-success">

                                        Restore User

                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>

</main>

</body>
</html>