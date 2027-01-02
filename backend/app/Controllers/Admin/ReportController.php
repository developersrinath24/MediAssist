<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\ReportExport;
use App\Services\ReportService;
use InvalidArgumentException;

final class ReportController extends BaseController
{
    public function index()
    {
        return $this->respond();
    }

    public function excel()
    {
        return $this->respond('xlsx');
    }

    public function pdf()
    {
        return $this->respond('pdf');
    }

    private function respond(?string $format = null)
    {
        $response = $this->response->setHeader('Cache-Control', 'private, no-store');
        try {
            $data = (new ReportService())->build($this->request->getGet());
        } catch (InvalidArgumentException $e) {
            return $response->setStatusCode(422)->setBody(view('admin/reports', ['error' => $e->getMessage()], ['saveData' => false]));
        }
        if (!$format) {
            return $response->setBody(view('admin/reports', $data + ['error' => null], ['saveData' => false]));
        }

        $export = new ReportExport();
        $binary = $format === 'pdf' ? $export->pdf($data) : $export->excel($data);
        $filename = "mediassist-{$data['from']}-{$data['to']}.$format";

        return $response->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Type', $format === 'pdf' ? 'application/pdf'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($binary);
    }
}
