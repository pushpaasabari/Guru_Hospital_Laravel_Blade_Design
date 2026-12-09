<?php

namespace Tests\Feature;

use App\Models\PersonalTask;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doctor = User::create([
            'name' => 'Dr. Suresh MS',
            'email' => 'suresh.tasks@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'doctor',
            'is_active' => true,
        ]);

        $this->nurse = User::create([
            'name' => 'Nurse Divya',
            'email' => 'divya.tasks@guruhospital.local',
            'password' => bcrypt('Secret123!'),
            'role' => 'nursing_staff',
            'is_active' => true,
        ]);
    }

    public function test_user_can_create_filter_update_toggle_and_delete_personal_tasks(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();
        $tomorrow = Carbon::tomorrow()->toDateString();

        $this->actingAs($this->doctor)
            ->post(route('tasks.store'), [
                'title' => 'Review ICU discharge summary',
                'description' => 'Check final investigation table',
                'category' => 'Clinical',
                'priority' => 'urgent',
                'status' => 'todo',
                'due_date' => $yesterday,
                'due_time' => '10:30',
            ])
            ->assertRedirect();

        $this->actingAs($this->doctor)
            ->post(route('tasks.store'), [
                'title' => 'Prepare OT schedule notes',
                'category' => 'Follow-up',
                'priority' => 'medium',
                'status' => 'in_progress',
                'due_date' => $tomorrow,
            ])
            ->assertRedirect();

        $this->actingAs($this->doctor)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->where('counts.total', 2)
                ->where('counts.todo', 1)
                ->where('counts.in_progress', 1)
                ->where('counts.overdue', 1)
                ->has('tasks', 2)
            );

        // Filter overdue only
        $this->actingAs($this->doctor)
            ->get(route('tasks.index', ['status' => 'overdue']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('tasks', 1)
                ->where('tasks.0.title', 'Review ICU discharge summary')
            );

        $task = PersonalTask::where('user_id', $this->doctor->id)
            ->where('title', 'Review ICU discharge summary')
            ->firstOrFail();

        // Update task
        $this->actingAs($this->doctor)
            ->put(route('tasks.update', $task), [
                'title' => 'Review ICU discharge summary (Updated)',
                'description' => 'Verified labs',
                'category' => 'Administration',
                'priority' => 'high',
                'status' => 'in_progress',
                'due_date' => $tomorrow,
                'due_time' => '15:00',
            ])
            ->assertRedirect();

        $task->refresh();
        $this->assertSame('Review ICU discharge summary (Updated)', $task->title);
        $this->assertSame('Administration', $task->category);

        // Mark done sets completed_at, moving back clears it
        $this->actingAs($this->doctor)
            ->patch(route('tasks.status', $task), ['status' => 'done'])
            ->assertRedirect();
        $this->assertNotNull($task->fresh()->completed_at);

        $this->actingAs($this->doctor)
            ->patch(route('tasks.status', $task), ['status' => 'todo'])
            ->assertRedirect();
        $this->assertNull($task->fresh()->completed_at);

        // Delete
        $this->actingAs($this->doctor)
            ->delete(route('tasks.destroy', $task))
            ->assertRedirect();
        $this->assertDatabaseMissing('personal_tasks', ['id' => $task->id]);
    }

    public function test_users_cannot_view_or_modify_another_users_personal_tasks(): void
    {
        $nurseTask = PersonalTask::create([
            'user_id' => $this->nurse->id,
            'title' => 'Private ward checklist',
            'category' => 'Personal',
            'priority' => 'medium',
            'status' => 'todo',
        ]);

        // Doctor's index stays completely isolated
        $this->actingAs($this->doctor)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 0)
                ->has('tasks', 0)
            );

        $this->actingAs($this->doctor)
            ->put(route('tasks.update', $nurseTask), [
                'title' => 'Hijack',
                'priority' => 'high',
            ])
            ->assertForbidden();

        $this->actingAs($this->doctor)
            ->patch(route('tasks.status', $nurseTask), ['status' => 'done'])
            ->assertForbidden();

        $this->actingAs($this->doctor)
            ->delete(route('tasks.destroy', $nurseTask))
            ->assertForbidden();

        $this->assertDatabaseHas('personal_tasks', ['id' => $nurseTask->id, 'title' => 'Private ward checklist']);
    }
}
