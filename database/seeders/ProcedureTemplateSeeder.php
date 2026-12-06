<?php

namespace Database\Seeders;

use App\Models\ProcedureTemplate;
use Illuminate\Database\Seeder;

class ProcedureTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ProcedureTemplate::defaultCatalogRows() as $row) {
            $attributes = $row;
            unset($attributes['created_at'], $attributes['updated_at']);

            if (!empty($row['slug'])) {
                ProcedureTemplate::updateOrCreate(
                    ['slug' => $row['slug']],
                    $attributes
                );
            } else {
                ProcedureTemplate::updateOrCreate(
                    ['name' => $row['name'], 'procedure_name' => $row['procedure_name']],
                    $attributes
                );
            }
        }
    }
}
