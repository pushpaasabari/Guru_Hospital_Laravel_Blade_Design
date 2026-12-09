<?php

namespace Tests\Feature;

use App\Models\ChatAttachment;
use App\Models\ChatConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $nurse;
    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doctor = User::create([
            'name' => 'Dr. Anand Kumar',
            'email' => 'anand.chat@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse Priya',
            'email' => 'priya.chat@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);

        $this->auditor = User::create([
            'name' => 'Auditor Vikram',
            'email' => 'vikram.chat@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'auditor',
            'is_active' => true,
        ]);
    }

    public function test_direct_chat_deduplication_file_sharing_and_unread_badges(): void
    {
        Storage::fake('local');

        // Doctor starts direct chat with Nurse
        $resp1 = $this->actingAs($this->doctor)
            ->post(route('chat.direct'), ['recipient_id' => $this->nurse->id]);
        $conversation = ChatConversation::firstOrFail();
        $resp1->assertRedirect(route('chat.index', ['conversation' => $conversation->id]));

        // Nurse starting DM back reuses exact same conversation
        $resp2 = $this->actingAs($this->nurse)
            ->post(route('chat.direct'), ['recipient_id' => $this->doctor->id]);
        $resp2->assertRedirect(route('chat.index', ['conversation' => $conversation->id]));
        $this->assertSame(1, ChatConversation::count());

        // Doctor sends message + image + PDF attachments
        $pngFile = UploadedFile::fake()->image('scan-report.png', 120, 120);
        $pdfFile = UploadedFile::fake()->create('discharge-draft.pdf', 150, 'application/pdf');

        $sendResp = $this->actingAs($this->doctor)
            ->postJson(route('chat.messages.store', $conversation), [
                'body' => 'Please check the attached scan and PDF report.',
                'attachments' => [$pngFile, $pdfFile],
            ]);

        $sendResp->assertCreated()
            ->assertJsonPath('message.sender_id', $this->doctor->id)
            ->assertJsonCount(2, 'message.attachments');

        $attachments = ChatAttachment::orderBy('id')->get();
        $this->assertCount(2, $attachments);
        $this->assertTrue((bool) $attachments[0]->is_image);
        $this->assertFalse((bool) $attachments[1]->is_image);
        Storage::disk('local')->assertExists($attachments[0]->path);
        Storage::disk('local')->assertExists($attachments[1]->path);

        // Nurse sees unread count = 1 via polling API & shared Inertia props
        $this->actingAs($this->nurse)
            ->getJson(route('chat.unread-count'))
            ->assertOk()
            ->assertJson(['unread_count' => 1]);

        $this->actingAs($this->nurse)
            ->get(route('tasks.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.unread_chat_count', 1));

        // Nurse fetches incremental messages -> marks conversation read (unread becomes 0)
        $this->actingAs($this->nurse)
            ->getJson(route('chat.messages', ['conversation' => $conversation->id, 'after_id' => 0]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('unread_total', 0);

        $this->actingAs($this->nurse)
            ->getJson(route('chat.unread-count'))
            ->assertOk()
            ->assertJson(['unread_count' => 0]);

        // Participant downloads & previews attachments with nosniff header
        $this->actingAs($this->nurse)
            ->get(route('chat.attachments.download', $attachments[0]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->nurse)
            ->get(route('chat.attachments.download', ['attachment' => $attachments[1]->id, 'inline' => 1]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_group_chat_blocks_dangerous_uploads_and_non_participants(): void
    {
        Storage::fake('local');

        $this->actingAs($this->doctor)
            ->post(route('chat.group'), [
                'title' => 'OT Surgical Team',
                'participant_ids' => [$this->nurse->id],
            ])
            ->assertRedirect();

        $group = ChatConversation::where('type', 'group')->firstOrFail();

        // Dangerous file extensions / MIME types rejected
        foreach ([
            UploadedFile::fake()->create('exploit.php', 10, 'application/x-php'),
            UploadedFile::fake()->create('payload.html', 10, 'text/html'),
            UploadedFile::fake()->create('vector.svg', 10, 'image/svg+xml'),
        ] as $badFile) {
            $this->actingAs($this->doctor)
                ->postJson(route('chat.messages.store', $group), [
                    'body' => 'Trying unsafe upload',
                    'attachments' => [$badFile],
                ])
                ->assertUnprocessable();
        }

        $this->assertSame(0, ChatAttachment::count());

        // Valid upload inside group
        $txtFile = UploadedFile::fake()->create('notes.txt', 20, 'text/plain');
        $this->actingAs($this->doctor)
            ->postJson(route('chat.messages.store', $group), [
                'body' => 'Shift handover notes',
                'attachments' => [$txtFile],
            ])
            ->assertCreated();

        $attachment = ChatAttachment::firstOrFail();

        // Non-participant (Auditor) is strictly blocked (403)
        $this->actingAs($this->auditor)
            ->getJson(route('chat.messages', $group))
            ->assertForbidden();

        $this->actingAs($this->auditor)
            ->postJson(route('chat.messages.store', $group), ['body' => 'Intrusion'])
            ->assertForbidden();

        $this->actingAs($this->auditor)
            ->get(route('chat.attachments.download', $attachment))
            ->assertForbidden();
    }
}
