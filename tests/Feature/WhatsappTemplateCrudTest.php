<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WhatsappTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsappTemplateCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Templates',
            'email' => 'admin.wtpl@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        $this->staff = User::create([
            'name' => 'MRD Staff Templates',
            'email' => 'staff.wtpl@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'mrd_staff',
            'is_active' => true,
        ]);
    }

    public function test_non_admin_cannot_access_or_mutate_whatsapp_templates(): void
    {
        $template = WhatsappTemplate::firstOrFail();

        $this->actingAs($this->staff)->get(route('whatsapp-templates.index'))->assertForbidden();

        $this->actingAs($this->staff)->post(route('whatsapp-templates.store'), [
            'name' => 'Blocked Create',
            'category' => 'custom',
            'body' => 'Hello {patient_name}',
        ])->assertForbidden();

        $this->actingAs($this->staff)->put(route('whatsapp-templates.update', $template), [
            'name' => 'Blocked Edit',
            'category' => 'custom',
            'body' => 'Updated body',
        ])->assertForbidden();

        $this->actingAs($this->staff)->patch(route('whatsapp-templates.toggle', $template))->assertForbidden();
        $this->actingAs($this->staff)->delete(route('whatsapp-templates.destroy', $template))->assertForbidden();
    }

    public function test_admin_can_crud_toggle_and_expose_active_templates_on_whatsapp_hub(): void
    {
        $initialCount = WhatsappTemplate::count();
        $this->assertGreaterThanOrEqual(8, $initialCount);
        $this->assertDatabaseHas('whatsapp_templates', ['slug' => 'tamil-festival-greetings', 'is_active' => true]);
        $this->assertDatabaseHas('whatsapp_templates', ['slug' => 'tamil-follow-up-reminder', 'is_active' => true]);

        // 1. View index page
        $this->actingAs($this->admin)
            ->get(route('whatsapp-templates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('WhatsappTemplates/Index')
                ->has('whatsappTemplates', $initialCount)
            );

        // 2. Create template
        $this->actingAs($this->admin)
            ->post(route('whatsapp-templates.store'), [
                'name' => 'Pongal Harvest Wishes',
                'category' => 'greeting',
                'description' => 'Annual harvest wishes for families',
                'body' => 'Happy Pongal *{patient_name}*! Warm regards from Guru Hospital & {doctor}.',
                'sort_order' => 10,
                'is_active' => true,
            ])
            ->assertRedirect(route('whatsapp-templates.index'))
            ->assertSessionHas('status');

        $created = WhatsappTemplate::where('name', 'Pongal Harvest Wishes')->firstOrFail();
        $this->assertSame('pongal-harvest-wishes', $created->slug);
        $this->assertTrue($created->is_active);

        // Duplicate name validation check
        $this->actingAs($this->admin)
            ->post(route('whatsapp-templates.store'), [
                'name' => 'Pongal Harvest Wishes',
                'category' => 'greeting',
                'body' => 'Duplicate test',
            ])
            ->assertSessionHasErrors('name');

        // 3. Active template appears on /whatsapp page props
        Http::fake([
            'http://127.0.0.1:3100/status' => Http::response([
                'ok' => true,
                'status' => 'disconnected',
                'qr_data_url' => null,
                'connected_user' => null,
            ], 200),
        ]);

        $this->actingAs($this->staff)
            ->get(route('whatsapp.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('whatsappTemplates', fn ($items) => collect($items)->contains('name', 'Pongal Harvest Wishes'))
            );

        // 4. Update template
        $this->actingAs($this->admin)
            ->put(route('whatsapp-templates.update', $created), [
                'name' => 'Thai Pongal Wishes 2026',
                'category' => 'greeting',
                'description' => 'Updated festival wishes',
                'body' => 'Happy Thai Pongal *{patient_name}*!',
                'sort_order' => 11,
                'is_active' => true,
            ])
            ->assertRedirect(route('whatsapp-templates.index'));

        $created->refresh();
        $this->assertSame('Thai Pongal Wishes 2026', $created->name);

        // 5. Toggle Inactive -> disappears from active /whatsapp list
        $this->actingAs($this->admin)
            ->patch(route('whatsapp-templates.toggle', $created))
            ->assertRedirect(route('whatsapp-templates.index'));

        $this->assertFalse($created->fresh()->is_active);

        $this->actingAs($this->staff)
            ->get(route('whatsapp.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('whatsappTemplates', fn ($items) => !collect($items)->contains('id', $created->id))
            );

        // 6. Delete template cleanly
        $this->actingAs($this->admin)
            ->delete(route('whatsapp-templates.destroy', $created))
            ->assertRedirect(route('whatsapp-templates.index'));

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $created->id]);
    }
}
