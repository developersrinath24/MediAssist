<?php

// Run in the local Compose app container. Uses real HTTP, MySQL and short-lived fixtures.
use App\Models\DoctorModel;
use App\Models\UserModel;
use App\Services\AvailabilityService;
use CodeIgniter\Boot;
use Config\Paths;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--local-mysql') {
    exit(1);
}
chdir(dirname(__DIR__, 2));
define('FCPATH', getcwd() . '/public/');
define('ENVIRONMENT', 'development');
require 'app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';
Boot::bootConsole($paths);
if (env('CI_ENVIRONMENT') !== 'development' || env('database.default.hostname') !== 'db'
    || env('database.default.database') !== 'mediassist') {
    throw new RuntimeException('Run only on the local development Compose database.');
}

function requireCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function worker(int $port)
{
    $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', 'public', 'public/index.php'], [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w'],
    ], $pipes);
    requireCheck(is_resource($process), 'Cannot start HTTP worker.');

    return $process;
}

function requestBooking(int $port, string $token, int $id)
{
    $socket = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 5);
    requireCheck((bool) $socket, 'Cannot connect to worker.');
    stream_set_timeout($socket, 20);
    $body = json_encode(['slot_id' => $id]);
    fwrite($socket, "POST /api/v1/bookings HTTP/1.1\r\nHost: localhost:$port\r\nConnection: close\r\n"
        . "Authorization: Bearer $token\r\nContent-Type: application/json\r\nAccept: application/json\r\n"
        . 'Content-Length: ' . strlen($body) . "\r\n\r\n" . $body);

    return $socket;
}

function raceWebhooks(int $port, array $row, string $secret, string $order): void
{
    $db = db_connect();
    $db->table('payments')->insert([
        'consultation_id' => $row['id'], 'order_id' => $order, 'amount' => 75000,
        'currency' => 'INR', 'status' => 'PENDING', 'created_at' => $row['created_at'], 'updated_at' => $row['created_at'],
    ]);
    $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
        'id' => 'pay_' . $order, 'order_id' => $order, 'amount' => 75000, 'status' => 'captured',
        'captured' => true, 'currency' => 'INR',
    ]]]]);
    $signature = hash_hmac('sha256', $body, $secret);
    $sockets = [];
    foreach ([$port, $port + 1] as $number) {
        $socket = stream_socket_client("tcp://127.0.0.1:$number", $errno, $error, 5);
        stream_set_timeout($socket, 15);
        fwrite($socket, "POST /api/v1/webhooks/razorpay HTTP/1.1\r\nHost: localhost:$number\r\nConnection: close\r\n"
            . "X-Razorpay-Signature: $signature\r\nX-Razorpay-Event-Id: evt_$order\r\nContent-Type: application/json\r\n"
            . 'Content-Length: ' . strlen($body) . "\r\n\r\n" . $body);
        $sockets[] = $socket;
    }
    foreach ($sockets as $socket) {
        $response = stream_get_contents($socket);
        fclose($socket);
        requireCheck(str_contains(substr($response, 0, 20), ' 200 '), 'Webhook failed: ' . substr($response, 0, 18));
    }
    foreach ([
        'payment_events' => ['object_id' => 'pay_' . $order, 'outcome' => 'SUCCEEDED'],
        'payments' => ['order_id' => $order, 'status' => 'SUCCEEDED'],
        'consultations' => ['id' => $row['id'], 'status' => 'CONFIRMED'],
        'availability_slots' => ['id' => $row['slot_id'], 'status' => 'booked'],
    ] as $table => $conditions) {
        requireCheck($db->table($table)->where($conditions)->countAllResults() === 1, "Unexpected $table state");
    }
    echo "Duplicate signed deliveries returned 200/200 with one confirmation.\n";
}

$db = db_connect();
$orders = [];
$secret = 'test_' . bin2hex(random_bytes(24));
putenv("RAZORPAY_WEBHOOK_SECRET=$secret");
$accounts = $workers = $tokens = [];
$doctor = null;
$passed = false;
try {
    foreach (['doctor', 'patient', 'patient'] as $role) {
        $users = new UserModel();
        $id = $users->insert([
            'name' => 'Booking race test', 'email' => bin2hex(random_bytes(12)) . '@example.test',
            'role' => $role, 'status' => 'active', 'password_hash' => 'no-interactive-login',
        ]);
        requireCheck((bool) $id, 'Cannot create test user.');
        $accounts[] = $id;
        if ($role === 'patient') {
            $tokens[] = service('jwtService')->issueTokens($users->find($id))['access_token'];
        }
    }
    $doctor = (new DoctorModel())->insert([
        'user_id' => $accounts[0], 'specialization' => 'QA', 'experience_years' => 1,
        'consultation_fee' => '750.00', 'currency' => 'INR', 'slot_duration' => 30,
    ]);
    requireCheck((bool) $doctor, 'Cannot create test doctor.');
    $slots = (new AvailabilityService())->publish($accounts[0], gmdate('Y-m-d', time() + 172800), '10:00', '11:30');
    $port = random_int(20000, 49000);
    $workers[] = worker($port);
    $workers[] = worker($port + 1);
    usleep(400000);
    foreach ($workers as $process) {
        requireCheck(proc_get_status($process)['running'], 'Worker failed to bind its port.');
    }

    foreach ($slots as $slot) {
        $id = $slot['id'];
        // Hold the target row until both independent HTTP workers have reached their locking reads.
        requireCheck($db->transBegin(), 'Cannot start barrier transaction.');
        try {
            $db->query('SELECT id FROM availability_slots WHERE id = ? FOR UPDATE', [$id]);
            $first = requestBooking($port, $tokens[0], $id);
            $second = requestBooking($port + 1, $tokens[1], $id);
            $timeout = microtime(true) + 10;
            do {
                usleep(50000);
                $waiting = 0;
                foreach ($db->query('SHOW FULL PROCESSLIST')->getResultArray() as $process) {
                    $sql = $process['Info'] ?? '';
                    if (str_contains($sql, 'availability_slots') && str_contains($sql, 'FOR UPDATE')
                        && str_contains($sql, 'consultation_fee')) {
                        $waiting++;
                    }
                }
            } while ($waiting < 2 && microtime(true) < $timeout);
        } finally {
            $db->transRollback();
        }

        $codes = [];
        foreach ([$first, $second] as $socket) {
            $response = stream_get_contents($socket);
            fclose($socket);
            $codes[] = (int) (explode(' ', $response)[1] ?? 0);
        }
        $winner = array_search(201, $codes, true);
        sort($codes);
        requireCheck($waiting === 2 && $codes === [201, 409], 'Expected two waiting workers and HTTP 201/409. Got '
            . json_encode([$waiting, $codes]));
        $rows = $db->table('consultations')->where('slot_id', $id)->get()->getResultArray();
        requireCheck(count($rows) === 1 && (int) $rows[0]['patient_id'] === (int) $accounts[$winner + 1]
            && $rows[0]['status'] === 'PENDING_PAYMENT' && (int) $rows[0]['active'] === 1
            && strtotime($rows[0]['hold_expires_at'] . ' UTC') - strtotime($rows[0]['created_at'] . ' UTC') === 600,
            'Incorrect booking ownership, count or deadline.');
        echo "Slot $id: two workers waiting, HTTP 201/409, one ten-minute hold.\n";
        $orders[] = $order = 'order_fixture' . bin2hex(random_bytes(16));
        raceWebhooks($port, $rows[0], $secret, $order);
    }
    $passed = true;
} catch (Throwable $e) {
    fwrite(STDERR, 'Race failed: ' . $e->getMessage() . PHP_EOL);
} finally {
    foreach ($workers as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    if ($orders) {
        $db->table('payment_events')->whereIn('object_id', array_map(fn ($id) => 'pay_' . $id, $orders))->delete();
        $db->table('payments')->whereIn('order_id', $orders)->delete();
    }
    if ($doctor) {
        $ids = array_column($db->table('availability_slots')->where('doctor_id', $doctor)->get()->getResultArray(), 'id');
        if ($ids) {
            $db->table('consultations')->whereIn('slot_id', $ids)->whereIn('patient_id', $accounts)->delete();
        }
        $db->table('availability_slots')->where('doctor_id', $doctor)->delete();
        $db->table('doctors')->where('id', $doctor)->delete();
    }
    if ($accounts) {
        $db->table('users')->whereIn('id', $accounts)->delete();
    }
}
exit($passed ? 0 : 1);
