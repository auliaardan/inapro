<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Support\PatientExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class RecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_patient_works_out_grade_and_risk(): void
    {
        $this->actingAs($this->user('clinician', $this->hospital()));
        $this->post('/patients', $this->form(['diagnosed_on' => '2024-02-01', 'psa' => '25.5', 'gleason_primary' => 4, 'gleason_secondary' => 3, 'ct' => 'T2a', 'cn' => 'N0', 'cm' => 'M0', 'risk_group' => 'low']))->assertSessionHasNoErrors();
        $p = Patient::firstOrFail();
        $this->assertSame([3, 'high'], [$p->diagnosis->isup, $p->diagnosis->risk_group]);
        $this->assertMatchesRegularExpression('/^INA-\d{5}$/', $p->registry_code);
        $this->get("/patients/{$p->registry_code}")->assertOk()->assertSee('4+3=7');
        $this->get("/patients/{$p->registry_code}/edit")->assertOk();
    }

    public function test_impossible_values_are_rejected(): void
    {
        $this->actingAs($this->user('clinician', $this->hospital()));
        $cases = ['date_of_birth' => now()->addDay()->toDateString(), 'nik' => '123', 'psa' => -1, 'gleason_primary' => 2, 'ct' => 'T9', 'diagnosed_on' => '1950-01-01', 'died_on' => '2024-01-01'];
        foreach ($cases as $field => $value) {
            $this->post('/patients', $this->form([$field => $value]))->assertSessionHasErrors($field);
        }
        $this->post('/patients', $this->form(['cores_taken' => 10, 'cores_positive' => 11]))->assertSessionHasErrors('cores_positive');
        $this->post('/patients', $this->form(['vital_status' => 'deceased']))->assertSessionHasErrors('died_on');
        $this->assertSame(0, Patient::count());
    }

    public function test_the_same_nik_or_record_number_is_not_added_twice(): void
    {
        $a = $this->hospital('AAA');
        $this->patient($this->hospital('BBB'), ['nik' => '0012345678901234', 'medical_record_number' => 'SAME']);
        $this->actingAs($this->user('clinician', $a));
        $this->post('/patients', $this->form(['nik' => '0012345678901234']))->assertSessionHasErrors('nik');
        $this->post('/patients', $this->form(['medical_record_number' => 'SAME']))->assertSessionHasNoErrors(); // numbers are per hospital
        $this->post('/patients', $this->form(['medical_record_number' => 'SAME']))->assertSessionHasErrors('medical_record_number');
    }

    public function test_each_record_type_can_be_added_edited_and_deleted(): void
    {
        $h = $this->hospital();
        $p = $this->patient($h);
        $doctor = $h->doctors()->create(['name' => 'Dr A', 'specialty' => 'Urology']);
        $foreign = $this->hospital('BBB')->doctors()->create(['name' => 'Dr B', 'specialty' => 'Urology']);
        $this->actingAs($this->user('clinician', $h));
        $base = "/patients/{$p->registry_code}";
        $cases = [
            'psa' => ['psaResults', ['value' => '0.05']],
            'treatment' => ['treatments', ['type' => 'radical_prostatectomy', 'margin' => 'negative', 'doctor_id' => $doctor->id]],
            'imaging' => ['imagings', ['modality' => 'psma_pet', 'result' => 'negative']],
            'follow-up' => ['followUps', ['disease_status' => 'no_evidence', 'ipss' => 8, 'plan' => '<script>alert(1)</script>']],
        ];
        foreach ($cases as $type => [$relation, $data]) {
            $this->get("$base/$type/new")->assertOk();
            $this->post("$base/$type", $data + ['happened_on' => '2024-03-01'])->assertSessionHasNoErrors();
            $id = $p->$relation()->firstOrFail()->id;
            $this->get("$base/$type/$id")->assertOk();
            $this->put("$base/$type/$id", $data + ['happened_on' => '2024-03-02'])->assertSessionHasNoErrors();
            $this->assertSame('2024-03-02', $p->$relation()->first()->happened_on->toDateString());
        }
        $this->get($base)->assertOk()->assertSee('Radical prostatectomy')->assertDontSee('<script>alert(1)', false);
        $this->post("$base/treatment", ['type' => 'adt', 'happened_on' => '2024-03-01', 'doctor_id' => $foreign->id])->assertSessionHasErrors('doctor_id');
        $this->post("$base/follow-up", ['happened_on' => '2024-03-01', 'ipss' => 36])->assertSessionHasErrors('ipss');
        foreach ($cases as $type => [$relation]) {
            $this->delete("$base/$type/{$p->$relation()->first()->id}")->assertRedirect();
            $this->assertSame(0, $p->$relation()->count());
        }
    }

    public function test_dashboard_and_filters_render_with_and_without_data(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get('/dashboard')->assertOk()->assertSee('No patients here yet');
        $h = $this->hospital();
        foreach (range(1, 6) as $i) {
            $this->patient($h, [], ['diagnosed_on' => now()->subMonths(20)->toDateString()])->psaResults()->create(['happened_on' => now()->subMonths($i > 3 ? 14 : 1), 'value' => 1]);
        }
        $gap = $this->patient($h, [], ['psa' => null, 'diagnosed_on' => null]);
        $this->get('/dashboard')->assertOk()->assertSee('Overall survival');
        foreach (['overdue' => 3, 'incomplete' => 7, 'deleted' => 0] as $show => $n) {
            $this->assertCount($n, $this->get("/patients?show=$show")->assertOk()->viewData('patients')->items(), $show);
        }
        $this->assertSame([$gap->id], collect($this->get('/patients?risk=none')->viewData('patients')->items())->pluck('id')->all());
        $this->get('/patients?q=100%25_!')->assertOk();
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('patients.csv', $content);
    }

    public function test_import_previews_first_then_saves_only_valid_rows(): void
    {
        $h = $this->hospital();
        $this->patient($h, ['medical_record_number' => 'OLD', 'name' => 'Same Name', 'date_of_birth' => '1950-02-03']);
        $this->actingAs($this->user('clinician', $h));
        $csv = "\xEF\xBB\xBFmedical_record_number;name;date_of_birth;nik;diagnosed_on;psa;gleason_primary;gleason_secondary;ct;treatment_type;treatment_on\n"
            ."R1;Good One;21/03/1955;0012345678901234;05/02/2024;12,5;4;4;T2a;ebrt;01/04/2024\n"
            ."R2;Same Name;1950-02-03;;;;;;;;\n"
            ."R1;Repeated In File;1950-01-01;;;;;;;;\n"
            ."OLD;Already There;1950-01-01;;;;;;;;\n"
            ."R3;Bad Date;31/02/1950;;;;;;;;\n"
            ."R4;Bad Stage;1950-01-01;;;;;;T7;;\n";
        $page = $this->post('/import', ['file' => $this->csv($csv)])->assertOk()->assertSee('2 of 6 rows are ready');
        $page->assertSee('Same medical record number as row 2')->assertSee('added as a separate patient');
        $this->assertSame(1, Patient::count(), 'the preview must not save');

        $this->post('/import/confirm')->assertRedirect('/patients');
        $this->assertSame(3, Patient::count());
        $p = Patient::where('medical_record_number', 'R1')->firstOrFail();
        $this->assertSame(['Good One', '1955-03-21', '2024-02-05', 12.5, 'high'], [$p->name, $p->date_of_birth->toDateString(), $p->diagnosis->diagnosed_on->toDateString(), $p->diagnosis->psa, $p->diagnosis->risk_group]);
        $this->assertSame('ebrt', $p->treatments->first()->type);
        $this->assertSame(2, Patient::where('name', 'Same Name')->count(), 'same name must never be merged');

        $this->post('/import/confirm')->assertSessionHasErrors('file'); // cannot be replayed
        $this->assertSame(3, Patient::count());
    }

    public function test_import_rejects_unknown_columns_and_unreadable_files(): void
    {
        $this->actingAs($this->user('clinician', $this->hospital()));
        $this->post('/import', ['file' => $this->csv("medical_record_number,name,date_of_birth,psaa\n1,A,1950-01-01,5\n")])->assertSessionHasErrors('file');
        $this->post('/import', ['file' => $this->csv("name\nA\n")])->assertSessionHasErrors('file');
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('x.xlsx', 'not a zip')])->assertSessionHasErrors('file');
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('x.php', '<?php')])->assertSessionHasErrors('file');
    }

    public function test_the_template_itself_imports_and_numeric_nik_is_refused(): void
    {
        $this->actingAs($this->user('clinician', $this->hospital()));
        $template = $this->get('/import/template')->assertOk()->streamedContent() ?: '';
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('t.xlsx', $template)])->assertOk()->assertSee('1 of 1 rows are ready');

        $path = tempnam(sys_get_temp_dir(), 't');
        PatientExport::xlsx($path, ['Patients' => [['medical_record_number', 'name', 'date_of_birth', 'nik'], [55, 'Numeric', '1950-01-01', 3171234567890120]]]);
        $this->post('/import', ['file' => new UploadedFile($path, 'n.xlsx', null, null, true)])->assertOk()->assertSee('stored as a number')->assertSee('0 of 1');
    }

    private function sheets(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $out = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $out[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $out;
    }

    public function test_deidentified_export_has_no_identity_and_no_exact_dates(): void
    {
        $h = $this->hospital();
        $p = $this->patient($h, ['name' => 'Budi Rahasia', 'nik' => '0012345678901234']);
        $p->treatments()->create(['type' => 'adt', 'happened_on' => '2024-01-20', 'details' => 'Private words']);
        $this->patient($h, ['consent_status' => 'pending']);
        foreach (['researcher', 'admin', 'clinician'] as $role) {
            $this->as($this->user($role, $h));
            $sheets = $this->sheets($this->post('/export', ['kind' => 'deidentified', 'purpose' => 'Testing the export'])->assertOk()->streamedContent());
            $text = json_encode($sheets);
            foreach (['Budi', 'Rahasia', '0012345678901234', 'MRN', '2024-01', '1950', '0800-555', 'Private'] as $secret) {
                $this->assertStringNotContainsString($secret, $text);
            }
            $this->assertCount(2, $sheets['Patients'], 'header plus the one consented patient');
            $this->assertSame(10, $sheets['Treatments'][1][1]);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'exported', 'detail' => 'deidentified, patients: 1. Purpose: Testing the export']);
    }

    public function test_identified_export_stays_inside_the_hospital_and_never_writes_formulas(): void
    {
        $a = $this->hospital('AAA');
        $this->patient($a, ['name' => '=HYPERLINK("http://x")']);
        $this->patient($b = $this->hospital('BBB'), ['name' => 'Other Hospital']);
        $this->actingAs($this->user('clinician', $a));
        $content = $this->post('/export', ['kind' => 'identified', 'purpose' => 'Data quality check', 'hospital_id' => ''])->assertOk()->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $content);
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('HYPERLINK', $xml.$zip->getFromName('xl/sharedStrings.xml'));
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringNotContainsString('Other Hospital', $xml);
        $this->assertCount(1, $this->sheets($this->post('/export', ['kind' => 'identified', 'purpose' => 'Data quality check', 'hospital_id' => $b->id])->streamedContent())['Patients']);
        $this->post('/export', ['kind' => 'identified', 'purpose' => ''])->assertSessionHasErrors('purpose');
    }
}
