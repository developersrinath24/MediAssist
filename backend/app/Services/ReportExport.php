<?php

namespace App\Services;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportExport
{
    private function tables(array $data): \Generator
    {
        $metrics = ['Bookings', 'Cancellations', 'Captured INR', 'Refunded INR', 'Net INR'];
        $values = static fn ($label, $row) => [$label, $row['bookings'], $row['cancelled'],
            $row['gross'] / 100, $row['refunds'] / 100, $row['net'] / 100];
        yield 'Summary' => [['Scope', ...$metrics], $values('Total', $data['totals'])];
        $rows = [['Current outcome', 'Bookings']];
        foreach (ReportService::OUTCOMES as $status => $label) {
            $rows[] = [$label, $data['outcomes'][$status]];
        }
        yield 'Outcomes' => $rows;
        yield 'Follow-up' => [['Item', 'Bookings'], ['Payment review', $data['flags']['payment_review']],
            ['Refund pending', $data['flags']['refund_pending']], ['Refund review', $data['flags']['refund_review']]];
        $rows = [['Doctor', ...$metrics]];
        foreach ($data['byDoctor'] as $id => $row) {
            $rows[] = $values($data['names'][$id], $row);
        }
        yield 'Doctors' => $rows;
        $rows = [['Date (IST)', ...$metrics]];
        foreach ($data['daily'] as $day => $row) {
            $rows[] = $values($day, $row);
        }
        yield 'Daily' => $rows;
    }

    private function scope(array $data): string
    {
        return "Booked {$data['from']} to {$data['to']} (IST) · {$data['scope']}";
    }

    public function excel(array $data): string
    {
        $book = new Spreadsheet();
        try {
            foreach ($this->tables($data) as $name => $rows) {
                $sheet = $name === 'Summary' ? $book->getActiveSheet() : $book->createSheet();
                $sheet->setTitle($name)->freezePane('B4');
                $sheet->mergeCells('A1:F1')->setCellValue('A1', 'MediAssist | ' . $name);
                $sheet->mergeCells('A2:F2')->setCellValue('A2', $this->scope($data));
                $sheet->getStyle('A1:F1')->getFont()->setBold(true)->setSize(15);
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getStyle('A3:F3')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle('A3:F3')->getFill()->setFillType('solid')->getStartColor()->setRGB('09665F');
                $sheet->getDefaultColumnDimension()->setWidth(19);
                $sheet->getColumnDimension('A')->setWidth(45);
                foreach ($rows as $i => $row) {
                    foreach ($row as $j => $value) {
                        $sheet->setCellValueExplicit([$j + 1, $i + 3], $value,
                            is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                    }
                }
                $last = count($rows) + 2;
                if ($last >= 4) {
                    $sheet->getStyle("D4:F$last")->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle("A4:A$last")->getAlignment()->setWrapText(true);
                }
            }
            $level = ob_get_level();
            ob_start();
            try {
                (new Xlsx($book))->save('php://output');

                return ob_get_contents();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function pdf(array $data): string
    {
        $pdf = new Mpdf(['tempDir' => WRITEPATH . 'mpdf', 'default_font' => 'dejavusans', 'format' => 'A4']);
        $pdf->SetTitle('MediAssist | Booking report');
        $pdf->SetFooter('MediAssist  |  Booking report||{PAGENO} / {nbpg}');
        $pdf->WriteHTML('<style>h1,h3{color:#09665f;margin:10px 0 5px}table{border-collapse:collapse;width:100%;font-size:9pt}
            td,th{padding:4px;text-align:right;border-bottom:1px solid #cee1df}th{background:#09665f;color:white}
            .label{text-align:left;width:25%}</style><h1>Booking report</h1>' . esc($this->scope($data))
            . '<p>Net = successful captures less processed refunds. Cancellations include refunded bookings.</p>');
        foreach ($this->tables($data) as $name => $rows) {
            if (count($rows) === 1) {
                $pdf->WriteHTML('<p>No bookings found for the selected filters.</p>');
                continue;
            }
            if ($name === 'Daily') {
                $pdf->AddPage();
            }
            $html = '<h3>' . $name . '</h3><table><thead>';
            foreach ($rows as $i => $row) {
                $html .= '<tr>';
                $tag = $i ? 'td' : 'th';
                foreach ($row as $j => $value) {
                    $text = $i && $j >= 3 ? number_format($value, 2) : (string) $value;
                    $html .= '<' . $tag . ($j ? '' : ' class="label"') . '>' . esc($text) . "</$tag>";
                }
                $html .= '</tr>' . ($i ? '' : '</thead><tbody>');
            }
            $pdf->WriteHTML($html . '</tbody></table>');
        }

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
