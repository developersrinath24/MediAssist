<?php

namespace App\Services;

use DomainException;

final class BookingRequests
{
    // Share the per-account budget between the browser and API.
    public static function allow(int $userId, bool $write): void
    {
        $key = ($write ? 'reserve_' : 'booking_read_') . $userId;
        if (!service('throttler')->check($key, $write ? 10 : 120, 60)) {
            throw new DomainException('RATE_LIMITED', 429);
        }
    }

    public static function slotId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value) || (int) $value > 4294967295) {
            throw new DomainException('INVALID_SLOT_ID', 422);
        }

        return (int) $value;
    }

    public static function page(array $query): int
    {
        $page = $query['page'] ?? '1';
        if (array_diff(array_keys($query), ['page']) || !is_string($page)
            || !preg_match('/\A[1-9][0-9]{0,4}\z/', $page)) {
            throw new DomainException('INVALID_PAGE', 422);
        }

        return (int) $page;
    }

    public static function message(string $code): string
    {
        return match ($code) {
            'SLOT_NOT_FOUND', 'SLOT_UNAVAILABLE' => 'That slot is no longer available. Choose another time.',
            'SLOT_TOO_SOON' => 'Choose a time at least 10 minutes from now.',
            'INVALID_SLOT_ID' => 'Choose a consultation time.',
            'RATE_LIMITED' => 'Too many requests. Wait a moment and try again.',
            'BOOKING_NOT_FOUND' => 'Appointment not found.',
            'INVALID_PAGE' => 'Provide a positive page number.',
            'INVALID_JSON' => 'Send a valid JSON object.',
            'JSON_REQUIRED' => 'Send application/json.',
            'INVALID_FIELDS' => 'Provide only slot_id.',
            'PATIENT_REQUIRED' => 'An active patient account is required.',
            default => 'Unable to process this request. Check your appointments before trying again.',
        };
    }
}
