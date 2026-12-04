<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use XMLWriter;
use ZipArchive;

class AdmissionSpreadsheetExport
{
    public function download(string $filename, array $headers, iterable $rows): BinaryFileResponse
    {
        $root = storage_path('app/private');
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new RuntimeException('Cannot create the private export directory.');
        }
        $path = tempnam($root, 'mars-export-');
        $sheet = tempnam($root, 'mars-sheet-');
        if (! is_string($path) || ! is_string($sheet)) {
            if (is_string($path)) {
                unlink($path);
            }
            if (is_string($sheet)) {
                unlink($sheet);
            }
            throw new RuntimeException('Cannot create private spreadsheet files.');
        }

        try {
            $xml = new XMLWriter;
            if (! $xml->openUri($sheet)) {
                throw new RuntimeException('Cannot open the spreadsheet sheet.');
            }
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $xml->startElement('sheetData');
            $rowNumber = 1;
            $this->writeRow($xml, $headers, $rowNumber);
            foreach ($rows as $row) {
                $this->writeRow($xml, $row, ++$rowNumber);
            }
            $xml->endElement();
            $xml->endElement();
            $xml->endDocument();
            $xml->flush();
            unset($xml);

            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open the spreadsheet archive.');
            }
            $archive->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>
XML);
            $archive->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>
XML);
            $archive->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>
XML);
            $archive->addFromString('xl/workbook.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="MARS" sheetId="1" r:id="rId1"/></sheets></workbook>
XML);
            $archive->addFile($sheet, 'xl/worksheets/sheet1.xml');
            if (! $archive->close()) {
                throw new RuntimeException('Cannot write the spreadsheet archive.');
            }
        } catch (\Throwable $error) {
            unlink($path);
            throw $error;
        } finally {
            unlink($sheet);
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function writeRow(XMLWriter $xml, array $row, int $rowNumber): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        foreach (array_values($row) as $index => $value) {
            $address = '';
            for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
                $address = chr(65 + ($number - 1) % 26).$address;
            }
            $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '';
            $xml->startElement('c');
            $xml->writeAttribute('r', $address.$rowNumber);
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text(mb_substr($text, 0, 32767));
            $xml->endElement();
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();
    }
}
