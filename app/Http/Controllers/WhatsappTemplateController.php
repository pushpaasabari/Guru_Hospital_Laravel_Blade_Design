<?php

namespace App\Http\Controllers;

use App\Models\WhatsappMessageLog;
use App\Models\WhatsappTemplate;
use App\Services\AuditService;
use App\Support\SecurityInputSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WhatsappTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), 403, 'Unauthorized access to WhatsApp templates management.');

        $templates = WhatsappTemplate::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (WhatsappTemplate $tpl) => $tpl->toFrontendArray())
            ->values()
            ->all();

        return Inertia::render('WhatsappTemplates/Index', [
            'whatsappTemplates' => $templates,
            'categories' => WhatsappTemplate::CATEGORY_LABELS,
            'placeholders' => WhatsappTemplate::PLACEHOLDERS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser && $currentUser->isAdmin(), 403, 'Unauthorized action.');

        $validated = $this->validatedPayload($request);
        $validated['slug'] = WhatsappTemplate::generateUniqueSlug($validated['name']);
        $validated['created_by'] = $currentUser->id;
        $validated['updated_by'] = $currentUser->id;

        if ($validated['sort_order'] === 0) {
            $validated['sort_order'] = (int) (WhatsappTemplate::max('sort_order') ?? 0) + 1;
        }

        $template = WhatsappTemplate::create($validated);

        AuditService::log(
            'whatsapp_template.created',
            WhatsappTemplate::class,
            $template->id,
            "WhatsApp template '{$template->name}' ({$template->category}) created by {$currentUser->name}",
            null,
            $template->toArray()
        );

        return redirect()->route('whatsapp-templates.index')
            ->with('status', "WhatsApp template '{$template->name}' created successfully.");
    }

    public function update(Request $request, WhatsappTemplate $whatsappTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser && $currentUser->isAdmin(), 403, 'Unauthorized action.');

        $validated = $this->validatedPayload($request, $whatsappTemplate);
        $validated['updated_by'] = $currentUser->id;

        $oldData = $whatsappTemplate->toArray();
        $whatsappTemplate->update($validated);

        AuditService::log(
            'whatsapp_template.updated',
            WhatsappTemplate::class,
            $whatsappTemplate->id,
            "WhatsApp template '{$whatsappTemplate->name}' updated by {$currentUser->name}",
            $oldData,
            $whatsappTemplate->toArray()
        );

        return redirect()->route('whatsapp-templates.index')
            ->with('status', "WhatsApp template '{$whatsappTemplate->name}' updated successfully.");
    }

    public function toggleActive(Request $request, WhatsappTemplate $whatsappTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser && $currentUser->isAdmin(), 403, 'Unauthorized action.');

        $whatsappTemplate->is_active = !$whatsappTemplate->is_active;
        $whatsappTemplate->updated_by = $currentUser->id;
        $whatsappTemplate->save();

        AuditService::log(
            'whatsapp_template.status_toggled',
            WhatsappTemplate::class,
            $whatsappTemplate->id,
            "WhatsApp template '{$whatsappTemplate->name}' changed to "
                . ($whatsappTemplate->is_active ? 'Active' : 'Inactive')
                . " by {$currentUser->name}"
        );

        return redirect()->route('whatsapp-templates.index')
            ->with(
                'status',
                "WhatsApp template '{$whatsappTemplate->name}' "
                    . ($whatsappTemplate->is_active ? 'activated' : 'deactivated')
                    . ' successfully.'
            );
    }

    public function destroy(Request $request, WhatsappTemplate $whatsappTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser && $currentUser->isAdmin(), 403, 'Unauthorized action.');

        $oldData = $whatsappTemplate->toArray();
        $name = $whatsappTemplate->name;
        $id = $whatsappTemplate->id;
        $whatsappTemplate->delete();

        AuditService::log(
            'whatsapp_template.deleted',
            WhatsappTemplate::class,
            $id,
            "WhatsApp template '{$name}' deleted by {$currentUser->name}",
            $oldData,
            null
        );

        return redirect()->route('whatsapp-templates.index')
            ->with('status', "WhatsApp template '{$name}' removed successfully.");
    }

    /**
     * Validate and sanitize create/update fields consistently.
     *
     * @return array<string, mixed>
     */
    protected function validatedPayload(Request $request, ?WhatsappTemplate $ignore = null): array
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('whatsapp_templates', 'name')->ignore($ignore?->id),
            ],
            'category' => ['required', Rule::in(WhatsappMessageLog::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:4000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $name = SecurityInputSanitizer::cleanText($validated['name'], 120);
        $body = SecurityInputSanitizer::cleanMultilineText($validated['body'], 4000);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Template name cannot be empty.']);
        }
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Template message body cannot be empty.']);
        }

        return [
            'name' => $name,
            'category' => $validated['category'],
            'description' => SecurityInputSanitizer::cleanNullableText($validated['description'] ?? null, 255),
            'body' => $body,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ];
    }
}
