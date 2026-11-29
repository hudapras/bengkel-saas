<?php

namespace App\Services\Reporting;

use App\Exceptions\TenantIsolationViolationException;
use App\Services\AuditLogger;
use App\Support\TenantContext;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ReportExportService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Menghasilkan berkas Microsoft Excel OpenXML (.xlsx) asli tanpa dependensi eksternal,
     * lengkap dengan identitas bengkel, cabang, waktu cetak, ringkasan, dan rincian baris.
     *
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     * @param  array<string, string>  $metaHeader
     */
    public function downloadExcelXlsx(
        string $module,
        string $baseFilename,
        string $reportTitle,
        array $metaHeader,
        array $headers,
        array $rows,
    ): StreamedResponse {
        $tenant = $this->tenantContext->tenant();
        if (! $tenant) {
            throw new TenantIsolationViolationException('Ekspor Excel memerlukan konteks tenant aktif.');
        }

        $safeFilename = $tenant->slug.'-'.$baseFilename.'-'.now()->format('Ymd-His').'.xlsx';
        $xlsxBinary = $this->buildXlsxBinary($reportTitle, $metaHeader, $headers, $rows);

        $this->auditLogger->log(
            action: 'export.excel_downloaded',
            module: $module,
            newValues: ['filename' => $safeFilename, 'rows_count' => count($rows)],
        );

        return response()->streamDownload(function () use ($xlsxBinary): void {
            echo $xlsxBinary;
        }, $safeFilename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Menghasilkan dokumen PDF (%PDF-1.4) biner standar asli yang dapat dibuka di semua pembaca PDF,
     * lengkap dengan identitas bengkel, cabang, waktu cetak, ringkasan, dan rincian baris dalam Rupiah.
     *
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     * @param  array<string, string>  $metaHeader
     */
    public function downloadPdf(
        string $module,
        string $baseFilename,
        string $reportTitle,
        array $metaHeader,
        array $headers,
        array $rows,
    ): StreamedResponse {
        $tenant = $this->tenantContext->tenant();
        if (! $tenant) {
            throw new TenantIsolationViolationException('Ekspor PDF memerlukan konteks tenant aktif.');
        }

        $safeFilename = $tenant->slug.'-'.$baseFilename.'-'.now()->format('Ymd-His').'.pdf';
        $pdfBinary = $this->buildPdfBinary($reportTitle, $metaHeader, $headers, $rows);

        $this->auditLogger->log(
            action: 'export.pdf_downloaded',
            module: $module,
            newValues: ['filename' => $safeFilename, 'rows_count' => count($rows)],
        );

        return response()->streamDownload(function () use ($pdfBinary): void {
            echo $pdfBinary;
        }, $safeFilename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @param  array<string, string>  $metaHeader
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function buildXlsxBinary(string $title, array $metaHeader, array $headers, array $rows): string
    {
        $allSheetRows = [];
        $allSheetRows[] = [$title];
        foreach ($metaHeader as $k => $v) {
            $allSheetRows[] = [$k, $v];
        }
        $allSheetRows[] = [];
        $allSheetRows[] = $headers;
        foreach ($rows as $r) {
            $allSheetRows[] = array_values($r);
        }

        $sheetRowsXml = '';
        foreach ($allSheetRows as $rIdx => $cells) {
            $excelRowNum = $rIdx + 1;
            $cellsXml = '';
            foreach ($cells as $cIdx => $val) {
                $colRef = $this->columnIndexToLetter($cIdx).$excelRowNum;
                if (is_int($val) || is_float($val)) {
                    $cellsXml .= "<c r=\"{$colRef}\"><v>{$val}</v></c>";
                } else {
                    $escaped = htmlspecialchars((string) ($val ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $cellsXml .= "<c r=\"{$colRef}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetRowsXml .= "<row r=\"{$excelRowNum}\">{$cellsXml}</row>";
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$sheetRowsXml.'</sheetData>'
            .'</worksheet>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Laporan BMS" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'bms_xlsx_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara untuk ekspor Excel.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Gagal membuka arsip Zip untuk ekspor Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    /**
     * @param  array<string, string>  $metaHeader
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function buildPdfBinary(string $title, array $metaHeader, array $headers, array $rows): string
    {
        $lines = [];
        $lines[] = strtoupper($title);
        $lines[] = str_repeat('=', min(95, strlen($title) + 10));
        foreach ($metaHeader as $k => $v) {
            $lines[] = "{$k}: {$v}";
        }
        $lines[] = str_repeat('-', 95);
        $lines[] = implode(' | ', array_map(fn ($h) => mb_substr((string) $h, 0, 24), $headers));
        $lines[] = str_repeat('-', 95);

        foreach ($rows as $row) {
            $formattedCells = array_map(function ($cell): string {
                if (is_float($cell) || is_int($cell)) {
                    return number_format((float) $cell, 0, ',', '.');
                }

                return mb_substr(preg_replace('/\s+/', ' ', (string) ($cell ?? '-')) ?? '-', 0, 28);
            }, $row);
            $lines[] = implode(' | ', $formattedCells);
        }

        $chunks = array_chunk($lines, 46);
        if ($chunks === []) {
            $chunks = [['Laporan kosong']];
        }

        $objects = [];
        // Object 1: Catalog, Object 2: Pages, Object 3: Font Courier/Helvetica
        $pageObjectIds = [];
        $nextObjId = 4;

        foreach ($chunks as $pageLines) {
            $contentStream = "BT\n/F1 9 Tf\n13 TL\n36 800 Td\n";
            foreach ($pageLines as $idx => $txt) {
                $safeTxt = $this->escapePdfText($txt);
                $contentStream .= ($idx === 0 ? "({$safeTxt}) Tj\n" : "T* ({$safeTxt}) Tj\n");
            }
            $contentStream .= "ET\n";

            $contentObjId = $nextObjId++;
            $pageObjId = $nextObjId++;
            $pageObjectIds[] = $pageObjId;

            $objects[$contentObjId] = "<< /Length ".strlen($contentStream)." >>\nstream\n{$contentStream}endstream";
            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentObjId} 0 R >>";
        }

        $kidsRef = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.$kidsRef.'] /Count '.count($pageObjectIds).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    private function columnIndexToLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(($index % 26) + 65).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }

    private function escapePdfText(string $text): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $clean = $ascii !== false ? $ascii : preg_replace('/[^\x20-\x7E]/', '', $text);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) $clean);
    }
}
