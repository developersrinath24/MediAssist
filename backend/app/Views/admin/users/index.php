<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>User Management | MediAssist</title>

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

        .management-card {
            border: none;
            border-radius: 16px;
        }

        .table th {
            background: #e8f5f3;
            white-space: nowrap;
        }

        .sort-button {
            border: 0;
            background: transparent;
            font-weight: 600;
            padding: 0;
            color: #264653;
        }

        .sort-button:hover {
            color: #087e75;
        }

        .table td {
            vertical-align: middle;
        }

        .btn-teal {
            background: #087e75;
            color: white;
        }

        .btn-teal:hover {
            background: #05645d;
            color: white;
        }

        .page-item.active .page-link {
            background: #087e75;
            border-color: #087e75;
            color: white;
        }

        .page-link {
            color: #087e75;
        }
    </style>
</head>

<body>

<nav class="navbar bg-white shadow-sm">

    <div class="container-fluid px-4">

        <a class="navbar-brand brand"
           href="<?= esc(site_url('admin'), 'attr') ?>">

            MediAssist

        </a>

        <div class="d-flex gap-2">

            <a href="<?= esc(site_url('admin'), 'attr') ?>"
               class="btn btn-outline-secondary">

                Dashboard

            </a>

            <form action="<?= esc(site_url('logout'), 'attr') ?>"
                  method="post">

                <?= csrf_field() ?>

                <button type="submit"
                        class="btn btn-outline-danger">

                    Logout

                </button>

            </form>

        </div>

    </div>

</nav>

<main class="container-fluid px-4 py-4">

    <?php if ($message = session()->getFlashdata('error')): ?>

        <div class="alert alert-danger" role="alert">

            <?= esc($message) ?>

        </div>

    <?php endif; ?>

    <div class="mb-4">

        <h3 class="fw-bold">
            User Management
        </h3>

        <p class="text-muted">
            Search, filter and manage registered users.
        </p>

    </div>

    <!-- Filters -->

    <div class="card management-card shadow-sm mb-4">

        <div class="card-body p-4">

            <div class="row g-3 align-items-end">

                <div class="col-lg-3 col-md-6">

                    <label for="search" class="form-label">
                        Search
                    </label>

                    <input type="search"
                           id="search"
                           class="form-control"
                           maxlength="191"
                           placeholder="Search name or email">

                </div>

                <div class="col-lg-2 col-md-6">

                    <label for="role" class="form-label">
                        Role
                    </label>

                    <select id="role" class="form-select">

                        <option value="">All roles</option>
                        <option value="admin">Admin</option>
                        <option value="doctor">Doctor</option>
                        <option value="staff">Staff</option>
                        <option value="patient">Patient</option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <label for="status" class="form-label">
                        Status
                    </label>

                    <select id="status" class="form-select">

                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <label for="deleted" class="form-label">
                        Records
                    </label>

                    <select id="deleted" class="form-select">

                        <option value="0">Current users</option>
                        <option value="1">Deleted users</option>

                    </select>

                </div>

                <div class="col-lg-1 col-md-6">

                    <label for="perPage" class="form-label">
                        Show
                    </label>

                    <select id="perPage" class="form-select">

                        <option value="5">5</option>
                        <option value="10" selected>10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <button type="button"
                            id="resetFilters"
                            class="btn btn-outline-secondary w-100">

                        Reset Filters

                    </button>

                </div>

            </div>

        </div>

    </div>

    <!-- User table -->

    <div class="card management-card shadow-sm">

        <div class="card-body p-4">

            <div class="d-flex flex-wrap
            justify-content-between
            align-items-center gap-3 mb-3">

                <div class="d-flex align-items-center gap-2">

                    <h5 class="mb-0">

                        Registered Users

                    </h5>

                    <span id="totalUsers"
                        class="badge text-bg-secondary">

                        0 users

                    </span>

                </div>

                <div class="d-flex flex-wrap gap-2">

                    <button type="button"
                            id="exportExcel"
                            class="btn btn-outline-success">

                        Export Excel

                    </button>

                    <button type="button"
                            id="exportPdf"
                            class="btn btn-outline-danger">

                        Export PDF

                    </button>

                </div>

            </div>

            <p class="small text-muted">

                Exports include all users matching the current filters.
                Large reports are downloaded as numbered files in a ZIP archive.

            </p>

            <div id="errorMessage"
                 class="alert alert-danger d-none"
                 role="alert"></div>

            <div id="loading"
                 class="text-center py-4 d-none"
                 role="status">

                <div class="spinner-border text-success"></div>

                <p class="mt-2 text-muted">
                    Loading users...
                </p>

            </div>

            <div class="table-responsive">

                <table class="table table-hover align-middle"
                       id="usersTable">

                    <thead>

                        <tr>

                            <?php

                            $columns = [
                                'id'         => 'ID',
                                'name'       => 'Name',
                                'email'      => 'Email',
                                'role'       => 'Role',
                                'status'     => 'Status',
                                'created_at' => 'Registered On',
                            ];

                            ?>

                            <?php foreach ($columns as $key => $label): ?>

                                <th scope="col">

                                    <button type="button"
                                            class="sort-button"
                                            data-column="<?= esc($key, 'attr') ?>">

                                        <?= esc($label) ?>

                                        <span class="sort-icon">
                                            ↕
                                        </span>

                                    </button>

                                </th>

                            <?php endforeach; ?>

                            <th scope="col">
                                Actions
                            </th>

                        </tr>

                    </thead>

                    <tbody id="usersBody"></tbody>

                </table>

            </div>

            <!-- Pagination -->

            <div class="d-flex flex-wrap gap-3
                        justify-content-between
                        align-items-center mt-3">

                <div id="paginationInfo"
                     class="text-muted small"
                     aria-live="polite"></div>

                <nav aria-label="User pagination">

                    <ul id="pagination"
                        class="pagination pagination-sm mb-0">

                    </ul>

                </nav>

            </div>

        </div>

    </div>

</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>
    window.userManagement = {
        dataUrl: <?= json_encode(
            site_url('admin/users/data')
        ) ?>,

        usersUrl: <?= json_encode(
            site_url('admin/users')
        ) ?>,

        loginUrl: <?= json_encode(
            site_url('login')
        ) ?>,

        excelUrl: <?= json_encode(
            site_url('admin/users/export/excel')
        ) ?>,

        pdfUrl: <?= json_encode(
            site_url('admin/users/export/pdf')
        ) ?>
    };
</script>

<script src="<?= esc(base_url('assets/js/admin/users.js'), 'attr') ?>"></script>

</body>
</html>