<?php

namespace App\Services\Assistant;

use App\Models\AvailabilitySlotModel;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use DomainException;
use Opis\JsonSchema\Validator;

final class Tools
{
    public function __construct(private Knowledge $knowledge = new Knowledge())
    {
    }

    public static function schemas(): array
    {
        $ref = ['reference' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$']];
        $map = [
            'list_available_slots' => ['date' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$']],
            'get_my_consultations' => [],
            'get_consultation_status' => $ref,
            'get_payment_status' => $ref,
            'create_booking_request' => ['slot_id' => ['type' => 'integer', 'minimum' => 1]],
            'cancel_consultation' => $ref,
            'search_knowledge_base' => ['query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200]],
            'answer' => ['reply' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1400]],
        ];
        $schemas = [];
        foreach ($map as $name => $fields) {
            $schemas[$name] = ['type' => 'object', 'properties' => (object) $fields,
                'additionalProperties' => false, 'required' => array_keys($fields)];
        }

        return $schemas;
    }

    public static function validate(string $name, string $json): array
    {
        $schema = self::schemas()[$name] ?? null;
        $value = json_decode($json, false, 12);
        if (!$schema || !is_object($value) || !(new Validator())->validate($value, json_decode(json_encode($schema)))->isValid()) {
            throw new DomainException('INVALID_OUTPUT');
        }

        return (array) $value;
    }

    public function upcoming(int $user): array
    {
        return db_connect()->table('consultations c')->select('c.reference, c.status, s.start_time AS start_utc')
            ->join('availability_slots s', 's.id = c.slot_id')->where('c.patient_id', $user)
            ->where('c.active', 1)->where('s.start_time >', gmdate('Y-m-d H:i:s'))
            ->groupStart()->where('c.status', 'CONFIRMED')->orWhere('c.hold_expires_at >', gmdate('Y-m-d H:i:s'))
            ->groupEnd()->orderBy('s.start_time')->limit(8)->get()->getResultArray();
    }

    public function read(int $user, string $name, array $args): array
    {
        switch ($name) {
            case 'list_available_slots':
                [$from, $to] = (new AvailabilityService())->day($args['date']);
                $rows = (new AvailabilitySlotModel())->getAvailableSlots($from, $to, null, 10);

                return array_map(static fn ($row) => [
                    'slot_id' => (int) $row['id'], 'doctor' => $row['doctor_name'],
                    'start_utc' => $row['start_time'], 'fee_inr' => $row['consultation_fee'],
                ], $rows);
            case 'get_my_consultations':
                return $this->upcoming($user);
            case 'get_payment_status':
                return array_intersect_key((new \App\Services\PaymentService())->status($user, $args['reference']),
                    array_flip(['status', 'amount', 'currency', 'refund_status']));
            case 'get_consultation_status':
                return array_intersect_key((new BookingService())->find($user, 'patient', $args['reference']),
                    array_flip(['reference', 'status', 'start_time', 'cancellation_policy', 'refund_status']));
            case 'search_knowledge_base':
                return $this->knowledge->search($args['query']);
        }
        throw new DomainException('INVALID_OUTPUT');
    }

    private function details(int $user, string $kind, string $target): array
    {
        if ($kind === 'book') {
            $slot = (new AvailabilitySlotModel())->bookable()->find((int) $target);
            if (!$slot) {
                throw new DomainException('UNAVAILABLE');
            }
            $doctor = db_connect()->table('doctors d')->select('u.name,d.consultation_fee,d.currency')
                ->join('users u', 'u.id = d.user_id')->where(['d.id' => $slot['doctor_id'], 'u.role' => 'doctor',
                    'u.status' => 'active', 'u.deleted_at' => null])->get()->getRowArray();
            if (!$doctor) {
                throw new DomainException('UNAVAILABLE');
            }
            $time = strtotime($slot['start_time'] . ' UTC');
            $label = 'Hold for 10 minutes • ' . $doctor['name'] . ' • ' . $doctor['currency'] . ' ' . $doctor['consultation_fee'];
            $policy = null;
        } else {
            $row = (new BookingService())->find($user, 'patient', $target);
            $policy = $row['cancellation_policy'];
            if (!$policy) {
                throw new DomainException('UNAVAILABLE');
            }
            $time = strtotime($row['start_time']);
            $label = 'Cancel appointment • ' . $row['doctor_name'] . ' • '
                . ($policy === 'FULL' ? 'Full refund INR ' . $row['fee'] : 'No refund');
        }
        $label .= ' • ' . (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone(AvailabilityService::ZONE))->format('j M Y, g:i A') . ' IST';

        return [$label, $policy];
    }

    public function propose(int $user, string $kind, string $target): array
    {
        [$label] = $this->details($user, $kind, $target);
        $token = bin2hex(random_bytes(24));
        db_connect()->table('assistant_actions')->insert([
            'user_id' => $user, 'kind' => $kind, 'target' => $target, 'snapshot' => hash('sha256', $label),
            'token_hash' => hash('sha256', $token), 'status' => 'pending',
            'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 300),
        ]);

        return ['label' => $label, 'token' => $token];
    }

    public function review(int $user, string $token): array
    {
        $row = db_connect()->table('assistant_actions')->where(['user_id' => $user,
            'token_hash' => hash('sha256', $token), 'status' => 'pending'])
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))->get()->getRowArray();
        if (!$row) {
            throw new DomainException('EXPIRED');
        }
        [$label] = $this->details($user, $row['kind'], $row['target']);
        if (!hash_equals($row['snapshot'], hash('sha256', $label))) {
            throw new DomainException('EXPIRED');
        }

        return compact('label', 'token');
    }

    public function decide(int $user, string $token, string $choice): string
    {
        if (!in_array($choice, ['approve', 'reject'], true) || !preg_match('/^[a-f0-9]{48}$/D', $token)) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db = db_connect();
        $match = ['user_id' => $user, 'token_hash' => hash('sha256', $token), 'status' => 'pending'];
        $row = $db->table('assistant_actions')->where($match)->get()->getRowArray();
        if (!$row || !$db->table('assistant_actions')->where($match)->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->update(['status' => $choice === 'approve' ? 'claimed' : 'rejected']) || $db->affectedRows() !== 1) {
            throw new DomainException('EXPIRED');
        }
        if ($choice === 'reject') {
            return 'Request declined. No changes made.';
        }

        $state = 'failed';
        try {
            [$label, $policy] = $this->details($user, $row['kind'], $row['target']);
            if (!hash_equals($row['snapshot'], hash('sha256', $label))) {
                throw new DomainException('CHANGED');
            }
            if ($row['kind'] === 'book') {
                \App\Services\BookingRequests::allow($user, true);
                (new BookingService())->reserve($user, (int) $row['target']);
                $reply = 'Slot held. Complete payment in My appointments within ten minutes.';
            } else {
                service('cancellations')->cancel($user, $row['target'], $policy);
                $reply = 'Appointment cancelled. Check My appointments for refund details.';
            }
            $state = 'completed';

            return $reply;
        } finally {
            $db->table('assistant_actions')->where('id', $row['id'])->update(['status' => $state]);
        }
    }
}
