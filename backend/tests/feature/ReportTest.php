<?php

use App\Services\ReportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\BookingFixture;

final class ReportTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use BookingFixture;

    private const DAY = ['from' => '2026-12-31', 'to' => '2026-12-31'];

    private function asRole(string $name): self
    {
        return $this->withSession(['user_id' => $this->accounts[$name]['id'], 'session_version' => 1, 'last_activity' => time()]);
    }

    private function booking(string $time, string $status, string $payment = 'SUCCEEDED', ?string $refund = null): void
    {
        $this->db->table('consultations')->insert([
            'reference' => bin2hex(random_bytes(16)), 'patient_id' => $this->accounts['patient']['id'],
            'slot_id' => $this->slot, 'fee' => '765.25', 'currency' => 'INR', 'status' => $status,
            'created_at' => $time, 'updated_at' => $time, 'hold_expires_at' => $time,
        ]);
        $id = $this->db->insertID();
        $this->db->table('payments')->insert([
            'consultation_id' => $id, 'amount' => 76525, 'currency' => 'INR', 'status' => $payment,
            'created_at' => $time, 'updated_at' => $time,
        ]);
        if ($refund !== null) {
            $this->db->table('cancellations')->insert([
                'consultation_id' => $id, 'payment_id' => $this->db->insertID(),
                'amount' => $refund === 'NOT_ELIGIBLE' ? 0 : 76525, 'status' => $refund,
                'created_at' => '2027-01-10 00:00:00', 'updated_at' => '2027-01-10 00:00:00',
            ]);
        }
    }

    public function testAdminOnlyAcrossAllFormats(): void
    {
        foreach (['admin/reports', 'admin/reports/export/excel', 'admin/reports/export/pdf'] as $url) {
            $this->withSession([])->get($url)->assertRedirect();
            foreach (['patient', 'doctor', 'staff'] as $name) {
                $this->asRole($name)->get($url)->assertStatus(403);
            }
        }
    }

    public function testIndianMidnightBoundariesAndLaterRefunds(): void
    {
        $this->booking('2026-12-30 18:29:59', 'CONFIRMED');
        $this->booking('2026-12-30 18:30:00', 'REFUNDED', 'SUCCEEDED', 'PROCESSED');
        $this->booking('2026-12-31 18:29:59', 'CANCELLED', 'SUCCEEDED', 'PENDING');
        $this->booking('2026-12-31 18:30:00', 'COMPLETED');
        $this->booking('2026-12-31 09:00:00', 'CANCELLED', 'SUCCEEDED', 'NOT_ELIGIBLE');
        $this->booking('2026-12-31 10:00:00', 'CANCELLED', 'SUCCEEDED', 'FAILED');
        $this->booking('2026-12-31 11:00:00', 'EXPIRED', 'REVIEW');
        $this->booking('2026-12-31 12:00:00', 'PENDING_PAYMENT', 'FAILED');
        \CodeIgniter\I18n\Time::setTestNow('2027-01-12 00:00:00', 'UTC');
        $result = (new ReportService())->build(self::DAY);
        $this->assertSame(['bookings' => 6, 'cancelled' => 4, 'gross' => 306100, 'refunds' => 76525, 'net' => 229575], $result['totals']);
        $this->assertSame($result['totals'], $result['daily']['2026-12-31']);
        $this->assertSame(2, $result['outcomes']['EXPIRED']);
        $this->assertSame([1, 1, 1], array_values($result['flags']));
    }

    public function testDoctorFilterAndZeroDays(): void
    {
        $this->booking('2026-12-31 01:00:00', 'CONFIRMED');
        $this->db->table('doctors')->insert([
            'user_id' => $this->accounts['other']['id'], 'specialization' => 'General',
            'experience_years' => 3, 'consultation_fee' => 500, 'currency' => 'INR', 'slot_duration' => 30,
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ]);
        $id = (string) $this->db->insertID();
        $data = (new ReportService())->build(['doctor' => $id, 'from' => '2026-12-30', 'to' => '2027-01-01']);
        $this->assertCount(3, $data['daily']);
        $this->assertSame(0, $data['totals']['bookings']);
        $this->asRole('admin')->get('admin/reports?doctor=' . $id)->assertSee('No bookings found');
    }

    public function testBadFiltersCannotBroadenExport(): void
    {
        foreach (['from=2027-02-29', 'to=invalid', 'from=2027-01-01&to=2026-01-01',
            'from=2025-01-01&to=2027-01-01', 'doctor=9999999', 'doctor[]=1', 'extra=1'] as $input) {
            $this->asRole('admin')->get('admin/reports/export/pdf?' . $input)->assertStatus(422);
        }
    }

    public function testFilteredDownloadsAndLiteralDoctorName(): void
    {
        $this->db->table('users')->where('id', $this->accounts['doctor']['id'])->update(['name' => '=1+1']);
        $this->booking('2026-12-31 08:00:00', 'CONFIRMED');
        $this->booking('2027-01-01 08:00:00', 'CONFIRMED');
        $query = '?' . http_build_query(self::DAY);
        $page = $this->asRole('admin')->get('admin/reports' . $query);
        $page->assertStatus(200);
        $this->assertStringContainsString('₹765.25', $page->response()->getBody());
        $page->assertDontSee('patient@example.test');
        $response = $this->asRole('admin')->get('admin/reports/export/excel' . $query);
        $response->assertStatus(200);
        $file = tempnam(sys_get_temp_dir(), 'report');
        try {
            file_put_contents($file, $response->response()->getBody());
            $book = IOFactory::load($file);
            $this->assertSame(5, $book->getSheetCount());
            $this->assertSame(765.25, $book->getSheetByName('Summary')->getCell('F4')->getValue());
            $this->assertSame('s', $book->getSheetByName('Doctors')->getCell('A4')->getDataType());
            $this->assertSame(4, $book->getSheetByName('Daily')->getHighestRow());
            $book->disconnectWorksheets();
        } finally {
            unlink($file);
        }
        $pdf = $this->asRole('admin')->get('admin/reports/export/pdf' . $query)->response()->getBody();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringEndsWith('%%EOF', trim($pdf));
    }
}
