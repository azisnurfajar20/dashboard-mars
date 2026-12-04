<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class AdmissionApplicantSpreadsheet
{
    public const COLUMNS = [
        'full_name', 'program_id', 'admission_period_id', 'email', 'whatsapp', 'school_id', 'school_major',
        'graduation_year', 'domicile', 'province', 'lead_source_id', 'gender', 'birth_place', 'birth_date', 'address',
        'guardian_name', 'guardian_relation', 'guardian_whatsapp', 'guardian_occupation', 'desired_batch', 'notes',
    ];

    public function rows(UploadedFile $file): array
    {
        $rows = str_starts_with((string) file_get_contents($file->getPathname(), false, null, 0, 4), "PK\x03\x04")
            ? $this->excel($file->getPathname()) : $this->csv($file->getPathname());

        if ($rows === [] || count($rows) > 501) {
            $this->invalid('Masukkan header dan 1–500 baris data.');
        }

        $header = array_map(fn ($value) => trim((string) $value), array_shift($rows));
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        if (array_diff(['full_name', 'program_id', 'admission_period_id'], $header)
            || array_diff($header, self::COLUMNS) || count($header) !== count(array_unique($header))) {
            $this->invalid('Header wajib unik dan memuat full_name, program_id, admission_period_id.');
        }

        $result = [];
        foreach ($rows as $index => $row) {
            if (count($row) > count($header)) {
                $this->invalid('Kolom tambahan tanpa header pada baris '.($index + 2).'.');
            }
            if (implode('', $row) === '') {
                continue;
            }
            if (preg_match('//u', implode('', $row)) !== 1) {
                $this->invalid('Teks pada baris '.($index + 2).' harus berformat UTF-8.');
            }
            $result[$index + 2] = array_map(
                fn ($value) => $value === null || trim((string) $value) === '' ? null : trim((string) $value),
                array_combine($header, array_pad($row, count($header), null))
            );
        }

        if ($result === []) {
            $this->invalid('Tidak ada data untuk diimpor.');
        }

        return $result;
    }

    private function csv(string $path): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->invalid('File CSV tidak dapat dibaca.');
        }
        $rows = [];
        try {
            while (count($rows) < 502 && ($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $rows[] = $row;
            }
        } finally {
            fclose($stream);
        }

        return $rows;
    }

    private function excel(string $path): array
    {
        if (! class_exists(ZipArchive::class) || ! function_exists('simplexml_load_string')) {
            $this->invalid('Impor Excel memerlukan ekstensi PHP Zip dan SimpleXML. Gunakan CSV jika ekstensi belum tersedia.');
        }
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('File Excel tidak dapat dibuka.');
        }

        try {
            $shared = [];
            $strings = $this->xml($archive, 'xl/sharedStrings.xml');
            foreach ($strings?->si ?? [] as $item) {
                $shared[] = $this->displayText($item);
            }
            $sheet = $this->xml($archive, 'xl/worksheets/sheet1.xml');
            if (! $sheet) {
                $this->invalid('Gunakan lembar pertama pada file XLSX.');
            }

            $rows = [];
            foreach ($sheet->sheetData->row as $row) {
                if (count($rows) >= 502) {
                    break;
                }
                $values = [];
                foreach ($row->c as $cell) {
                    if (isset($cell->f)) {
                        $this->invalid('Gunakan nilai biasa tanpa rumus Excel.');
                    }
                    $coordinate = (string) $cell['r'];
                    if (! preg_match('/^([A-Z]{1,2})[1-9][0-9]*$/D', $coordinate, $match)) {
                        $this->invalid('Posisi sel Excel tidak didukung.');
                    }
                    $column = 0;
                    foreach (str_split($match[1]) as $letter) {
                        $column = $column * 26 + ord($letter) - 64;
                    }
                    if ($column > count(self::COLUMNS)) {
                        $this->invalid('Jumlah kolom Excel melampaui batas format impor.');
                    }
                    $value = (string) $cell->v;
                    $values[$column - 1] = match ((string) $cell['t']) {
                        's' => $shared[(int) $value] ?? '',
                        'inlineStr' => $this->displayText($cell->is),
                        default => $value,
                    };
                }
                $rows[] = $values === [] ? [] : array_replace(array_fill(0, max(array_keys($values)) + 1, null), $values);
            }

            return $rows;
        } finally {
            $archive->close();
        }
    }

    private function xml(ZipArchive $archive, string $file): ?SimpleXMLElement
    {
        $stat = $archive->statName($file);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > 4194304) {
            $this->invalid('Ukuran lembar Excel melebihi batas.');
        }
        $contents = $archive->getFromName($file);
        if (! is_string($contents) || stripos($contents, '<!DOCTYPE') !== false
            || ! ($xml = @simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET))) {
            $this->invalid('Struktur file Excel tidak valid.');
        }

        return $xml;
    }

    private function displayText(SimpleXMLElement $item): string
    {
        $text = (string) $item->t;
        foreach ($item->r as $part) {
            $text .= (string) $part->t;
        }

        return $text;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['spreadsheet' => $message]);
    }
}
