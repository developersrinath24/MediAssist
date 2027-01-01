<?php

$id = (int) $user['id'];

$base = 'admin/users/' . $id;

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Edit User | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .edit-card {
            max-width: 850px;
            border: none;
            border-radius: 18px;
        }

        .brand {
            color: #087e75;
            font-weight: 700;
        }

        .btn-save {
            background: #087e75;
            color: white;
        }

        .btn-save:hover {
            background: #05645d;
            color: white;
        }
    </style>
</head>

<body>

<div class="container py-5">

    <div class="card edit-card mx-auto shadow-sm">

        <div class="card-body p-4 p-md-5">

            <h3 class="brand">
                MediAssist
            </h3>

            <h4 class="mt-4">Edit User</h4>

            <p class="text-muted">

                Update account details and assigned role.

            </p>

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>

                            <li><?= esc($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <form method="post"
                  action="<?= esc(
                      site_url($base . '/update'),
                      'attr'
                  ) ?>">

                <?= csrf_field() ?>

                <input type="hidden"
                       name="session_version"
                       value="<?= (int) $user['session_version'] ?>">

                <div class="row g-3">

                    <div class="col-md-6">

                        <label for="first_name" class="form-label">
                            First Name
                        </label>

                        <input type="text"
                               name="first_name"
                               id="first_name"
                               class="form-control"
                               value="<?= esc(
                                   $user['first_name'] ?? '',
                                   'attr'
                               ) ?>"
                               minlength="2"
                               maxlength="75"
                               required>

                    </div>

                    <div class="col-md-6">

                        <label for="last_name" class="form-label">
                            Last Name
                        </label>

                        <input type="text"
                               name="last_name"
                               id="last_name"
                               class="form-control"
                               value="<?= esc(
                                   $user['last_name'] ?? '',
                                   'attr'
                               ) ?>"
                               minlength="2"
                               maxlength="75"
                               required>

                    </div>

                    <div class="col-md-6">

                        <label for="email" class="form-label">
                            Email
                        </label>

                        <input type="email"
                               name="email"
                               id="email"
                               class="form-control"
                               value="<?= esc($user['email'], 'attr') ?>"
                               maxlength="191"
                               required>

                    </div>

                    <div class="col-md-6">

                        <label for="role" class="form-label">
                            Role
                        </label>

                        <select name="role"
                                id="role"
                                class="form-select"
                                required>

                            <?php foreach (
                                ['admin', 'doctor', 'staff', 'patient']
                                as $role
                            ): ?>

                                <option
                                    value="<?= esc($role, 'attr') ?>"
                                    <?= $user['role'] === $role
                                        ? 'selected' : '' ?>>

                                    <?= esc(ucfirst($role)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label for="dob" class="form-label">
                            Date of Birth
                        </label>

                        <input type="date"
                               id="dob"
                               name="dob"
                               class="form-control"
                               value="<?= esc(
                                   $user['dob'] ?? '',
                                   'attr'
                               ) ?>">

                    </div>

                    <div class="col-md-6">

                        <label for="gender" class="form-label">
                            Gender
                        </label>

                        <select name="gender"
                                id="gender"
                                class="form-select">

                            <option value="">
                                Select gender
                            </option>

                            <?php foreach (
                                ['male', 'female', 'other']
                                as $gender
                            ): ?>

                                <option
                                    value="<?= esc($gender, 'attr') ?>"
                                    <?= $user['gender'] === $gender
                                        ? 'selected' : '' ?>>

                                    <?= esc(ucfirst($gender)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-12">

                        <label for="address" class="form-label">
                            Address
                        </label>

                        <textarea name="address"
                                  id="address"
                                  rows="3"
                                  maxlength="500"
                                  class="form-control"><?= esc(
                                      $user['address'] ?? ''
                                  ) ?></textarea>

                    </div>

                    <div class="col-12">

                        <div class="alert alert-warning mb-0">

                            Saving changes will sign this user out
                            of existing sessions and invalidate
                            pending password reset links.

                        </div>

                    </div>

                    <div class="col-12 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-save px-4">

                            Save Changes

                        </button>

                        <a href="<?= esc(site_url($base), 'attr') ?>"
                           class="btn btn-outline-secondary">

                            Cancel

                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>

</div>

<script>
    const role = document.getElementById('role');

    function updateRequiredFields() {

        const isPatient = role.value === 'patient';

        document.getElementById('dob').required = isPatient;

        document.getElementById('gender').required = isPatient;

        document.getElementById('address').required = isPatient;

    }

    role.addEventListener('change', updateRequiredFields);

    updateRequiredFields();
</script>

</body>
</html>