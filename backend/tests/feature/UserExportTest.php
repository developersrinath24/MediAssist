<?php

use App\Services\UserExportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class UserExportTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace = 'App';

    private function export(string $format, int $count, callable $verify): void
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'name' => $i === 1 ? '=1+1' : "Member $i",
                'email' => "demo$i@example.test",
                'password_hash' => 'private',
            ];
        }
        if ($rows) {
            $this->db->table('users')->insertBatch($rows);
        }
        $service = new UserExportService();
        $report = $service->generate($format, [
            'search' => 'demo', 'role' => 'patient', 'status' => 'active',
            'deleted' => '0', 'sort_by' => 'id', 'sort_order' => 'asc',
            'page' => 2, 'per_page' => 5,
        ]);
        try {
            $verify($report['path']);
        } finally {
            $service->cleanup($report['directory']);
        }
        self::assertDirectoryDoesNotExist($report['directory']);
    }

    public function testExcelFiltersBeyondOnePageAndWritesText(): void
    {
        foreach ([
            ['email' => 'other@example.test'],
            ['email' => 'demo-admin@example.test', 'role' => 'admin'],
            ['email' => 'demo-inactive@example.test', 'status' => 'inactive'],
            ['email' => 'demo-deleted@example.test', 'deleted_at' => '2026-01-01 10:00:00'],
        ] as $excluded) {
            $this->db->table('users')->insert($excluded + ['name' => 'Excluded', 'password_hash' => 'private']);
        }
        $this->export('excel', 251, static function (string $path): void {
            $book = IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            self::assertSame('A1:G252', $sheet->calculateWorksheetDimension());
            self::assertSame('A1:G252', $sheet->getAutoFilter()->getRange());
            self::assertSame('=1+1', $sheet->getCell('B2')->getValue());
            self::assertFalse($sheet->getCell('B2')->isFormula());
            self::assertSame('demo251@example.test', $sheet->getCell('C252')->getValue());
            self::assertSame(['ID', 'Name', 'Email', 'Role', 'Status', 'Registered On', 'Deleted On'],
                $sheet->rangeToArray('A1:G1')[0]);
            $book->disconnectWorksheets();
        });
    }

    public function testEmptyPdfIsReadable(): void
    {
        $this->export('pdf', 0, static function (string $path): void {
            $pdf = file_get_contents($path);
            self::assertStringStartsWith('%PDF-', $pdf);
            self::assertStringEndsWith('%%EOF', trim($pdf));
        });
    }

    public function testLargePdfProducesNumberedParts(): void
    {
        $this->export('pdf', 501, static function (string $path): void {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            self::assertSame(2, $zip->numFiles);
            foreach (['users_part_0001.pdf', 'users_part_0002.pdf'] as $file) {
                self::assertStringStartsWith('%PDF-', $zip->getFromName($file));
            }
            $zip->close();
        });
    }
}
