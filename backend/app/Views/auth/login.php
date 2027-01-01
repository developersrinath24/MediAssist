<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Login | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .login-card {
            max-width: 460px;
            width: 100%;
            border: none;
            border-radius: 18px;
        }

        .brand {
            color: #087e75;
            font-weight: 700;
        }

        .btn-login {
            background: #087e75;
            color: white;
        }

        .btn-login:hover {
            background: #05645d;
            color: white;
        }

        .form-label {
            font-weight: 500;
        }

        a {
            color: #087e75;
        }
    </style>
</head>

<body>

<div class="container min-vh-100 d-flex
            justify-content-center align-items-center py-5">

    <div class="card login-card shadow-sm">

        <div class="card-body p-4 p-md-5">

            <h3 class="brand">MediAssist</h3>

            <h4 class="mt-4">Welcome back</h4>

            <p class="text-muted mb-4">
                Sign in to manage your consultations.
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

                <div class="alert alert-danger" role="alert">

                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>

                            <li><?= esc($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <form action="<?= esc(site_url('login'), 'attr') ?>"
                  method="post">

                <?= csrf_field() ?>

                <div class="mb-3">

                    <label for="email" class="form-label">
                        Email Address
                    </label>

                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           value="<?= esc($email ?? '', 'attr') ?>"
                           autocomplete="username"
                           maxlength="191"
                           placeholder="Enter your email"
                           required>

                </div>

                <div class="mb-3">

                    <label for="password" class="form-label">
                        Password
                    </label>

                    <input type="password"
                           id="password"
                           name="password"
                           class="form-control"
                           autocomplete="current-password"
                           placeholder="Enter your password"
                           required>

                </div>

                <div class="form-check mb-4">

                    <input type="checkbox"
                           id="showPassword"
                           class="form-check-input">

                    <label for="showPassword"
                           class="form-check-label">

                        Show password

                    </label>

                </div>

                <button type="submit"
                        class="btn btn-login w-100 py-2">

                    Sign In

                </button>

            </form>
            <div class="text-end mb-3">

                <a href="<?= esc(site_url('forgot-password'), 'attr') ?>"
                class="text-decoration-none">

                    Forgot password?

                </a>

            </div>

            <p class="text-center mt-4 mb-0">

                Don't have an account?

                <a href="<?= esc(site_url('register'), 'attr') ?>">
                    Register
                </a>

            </p>

        </div>

    </div>

</div>

<script>
    const checkbox = document.getElementById('showPassword');
    const password = document.getElementById('password');

    checkbox.addEventListener('change', function () {
        password.type = this.checked ? 'text' : 'password';
    });
</script>

</body>

</html>