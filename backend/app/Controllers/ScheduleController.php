<?php

namespace App\Controllers;

use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use App\Services\AvailabilityService;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ScheduleController extends BaseController
{
    private function calendar(bool $doctor): array
    {
        $today = (new DateTimeImmutable('today', new DateTimeZone(AvailabilityService::ZONE)))->format('Y-m-d');
        $date = $this->request->getGet('date') ?? $today;
        $error = null;
        $service = new AvailabilityService();
        try {
            $range = $service->day(is_string($date) ? $date : '');
            if (!$doctor && $date < $today) {
                throw new DomainException();
            }
        } catch (DomainException) {
            $error = 'Invalid date. Showing today’s schedule.';
            $date = $today;
            $range = $service->day($date);
        }

        return compact('today', 'date', 'range', 'doctor', 'error');
    }

    public function doctor()
    {
        $data = $this->calendar(true);
        $profile = (new DoctorModel())->findActiveDoctorByUserId((int) session('user_id'));
        $slots = $profile
            ? (new AvailabilitySlotModel())->getDoctorSlots((int) $profile['id'], ...$data['range'])
            : [];

        return view('schedule/index', $data + compact('profile', 'slots'));
    }

    public function browse()
    {
        $data = $this->calendar(false);
        $page = filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 10000],
        ]) ?: 1;
        $doctors = (new DoctorModel())->directory(9, ($page - 1) * 8);
        $more = count($doctors) > 8;
        $doctors = array_slice($doctors, 0, 8);
        $byDoctor = [];
        $next = [];
        if ($doctors) {
            [$from, $to] = $data['range'];
            $next = array_column((new AvailabilitySlotModel())->bookable()
                ->select('doctor_id, MIN(start_time) AS next_time')
                ->whereIn('doctor_id', array_column($doctors, 'id'))->where('start_time >=', $to)
                ->groupBy('doctor_id')->findAll(), 'next_time', 'doctor_id');
            $slots = (new AvailabilitySlotModel())->bookable()->select('id, doctor_id, start_time, end_time')
                ->whereIn('doctor_id', array_column($doctors, 'id'))
                ->where('start_time >=', $from)->where('start_time <', $to)
                ->orderBy('start_time')->findAll();
            foreach ($slots as $slot) {
                $byDoctor[$slot['doctor_id']][] = $slot;
            }
        }

        return view('schedule/index', $data + compact('doctors', 'byDoctor', 'more', 'page', 'next'));
    }

    public function publish()
    {
        return $this->change();
    }

    public function block(string $id)
    {
        return $this->change($id, true);
    }

    public function unblock(string $id)
    {
        return $this->change($id, false);
    }

    private function change(?string $slotId = null, bool $blocked = false)
    {
        $service = new AvailabilityService();
        $userId = (int) session('user_id');
        $post = $this->request->getPost();
        $date = is_string($post['date'] ?? null) ? $post['date'] : '';
        $target = 'doctor/availability';
        try {
            $service->day($date);
            $target .= '?date=' . $date;
            if ($slotId === null) {
                $rows = $service->publish(
                    $userId, $date,
                    is_string($post['start_time'] ?? null) ? $post['start_time'] : '',
                    is_string($post['end_time'] ?? null) ? $post['end_time'] : ''
                );
                $message = count($rows) === 1 ? 'Published one slot.' : 'Published ' . count($rows) . ' slots.';
            } else {
                $service->setBlocked($userId, (int) $slotId, $blocked);
                $message = $blocked ? 'Slot blocked.' : 'Slot available again.';
            }
            return redirect()->to($target)->withCookies()->with('success', $message);
        } catch (DomainException $e) {
            $message = match ($e->getMessage()) {
                'SLOT_OVERLAP' => 'This time overlaps your schedule. Choose a different time or unblock an existing slot.',
                'INCOMPLETE_SLOT' => 'Choose a time range that fits whole consultation slots.',
                'START_MUST_BE_FUTURE' => 'Choose a start time in the future.',
                'INVALID_TIME_RANGE' => 'End time must be after start time on the same day.',
                'INVALID_DATE_TIME' => 'Enter a valid date and time.',
                'SLOT_NOT_FOUND', 'SLOT_STATE_CONFLICT' => 'That slot can no longer be changed. Check the schedule below.',
                default => 'Check your doctor profile and consultation duration with an administrator.',
            };
            $redirect = redirect()->to($target)->withCookies()->with('error', $message);
            if ($slotId === null) {
                $times = [];
                foreach (['start_time', 'end_time'] as $field) {
                    if (is_string($post[$field] ?? null) && preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $post[$field])) {
                        $times[$field] = $post[$field];
                    }
                }
                $redirect->with('scheduleTimes', $times);
            }

            return $redirect;
        }
    }
}
