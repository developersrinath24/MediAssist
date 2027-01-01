<?php $fields = $fields ?? []; ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Patient Registration | MediAssist</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <style>
        body {
            background: #f0f7f7;
        }

        .registration-card {
            max-width: 820px;
            border: none;
            border-radius: 18px;
        }

        .brand {
            color: #087e75;
            font-weight: 700;
        }

        .btn-register {
            background: #087e75;
            color: white;
        }

        .btn-register:hover {
            background: #05645d;
            color: white;
        }

        .form-label {
            font-weight: 500;
        }
    </style>
</head>

<body>

<div class="container py-5">

    <div class="card registration-card shadow-sm mx-auto">

        <div class="card-body p-4 p-md-5">

            <h3 class="brand">MediAssist</h3>

            <h4 class="mt-4">Create your patient account</h4>

            <p class="text-muted mb-4">
                Register to book and manage your consultations.
            </p>

            <?php if ($success = session()->getFlashdata('success')): ?>
                <div class="alert alert-success">
                    <?= esc($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($error = session()->getFlashdata('error')): ?>
                <div class="alert alert-danger"><?= esc($error) ?></div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?= esc($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form id="registerForm"
                  action="<?= esc(site_url('register'), 'attr') ?>"
                  method="post"
                  enctype="multipart/form-data">

                <?= csrf_field() ?>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label for="first_name" class="form-label">
                            First Name
                        </label>

                        <input type="text"
                               id="first_name"
                               name="first_name"
                               class="form-control"
                               value="<?= esc($fields['first_name'] ?? '', 'attr') ?>"
                               minlength="2"
                               maxlength="75"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label for="last_name" class="form-label">
                            Last Name
                        </label>

                        <input type="text"
                               id="last_name"
                               name="last_name"
                               class="form-control"
                               value="<?= esc($fields['last_name'] ?? '', 'attr') ?>"
                               minlength="2"
                               maxlength="75"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label">
                            Email Address
                        </label>

                        <input type="email"
                               name="email"
                               id="email"
                               class="form-control"
                               value="<?= esc($fields['email'] ?? '', 'attr') ?>"
                               maxlength="191"
                               required>

                        <small id="emailMessage" aria-live="polite"></small>
                    </div>

                    <div class="col-md-6">
                        <label for="dob" class="form-label">
                            Date of Birth
                        </label>

                        <input type="date"
                               name="dob"
                               id="dob"
                               class="form-control"
                               value="<?= esc($fields['dob'] ?? '', 'attr') ?>"
                               required>

                        <small class="text-muted">
                            Minimum age is 18 years.
                        </small>
                    </div>

                    <div class="col-md-6">
                        <label for="gender" class="form-label">
                            Gender
                        </label>

                        <select name="gender"
                                id="gender"
                                class="form-select"
                                required>

                            <option value="">Select gender</option>

                            <?php foreach (['male', 'female', 'other'] as $gender): ?>
                                <option value="<?= esc($gender) ?>"
                                    <?= ($fields['gender'] ?? '') === $gender
                                        ? 'selected' : '' ?>>
                                    <?= esc(ucfirst($gender)) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="profile_picture" class="form-label">
                            Profile Picture
                        </label>

                        <input type="file"
                               name="profile_picture"
                               id="profile_picture"
                               class="form-control"
                               accept="image/jpeg,image/png"
                               required>

                        <small class="text-muted">
                            JPG or PNG, maximum 2 MB.
                        </small>
                    </div>

                    <div class="col-12">
                        <label for="address" class="form-label">
                            Address
                        </label>

                        <textarea name="address"
                                  id="address"
                                  class="form-control"
                                  rows="3"
                                  minlength="5"
                                  maxlength="500"
                                  required><?= esc($fields['address'] ?? '') ?></textarea>
                    </div>

                    <div class="col-md-6">
                        <label for="password" class="form-label">
                            Password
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

                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label">
                            Confirm Password
                        </label>

                        <input type="password"
                               name="confirm_password"
                               id="confirm_password"
                               class="form-control"
                               autocomplete="new-password"
                               required>
                    </div>

                    <div class="col-12">
                        <div id="clientErrors"
                             class="alert alert-danger d-none"
                             role="alert"></div>
                    </div>

                    <div class="col-12">
                        <button type="submit"
                                id="registerButton"
                                class="btn btn-register w-100 py-2">
                            Create Account
                        </button>
                    </div>

                </div>

            </form>

            <p class="text-center mt-4 mb-0">

                Already have an account?

                <a href="<?= esc(site_url('login'), 'attr') ?>">
                    Sign in
                </a>

            </p>

        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>
$(function () {

    const form = $('#registerForm');
    const email = $('#email');
    const button = $('#registerButton');
    const csrfName = <?= json_encode(csrf_token()) ?>;

    let checkingEmail = false;
    let checkedEmail = '';
    let emailAvailable = null;
    let emailTimer;
    let submitPending = false;

    email.on('input', function () {
        clearTimeout(emailTimer);
        submitPending = false;
        emailTimer = setTimeout(checkEmail, 500);
        checkedEmail = '';
        emailAvailable = null;

        $('#emailMessage').text('');
    });

    email.on('blur', function () {
        checkEmail();
    });

    function checkEmail() {
        clearTimeout(emailTimer);
        const value = email.val().trim();

        if (!value || value === checkedEmail || !email[0].checkValidity() || checkingEmail) {
            return;
        }

        checkingEmail = true;

        const requestData = {
            email: value
        };

        requestData[csrfName] =
            form.find('input[name="' + csrfName + '"]').val();

        $('#emailMessage')
            .attr('class', 'text-muted')
            .text('Checking availability...');

        $.ajax({
            url: <?= json_encode(site_url('check-email')) ?>,
            type: 'POST',
            data: requestData,
            dataType: 'json',

            success: function (response) {

                form.find('input[name="' + csrfName + '"]')
                    .val(response.csrf);

                if (email.val().trim() !== value) {
                    return;
                }

                checkedEmail = value;
                emailAvailable = response.available;

                $('#emailMessage')
                    .attr(
                        'class',
                        response.available
                            ? 'text-success'
                            : 'text-danger'
                    )
                    .text(
                        response.available
                            ? 'Email is available.'
                            : 'Email is unavailable.'
                    );
            },

            error: function () {
                submitPending = false;
                $('#emailMessage')
                    .attr('class', 'text-danger')
                    .text('Email check failed. Refresh and try again.');
            },

            complete: function () {
                checkingEmail = false;

                if (email.val().trim() !== value) {
                    checkEmail();
                } else if (submitPending) {
                    submitPending = false;
                    form[0].requestSubmit();
                }
            }
        });
    }

    form.on('submit', function (event) {
        clearTimeout(emailTimer);
        // Wait for the refreshed CSRF token before posting the form.
        if (checkingEmail) {
            event.preventDefault();
            submitPending = true;
            return;
        }

        const errors = [];

        const password = $('#password').val();
        const confirmPassword = $('#confirm_password').val();
        const picture = $('#profile_picture')[0].files[0];

        const dob = new Date($('#dob').val() + 'T00:00:00');
        const today = new Date();

        let age = today.getFullYear() - dob.getFullYear();

        if (
            today.getMonth() < dob.getMonth() ||
            (
                today.getMonth() === dob.getMonth() &&
                today.getDate() < dob.getDate()
            )
        ) {
            age--;
        }

        if ($('#first_name').val().trim().length < 2 ||
            $('#last_name').val().trim().length < 2) {
            errors.push('Enter valid first and last names.');
        }

        if ($('#address').val().trim().length < 5) {
            errors.push('Enter a valid address.');
        }

        if (isNaN(dob.getTime()) || age < 18) {
            errors.push('You must be at least 18 years old.');
        }

        if (
            checkedEmail === email.val().trim() &&
            emailAvailable === false
        ) {
            errors.push('This email is already registered.');
        }

        const strongPassword =
            /^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}$/;

        if (!strongPassword.test(password)) {
            errors.push('Password does not meet the strength requirements.');
        }

        if (new TextEncoder().encode(password).length > 72) {
            errors.push('Password must not exceed 72 bytes.');
        }

        if (password !== confirmPassword) {
            errors.push('Passwords do not match.');
        }

        if (picture) {

            if (!['image/jpeg', 'image/png'].includes(picture.type)) {
                errors.push('Only JPG and PNG images are allowed.');
            }

            if (picture.size > 2 * 1024 * 1024) {
                errors.push('Profile picture must be under 2 MB.');
            }
        }

        if (errors.length > 0) {
            event.preventDefault();

            const container = $('#clientErrors')
                .empty()
                .removeClass('d-none');

            errors.forEach(function (message) {
                $('<div>').text(message).appendTo(container);
            });

            return;
        }

        $('#clientErrors').addClass('d-none');

        button.prop('disabled', true).text('Creating account...');
    });

});
</script>

</body>
</html>
