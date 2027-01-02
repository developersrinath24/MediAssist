<?php
$zone = new DateTimeZone(\App\Services\AvailabilityService::ZONE);
$local = static fn ($date) => (new DateTimeImmutable($date))->setTimezone($zone);
$path = $doctor ? 'doctor/appointments' : 'patient/appointments';
$title = $doctor ? 'Patient appointments' : 'My appointments';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ?> | MediAssist</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/css/schedule.css'), 'attr') ?>">
</head>
<body>
<header><nav>
    <a class="brand" href="<?= esc(site_url('dashboard'), 'attr') ?>">MediAssist</a>
    <a href="<?= esc(site_url('dashboard'), 'attr') ?>">← Dashboard</a>
</nav></header>
<main>
    <div class="row">
        <h1><?= $title ?></h1>
        <a href="<?= esc(site_url($doctor ? 'doctor/availability' : 'patient/doctors'), 'attr') ?>">
            <?= $doctor ? 'Manage availability' : 'Find a doctor' ?>
        </a>
    </div>
    <p>Newest bookings first · India Standard Time</p>
    <?php if ($error = session()->getFlashdata('error')): ?>
        <p role="alert"><?= esc($error) ?></p>
    <?php endif ?>
    <?php if ($message = session()->getFlashdata('success')): ?>
        <p class="notice" role="status"><?= esc($message) ?></p>
    <?php endif ?>
    <?php if (!$bookings): ?><section>No appointments on this page.</section><?php endif ?>
    <?php foreach ($bookings as $booking): ?>
        <section>
            <div class="row">
                <h2><?= esc($doctor ? $booking['patient_name'] : $booking['doctor_name']) ?></h2>
                <strong class="booking-state"><?= esc(ucfirst(strtolower(str_replace('_', ' ', $booking['status'])))) ?></strong>
            </div>
            <p><?= $local($booking['start_time'])->format('D, j M Y · g:i A') ?> – <?= $local($booking['end_time'])->format('g:i A') ?>
                · <?= esc($booking['currency']) ?>&nbsp;<?= esc($booking['fee']) ?></p>
            <?php if ($booking['status'] === 'PENDING_PAYMENT'): ?>
                <p class="notice">Held until <?= $local($booking['hold_expires_at'])->format('j M, g:i:s A') ?> IST
                    <strong data-deadline="<?= esc($booking['hold_expires_at'], 'attr') ?>"></strong>
                </p>
                <?php if (!$doctor): ?>
                    <form method="post" action="<?= esc(site_url('patient/appointments/' . $booking['reference'] . '/pay'), 'attr') ?>">
                        <?= csrf_field() ?>
                        <button type="submit">Pay with Razorpay (test)</button>
                    </form>
                <?php endif ?>
            <?php endif ?>
            <small>Reference <?= esc($booking['reference']) ?></small>
        </section>
    <?php endforeach ?>
    <div class="row">
        <?php if ($page > 1): ?><a href="<?= esc(site_url($path), 'attr') ?>?page=<?= $page - 1 ?>">← Newer</a><?php endif ?>
        <?php if ($has_more): ?><a href="<?= esc(site_url($path), 'attr') ?>?page=<?= $page + 1 ?>">Older →</a><?php endif ?>
    </div>
</main>
<script>
const serverTime = <?= time() ?> * 1000;
const started = performance.now();
const deadlines = document.querySelectorAll('[data-deadline]');
function tick() {
    for (const node of deadlines) {
        const remaining = Date.parse(node.dataset.deadline) - serverTime - (performance.now() - started);
        if (remaining <= 0) {
            window.location.reload();
            return;
        }
        const seconds = Math.ceil(remaining / 1000);
        node.textContent = ' · ' + Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0') + '\u00a0left';
    }
}
if (deadlines.length) {
    tick();
    setInterval(tick, 1000);
}
</script>
</body>
</html>
