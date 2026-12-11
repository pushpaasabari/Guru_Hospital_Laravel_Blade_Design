<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\ProcedureTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProcedureTemplatesManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $doctor;
    protected User $nurse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Hospital Admin',
            'email' => 'admin@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'administrator',
            'is_active' => true,
        ]);

        $this->doctor = User::create([
            'name' => 'Dr. Karthik Rajan',
            'email' => 'doctor@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Staff Nurse Anitha',
            'email' => 'nurse@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);
    }

    public function test_non_admin_cannot_access_or_mutate_procedure_templates(): void
    {
        $template = ProcedureTemplate::firstOrFail();

        $this->actingAs($this->nurse)->get('/procedure-templates')->assertForbidden();
        $this->actingAs($this->doctor)->get('/procedure-templates')->assertForbidden();

        $payload = [
            'category' => 'General & Laparoscopic Surgery',
            'name' => 'Unauthorized Template',
            'procedure_name' => 'Unauthorized Surgery',
            'procedure_note' => 'Unauthorized note.',
        ];

        $this->actingAs($this->doctor)->post('/procedure-templates', $payload)->assertForbidden();
        $this->actingAs($this->nurse)->put("/procedure-templates/{$template->id}", $payload)->assertForbidden();
        $this->actingAs($this->doctor)->patch("/procedure-templates/{$template->id}/toggle")->assertForbidden();
        $this->actingAs($this->nurse)->delete("/procedure-templates/{$template->id}")->assertForbidden();
    }

    public function test_admin_can_view_seeded_procedure_templates_page(): void
    {
        $response = $this->actingAs($this->admin)->get('/procedure-templates');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ProcedureTemplates/Index')
            ->has('procedureTemplates', 40)
            ->has('categories')
            ->has('anesthesiaTypes')
        );

        foreach (ProcedureTemplate::all() as $template) {
            $this->assertNull($template->incision);
            $this->assertNull($template->findings);
            $this->assertNull($template->complications);
            $this->assertNull($template->specimen);
            $this->assertNull($template->drain);
            $this->assertNull($template->blood_loss_ml);
            $this->assertFalse(str_contains($template->procedure_note, "\n"));
        }
    }

    public function test_creating_procedure_template_leaves_operative_optional_fields_empty_by_default(): void
    {
        $this->actingAs($this->admin)
            ->post('/procedure-templates', [
                'category' => 'General & Laparoscopic Surgery',
                'name' => 'Blank Defaults Template',
                'procedure_name' => 'Diagnostic Laparoscopy',
                'procedure_note' => 'Under GA, pneumoperitoneum created cleanly and diagnostic laparoscopy completed.',
                'is_active' => true,
            ])
            ->assertRedirect('/procedure-templates');

        $saved = ProcedureTemplate::where('name', 'Blank Defaults Template')->firstOrFail();
        $this->assertNull($saved->incision);
        $this->assertNull($saved->findings);
        $this->assertNull($saved->complications);
        $this->assertNull($saved->specimen);
        $this->assertNull($saved->drain);
        $this->assertNull($saved->blood_loss_ml);
    }

    public function test_admin_can_add_update_toggle_and_delete_procedure_template_with_surgery_name(): void
    {
        // Create
        $createPayload = [
            'category' => 'General & Laparoscopic Surgery',
            'name' => 'Laparoscopic Ventral Hernia IPOM Plus',
            'procedure_name' => 'Laparoscopic Intraperitoneal Onlay Mesh Repair (IPOM Plus)',
            'procedure_done' => 'Laparoscopic IPOM Plus Ventral Hernia Repair',
            'incision' => '3 laparoscopic ports (10mm optical, two 5mm working)',
            'findings' => '3 x 3 cm umbilical fascial defect with omental content reduced cleanly',
            'complications' => 'Nil',
            'specimen' => 'Nil',
            'drain' => 'Nil',
            'anesthesia_type' => 'General Anesthesia (GA)',
            'has_stent' => false,
            'blood_loss_ml' => 45,
            'icd_code' => 'K42.9',
            'procedure_note' => "Under GA, pneumoperitoneum created via Palmer's point.\nAdhesiolysis done and hernial contents reduced.\nDefect closed intracorporeally and composite mesh fixed with tackers.",
            'sort_order' => 45,
            'is_active' => true,
        ];

        $this->actingAs($this->admin)
            ->post('/procedure-templates', $createPayload)
            ->assertRedirect('/procedure-templates');

        $created = ProcedureTemplate::where('name', 'Laparoscopic Ventral Hernia IPOM Plus')->first();
        $this->assertNotNull($created);
        $this->assertSame(
            'Laparoscopic Intraperitoneal Onlay Mesh Repair (IPOM Plus)',
            $created->procedure_name
        );

        // Update
        $this->actingAs($this->admin)
            ->put("/procedure-templates/{$created->id}", [
                'category' => 'General & Laparoscopic Surgery',
                'name' => 'Laparoscopic Umbilical IPOM Plus (Updated)',
                'procedure_name' => 'Laparoscopic Umbilical Hernia IPOM Plus Repair',
                'procedure_done' => 'Laparoscopic Umbilical Hernia Repair with Composite Mesh',
                'incision' => '10mm & two 5mm left lateral ports',
                'findings' => 'Umbilical defect closed; dual-layer mesh anchored',
                'complications' => 'Nil',
                'specimen' => 'Nil',
                'drain' => 'Nil',
                'anesthesia_type' => 'General Anesthesia (GA)',
                'has_stent' => false,
                'blood_loss_ml' => 30,
                'icd_code' => 'K42.9',
                'procedure_note' => 'Updated standard IPOM Plus operative note.',
                'sort_order' => 45,
                'is_active' => true,
            ])
            ->assertRedirect('/procedure-templates');

        $created->refresh();
        $this->assertSame('Laparoscopic Umbilical IPOM Plus (Updated)', $created->name);
        $this->assertSame('Laparoscopic Umbilical Hernia IPOM Plus Repair', $created->procedure_name);
        $this->assertSame(30, $created->blood_loss_ml);

        // Verify Stage 3 Surgery receives updated active template
        $admission = Admission::create([
            'patient_name' => 'Surgery Template Patient',
            'age' => '34',
            'sex' => 'Female',
            'address' => 'Dharmapuri',
            'uhid' => 'GH-TPL-01',
            'ip_no' => '2026/7701',
            'diagnosis' => 'Umbilical Hernia',
            'admission_at' => now(),
            'surgery_type' => Admission::WORKFLOW_SURGICAL,
            'status' => 'draft',
            'created_by' => $this->nurse->id,
        ]);

        $this->actingAs($this->nurse)
            ->get(route('admissions.surgery', $admission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admissions/Surgery')
                ->where('procedureTemplates', fn ($items) => collect($items)->contains(
                    fn ($item) => $item['id'] === $created->id
                        && $item['procedureName'] === 'Laparoscopic Umbilical Hernia IPOM Plus Repair'
                ))
            );

        // Toggle inactive removes from active cached Stage 3 templates
        $this->actingAs($this->admin)
            ->patch("/procedure-templates/{$created->id}/toggle")
            ->assertRedirect('/procedure-templates');
        $this->assertFalse($created->fresh()->is_active);

        $this->actingAs($this->nurse)
            ->get(route('admissions.surgery', $admission))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('procedureTemplates', fn ($items) => !collect($items)->contains(
                    fn ($item) => $item['id'] === $created->id
                ))
            );

        // Delete permanently
        $this->actingAs($this->admin)
            ->delete("/procedure-templates/{$created->id}")
            ->assertRedirect('/procedure-templates');
        $this->assertDatabaseMissing('procedure_templates', ['id' => $created->id]);
    }

    public function test_procedure_template_validates_required_and_unique_fields(): void
    {
        $existing = ProcedureTemplate::firstOrFail();

        $this->actingAs($this->admin)
            ->post('/procedure-templates', [
                'category' => '',
                'name' => $existing->name,
                'procedure_name' => '',
                'procedure_note' => '',
            ])
            ->assertSessionHasErrors(['category', 'name', 'procedure_name', 'procedure_note']);
    }
}
