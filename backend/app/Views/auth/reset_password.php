<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="referrer" content="no-referrer">

    <title>Reset Password | MediAssist</title>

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

            <h4 class="mt-4">Set a new password</h4>

            <p class="text-muted">
                Choose a strong password for your account.
            </p>

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <?php foreach ($errors as $error): ?>

                        <div><?= esc($error) ?></div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <div id="tokenError"
                 class="alert alert-danger d-none">

                Invalid reset link. Please request another link.

            </div>

            <noscript>
                <div class="alert alert-warning">
                    Enable JavaScript to use this password reset link.
                </div>
            </noscript>

            <form id="resetForm"
                  action="<?= esc(site_url('reset-password'), 'attr') ?>"
                  method="post">

                <?= csrf_field() ?>

                <input type="hidden"
                       name="token"
                       id="token"
                       value="<?= esc($token ?? '', 'attr') ?>">

                <div class="mb-3">

                    <label for="password" class="form-label">
                        New Password
                    </label>

                    <input type="password"
                           name="password"
                           id="password"
                           class="form-control"
                           autocomplete="new-password"
                           minlength="8"
                           required>

                    <small class="text-muted">
                        Minimum 8 characters with uppercase,
                        lowercase, number and special character.
                    </small>

                </div>

                <div class="mb-4">

                    <label for="confirm_password"
                           class="form-label">

                        Confirm New Password

                    </label>

                    <input type="password"
                           name="confirm_password"
                           id="confirm_password"
                           class="form-control"
                           autocomplete="new-password"
                           required>

                </div>

                <button type="submit"
                        id="resetButton"
                        class="btn btn-primary w-100 py-2"
                        disabled>

                    Reset Password

                </button>

            </form>

            <div class="text-center mt-4">

                <a href="<?= esc(site_url('forgot-password'), 'attr') ?>">
                    Request another reset link
                </a>

            </div>

        </div>

    </div>

</div>

<script>
    const tokenField = document.getElementById('token');
    const resetButton = document.getElementById('resetButton');

    const fragmentToken = window.location.hash.substring(1);

    if (fragmentToken) {
        tokenField.value = fragmentToken;

        history.replaceState(
            null,
            '',
            window.location.pathname
        );
    }

    if (/^[a-f0-9]{64}$/.test(tokenField.value)) {
        resetButton.disabled = false;
    } else {
        document.getElementById('tokenError')
            .classList.remove('d-none');
    }

    const password = document.getElementById('password');

    const confirmPassword =
        document.getElementById('confirm_password');

    function validatePasswords() {
        confirmPassword.setCustomValidity(
            password.value === confirmPassword.value
                ? ''
                : 'Passwords do not match.'
        );
    }

    password.addEventListener('input', validatePasswords);

    confirmPassword.addEventListener(
        'input',
        validatePasswords
    );
</script>

</body>
</html>