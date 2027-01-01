<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Access Denied | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .error-card {
            max-width: 500px;
            border: none;
            border-radius: 18px;
        }

        .error-code {
            font-size: 90px;
            font-weight: 700;
            color: #dc3545;
        }

        .btn-dashboard {
            background: #087e75;
            color: white;
        }

        .btn-dashboard:hover {
            background: #05645d;
            color: white;
        }
    </style>
</head>

<body>

<div class="container min-vh-100 d-flex
            justify-content-center align-items-center">

    <div class="card error-card shadow-sm w-100">

        <div class="card-body p-5 text-center">

            <div class="error-code">403</div>

            <h3>Access Denied</h3>

            <p class="text-muted my-4">
                You do not have permission to access this page.
            </p>

            <a href="<?= esc(site_url('dashboard'), 'attr') ?>"
               class="btn btn-dashboard px-4">

                Back to Dashboard

            </a>

            <form action="<?= esc(site_url('logout'), 'attr') ?>"
                  method="post"
                  class="mt-3">

                <?= csrf_field() ?>

                <button type="submit"
                        class="btn btn-link text-secondary">

                    Logout

                </button>

            </form>

        </div>

    </div>

</div>

</body>

</html>