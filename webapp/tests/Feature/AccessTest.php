<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_registry_page_needs_a_login(): void
    {
        $p = $this->patient($this->hospital());
        foreach (['dashboard', 'patients', "patients/{$p->registry_code}", 'patients/new', "patients/{$p->registry_code}/edit", "patients/{$p->registry_code}/files/1", 'import', 'export', 'users', 'hospitals', 'audit', 'account'] as $url) {
            $this->get("/$url")->assertRedirect('/login');
        }
        $this->post('/export', [])->assertRedirect('/login');
        $this->get('/')->assertOk();
    }

    public function test_a_clinician_cannot_reach_another_hospitals_patient_by_any_route(): void
    {
        $other = $this->patient($this->hospital('BBB'), ['name' => 'Hidden Person']);
        $psa = $other->psaResults()->create(['happened_on' => '2024-02-01', 'value' => 5]);
        $own = $this->patient($this->hospital('AAA'));
        $this->actingAs($this->user('clinician', $this->hospital('AAA')));
        $url = "/patients/{$other->registry_code}";

        $this->get($url)->assertNotFound();
        $this->get("$url/edit")->assertNotFound();
        $this->put($url, $this->form())->assertNotFound();
        $this->post("$url/psa", ['happened_on' => '2024-03-01', 'value' => 1])->assertNotFound();
        $this->put("$url/psa/{$psa->id}", ['happened_on' => '2024-03-01', 'value' => 1])->assertNotFound();
        $this->post("$url/files")->assertNotFound();
        $this->get('/patients')->assertDontSee('Hidden Person')->assertSee($own->name);
        $this->get('/patients?q=Hidden')->assertDontSee($other->registry_code);
        $this->get("/patients?hospital_id={$other->hospital_id}")->assertDontSee('Hidden Person');
        // A record id of another patient does not work through one's own patient either.
        $this->delete("/patients/{$own->registry_code}/psa/{$psa->id}")->assertNotFound();
        $this->assertSame(5.0, $psa->refresh()->value);
    }

    public function test_a_clinician_cannot_choose_another_hospital_or_use_admin_pages(): void
    {
        $a = $this->hospital('AAA');
        $b = $this->hospital('BBB');
        $this->actingAs($user = $this->user('clinician', $a));
        $this->post('/patients', $this->form(['hospital_id' => $b->id]))->assertRedirect();
        $this->assertDatabaseHas('patients', ['name' => 'New Person', 'hospital_id' => $a->id]);
        $p = $this->patient($a);
        $this->put("/patients/{$p->registry_code}", $this->form(['hospital_id' => $b->id]));
        $this->assertSame($a->id, $p->refresh()->hospital_id);

        foreach (['users', 'users/create', "users/{$user->id}/edit", 'hospitals', 'audit'] as $url) {
            $this->get("/$url")->assertForbidden();
        }
        $this->put("/users/{$user->id}", ['role' => 'admin'])->assertForbidden();
        $this->delete("/patients/{$p->registry_code}")->assertForbidden();
    }

    public function test_researchers_see_only_consented_patients_without_identity(): void
    {
        $h = $this->hospital();
        $ok = $this->patient($h, ['name' => 'Budi Rahasia', 'nik' => '0012345678901234', 'address' => 'Jalan Rahasia 1', 'medical_record_number' => 'SECRET77']);
        $ok->followUps()->create(['happened_on' => '2024-05-03', 'subjective' => 'Private words']);
        $no = $this->patient($h, ['consent_status' => 'withdrawn']);
        $this->actingAs($this->user('researcher'));

        $page = $this->get("/patients/{$ok->registry_code}")->assertOk();
        foreach (['Budi', 'Rahasia', 'SECRET77', '1234', '0800-555', '1950', 'Private words', 'May 2024', '2024-05-03'] as $secret) {
            $page->assertDontSee($secret);
        }
        $this->get("/patients/{$no->registry_code}")->assertNotFound();
        $this->get('/patients')->assertSee($ok->registry_code)->assertDontSee('Budi')->assertDontSee($no->registry_code);
        $this->get('/patients?q=Budi')->assertDontSee($ok->registry_code); // search must not confirm a name
        $this->get('/patients?q=SECRET77')->assertDontSee($ok->registry_code);
        $this->get('/dashboard')->assertOk()->assertDontSee('Budi');
        $this->get("/patients/{$ok->registry_code}/edit")->assertForbidden();
        $this->get('/patients/new')->assertForbidden();
        $this->post("/patients/{$ok->registry_code}/psa", [])->assertForbidden();
        $this->get('/import')->assertForbidden();
        $this->post('/export', ['kind' => 'identified', 'purpose' => 'I would like the names'])->assertSessionHasErrors('kind');
    }

    public function test_identifiers_are_encrypted_in_the_database(): void
    {
        $p = $this->patient($this->hospital(), ['nik' => '0012345678901234', 'address' => 'Jalan Rahasia 1']);
        $row = (array) DB::table('patients')->find($p->id);
        $this->assertStringNotContainsString('0012345678901234', json_encode($row));
        $this->assertStringNotContainsString('Rahasia', json_encode($row));
        $this->assertSame('0012345678901234', $p->refresh()->nik);
    }

    public function test_files_are_private_and_checked(): void
    {
        Storage::fake('local');
        $a = $this->hospital('AAA');
        $p = $this->patient($a);
        $this->actingAs($this->user('clinician', $a));
        $url = "/patients/{$p->registry_code}/files";
        $this->post($url, ['category' => 'lab', 'happened_on' => '2024-02-01', 'file' => $this->realFile('hasil lab.jpg', UploadedFile::fake()->image('a.jpg')->getContent())])->assertSessionHasNoErrors();
        $file = $p->attachments()->first();
        $this->assertStringNotContainsString('hasil', $file->path);
        $this->get("$url/{$file->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // The content decides, not the name.
        $this->post($url, ['category' => 'lab', 'happened_on' => '2024-02-01', 'file' => $this->realFile('x.jpg', '<?php echo 1;')])->assertSessionHasErrorsIn('file', ['file']);
        $this->post($url, ['category' => 'lab', 'happened_on' => '2024-02-01', 'file' => $this->realFile('x.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')])->assertSessionHasErrorsIn('file', ['file']);

        $this->as($this->user('clinician', $this->hospital('BBB')))->get("$url/{$file->id}")->assertNotFound();
        $this->as($this->user('researcher'))->get("$url/{$file->id}")->assertForbidden();
    }

    public function test_the_audit_log_names_fields_but_not_values(): void
    {
        $h = $this->hospital();
        $p = $this->patient($h);
        $this->actingAs($this->user('clinician', $h));
        $this->get("/patients/{$p->registry_code}");
        $this->put("/patients/{$p->registry_code}", $this->form(['name' => 'Changed Name', 'nik' => '0099999999999999']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'viewed', 'patient_id' => $p->id]);
        $log = AuditLog::where(['action' => 'updated', 'subject' => "Patient #{$p->id}"])->firstOrFail();
        $this->assertStringContainsString('nik', $log->detail);
        $this->assertStringNotContainsString('Changed Name', AuditLog::all()->toJson());
        $this->assertStringNotContainsString('0099999999999999', AuditLog::all()->toJson());
    }

    public function test_deleted_patients_can_be_restored_by_an_admin(): void
    {
        $p = $this->patient($this->hospital());
        $this->actingAs($this->user('admin'));
        $this->delete("/patients/{$p->registry_code}")->assertRedirect('/patients');
        $this->get("/patients/{$p->registry_code}")->assertNotFound();
        $this->get('/patients?show=deleted')->assertSee($p->name);
        $this->post("/patients/{$p->registry_code}/restore")->assertRedirect();
        $this->get("/patients/{$p->registry_code}")->assertOk();
    }
}
