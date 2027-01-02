<?php

use App\Services\CancellationService;
use App\Services\RazorpayGateway;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\BookingFixture;

final class CancellationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use BookingFixture {
        setUp as fixtureSetup;
        tearDown as fixtureCleanup;
    }

    private RazorpayGateway $gateway;
    private CancellationService $service;
    private string $reference;
    private string $url;
    private int $start;
    private int $patient;

    protected function setUp(): void
    {
        $this->fixtureSetup();
        $this->gateway = new class extends RazorpayGateway {
            public int $calls = 0;
            public bool $timeout = false;
            public array $result = ['id' => 'rfnd_fixture', 'status' => 'pending', 'amount' => 76525,
                'currency' => 'INR', 'payment_id' => 'pay_fixture'];

            public function refund(string $payment, int $amount, string $reference): array
            {
                $this->calls++;
                if ($this->timeout) {
                    throw new RuntimeException('Timeout');
                }

                return $this->result;
            }

            public function refunds(string $payment): array
            {
                return [$this->result];
            }
        };
        $this->service = new CancellationService($this->gateway);
        Services::injectMock('cancellations', $this->service);
        $booking = $this->hold();
        $this->reference = $booking['reference'];
        $this->start = strtotime($booking['start_time']);
        $this->patient = $this->accounts['patient']['id'];
        service('throttler')->remove('cancel_' . $this->patient);
        $this->url = 'api/v1/bookings/' . $this->reference . '/cancel';
        $id = $this->db->table('consultations')->where('reference', $this->reference)->get()->getRowArray()['id'];
        $this->db->table('consultations')->where('id', $id)->update(['status' => 'CONFIRMED']);
        $this->db->table('availability_slots')->where('id', $this->slot)->update(['status' => 'booked']);
        $this->db->table('payments')->insert([
            'consultation_id' => $id, 'payment_id' => 'pay_fixture', 'order_id' => 'order_fixture',
            'amount' => 76525, 'currency' => 'INR', 'status' => 'SUCCEEDED',
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->beforeStart(86400);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('cancellations');
        $this->fixtureCleanup();
    }

    private function beforeStart(int $seconds): void
    {
        Time::setTestNow(gmdate('Y-m-d H:i:s', $this->start - $seconds), 'UTC');
    }

    public function testAssistantRequiresConsentBeforeRefund(): void
    {
        $tools = new \App\Services\Assistant\Tools();
        $action = $tools->propose($this->patient, 'cancel', $this->reference);
        self::assertStringContainsString('Full refund', $action['label']);
        self::assertSame(0, $this->gateway->calls);
        $tools->decide($this->patient, $action['token'], 'approve');
        self::assertSame(1, $this->gateway->calls);
        $this->expectExceptionMessage('EXPIRED');
        $tools->decide($this->patient, $action['token'], 'approve');
    }

    public function testExactlyOneDayAndDuplicateRequest(): void
    {
        $this->api('patient')->post($this->url, ['policy' => 'FULL'])->assertStatus(200);
        $this->api('patient')->post($this->url, ['policy' => 'FULL'])->assertStatus(409);
        $this->assertSame(1, $this->gateway->calls);
        $this->seeInDatabase('cancellations', ['amount' => 76525, 'status' => 'PENDING']);
        $this->seeInDatabase('availability_slots', ['status' => 'available']);
        $this->seeInDatabase('consultations', ['status' => 'CANCELLED', 'active' => null]);
        $this->seeInDatabase('audit_logs', ['action' => 'CANCELLED', 'actor_id' => $this->patient]);
        $this->api('patient')->get('api/v1/payments/' . $this->reference)->assertSee('rfnd_fixture');
    }

    public function testBelowCutoffRequiresFreshConsent(): void
    {
        $this->beforeStart(86399);
        $this->api('patient')->post($this->url, ['policy' => 'FULL'])->assertStatus(409);
        $this->seeInDatabase('availability_slots', ['status' => 'booked']);
        $this->api('patient')->post($this->url, ['policy' => 'NONE'])->assertStatus(200);
        $this->seeInDatabase('cancellations', ['amount' => 0, 'status' => 'NOT_ELIGIBLE']);
        $this->assertSame(0, $this->gateway->calls);
    }

    public function testNoCancellationAtStartOrForPendingPayment(): void
    {
        $this->db->table('consultations')->where('reference', $this->reference)->update(['status' => 'PENDING_PAYMENT']);
        $this->api('patient')->post($this->url, ['policy' => 'FULL'])->assertStatus(409);
        $this->db->table('consultations')->where('reference', $this->reference)->update(['status' => 'CONFIRMED']);
        $this->beforeStart(0);
        $this->api('patient')->post($this->url, ['policy' => 'NONE'])->assertStatus(409);
        $this->assertSame(0, $this->gateway->calls);
    }

    public function testPermissionsAndForgedAmount(): void
    {
        $input = ['policy' => 'FULL'];
        $this->withBodyFormat('json')->post($this->url, $input)->assertStatus(401);
        foreach (['doctor', 'staff', 'admin'] as $name) {
            $this->api($name)->post($this->url, $input)->assertStatus(403);
        }
        $this->api('second')->post($this->url, $input)->assertStatus(404);
        $this->api('patient')->post($this->url, $input + ['amount' => 1])->assertStatus(422);
        $this->api('patient')->post($this->url, ['policy' => 'OTHER'])->assertStatus(422);
        $this->assertSame(0, $this->gateway->calls);
    }

    public function testCallbackReplayAndRebooking(): void
    {
        $this->service->cancel($this->patient, $this->reference, 'FULL');
        $next = $this->hold('second');
        $previous = $_ENV['RAZORPAY_WEBHOOK_SECRET'] ?? null;
        $secret = $_ENV['RAZORPAY_WEBHOOK_SECRET'] = bin2hex(random_bytes(32));
        try {
            $send = function ($id, $state, $amount = 76525, $bad = false) use ($secret) {
                $refund = ['status' => $state, 'amount' => $amount] + $this->gateway->result;
                $body = json_encode(['event' => 'refund.' . $state, 'payload' => ['refund' => ['entity' => $refund]]]);
                $sig = hash_hmac('sha256', $body, $secret);
                $this->withHeaders(['X-Razorpay-Event-Id' => $id, 'X-Razorpay-Signature' => $bad ? 'bad' : $sig])
                    ->withBody($body)->post('api/v1/webhooks/razorpay')->assertStatus($bad ? 400 : 200);
            };
            $send('invalid', 'processed', bad: true);
            $send('wrong', 'processed', 1);
            $this->seeInDatabase('payment_events', ['outcome' => 'MISMATCH']);
            $send('failed', 'failed');
            $this->seeInDatabase('cancellations', ['status' => 'FAILED']);
            $send('success', 'processed');
            $send('success', 'processed');
            $send('late', 'failed');
            $this->seeInDatabase('consultations', ['reference' => $this->reference, 'status' => 'REFUNDED']);
            $this->seeInDatabase('consultations', ['reference' => $next['reference'], 'status' => 'PENDING_PAYMENT']);
            $this->seeInDatabase('availability_slots', ['status' => 'held']);
            $this->assertSame(1, $this->db->table('audit_logs')->where('action', 'REFUND_PROCESSED')->countAllResults());
            $this->assertSame(4, $this->db->table('payment_events')->countAll());
        } finally {
            unset($_ENV['RAZORPAY_WEBHOOK_SECRET']);
            if ($previous !== null) {
                $_ENV['RAZORPAY_WEBHOOK_SECRET'] = $previous;
            }
        }
    }

    public function testUncertainResultRecoversWithoutResubmission(): void
    {
        $this->gateway->timeout = true;
        $this->service->cancel($this->patient, $this->reference, 'FULL');
        $this->seeInDatabase('cancellations', ['status' => 'REVIEW']);
        $this->gateway->result['status'] = 'processed';
        $this->assertSame(0, $this->service->sync());
        $this->assertSame(0, $this->service->sync());
        $this->assertSame(1, $this->gateway->calls);
        $this->seeInDatabase('consultations', ['status' => 'REFUNDED']);
    }

    public function testAuditFailureRollsBackBeforeContactingGateway(): void
    {
        $table = $this->db->prefixTable('audit_logs');
        $this->db->query("CREATE TEMP TRIGGER fail_audit BEFORE INSERT ON $table
            BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
        try {
            $this->api('patient')->post($this->url, ['policy' => 'FULL'])->assertStatus(500);
        } finally {
            $this->db->resetTransStatus();
            $this->db->query('DROP TRIGGER fail_audit');
        }
        $this->seeInDatabase('consultations', ['status' => 'CONFIRMED', 'active' => 1]);
        $this->seeInDatabase('availability_slots', ['status' => 'booked']);
        $this->assertSame(0, $this->db->table('cancellations')->countAll());
        $this->assertSame(0, $this->gateway->calls);
    }

    public function testBrowserCancellation(): void
    {
        $as = fn () => $this->withSession(['user_id' => $this->patient, 'session_version' => 1, 'last_activity' => time()]);
        $this->beforeStart(86401);
        $as()->get('patient/appointments')->assertSee('Cancel and request INR 765.25 refund');
        $as()->post('patient/appointments/' . $this->reference . '/cancel',
            ['policy' => 'FULL', csrf_token() => csrf_hash()])->assertRedirect();
        $as()->get('patient/appointments')->assertSee('Refund pending');
    }
}
