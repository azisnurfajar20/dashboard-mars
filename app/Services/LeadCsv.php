<?php

namespace App\Services;

use App\Http\Requests\SaveLeadRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadCsv
{
    public const FIELDS = [
        'full_name', 'admission_period_id', 'whatsapp', 'email', 'school_id', 'school_major',
        'graduation_year', 'domicile', 'province', 'program_id', 'lead_source_id',
        'priority', 'marketing_notes', 'do_not_contact',
    ];

    private const MAX_ROWS = 500;

    public function __construct(private LeadWorkflow $workflow) {}

    public function import(User $actor, UploadedFile $file): int
    {
        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'Berkas CSV tidak dapat dibaca.']);
        }

        try {
            $rows = $this->read($stream);
        } finally {
            fclose($stream);
        }

        return DB::transaction(function () use ($actor, $rows): int {
            foreach ($rows as $number => $fields) {
                try {
                    $this->workflow->create($actor, $fields);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['file' => 'Baris '.$number.': '.$exception->validator->errors()->first()]);
                }
            }

            return count($rows);
        }, 3);
    }

    public function download(?Builder $leads = null): StreamedResponse
    {
        return response()->streamDownload(function () use ($leads): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $leads ? [...self::FIELDS, 'status', 'assigned_user_id', 'last_contact_at', 'next_follow_up_at'] : self::FIELDS, escape: '');
            if ($leads !== null) {
                foreach ($leads->cursor() as $lead) {
                    $values = [];
                    foreach (self::FIELDS as $field) {
                        $values[] = $field === 'do_not_contact' ? (int) ($lead->do_not_contact_at !== null) : $this->spreadsheetSafe($lead->{$field});
                    }
                    array_push($values, $lead->status, $lead->assigned_user_id, $lead->last_contact_at, $lead->next_follow_up_at);
                    fputcsv($stream, $values, escape: '');
                }
            }
            fclose($stream);
        }, $leads ? 'mars-leads.csv' : 'mars-template-impor-leads.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function read($stream): array
    {
        $header = fgetcsv($stream, escape: '');
        if ($header === false) {
            throw ValidationException::withMessages(['file' => 'Berkas CSV kosong.']);
        }

        $header = array_map(fn ($field) => trim((string) $field), $header);
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        if (array_diff(['full_name', 'admission_period_id'], $header) ||
            array_diff($header, self::FIELDS) || count($header) !== count(array_unique($header))) {
            throw ValidationException::withMessages(['file' => 'Kolom CSV tidak sesuai. Gunakan template impor.']);
        }

        $number = 1;
        $rows = [];
        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $number++;
            if ($values === [null]) {
                continue;
            }
            if (count($values) !== count($header)) {
                throw ValidationException::withMessages(['file' => 'Baris '.$number.' memiliki jumlah kolom yang tidak sesuai.']);
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAX_ROWS.' lead per impor.']);
            }

            $fields = array_map(fn ($value) => trim((string) $value), array_combine($header, $values));
            $fields = array_filter($fields, fn (string $value) => $value !== '');
            foreach ($fields as $value) {
                if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                    throw ValidationException::withMessages(['file' => 'Baris '.$number.' harus menggunakan teks UTF-8 yang valid.']);
                }
            }
            $validator = Validator::make($fields, SaveLeadRequest::leadRules());
            if ($validator->fails()) {
                throw ValidationException::withMessages(['file' => 'Baris '.$number.': '.$validator->errors()->first()]);
            }
            $rows[$number] = $validator->validated();
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'CSV belum berisi data lead.']);
        }

        return $rows;
    }

    private function spreadsheetSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
