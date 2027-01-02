<?php

use App\Services\PaymentService;
use App\Services\RazorpayGateway;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\BookingFixture;

final class PaymentTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use BookingFixture {
        setUp as fixtureSetup;
        tearDown as fixtureCleanup;
    }

    private RazorpayGateway $gateway;
    private PaymentService $payments;
    private array $booking;
    private string $url;
    private ?string $previous;
    private string $secret;

    protected function setUp(): void
    {
        $this->fixtureSetup();
        $this->previous = $_ENV['RAZORPAY_WEBHOOK_SECRET'] ?? null;
        $this->secret = $_ENV['RAZORPAY_WEBHOOK_SECRET'] = 'test_' . bin2hex(random_bytes(24));
        $this->gateway = new class extends RazorpayGateway {
            public array $order = [];
            public int $calls = 0;
            public bool $offline = false;
            public array $capture = [];

            public function payment(string $id): array
            {
                return $this->capture + ['id' => $id, 'order_id' => $this->order['id'], 'amount' => 76525,
                    'currency' => 'INR', 'status' => 'authorized', 'captured' => false];
            }

            public function publicKey(): string
            {
                return 'rzp_test_fixture';
            }

            public function create(string $reference, int $amount): array
            {
                $this->calls++;
                if ($this->offline) {
                    throw new RuntimeException('offline');
                }

                return $this->order = ['id' => 'order_fixture', 'amount' => $amount, 'currency' => 'INR',
                    'receipt' => $reference, 'status' => 'created'];
            }

            public function retrieve(string $id): array
            {
                return $this->order;
            }

        };
        $this->payments = new PaymentService($this->gateway);
        Services::injectMock('payments', $this->payments);
        $this->booking = $this->hold();
        $this->url = 'api/v1/payments/' . $this->booking['reference'];
        service('throttler')->remove('payment_' . $this->accounts['patient']['id']);
    }

    protected function tearDown(): void
    {
        unset($_ENV['RAZORPAY_WEBHOOK_SECRET']);
        if ($this->previous !== null) {
            $_ENV['RAZORPAY_WEBHOOK_SECRET'] = $this->previous;
        }
        Services::resetSingle('payments');
        $this->fixtureCleanup();
    }

    private function start(): void
    {
        $this->payments->checkout($this->accounts['patient']['id'], $this->booking['reference']);
    }

    private function deliver(string $id, string $type = 'captured', array $changes = [], bool $tamper = false)
    {
        $object = $changes + ['id' => 'pay_fixture', 'order_id' => $this->gateway->order['id'],
            'status' => $type, 'captured' => $type === 'captured', 'amount' => 76525, 'currency' => 'INR'];
        $event = $type === 'paid' ? 'order.paid' : 'payment.' . $type;
        $body = json_encode(['event' => $event, 'payload' => ['payment' => ['entity' => $object]]]);
        $signature = hash_hmac('sha256', $body, $this->secret);

        return $this->withHeaders(['X-Razorpay-Signature' => $signature, 'X-Razorpay-Event-Id' => $id])
            ->withBody($body . ($tamper ? ' ' : ''))->post('api/v1/webhooks/razorpay');
    }

    public function testCheckoutRequiresSignatureAndMatchingServerCapture(): void
    {
        $this->start();
        $previous = $_ENV['RAZORPAY_KEY_SECRET'] ?? null;
        try {
            $secret = $_ENV['RAZORPAY_KEY_SECRET'] = bin2hex(random_bytes(32));
            $data = ['razorpay_order_id' => 'order_fixture', 'razorpay_payment_id' => 'pay_test',
                'razorpay_signature' => hash_hmac('sha256', 'order_fixture|pay_test', $secret)];
            $this->payments->verifyCheckout($this->accounts['patient']['id'], $this->booking['reference'], $data);
            $this->seeInDatabase('consultations', ['status' => 'PENDING_PAYMENT']);
            $this->gateway->capture = ['status' => 'captured', 'captured' => true, 'amount' => 1];
            $this->assertSame('MISMATCH', $this->payments->checkCapture('order_fixture', 'pay_test'));
            $this->seeInDatabase('consultations', ['status' => 'PENDING_PAYMENT']);
            unset($this->gateway->capture['amount']);
            $this->payments->verifyCheckout($this->accounts['patient']['id'], $this->booking['reference'], $data);
            $this->seeInDatabase('consultations', ['status' => 'CONFIRMED']);
            $this->deliver('delayed', changes: ['id' => 'pay_test'])->assertStatus(200);
            $this->seeInDatabase('payment_events', ['event_id' => 'delayed', 'outcome' => 'IGNORED']);
            $this->seeInDatabase('payments', ['payment_id' => 'pay_test', 'status' => 'SUCCEEDED']);
            $data['razorpay_signature'] = 'bad';
            $this->expectException(\Razorpay\Api\Errors\SignatureVerificationError::class);
            $this->payments->verifyCheckout($this->accounts['patient']['id'], $this->booking['reference'], $data);
        } finally {
            unset($_ENV['RAZORPAY_KEY_SECRET']);
            if ($previous !== null) {
                $_ENV['RAZORPAY_KEY_SECRET'] = $previous;
            }
        }
    }

    public function testOwnershipAmountAndRetry(): void
    {
        $this->post($this->url)->assertStatus(401);
        foreach (['doctor', 'staff', 'admin'] as $role) {
            $this->api($role)->post($this->url)->assertStatus(403);
        }
        $this->api('second')->post($this->url)->assertStatus(404);
        $this->api('patient')->post($this->url, ['amount' => 1])->assertStatus(422);
        $this->api('patient')->post($this->url)->assertStatus(200);
        $this->api('patient')->post($this->url)->assertStatus(200);
        $this->assertSame(1, $this->gateway->calls);
        $this->assertSame(76525, $this->gateway->order['amount']);
        $this->api('second')->get($this->url)->assertStatus(404);
        $this->api('patient')->get($this->url)->assertDontSee('order_fixture');
    }

    public function testOnlySignedMatchingEventsConfirmOnce(): void
    {
        $this->start();
        $this->deliver('bad', tamper: true)->assertStatus(400);
        $this->deliver('')->assertStatus(400);
        $this->assertSame(0, $this->db->table('payment_events')->countAll());
        $this->deliver('amount', changes: ['amount' => 3])->assertStatus(200);
        $this->deliver('currency', changes: ['currency' => 'usd'])->assertStatus(200);
        $this->deliver('unknown', changes: ['order_id' => 'order_other'])->assertStatus(200);
        $this->deliver('fail', 'failed')->assertStatus(200);
        $this->seeInDatabase('payments', ['status' => 'FAILED']);
        $this->seeInDatabase('availability_slots', ['status' => 'held']);
        $this->deliver('ok')->assertStatus(200);
        $this->deliver('ok')->assertStatus(200);
        $this->deliver('second')->assertStatus(200);
        $this->deliver('late', 'failed')->assertStatus(200);
        $this->assertSame(7, $this->db->table('payment_events')->countAll());
        $this->assertSame(1, $this->db->table('payment_events')->where('outcome', 'SUCCEEDED')->countAllResults());
        $this->seeInDatabase('consultations', ['status' => 'CONFIRMED']);
        $this->seeInDatabase('availability_slots', ['status' => 'booked']);
        $this->seeInDatabase('payments', ['status' => 'SUCCEEDED']);
        $this->api('patient')->withBody('')->post($this->url)->assertStatus(409);
        $this->assertCount(1, iterator_to_array($this->payments->mismatches()));
        $this->gateway->order['status'] = 'paid';
        $this->gateway->order['amount_paid'] = 76525;
        $this->assertCount(0, iterator_to_array($this->payments->mismatches()));
    }

    public function testAuthorizationIsInsufficientAndPaidThenCaptureConfirmsOnce(): void
    {
        $this->start();
        $this->deliver('auth', 'authorized')->assertStatus(200);
        $this->seeInDatabase('consultations', ['status' => 'PENDING_PAYMENT']);
        $this->deliver('paid', 'paid', ['status' => 'captured', 'captured' => true])->assertStatus(200);
        $this->seeInDatabase('consultations', ['status' => 'CONFIRMED']);
        $this->deliver('captured')->assertStatus(200);
        $this->seeInDatabase('payment_events', ['event_id' => 'captured', 'outcome' => 'IGNORED']);
        $this->seeInDatabase('payments', ['payment_id' => 'pay_fixture', 'status' => 'SUCCEEDED']);
    }

    public function testLateSuccessCannotTakeAnotherHold(): void
    {
        $this->start();
        Time::setTestNow($this->booking['hold_expires_at']);
        $next = $this->hold('second');
        $this->payments->abandon();
        $this->seeInDatabase('payments', ['status' => 'ABANDONED']);
        $this->deliver('late')->assertStatus(200);
        $this->seeInDatabase('payments', ['status' => 'REVIEW']);
        $this->seeInDatabase('consultations', ['reference' => $next['reference'], 'status' => 'PENDING_PAYMENT']);
        $this->seeInDatabase('availability_slots', ['status' => 'held']);
    }

    public function testGatewayFailureAndWebCheckout(): void
    {
        $this->gateway->offline = true;
        $this->api('patient')->post($this->url)->assertStatus(503);
        $this->gateway->offline = false;
        $this->withSession(['user_id' => $this->accounts['patient']['id'], 'last_activity' => time(), 'session_version' => 1])
            ->post('patient/appointments/' . $this->booking['reference'] . '/pay', [csrf_token() => csrf_hash()])
            ->assertSee('Razorpay test mode');
        $this->assertSame(1, $this->db->table('payments')->countAll());
    }
}
