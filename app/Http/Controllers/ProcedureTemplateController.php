<?php

namespace App\Http\Controllers;

use App\Models\AnesthesiaType;
use App\Models\ProcedureTemplate;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProcedureTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Unauthorized access to procedure templates management.');
        }

        $templates = ProcedureTemplate::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ProcedureTemplate $tpl) => $tpl->toFrontendArray())
            ->values()
            ->all();

        $dbCategories = collect($templates)
            ->pluck('category')
            ->filter(fn ($cat) => is_string($cat) && trim($cat) !== '')
            ->values()
            ->all();

        $categories = array_values(array_unique(array_merge(
            ProcedureTemplate::DEFAULT_CATEGORIES,
            $dbCategories
        )));

        $anesthesiaTypes = AnesthesiaType::cachedActive()
            ->map(fn ($type) => [
                'id' => $type->id,
                'name' => $type->name,
                'code' => $type->code,
            ])
            ->values()
            ->all();

        return Inertia::render('ProcedureTemplates/Index', [
            'procedureTemplates' => $templates,
            'categories' => $categories,
            'anesthesiaTypes' => $anesthesiaTypes,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser || !$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $this->validatedPayload($request);
        $validated['slug'] = ProcedureTemplate::generateUniqueSlug($validated['name']);
        $validated['created_by'] = $currentUser->id;
        $validated['updated_by'] = $currentUser->id;

        if ($validated['sort_order'] === 0) {
            $validated['sort_order'] = (int) (ProcedureTemplate::max('sort_order') ?? 0) + 1;
        }

        $template = ProcedureTemplate::create($validated);

        AuditService::log(
            'procedure_template.created',
            'ProcedureTemplate',
            $template->id,
            "Procedure template '{$template->name}' (Surgery: {$template->procedure_name}) created by {$currentUser->name}",
            null,
            $template->toArray()
        );

        return redirect()->route('procedure-templates.index')
            ->with('status', "Procedure template '{$template->name}' created successfully.");
    }

    public function update(Request $request, ProcedureTemplate $procedureTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser || !$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $this->validatedPayload($request, $procedureTemplate);
        $validated['updated_by'] = $currentUser->id;

        $oldData = $procedureTemplate->toArray();
        $procedureTemplate->update($validated);

        AuditService::log(
            'procedure_template.updated',
            'ProcedureTemplate',
            $procedureTemplate->id,
            "Procedure template '{$procedureTemplate->name}' updated by {$currentUser->name}",
            $oldData,
            $procedureTemplate->toArray()
        );

        return redirect()->route('procedure-templates.index')
            ->with('status', "Procedure template '{$procedureTemplate->name}' updated successfully.");
    }

    public function toggleActive(Request $request, ProcedureTemplate $procedureTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser || !$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $procedureTemplate->is_active = !$procedureTemplate->is_active;
        $procedureTemplate->updated_by = $currentUser->id;
        $procedureTemplate->save();

        AuditService::log(
            'procedure_template.status_toggled',
            'ProcedureTemplate',
            $procedureTemplate->id,
            "Procedure template '{$procedureTemplate->name}' status changed to "
                . ($procedureTemplate->is_active ? 'Active' : 'Inactive')
                . " by {$currentUser->name}"
        );

        return redirect()->route('procedure-templates.index')
            ->with(
                'status',
                "Procedure template '{$procedureTemplate->name}' "
                    . ($procedureTemplate->is_active ? 'activated' : 'deactivated')
                    . ' successfully.'
            );
    }

    public function destroy(Request $request, ProcedureTemplate $procedureTemplate): RedirectResponse
    {
        $currentUser = $request->user();
        if (!$currentUser || !$currentUser->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $oldData = $procedureTemplate->toArray();
        $name = $procedureTemplate->name;
        $id = $procedureTemplate->id;
        $procedureTemplate->delete();

        AuditService::log(
            'procedure_template.deleted',
            'ProcedureTemplate',
            $id,
            "Procedure template '{$name}' deleted by {$currentUser->name}",
            $oldData,
            null
        );

        return redirect()->route('procedure-templates.index')
            ->with('status', "Procedure template '{$name}' removed successfully.");
    }

    /**
     * Validate and normalize procedure template fields uniformly for create and update.
     *
     * @return array<string, mixed>
     */
    protected function validatedPayload(Request $request, ?ProcedureTemplate $ignore = null): array
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:120'],
            'name' => [
                'required',
                'string',
                'max:180',
                Rule::unique('procedure_templates', 'name')->ignore($ignore?->id),
            ],
            'procedure_name' => ['required', 'string', 'max:255'],
            'procedure_done' => ['nullable', 'string', 'max:255'],
            'incision' => ['nullable', 'string', 'max:255'],
            'findings' => ['nullable', 'string', 'max:2000'],
            'complications' => ['nullable', 'string', 'max:255'],
            'specimen' => ['nullable', 'string', 'max:255'],
            'drain' => ['nullable', 'string', 'max:255'],
            'anesthesia_type' => ['nullable', 'string', 'max:160'],
            'has_stent' => ['boolean'],
            'follow_up_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'review_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'suture_removal_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'stent_removal_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'blood_loss_ml' => ['nullable', 'integer', 'min:0', 'max:20000'],
            'icd_code' => ['nullable', 'string', 'max:60'],
            'procedure_note' => ['required', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['boolean'],
        ]);

        return [
            'category' => trim($validated['category']),
            'name' => trim($validated['name']),
            'procedure_name' => trim($validated['procedure_name']),
            'procedure_done' => isset($validated['procedure_done']) && trim($validated['procedure_done']) !== ''
                ? trim($validated['procedure_done'])
                : null,
            'incision' => isset($validated['incision']) && trim($validated['incision']) !== ''
                ? trim($validated['incision'])
                : null,
            'findings' => isset($validated['findings']) && trim($validated['findings']) !== ''
                ? trim($validated['findings'])
                : null,
            'complications' => isset($validated['complications']) && trim($validated['complications']) !== ''
                ? trim($validated['complications'])
                : null,
            'specimen' => isset($validated['specimen']) && trim($validated['specimen']) !== ''
                ? trim($validated['specimen'])
                : null,
            'drain' => isset($validated['drain']) && trim($validated['drain']) !== ''
                ? trim($validated['drain'])
                : null,
            'anesthesia_type' => isset($validated['anesthesia_type']) && trim($validated['anesthesia_type']) !== ''
                ? trim($validated['anesthesia_type'])
                : null,
            'has_stent' => $request->boolean('has_stent')
                || (isset($validated['stent_removal_days']) && (int) $validated['stent_removal_days'] > 0),
            'follow_up_days' => array_key_exists('follow_up_days', $validated) && $validated['follow_up_days'] !== null
                ? (int) $validated['follow_up_days']
                : null,
            'review_days' => array_key_exists('review_days', $validated) && $validated['review_days'] !== null
                ? (int) $validated['review_days']
                : null,
            'suture_removal_days' => array_key_exists('suture_removal_days', $validated) && $validated['suture_removal_days'] !== null
                ? (int) $validated['suture_removal_days']
                : null,
            'stent_removal_days' => array_key_exists('stent_removal_days', $validated) && $validated['stent_removal_days'] !== null
                ? (int) $validated['stent_removal_days']
                : null,
            'blood_loss_ml' => array_key_exists('blood_loss_ml', $validated) && $validated['blood_loss_ml'] !== null
                ? (int) $validated['blood_loss_ml']
                : null,
            'icd_code' => isset($validated['icd_code']) && trim($validated['icd_code']) !== ''
                ? trim($validated['icd_code'])
                : null,
            'procedure_note' => trim($validated['procedure_note']),
            'sort_order' => (int) ($validated['sort_order'] ?? ($ignore?->sort_order ?? 0)),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : ($ignore?->is_active ?? true),
        ];
    }
}
