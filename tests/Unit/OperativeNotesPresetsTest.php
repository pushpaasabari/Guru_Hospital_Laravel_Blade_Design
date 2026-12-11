<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class OperativeNotesPresetsTest extends TestCase
{
    public function test_operative_presets_templates_and_helpers_work_cleanly(): void
    {
        $rootDir = dirname(__DIR__, 2);

        $script = <<<'JS'
import { build } from 'esbuild';

const presetsOut = await build({
  entryPoints: ['resources/js/utils/operativeNotesPresets.ts'],
  bundle: true,
  platform: 'node',
  format: 'esm',
  write: false,
});

const templatesOut = await build({
  entryPoints: ['resources/js/constants/procedureTemplates.ts'],
  bundle: true,
  platform: 'node',
  format: 'esm',
  write: false,
});

const presets = await import(
  'data:text/javascript;base64,' + Buffer.from(presetsOut.outputFiles[0].text).toString('base64')
);
const templates = await import(
  'data:text/javascript;base64,' + Buffer.from(templatesOut.outputFiles[0].text).toString('base64')
);

const clearLiquor = presets.OPERATIVE_FINDING_GROUPS[0].items.find((i) => i.id === 'obs_clear_liquor');
const mecLiquor = presets.OPERATIVE_FINDING_GROUPS[0].items.find((i) => i.id === 'obs_mec_liquor');
const djStent = presets.OPERATIVE_FINDING_GROUPS[1].items.find((i) => i.id === 'uro_dj_stent');

let findings = presets.toggleFindingPreset('', clearLiquor);
const afterExclusive = presets.toggleFindingPreset(findings, mecLiquor);
const afterToggleOff = presets.toggleFindingPreset(afterExclusive, mecLiquor);
const withCustomAndStent = presets.toggleFindingPreset('Custom finding here; DJ stent in situ.', djStent);

const templateIssues = [];
for (const tpl of templates.PROCEDURE_TEMPLATES) {
  for (const field of ['procedureName', 'procedureDone', 'procedureNote']) {
    if (!tpl[field] || String(tpl[field]).trim() === '') {
      templateIssues.push(`${tpl.id}:missing_${field}`);
    }
  }
  if (/[\r\n]/.test(String(tpl.procedureNote || ''))) {
    templateIssues.push(`${tpl.id}:multiline_procedureNote`);
  }
  for (const clearedField of ['incision', 'findings', 'complications', 'specimen', 'drain']) {
    if (String(tpl[clearedField] || '').trim() !== '') {
      templateIssues.push(`${tpl.id}:expected_empty_${clearedField}`);
    }
  }
  if (tpl.bloodLossMl !== undefined && tpl.bloodLossMl !== null) {
    templateIssues.push(`${tpl.id}:expected_null_bloodLossMl`);
  }
}

const results = {
  lateralityFromPlaceholder: presets.applyProcedureLaterality('Right / Left / Bilateral RIRS with Holmium Laser & DJ Stenting', 'Right'),
  lateralitySwitchDoubleSpace: presets.applyProcedureLaterality('Right  URSL with  DJ Stent Placement', 'Left'),
  lateralityPrepend: presets.applyProcedureLaterality('URSL', 'Left'),
  findingsAdded: findings,
  findingsExclusiveReplaced: afterExclusive,
  findingsToggledOff: afterToggleOff,
  stentAliasRemoved: withCustomAndStent,
  templateCount: templates.PROCEDURE_TEMPLATES.length,
  quickPresetCount: presets.QUICK_PROCEDURE_PRESETS.length,
  templateIssues,
};

console.log(JSON.stringify(results));
JS;

        $process = new Process(['node', '--input-type=module', '-e', $script], $rootDir);
        $process->setTimeout(30);
        $process->run();

        $this->assertTrue(
            $process->isSuccessful(),
            'Node execution failed: ' . $process->getErrorOutput() . ' ' . $process->getOutput()
        );

        $results = json_decode(trim($process->getOutput()), true);
        $this->assertIsArray($results);

        $this->assertSame('Right RIRS with Holmium Laser & DJ Stenting', $results['lateralityFromPlaceholder']);
        $this->assertSame('Left URSL with DJ Stent Placement', $results['lateralitySwitchDoubleSpace']);
        $this->assertSame('Left URSL', $results['lateralityPrepend']);
        $this->assertSame('Clear liquor', $results['findingsAdded']);
        $this->assertSame('Meconium-stained liquor', $results['findingsExclusiveReplaced']);
        $this->assertSame('', $results['findingsToggledOff']);
        $this->assertSame('Custom finding here', $results['stentAliasRemoved']);
        $this->assertGreaterThanOrEqual(25, $results['templateCount']);
        $this->assertGreaterThanOrEqual(20, $results['quickPresetCount']);
        $this->assertSame([], $results['templateIssues']);
    }
}
