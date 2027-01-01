<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Forgot Password | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .auth-card {
            max-width: 460px;
            border: none;
            border-radius: 18px;
        }

        .brand {
            color: #087e75;
            font-weight: 700;
        }

        .btn-primary {
            background: #087e75;
            border-color: #087e75;
        }

        a {
            color: #087e75;
        }
    </style>
</head>

<body>

<div class="container min-vh-100 d-flex
            justify-content-center align-items-center py-5">

    <div class="card auth-card shadow-sm w-100">

        <div class="card-body p-4 p-md-5">

            <h3 class="brand">MediAssist</h3>

            <h4 class="mt-4">Forgot password?</h4>

            <p class="text-muted">
                Enter your registered email address to receive
                a password reset link.
            </p>

            <?php if ($success = session()->getFlashdata('success')): ?>

                <div class="alert alert-success">
                    <?= esc($success) ?>
                </div>

            <?php endif; ?>

            <?php if ($error = session()->getFlashdata('error')): ?>

                <div class="alert alert-danger">
                    <?= esc($error) ?>
                </div>

            <?php endif; ?>

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <?php foreach ($errors as $error): ?>

                        <div><?= esc($error) ?></div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <form action="<?= esc(site_url('forgot-password'), 'attr') ?>"
                  method="post">

                <?= csrf_field() ?>

                <div class="mb-4">

                    <label for="email" class="form-label">
                        Email Address
                    </label>

                    <input type="email"
                           name="email"
                           id="email"
                           class="form-control"
                           placeholder="Enter your registered email"
                           autocomplete="email"
                           maxlength="191"
                           required>

                </div>

                <button type="submit"
                        class="btn btn-primary w-100 py-2">

                    Send Reset Link

                </button>

            </form>

            <div class="text-center mt-4">

                <a href="<?= esc(site_url('login'), 'attr') ?>">
                    Back to Login
                </a>

            </div>

        </div>

    </div>

</div>

</body>
</html>