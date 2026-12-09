<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use DateTimeImmutable;

class ReportController
{
    public function index()
    {
        Auth::requireRole('admin');
        $today = new DateTimeImmutable('today');
        $from = $this->readDate($_GET['from'] ?? $today->format('Y-m-01'));
        $to = $this->readDate($_GET['to'] ?? $today->format('Y-m-d'));
        $error = null;
        $daily = array();
        $dishes = array();
        $feedback = null;
        if (!$from || !$to || $from > $to) {
            http_response_code(422);
            $error = 'Chọn ngày bắt đầu và ngày kết thúc hợp lệ.';
        } else {
            $pdo = Database::connection();
            $range = array($from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d'));
            $statement = $pdo->prepare("SELECT DATE(h.ngay_thanh_toan) AS day, COUNT(*) AS invoices,
                SUM(h.tong_thanh_toan) AS revenue, SUM(h.tien_giam) AS discount,
                SUM(COALESCE(invoice_costs.cost, 0)) AS known_cost,
                SUM(COALESCE(invoice_costs.missing, 1)) AS missing
                FROM hoa_don h
                LEFT JOIN (
                    SELECT l.hoa_don_id, SUM(l.so_luong * c.gia_von_snapshot) AS cost,
                        SUM(CASE WHEN c.gia_von_snapshot IS NULL THEN l.so_luong ELSE 0 END) AS missing
                    FROM chi_tiet_hoa_don l JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
                    GROUP BY l.hoa_don_id
                ) invoice_costs ON invoice_costs.hoa_don_id = h.id
                WHERE h.trang_thai = 'paid' AND h.ngay_thanh_toan >= ? AND h.ngay_thanh_toan < ?
                GROUP BY DATE(h.ngay_thanh_toan) ORDER BY day DESC");
            $statement->execute($range);
            $daily = $statement->fetchAll();
            $format = $_GET['format'] ?? '';
            if ($format === 'csv' || $format === 'xlsx') {
                $filename = 'tabletap-' . $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
                if ($format === 'xlsx') {
                    $this->exportExcel($daily, $filename);
                } else {
                    $this->exportCsv($daily, $filename);
                }
                return;
            }

            $statement = $pdo->prepare("SELECT c.ten_san_pham_snapshot AS product, c.ten_size_snapshot AS size,
                SUM(l.so_luong) AS quantity, SUM(l.thanh_tien) AS sales,
                COALESCE(SUM(l.so_luong * c.gia_von_snapshot), 0) AS known_cost,
                SUM(CASE WHEN c.gia_von_snapshot IS NULL THEN l.so_luong ELSE 0 END) AS missing
                FROM hoa_don h JOIN chi_tiet_hoa_don l ON l.hoa_don_id = h.id
                JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
                WHERE h.trang_thai = 'paid' AND h.ngay_thanh_toan >= ? AND h.ngay_thanh_toan < ?
                GROUP BY c.san_pham_id, c.size_id, c.ten_san_pham_snapshot, c.ten_size_snapshot
                ORDER BY sales DESC, product, size");
            $statement->execute($range);
            $dishes = $statement->fetchAll();
            $ratings = $pdo->prepare("SELECT COUNT(*) AS total, AVG(d.so_sao) AS average FROM danh_gia_hoa_don d
                JOIN hoa_don h ON h.id = d.hoa_don_id
                WHERE h.trang_thai = 'paid' AND h.ngay_thanh_toan >= ? AND h.ngay_thanh_toan < ?");
            $ratings->execute($range);
            $feedback = $ratings->fetch();
        }
        View::render('admin/reports', compact('from', 'to', 'daily', 'dishes', 'error', 'feedback') + array('title' => 'Báo cáo lãi/lỗ'));
    }

    private function values($row, $dateFormat)
    {
        return array(date($dateFormat, strtotime($row['day'])), $row['invoices'], $row['revenue'], $row['discount'],
            $row['known_cost'], $row['missing'], $row['missing'] ? null : $row['revenue'] - $row['known_cost']);
    }

    private function exportCsv($daily, $filename)
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $stream = fopen('php://output', 'w');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array('Ngày', 'Hóa đơn', 'Doanh thu', 'Giảm giá', 'Giá vốn', 'Thiếu vốn', 'Lãi/lỗ'), ',', '"', '');
        foreach ($daily as $row) {
            $values = $this->values($row, 'd/m/y');
            $values[6] = $values[6] ?? 'Thiếu vốn';
            fputcsv($stream, $values, ',', '"', '');
        }
        fclose($stream);
    }

    private function exportExcel($daily, $filename)
    {
        $temporary = tempnam(sys_get_temp_dir(), 'tabletap-');
        if ($temporary === false) {
            throw new \RuntimeException('Không thể tạo file báo cáo.');
        }
        $archivePath = $temporary . '.zip';
        try {
            if (!copy(BASE_PATH . '/app/Resources/daily-report.xlsx', $archivePath)) {
                throw new \RuntimeException('Không thể mở mẫu báo cáo.');
            }
            $archive = new \PharData($archivePath);
            $sheetPath = 'xl/worksheets/sheet1.xml';
            $xml = new \DOMDocument();
            $xml->loadXML($archive[$sheetPath]->getContent(), LIBXML_NONET);
            $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $sheet = $xml->getElementsByTagNameNS($namespace, 'sheetData')->item(0);
            $sample = $sheet->getElementsByTagNameNS($namespace, 'row')->item(1);
            $sheet->removeChild($sample);

            foreach ($daily as $index => $row) {
                $rowNumber = $index + 2;
                $record = $sample->cloneNode(true);
                $record->setAttribute('r', (string) $rowNumber);
                foreach ($this->values($row, 'd/m/Y') as $column => $value) {
                    $cell = $record->getElementsByTagNameNS($namespace, 'c')->item($column);
                    $cell->setAttribute('r', chr(65 + $column) . $rowNumber);
                    if ($value === null) {
                        $cell->setAttribute('t', 'str');
                        $value = 'Thiếu giá vốn';
                    }
                    $cell->getElementsByTagNameNS($namespace, 'v')->item(0)->textContent = (string) $value;
                }
                $sheet->appendChild($record);
            }
            $archive[$sheetPath] = $xml->saveXML();
            unset($archive);

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Cache-Control: no-store');
            header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
            readfile($archivePath);
        } finally {
            if (is_file($archivePath)) unlink($archivePath);
            unlink($temporary);
        }
    }

    private function readDate($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}

