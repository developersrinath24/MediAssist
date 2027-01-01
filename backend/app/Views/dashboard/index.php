<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Dashboard | MediAssist</title>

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

            <h3>
                Welcome, <?= esc($name) ?>!
            </h3>

            <p class="text-muted">
                You are signed in to MediAssist.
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

</main>

</body>

</html>