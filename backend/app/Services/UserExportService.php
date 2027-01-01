<?php

namespace App\Services;

use App\Models\UserModel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;
use ZipArchive;

class UserExportService
{
    private const CHUNK_SIZE = 250;

    private const EXCEL_ROWS_PER_FILE = 5000;

    private const PDF_ROWS_PER_FILE = 500;

    private const HEADERS = [
        'ID',
        'Name',
        'Email',
        'Role',
        'Status',
        'Registered On',
        'Deleted On',
    ];

    private UserModel $userModel;

    public function __construct()
    {
        $this->userModel = new UserModel();
    }

    public function generate(
        string $format,
        array $filters
    ): array {
        if (!in_array($format, ['excel', 'pdf'], true)) {
            throw new RuntimeException('Invalid export format.');
        }

        $directory = $this->createDirectory();

        $extension = $format === 'excel'
            ? 'xlsx'
            : 'pdf';

        $maxRows = $format === 'excel'
            ? self::EXCEL_ROWS_PER_FILE
            : self::PDF_ROWS_PER_FILE;

        $timestamp = date('Y-m-d_H-i-s');

        $baseName = 'mediassist_users_' . $timestamp;

        $part = 1;

        $rows = [];

        $files = [];

        try {
            foreach (
                $this->userModel->getExportChunks(
                    $filters,
                    self::CHUNK_SIZE
                ) as $chunk
            ) {
                foreach ($chunk as $user) {

                    $rows[] = $this->formatUser($user);

                    if (count($rows) >= $maxRows) {

                        $files[] = $this->writePart(
                            $format,
                            $rows,
                            $directory,
                            $part,
                            $filters
                        );

                        $part++;

                        $rows = [];

                        gc_collect_cycles();
                    }
                }
            }

            if (!empty($rows) || empty($files)) {

                $files[] = $this->writePart(
                    $format,
                    $rows,
                    $directory,
                    $part,
                    $filters
                );
            }

            if (count($files) === 1) {

                return [
                    'path' => $files[0],

                    'filename' => $baseName
                        . '.'
                        . $extension,

                    'directory' => $directory,
                ];
            }

            $zipPath = $directory
                . DIRECTORY_SEPARATOR
                . $baseName
                . '.zip';

            $this->createZip($files, $zipPath);

            return [
                'path' => $zipPath,

                'filename' => $baseName . '.zip',

                'directory' => $directory,
            ];

        } catch (Throwable $exception) {

            $this->cleanup($directory);

            throw $exception;
        }
    }

    private function createDirectory(): string
    {
        $directory = WRITEPATH
            . 'exports'
            . DIRECTORY_SEPARATOR
            . bin2hex(random_bytes(16));

        if (
            !is_dir($directory) &&
            !mkdir($directory, 0700, true) &&
            !is_dir($directory)
        ) {
            throw new RuntimeException(
                'Unable to create export directory.'
            );
        }

        return $directory;
    }

    private function formatUser(array $user): array
    {
        return [
            (int) $user['id'],

            (string) $user['name'],

            (string) $user['email'],

            ucfirst($user['role']),

            !empty($user['deleted_at'])
                ? 'Deleted'
                : ucfirst($user['status']),

            $user['created_at'] ?? '-',

            $user['deleted_at'] ?? '-',
        ];
    }

    private function writePart(
        string $format,
        array $rows,
        string $directory,
        int $part,
        array $filters
    ): string {
        $extension = $format === 'excel'
            ? 'xlsx'
            : 'pdf';

        $fileName = sprintf(
            'users_part_%04d.%s',
            $part,
            $extension
        );

        $path = $directory
            . DIRECTORY_SEPARATOR
            . $fileName;

        if ($format === 'excel') {

            $this->writeExcel($rows, $path);

        } else {

            $this->writePdf(
                $rows,
                $path,
                $part,
                $filters
            );
        }

        return $path;
    }

    private function writeExcel(
        array $rows,
        string $path
    ): void {
        $spreadsheet = new Spreadsheet();

        try {
            $sheet = $spreadsheet->getActiveSheet();

            $sheet->setTitle('Users');

            $spreadsheet->getProperties()
                ->setCreator('MediAssist')
                ->setTitle('User Management Report');

            // Column headings.
            $sheet->fromArray(
                self::HEADERS,
                null,
                'A1'
            );

            // Header styling.
            $sheet->getStyle('A1:G1')
                ->applyFromArray([
                    'font' => [
                        'bold' => true,

                        'color' => [
                            'rgb' => 'FFFFFF',
                        ],

                        'size' => 11,
                    ],

                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,

                        'startColor' => [
                            'rgb' => '087E75',
                        ],
                    ],

                    'alignment' => [
                        'horizontal' =>
                            Alignment::HORIZONTAL_CENTER,

                        'vertical' =>
                            Alignment::VERTICAL_CENTER,
                    ],
                ]);

            $sheet->getRowDimension(1)
                ->setRowHeight(25);

            $widths = [
                'A' => 10,
                'B' => 30,
                'C' => 40,
                'D' => 18,
                'E' => 18,
                'F' => 24,
                'G' => 24,
            ];

            foreach ($widths as $column => $width) {

                $sheet->getColumnDimension($column)
                    ->setWidth($width);
            }

            $rowNumber = 2;

            foreach ($rows as $row) {

                $sheet->setCellValue(
                    'A' . $rowNumber,
                    $row[0]
                );

                foreach (['B', 'C', 'D', 'E', 'F', 'G']
                    as $index => $column
                ) {
                    $sheet->setCellValueExplicit(
                        $column . $rowNumber,
                        (string) $row[$index + 1],
                        DataType::TYPE_STRING
                    );
                }

                $rowNumber++;
            }

            $lastRow = max(1, $rowNumber - 1);

            $sheet->freezePane('A2');

            $sheet->setAutoFilter(
                'A1:G' . $lastRow
            );

            $writer = new Xlsx($spreadsheet);

            $writer->setPreCalculateFormulas(false);

            $writer->save($path);

            unset($writer);

        } finally {

            $spreadsheet->disconnectWorksheets();

            unset($spreadsheet);
        }
    }

    private function writePdf(
        array $rows,
        string $path,
        int $part,
        array $filters
    ): void {
        $tempDirectory = WRITEPATH . 'mpdf';

        if (
            !is_dir($tempDirectory) &&
            !mkdir($tempDirectory, 0700, true) &&
            !is_dir($tempDirectory)
        ) {
            throw new RuntimeException(
                'Unable to create PDF temporary directory.'
            );
        }

        $pdf = new Mpdf([
            'mode' => 'utf-8',

            'format' => 'A4-L',

            'margin_left' => 10,

            'margin_right' => 10,

            'margin_top' => 15,

            'margin_bottom' => 18,

            'default_font' => 'dejavusans',

            'tempDir' => $tempDirectory,
        ]);

        $pdf->SetTitle('MediAssist User Report');

        $pdf->SetAuthor('MediAssist');

        $pdf->SetHTMLFooter(
            '<div style="font-size:9px;color:#666666;
                         text-align:right;">
                MediAssist | Page {PAGENO} of {nbpg}
            </div>'
        );

        $html = view('admin/users/export_pdf', [
            'headers' => self::HEADERS,

            'rows' => $rows,

            'filters' => $filters,

            'part' => $part,

            'generatedAt' => date('d M Y, H:i:s'),
        ]);

        $pdf->WriteHTML($html);

        $pdf->Output($path, Destination::FILE);

        unset($pdf, $html);
    }

    private function createZip(
        array $files,
        string $zipPath
    ): void {
        $zip = new ZipArchive();

        $result = $zip->open(
            $zipPath,
            ZipArchive::CREATE | ZipArchive::OVERWRITE
        );

        if ($result !== true) {
            throw new RuntimeException(
                'Unable to create ZIP archive.'
            );
        }

        foreach ($files as $file) {

            if (!$zip->addFile($file, basename($file))) {

                $zip->close();

                throw new RuntimeException(
                    'Unable to add export file to ZIP.'
                );
            }
        }

        if (!$zip->close()) {
            throw new RuntimeException(
                'Unable to finalize ZIP archive.'
            );
        }
    }

    public function cleanup(string $directory): void
    {
        $root = realpath(WRITEPATH . 'exports');

        $target = realpath($directory);

        if (
            !$root ||
            !$target ||
            dirname($target) !== $root ||
            !preg_match('/^[a-f0-9]{32}$/', basename($target))
        ) {
            return;
        }

        $files = glob(
            $target . DIRECTORY_SEPARATOR . '*'
        );

        foreach ($files ?: [] as $file) {

            if (is_file($file)) {
                unlink($file);
            }
        }

        rmdir($target);
    }
}