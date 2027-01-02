<?php
use App\Services\ReportService;

$url = site_url('admin/reports');
$money = static fn ($amount) => '₹' . number_format($amount / 100, $amount % 100 ? 2 : 0);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reports &amp; analytics | MediAssist</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/css/reports.css'), 'attr') ?>">
</head>
<body>
<header><nav><b>MediAssist</b><a href="<?= esc(site_url('admin'), 'attr') ?>">← Admin dashboard</a></nav></header>
<main>
<?php if (isset($error)): ?>
    <section><h1>Check your filters</h1><p role="alert"><?= esc($error) ?></p>
        <a href="<?= esc($url, 'attr') ?>">Reset report</a></section>
<?php else: ?>
    <?php
    $query = '?' . http_build_query(['from' => $from, 'to' => $to, 'doctor' => $selected]);
    $counts = array_column($daily, 'bookings');
    $peak = max($counts);
    $peakDay = array_keys($daily)[array_search($peak, $counts, true)];
    $barCount = count($daily);
    $label = static fn ($date) => date('j M', strtotime($date));
    ?>
    <div class="heading">
        <div><h1>Reports &amp; analytics</h1><p>Current results for bookings created in the selected period · IST</p></div>
        <div class="actions">
            <a class="button" href="<?= esc($url . '/export/excel' . $query, 'attr') ?>" download>↓ Excel</a>
            <a class="button" href="<?= esc($url . '/export/pdf' . $query, 'attr') ?>" download>↓ PDF</a>
        </div>
    </div>
    <form method="get" action="<?= esc($url, 'attr') ?>">
        <label>From<input type="date" name="from" required value="<?= esc($from) ?>"></label>
        <label>To<input type="date" name="to" required value="<?= esc($to) ?>"></label>
        <label class="doctor">Doctor<select name="doctor">
            <option value="">All doctors</option>
            <?php foreach ($names as $id => $name): ?>
                <option value="<?= (int) $id ?>" <?= (string) $id === $selected ? 'selected' : '' ?>><?= esc($name) ?></option>
            <?php endforeach ?>
        </select></label>
        <button>Apply filters</button><a href="<?= esc($url, 'attr') ?>">Reset</a>
    </form>
    <div class="shortcuts">
        <?php foreach ([1 => 'Today', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $days => $title):
            $since = (new DateTimeImmutable($today))->modify('-' . ($days - 1) . ' days')->format('Y-m-d'); ?>
            <a <?= $from === $since && $to === $today ? 'aria-current="true"' : '' ?>
               href="<?= esc($url . '?' . http_build_query(['from' => $since, 'to' => $today, 'doctor' => $selected]), 'attr') ?>"><?= $title ?></a>
        <?php endforeach ?>
    </div>
    <div class="metrics">
        <?php foreach (['bookings' => 'Bookings', 'gross' => 'Captured', 'refunds' => 'Refunded', 'net' => 'Net collected'] as $key => $title): ?>
            <section><h2><?= $title ?></h2><strong><?= $key === 'bookings' ? number_format($totals[$key]) : $money($totals[$key]) ?></strong>
                <small><?= match ($key) {
                    'bookings' => $totals['cancelled'] . ' cancelled, including refunds',
                    'gross' => 'Successful payments',
                    'refunds' => 'Processed refunds only',
                    'net' => 'Captured less refunded',
                } ?></small></section>
        <?php endforeach ?>
    </div>
    <?php if (array_sum($flags)): ?>
        <aside>Payments under review <b><?= $flags['payment_review'] ?></b> · Refunds pending <b><?= $flags['refund_pending'] ?></b>
            · Refunds needing review <b><?= $flags['refund_review'] ?></b></aside>
    <?php endif ?>
    <?php if (!$totals['bookings']): ?>
        <section><h2>No bookings found</h2><p>Try a wider date range or choose another doctor.</p></section>
    <?php else: ?>
        <div class="charts">
            <section>
                <h2>Daily bookings</h2>
                <p>Peak of <?= $peak ?> on <?= esc($label($peakDay)) ?></p>
                <div class="plot" aria-hidden="true">
                    <?php foreach ($daily as $day => $row): ?>
                        <div title="<?= $day ?> · <?= $row['bookings'] ?> bookings">
                            <i style="height:<?= round(100 * $row['bookings'] / $peak, 3) ?>%"></i>
                        </div>
                    <?php endforeach ?>
                </div>
                <div class="axis"><span><?= $label($from) ?></span>
                    <?php if ($barCount > 4): ?><span><?= $label(array_keys($daily)[intdiv($barCount, 2)]) ?></span><?php endif ?>
                    <?php if ($barCount > 1): ?><span><?= $label($to) ?></span><?php endif ?>
                </div>
            </section>
            <section><h2>Booking status</h2>
                <?php foreach (ReportService::OUTCOMES as $key => $title): ?>
                    <div class="outcome"><span><?= $title ?></span><meter min="0" max="<?= $totals['bookings'] ?>"
                        value="<?= $outcomes[$key] ?>" aria-label="<?= $title ?>"></meter><b><?= $outcomes[$key] ?></b></div>
                <?php endforeach ?>
            </section>
        </div>
        <?php foreach (['By doctor' => $byDoctor, 'Daily breakdown' => array_reverse($daily, true)] as $title => $rows):
            $daysView = $title === 'Daily breakdown'; ?>
            <section>
                <?php if ($daysView): ?><details><summary>Daily breakdown (<?= $barCount ?> <?= $barCount === 1 ? 'day' : 'days' ?>)</summary>
                <?php else: ?><h2>By doctor</h2><?php endif ?>
                <div class="scroll" role="region" tabindex="0" aria-label="<?= $title ?>">
                    <table>
                        <thead><tr><th><?= $daysView ? 'Date (IST)' : 'Doctor' ?></th><th>Bookings</th><th>Cancelled</th>
                            <th>Captured</th><th>Refunded</th><th>Net</th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $id => $row): ?>
                            <tr><th scope="row"><?= esc($daysView ? $id : $names[$id]) ?></th>
                                <td><?= $row['bookings'] ?></td><td><?= $row['cancelled'] ?></td>
                                <?php foreach (['gross', 'refunds', 'net'] as $metric): ?><td><?= $money($row[$metric]) ?></td><?php endforeach ?>
                            </tr>
                        <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($daysView): ?></details><?php endif ?>
            </section>
        <?php endforeach ?>
    <?php endif ?>
    <p>Refunds count against the original booking date, even when processed later. Gateway fees and taxes are not deducted.</p>
<?php endif ?>
</main>
</body>
</html>
