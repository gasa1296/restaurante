<?php

namespace App\Services\Printing\Drivers;

use App\Contracts\Printing\PrintDriverInterface;
use App\Models\Setting;
use Illuminate\Http\Response;

class PdfPrintDriver implements PrintDriverInterface
{
    public function getMethodKey(): string
    {
        return Setting::PRINT_METHOD_PDF;
    }

    /**
     * Generate a sanitized PDF 1.4 binary document from text lines using Courier font.
     *
     * @param  array<int, string>  $lines
     */
    public function render(string $title, string $filename, array $lines): Response
    {
        $pdfContent = $this->generateSimplePdf($title, $lines);
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'document.pdf';

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function generateSimplePdf(string $title, array $lines): string
    {
        $pageWidth = 300;
        $lineHeight = 13;
        $pageHeight = max(450, (count($lines) + 6) * $lineHeight);

        $streamLines = [
            'BT',
            '/F1 9 Tf',
        ];

        $y = $pageHeight - 30;
        foreach ($lines as $line) {
            $escaped = $this->sanitizePdfText($line);
            $streamLines[] = sprintf('1 0 0 1 18 %d Tm (%s) Tj', $y, $escaped);
            $y -= $lineHeight;
        }
        $streamLines[] = 'ET';

        $streamContent = implode("\n", $streamLines);
        $streamLength = strlen($streamContent);

        $escapedTitle = $this->sanitizePdfText($title);

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            $pageWidth,
            $pageHeight
        );
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        $objects[5] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", $streamLength, $streamContent);
        $objects[6] = sprintf('<< /Title (%s) /Producer (Restaurant POS PDF Generator) >>', $escapedTitle);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info 6 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    /**
     * Strip control characters / newlines (preventing PDF content stream injection)
     * and escape PDF string delimiters.
     */
    protected function sanitizePdfText(string $text): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $clean);
        if ($encoded === false) {
            $encoded = $clean;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded);
    }
}
