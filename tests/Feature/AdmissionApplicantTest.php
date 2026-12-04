<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AdmissionApplicantTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketing_can_convert_only_visible_leads_without_accessing_private_applications(): void
    {
        $this->withoutVite();
        $owner = $this->user('marketing_staff');
        $outsider = $this->user('marketing_staff');
        $staff = $this->user('admission_staff');
        [$period, $program] = $this->catalog();
        $lead = Lead::create(['full_name' => 'Calon Uji', 'admission_period_id' => $period, 'program_id' => $program]);
        $lead->forceFill(['assigned_user_id' => $owner->id])->save();
        $url = route('admission.applicants.convert', $lead);

        $this->actingAs($outsider)->post($url, ['program_id' => $program])->assertNotFound();
        $this->actingAs($owner)->post($url, ['program_id' => $program])->assertRedirect(route('leads.show', $lead));
        $record = Application::query()->sole();
        $this->assertSame('APP-00000001', $record->registration_number);
        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'applied', 'assigned_user_id' => $owner->id]);
        $this->patchJson(route('marketing.pipeline.stage', $lead), ['stage' => 'registered', 'registration_confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('stage');
        $this->assertDatabaseHas('lead_status_histories', ['lead_id' => $lead->id, 'from_status' => 'new_lead', 'to_status' => 'applied']);
        $this->postJson($url, ['program_id' => $program])->assertUnprocessable()->assertJsonValidationErrors('program_id');
        $this->get(route('admission.applicants.show', $record))->assertForbidden();
        $this->actingAs($staff)->get(route('admission.applicants.show', $record))->assertOk()->assertSee('Calon Uji');
        $this->get(route('admission.applicants.edit', $record))->assertOk()->assertSee('Calon Uji');
        $this->put(route('admission.applicants.update', $record), ['full_name' => 'Calon Uji Terkoreksi'])->assertRedirect();
        $this->assertSame('Calon Uji Terkoreksi', $lead->fresh()->full_name);
    }

    public function test_private_documents_and_complete_verification_use_the_program_requirements(): void
    {
        Storage::fake('local');
        $this->withoutVite()->actingAs($this->user('admission_staff'));
        [$period, $program] = $this->catalog();
        config(['admission-applicants.required_by_program.QA' => ['identity']]);
        $this->post(route('admission.applicants.store'), [
            'full_name' => 'Pendaftar Privat', 'admission_period_id' => $period, 'program_id' => $program,
        ])->assertRedirect();
        $record = Application::query()->sole();
        $this->patch(route('admission.applicants.review', $record), ['action' => 'verify'])->assertRedirect();
        $this->assertSame('incomplete_documents', $record->fresh()->status);
        $upload = route('admission.applicants.documents.store', $record);
        $this->post($upload, ['kind' => 'identity', 'document' => UploadedFile::fake()->image('test.png')])->assertRedirect();
        $file = $record->documents()->sole();
        Storage::disk('local')->assertExists($file->private_path);
        $this->get(route('admission.applicants.documents.download', [$record, $file]))->assertOk();
        $this->patch(route('admission.applicants.documents.verify', [$record, $file]), ['status' => 'verified'])->assertRedirect();
        $this->patch(route('admission.applicants.review', $record), ['action' => 'verify'])->assertRedirect();
        $this->assertSame('verified', $record->fresh()->status);
        $this->actingAs($this->user('marketing_staff'))
            ->get(route('admission.applicants.documents.download', [$record, $file]))->assertForbidden();
    }

    public function test_import_csv_and_xlsx_is_atomic_and_handles_duplicates(): void
    {
        $this->withoutVite()->actingAs($this->user('admission_staff'));
        [$period, $program] = $this->catalog();
        $header = "full_name,program_id,admission_period_id,email\n";
        $url = route('admission.applicants.import');
        $csv = UploadedFile::fake()->createWithContent('applicants.csv', $header."Peserta CSV,$program,$period,csv@example.test\n");
        $this->post($url, ['spreadsheet' => $csv])->assertRedirect()->assertSessionHasNoErrors();
        $bad = UploadedFile::fake()->createWithContent('applicants.csv', $header."Rollback,$program,$period,rollback@example.test\nDuplikat,$program,$period,csv@example.test\n");
        $this->post($url, ['spreadsheet' => $bad])->assertSessionHasErrors('spreadsheet');
        $this->assertDatabaseCount('applications', 1);
        $path = tempnam(sys_get_temp_dir(), 'mars-xlsx-');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                .'<row><c r="A1" t="inlineStr"><is><t>full_name</t></is></c><c r="B1" t="inlineStr"><is><t>program_id</t></is></c><c r="C1" t="inlineStr"><is><t>admission_period_id</t></is></c></row>'
                .'<row><c r="A2" t="inlineStr"><is><t>Peserta XLSX</t></is></c><c r="B2"><v>'.$program.'</v></c><c r="C2"><v>'.$period.'</v></c></row>'
                .'</sheetData></worksheet>');
            $zip->close();
            $this->post($url, ['spreadsheet' => new UploadedFile($path, 'applicants.xlsx', test: true)])
                ->assertRedirect()->assertSessionHasNoErrors();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->assertDatabaseCount('applications', 2);
        $this->get(route('admission.applicants.index'))->assertOk()->assertSee('Peserta XLSX')->assertSee('Peserta CSV');
        $export = $this->get(route('admission.applicants.export', ['format' => 'xlsx']))->assertDownload('mars-pendaftar.xlsx');
        $file = $export->baseResponse->getFile()->getPathname();
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($file, ZipArchive::RDONLY));
            $this->assertStringContainsString('Peserta XLSX', $zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function user(string $code): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', $code)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $code, 'name' => $code,
                'data_scope' => in_array($code, ['super_admin', 'admission_staff'], true) ? 'all' : 'own']);
        $user->roles()->attach($role);

        return $user;
    }

    private function catalog(): array
    {
        return [
            DB::table('admission_periods')->insertGetId(['code' => 'QA-PERIOD', 'name' => 'Periode QA', 'year' => 2026,
                'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_active' => true]),
            DB::table('programs')->insertGetId(['code' => 'QA', 'name' => 'Program QA', 'is_active' => true]),
        ];
    }
}
