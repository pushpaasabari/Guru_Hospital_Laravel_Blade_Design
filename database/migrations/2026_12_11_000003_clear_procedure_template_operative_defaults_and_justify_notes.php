<?php

use App\Models\ProcedureTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('procedure_templates')) {
            return;
        }

        // Clear all default operative fields across existing procedure templates and justify narrative flow.
        $templates = DB::table('procedure_templates')->select(['id', 'procedure_note'])->get();

        foreach ($templates as $tpl) {
            $justifiedNote = trim((string) preg_replace('/\s*\r?\n\s*/', ' ', (string) $tpl->procedure_note));

            DB::table('procedure_templates')
                ->where('id', $tpl->id)
                ->update([
                    'incision' => null,
                    'findings' => null,
                    'complications' => null,
                    'specimen' => null,
                    'drain' => null,
                    'blood_loss_ml' => null,
                    'procedure_note' => $justifiedNote,
                    'updated_at' => now(),
                ]);
        }

        Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
    }

    public function down(): void
    {
        // Intentionally left non-destructive; defaults should remain cleared once applied.
        Cache::forget(ProcedureTemplate::ACTIVE_CACHE_KEY);
    }
};
