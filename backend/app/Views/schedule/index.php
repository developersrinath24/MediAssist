<?php
use App\Services\AvailabilityService;

$title = $doctor ? 'My availability' : 'Find a doctor';
$path = $doctor ? 'doctor/availability' : 'patient/doctors';
$zone = new DateTimeZone(AvailabilityService::ZONE);
$day = new DateTimeImmutable($date, $zone);
$time = static fn ($utc) => (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($zone)->format('g:i A');
$rangeLabel = static fn ($s) => $time($s['start_time']) . ' – ' . $time($s['end_time']);
$now = gmdate('Y-m-d H:i:s');
$link = static fn ($date, $page) => esc(site_url($path) . '?' . http_build_query(compact('date', 'page')), 'attr');
$page ??= 1;
$times = session()->getFlashdata('scheduleTimes') ?? [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ?> | MediAssist</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/css/schedule.css'), 'attr') ?>">
</head>
<body class="<?= $doctor ? '' : 'care' ?>">
<header><nav>
    <a class="brand" href="<?= esc(site_url('dashboard'), 'attr') ?>">MediAssist</a>
    <a href="<?= esc(site_url('dashboard'), 'attr') ?>">← Dashboard</a>
</nav></header>
<main>
    <div class="row hero">
        <h1><?= $title ?></h1><span class="zone">India Standard Time · UTC+05:30</span>
        <?php if (!$doctor): ?>
            <ol class="steps"><li>Choose a time</li><li>Hold for 10 minutes</li><li>Pay to confirm</li></ol>
        <?php endif ?>
    </div>
    <?php if ($warning = $error ?? session()->getFlashdata('error')): ?>
        <p class="alert" role="alert"><?= esc($warning) ?></p>
    <?php endif ?>
    <?php if ($success = session()->getFlashdata('success')): ?>
        <p class="notice" role="status"><?= esc($success) ?></p>
    <?php endif ?>
    <section class="row calendar" aria-label="Calendar">
        <h2><?= esc($day->format('l, j M Y')) ?></h2>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>" class="row">
            <?php if ($doctor || $date > $today): ?>
                <a href="<?= $link($day->modify('-1 day')->format('Y-m-d'), $page) ?>">← Previous</a>
            <?php endif ?>
            <input aria-label="Schedule date" type="date" name="date" value="<?= esc($date, 'attr') ?>"
                   <?= $doctor ? '' : 'min="' . esc($today, 'attr') . '"' ?> required>
            <button>Show day</button>
            <a href="<?= $link($day->modify('+1 day')->format('Y-m-d'), $page) ?>">Next →</a>
        </form>
    </section>

    <?php if ($doctor && !$profile): ?>
        <section>Ask an administrator to set up your doctor profile before publishing availability.</section>
    <?php elseif ($doctor): ?>
        <?php
        $counts = ['available' => 0, 'blocked' => 0, 'held' => 0, 'booked' => 0, 'elapsed' => 0];
        foreach ($slots as $s) {
            $key = $s['start_time'] <= $now ? 'elapsed' : $s['status'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ?>
        <div class="layout">
            <section>
                <h2>Publish slots</h2>
                <p><?= esc($profile['specialization']) ?> · <?= (int) $profile['slot_duration'] ?> min per visit</p>
                <?php if ($date >= $today): ?>
                    <form method="post" action="<?= esc(site_url($path), 'attr') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="date" value="<?= esc($date, 'attr') ?>">
                        <label>Start time<input type="time" name="start_time" value="<?= esc($times['start_time'] ?? '', 'attr') ?>" required></label>
                        <label>End time<input type="time" name="end_time" value="<?= esc($times['end_time'] ?? '', 'attr') ?>" required></label>
                        <button class="primary">Publish for <?= $day->format('j M') ?></button>
                    </form>
                <?php else: ?>
                    <p>Choose today or a future date to add slots.</p>
                <?php endif ?>
            </section>
            <section>
                <h2>Daily schedule</h2>
                <div class="counts">
                    <?php foreach ($counts as $label => $number): ?>
                        <div><strong><?= $number ?></strong><?= esc(ucfirst($label)) ?></div>
                    <?php endforeach ?>
                </div>
                <?php if (!$slots): ?><p>No slots published for this day.</p><?php endif ?>
                <?php foreach ($slots as $slot): ?>
                    <div class="slot">
                        <b><?= esc($rangeLabel($slot)) ?></b>
                        <span><?= $slot['start_time'] <= $now ? 'Elapsed' : esc(ucfirst($slot['status'])) ?></span>
                        <?php if ($slot['start_time'] > $now && in_array($slot['status'], ['available', 'blocked'], true)): ?>
                            <?php $action = $slot['status'] === 'available' ? 'block' : 'unblock'; ?>
                            <form method="post" action="<?= esc(site_url($path . '/' . $slot['id'] . '/' . $action), 'attr') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="date" value="<?= esc($date, 'attr') ?>">
                                <button aria-label="<?= esc(ucfirst($action) . ' ' . $rangeLabel($slot), 'attr') ?>"><?= ucfirst($action) ?></button>
                            </form>
                        <?php endif ?>
                    </div>
                <?php endforeach ?>
            </section>
        </div>
    <?php else: ?>
        <div class="week" aria-label="Choose a date">
            <?php for ($i = 0; $i < 7; $i++): $d = $day->modify("+$i days"); ?>
                <a <?= !$i ? 'aria-current="date"' : '' ?> href="<?= $link($d->format('Y-m-d'), $page) ?>">
                    <?= $d->format('D') ?><strong><?= $d->format('j') ?></strong><?= $d->format('M') ?>
                </a>
            <?php endfor ?>
        </div>
        <p class="row">Choose a time to hold for 10 minutes. Unpaid holds expire automatically.
            <a href="<?= site_url('patient/assistant') ?>">Ask the assistant</a>
            <a href="<?= esc(site_url('patient/appointments'), 'attr') ?>">My appointments</a>
        </p>
        <?php if (!$doctors): ?><section>No doctors found on this page.</section><?php endif ?>
        <?php foreach ($doctors as $person): ?>
            <section class="profile" id="doctor-<?= (int) $person['id'] ?>">
                <div class="row">
                    <h2><span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr(preg_replace('/^Dr\.?\s+/i', '', $person['doctor_name']), 0, 1))) ?></span><?= esc($person['doctor_name']) ?></h2>
                    <b><?= esc($person['currency']) ?> <?= esc(number_format((float) $person['consultation_fee'], 2)) ?> · <?= (int) $person['slot_duration'] ?> min</b>
                </div>
                <p><?= esc(implode(' · ', array_filter([$person['specialization'], $person['qualification'], $person['experience_years'] . ' years of experience']))) ?></p>
                <?php if (empty($byDoctor[$person['id']])): ?>
                    <p>No available times on this day.</p>
                    <?php if (isset($next[$person['id']])):
                        $soon = (new DateTimeImmutable($next[$person['id']], new DateTimeZone('UTC')))->setTimezone($zone); ?>
                        <a class="soon" href="<?= $link($soon->format('Y-m-d'), $page) ?>#doctor-<?= (int) $person['id'] ?>">Next opening · <?= $soon->format('D, j M · g:i A') ?> →</a>
                    <?php endif ?>
                <?php else: ?>
                    <form method="post" action="<?= esc(site_url('patient/appointments'), 'attr') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="date" value="<?= esc($date, 'attr') ?>">
                    <fieldset>
                        <legend>Available times<span class="sr-only"> for <?= esc($person['doctor_name']) ?></span></legend>
                        <?php foreach ($byDoctor[$person['id']] as $slot): ?>
                            <label class="choice"><input type="radio" name="slot_id" required value="<?= (int) $slot['id'] ?>">
                                <span><?= esc($rangeLabel($slot)) ?></span>
                            </label>
                        <?php endforeach ?>
                    </fieldset>
                    <button class="primary reserve">Hold for 10 minutes</button>
                    </form>
                <?php endif ?>
            </section>
        <?php endforeach ?>
        <div class="row">
            <?php if ($page > 1): ?><a href="<?= $link($date, $page - 1) ?>">← Previous doctors</a><?php endif ?>
            <?php if ($more): ?><a href="<?= $link($date, $page + 1) ?>">More doctors →</a><?php endif ?>
        </div>
    <?php endif ?>
</main>
</body>
</html>
