<?php

namespace App\Services;

use CodeIgniter\I18n\Time;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class ReportService
{
    public const OUTCOMES = [
        'CONFIRMED' => 'Confirmed', 'COMPLETED' => 'Completed', 'PENDING_PAYMENT' => 'Pending payment',
        'CANCELLED' => 'Cancelled', 'REFUNDED' => 'Refunded', 'EXPIRED' => 'Expired',
    ];

    private function date(string $date): DateTimeImmutable
    {
        $value = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone(AvailabilityService::ZONE));
        if (!$value || $value->format('Y-m-d') !== $date || $date < '1001-01-01' || $date > '9999-12-30') {
            throw new InvalidArgumentException('Enter valid dates in YYYY-MM-DD format.');
        }

        return $value;
    }

    public function build(array $filters): array
    {
        if (array_diff(array_keys($filters), ['from', 'to', 'doctor']) || array_filter($filters, fn ($v) => !is_string($v))) {
            throw new InvalidArgumentException('Use the start date, end date and doctor filters only.');
        }
        $now = Time::now('UTC');
        $today = $now->setTimezone(AvailabilityService::ZONE)->toDateString();
        $end = $this->date($filters['to'] ?? $today);
        $start = $this->date($filters['from'] ?? $end->modify('-29 days')->format('Y-m-d'));
        if ($start > $end || $start->diff($end)->days >= 366) {
            throw new InvalidArgumentException('Choose a range of 1 to 366 days, starting with the earlier date.');
        }
        $db = db_connect();
        $doctors = $db->table('doctors d')->select('d.id, u.name, d.specialization')
            ->join('users u', 'u.id = d.user_id')->orderBy('u.name')->orderBy('d.id')->get()->getResultArray();
        $names = [];
        foreach ($doctors as $doctor) {
            $names[$doctor['id']] = $doctor['name'] . ' · ' . $doctor['specialization'] . ' (#' . $doctor['id'] . ')';
        }
        $selected = $filters['doctor'] ?? '';
        if ($selected !== '' && (!preg_match('/^[1-9][0-9]{0,9}$/D', $selected) || !isset($names[$selected]))) {
            throw new InvalidArgumentException('Choose a doctor from the directory.');
        }

        $utc = new DateTimeZone('UTC');
        $from = $start->format('Y-m-d');
        $to = $end->format('Y-m-d');
        $empty = ['bookings' => 0, 'cancelled' => 0, 'gross' => 0, 'refunds' => 0, 'net' => 0];
        $totals = $empty;
        $daily = $byDoctor = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $daily[$day->format('Y-m-d')] = $empty;
        }
        $outcomes = array_fill_keys(array_keys(self::OUTCOMES), 0);
        $flags = ['payment_review' => 0, 'refund_pending' => 0, 'refund_review' => 0];

        // Date predicates stay in UTC. Only the grouping expression converts to IST.
        $daySql = $db->DBDriver === 'SQLite3'
            ? "date(c.created_at, '+330 minutes')" : 'DATE(DATE_ADD(c.created_at, INTERVAL 330 MINUTE))';
        $clock = $db->escape($now->setTimezone('UTC')->toDateTimeString());
        $query = $db->table('consultations c')->join('availability_slots s', 's.id = c.slot_id')
            ->join('payments p', 'p.consultation_id = c.id', 'left')
            ->join('cancellations x', 'x.consultation_id = c.id', 'left')
            ->where('c.created_at >=', $start->setTimezone($utc)->format('Y-m-d H:i:s'))
            ->where('c.created_at <', $end->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'))
            ->select("$daySql AS day_ist, s.doctor_id,
                CASE WHEN c.status = 'PENDING_PAYMENT' AND c.hold_expires_at <= $clock THEN 'EXPIRED'
                     ELSE c.status END AS outcome,
                COUNT(*) AS bookings,
                SUM(CASE WHEN p.status = 'SUCCEEDED' AND p.currency = 'INR' THEN p.amount ELSE 0 END) AS gross,
                SUM(CASE WHEN x.status = 'PROCESSED' AND p.currency = 'INR' THEN x.amount ELSE 0 END) AS refunds,
                SUM(CASE WHEN p.status = 'REVIEW' THEN 1 ELSE 0 END) AS payment_review,
                SUM(CASE WHEN x.status IN ('REQUESTED','PENDING') THEN 1 ELSE 0 END) AS refund_pending,
                SUM(CASE WHEN x.status IN ('FAILED','REVIEW') THEN 1 ELSE 0 END) AS refund_review", false)
            ->groupBy('day_ist, s.doctor_id, outcome', false);
        if ($selected !== '') {
            $query->where('s.doctor_id', (int) $selected);
        }
        $result = $query->get();
        while ($row = $result->getUnbufferedRow('array')) {
            $id = $row['doctor_id'];
            $byDoctor[$id] ??= $empty;
            $outcomes[$row['outcome']] += (int) $row['bookings'];
            foreach ($flags as $key => $count) {
                $flags[$key] += (int) $row[$key];
            }
            $row['cancelled'] = in_array($row['outcome'], ['CANCELLED', 'REFUNDED'], true) ? $row['bookings'] : 0;
            $row['net'] = (int) $row['gross'] - (int) $row['refunds'];
            foreach ($empty as $key => $_) {
                $totals[$key] += (int) $row[$key];
                $daily[$row['day_ist']][$key] += (int) $row[$key];
                $byDoctor[$id][$key] += (int) $row[$key];
            }
        }
        uksort($byDoctor, static fn ($a, $b) => ($byDoctor[$b]['bookings'] <=> $byDoctor[$a]['bookings']) ?: ($a <=> $b));
        $scope = $names[$selected] ?? 'All doctors';

        return compact('from', 'to', 'today', 'selected', 'names', 'scope', 'totals', 'daily', 'byDoctor', 'outcomes', 'flags');
    }
}
