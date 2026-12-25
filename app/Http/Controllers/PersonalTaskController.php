<?php

namespace App\Http\Controllers;

use App\Models\PersonalTask;
use App\Support\SecurityInputSanitizer;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersonalTaskController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = Carbon::today()->toDateString();

        $statusFilter = trim((string) $request->query('status', 'all'));
        if (!in_array($statusFilter, ['all', 'todo', 'in_progress', 'done', 'overdue'], true)) {
            $statusFilter = 'all';
        }

        $priorityFilter = trim((string) $request->query('priority', 'all'));
        if ($priorityFilter !== 'all' && !in_array($priorityFilter, PersonalTask::PRIORITIES, true)) {
            $priorityFilter = 'all';
        }

        $categoryFilter = trim((string) $request->query('category', 'all'));
        $search = trim((string) $request->query('search', ''));

        $allUserTasks = PersonalTask::query()
            ->where('user_id', $user->id)
            ->get();

        $counts = [
            'total' => $allUserTasks->count(),
            'todo' => $allUserTasks->where('status', 'todo')->count(),
            'in_progress' => $allUserTasks->where('status', 'in_progress')->count(),
            'done' => $allUserTasks->where('status', 'done')->count(),
            'overdue' => $allUserTasks->filter(fn (PersonalTask $t) => $t->status !== 'done'
                && $t->due_date !== null
                && $t->due_date->toDateString() < $today)->count(),
            'due_today' => $allUserTasks->filter(fn (PersonalTask $t) => $t->status !== 'done'
                && $t->due_date !== null
                && $t->due_date->toDateString() === $today)->count(),
        ];

        $categories = $allUserTasks
            ->pluck('category')
            ->merge(PersonalTask::CATEGORIES)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $tasks = PersonalTask::query()
            ->where('user_id', $user->id)
            ->when($statusFilter === 'overdue', function ($q) use ($today) {
                $q->where('status', '!=', 'done')
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $today);
            })
            ->when(in_array($statusFilter, PersonalTask::STATUSES, true), function ($q) use ($statusFilter) {
                $q->where('status', $statusFilter);
            })
            ->when($priorityFilter !== 'all', fn ($q) => $q->where('priority', $priorityFilter))
            ->when($categoryFilter !== 'all' && $categoryFilter !== '', fn ($q) => $q->where('category', $categoryFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('category', 'like', $like);
                });
            })
            ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END ASC")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date', 'asc')
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END ASC")
            ->orderByDesc('id')
            ->get()
            ->map(function (PersonalTask $task) use ($today) {
                $dueDate = $task->due_date?->toDateString();

                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'description' => $task->description,
                    'category' => $task->category,
                    'priority' => $task->priority,
                    'status' => $task->status,
                    'due_date' => $dueDate,
                    'due_time' => $task->due_time,
                    'is_overdue' => $task->status !== 'done' && $dueDate !== null && $dueDate < $today,
                    'is_due_today' => $task->status !== 'done' && $dueDate !== null && $dueDate === $today,
                    'completed_at' => $task->completed_at?->toIso8601String(),
                    'created_at' => $task->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'counts' => $counts,
            'filters' => [
                'status' => $statusFilter,
                'priority' => $priorityFilter,
                'category' => $categoryFilter,
                'search' => $search,
            ],
            'categories' => $categories,
            'priorities' => PersonalTask::PRIORITIES,
            'statuses' => PersonalTask::STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateTaskPayload($request);
        $status = $validated['status'] ?? 'todo';

        PersonalTask::create([
            'user_id' => $request->user()->id,
            'title' => SecurityInputSanitizer::cleanText($validated['title'], 200),
            'description' => SecurityInputSanitizer::cleanNullableMultilineText($validated['description'] ?? null, 2000),
            'category' => SecurityInputSanitizer::cleanText($validated['category'] ?? 'General', 60) ?: 'General',
            'priority' => $validated['priority'],
            'status' => $status,
            'due_date' => $validated['due_date'] ?? null,
            'due_time' => $this->normalizeTime($validated['due_time'] ?? null),
            'completed_at' => $status === 'done' ? now() : null,
        ]);

        return back()->with('status', 'Personal task added.');
    }

    public function update(Request $request, PersonalTask $personalTask): RedirectResponse
    {
        abort_unless((int) $personalTask->user_id === (int) $request->user()->id, 403, 'You can only manage your own personal tasks.');

        $validated = $this->validateTaskPayload($request);
        $status = $validated['status'] ?? $personalTask->status;

        $personalTask->update([
            'title' => SecurityInputSanitizer::cleanText($validated['title'], 200),
            'description' => SecurityInputSanitizer::cleanNullableMultilineText($validated['description'] ?? null, 2000),
            'category' => SecurityInputSanitizer::cleanText($validated['category'] ?? 'General', 60) ?: 'General',
            'priority' => $validated['priority'],
            'status' => $status,
            'due_date' => $validated['due_date'] ?? null,
            'due_time' => $this->normalizeTime($validated['due_time'] ?? null),
            'completed_at' => $status === 'done' ? ($personalTask->completed_at ?? now()) : null,
        ]);

        return back()->with('status', 'Task updated.');
    }

    public function toggleStatus(Request $request, PersonalTask $personalTask): RedirectResponse
    {
        abort_unless((int) $personalTask->user_id === (int) $request->user()->id, 403, 'You can only update your own personal tasks.');

        $validated = $request->validate([
            'status' => ['required', Rule::in(PersonalTask::STATUSES)],
        ]);

        $nextStatus = $validated['status'];
        $personalTask->update([
            'status' => $nextStatus,
            'completed_at' => $nextStatus === 'done' ? ($personalTask->completed_at ?? now()) : null,
        ]);

        return back()->with('status', 'Task status updated.');
    }

    public function destroy(Request $request, PersonalTask $personalTask): RedirectResponse
    {
        abort_unless((int) $personalTask->user_id === (int) $request->user()->id, 403, 'You can only delete your own personal tasks.');

        $personalTask->delete();

        return back()->with('status', 'Task removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTaskPayload(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:60'],
            'priority' => ['required', Rule::in(PersonalTask::PRIORITIES)],
            'status' => ['nullable', Rule::in(PersonalTask::STATUSES)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ]);
    }

    private function normalizeTime(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        return substr($trimmed, 0, 5);
    }
}
