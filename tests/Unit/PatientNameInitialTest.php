<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PatientNameInitialTest extends TestCase
{
    public function test_patient_avatar_initials_strip_salutation_prefixes(): void
    {
        $rootDir = dirname(__DIR__, 2);

        $script = <<<'JS'
import { build } from 'esbuild';

const out = await build({
  entryPoints: ['resources/js/utils/inputNormalizers.ts'],
  bundle: true,
  platform: 'node',
  format: 'esm',
  write: false,
});

const mod = await import(
  'data:text/javascript;base64,' + Buffer.from(out.outputFiles[0].text).toString('base64')
);

const cases = {
  thilagavathi: mod.getPatientNameInitial('MRS. THILAGAVATHI'),
  sandhiya: mod.getPatientNameInitial('MRS. SANDHIYA'),
  bharathi: mod.getPatientNameInitial('MRS. BHARATHI'),
  monisha: mod.getPatientNameInitial('MRS. MONISHA SAKTHI'),
  sala: mod.getPatientNameInitial('MRS. SALA'),
  mrKarthik: mod.getPatientNameInitial('MR. KARTHIK'),
  mrCompact: mod.getPatientNameInitial('MR.KARTHIK'),
  msPriya: mod.getPatientNameInitial('MS. PRIYA'),
  missKavya: mod.getPatientNameInitial('MISS KAVYA'),
  masterArjun: mod.getPatientNameInitial('MASTER ARJUN'),
  babyRithika: mod.getPatientNameInitial('BABY RITHIKA'),
  babyOfMother: mod.getPatientNameInitial('BABY OF PAVITHRA'),
  nestedBabyOfMrs: mod.getPatientNameInitial('BABY OF MRS. THILAGAVATHI'),
  boNestedMrs: mod.getPatientNameInitial('B/O MRS. SANDHIYA'),
  drAmbika: mod.getPatientNameInitial('DR. K. AMBIKA'),
  smtLakshmi: mod.getPatientNameInitial('SMT. LAKSHMI'),
  selviRani: mod.getPatientNameInitial('SELVI RANI'),
  kumariDevi: mod.getPatientNameInitial('KUMARI. DEVI'),
  shriRaman: mod.getPatientNameInitial('SHRI RAMAN'),
  sridharNoDot: mod.getPatientNameInitial('SRIDHAR'),
  noPrefix: mod.getPatientNameInitial('kavitha'),
  prefixOnly: mod.getPatientNameInitial('MRS.'),
  empty: mod.getPatientNameInitial(''),
  strippedNested: mod.stripPatientNamePrefix('BABY OF MRS. THILAGAVATHI'),
};

console.log(JSON.stringify(cases));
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

        $this->assertSame('T', $results['thilagavathi']);
        $this->assertSame('S', $results['sandhiya']);
        $this->assertSame('B', $results['bharathi']);
        $this->assertSame('M', $results['monisha']);
        $this->assertSame('S', $results['sala']);
        $this->assertSame('K', $results['mrKarthik']);
        $this->assertSame('K', $results['mrCompact']);
        $this->assertSame('P', $results['msPriya']);
        $this->assertSame('K', $results['missKavya']);
        $this->assertSame('A', $results['masterArjun']);
        $this->assertSame('R', $results['babyRithika']);
        $this->assertSame('P', $results['babyOfMother']);
        $this->assertSame('T', $results['nestedBabyOfMrs']);
        $this->assertSame('S', $results['boNestedMrs']);
        $this->assertSame('K', $results['drAmbika']);
        $this->assertSame('L', $results['smtLakshmi']);
        $this->assertSame('R', $results['selviRani']);
        $this->assertSame('D', $results['kumariDevi']);
        $this->assertSame('R', $results['shriRaman']);
        $this->assertSame('S', $results['sridharNoDot']);
        $this->assertSame('K', $results['noPrefix']);
        $this->assertSame('M', $results['prefixOnly']);
        $this->assertSame('P', $results['empty']);
        $this->assertSame('THILAGAVATHI', $results['strippedNested']);
    }
}
