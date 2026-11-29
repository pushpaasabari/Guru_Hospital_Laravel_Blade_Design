<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class DischargeIntimationFormatterTest extends TestCase
{
    public function test_format_patient_header_does_not_duplicate_existing_salutation_prefixes(): void
    {
        $rootDir = dirname(__DIR__, 2);

        $script = <<<'JS'
import { build } from 'esbuild';

const out = await build({
  entryPoints: ['resources/js/utils/dischargeIntimation.ts'],
  bundle: true,
  platform: 'node',
  format: 'esm',
  write: false,
});

const mod = await import(
  'data:text/javascript;base64,' + Buffer.from(out.outputFiles[0].text).toString('base64')
);

const results = {
  mrsDotted: mod.formatPatientHeader('MRS. JOTHI', '31', 'Female'),
  mrsSpaced: mod.formatPatientHeader('MRS JOTHI', '31', 'Female'),
  mrsCompact: mod.formatPatientHeader('MRS.JOTHI', '31', 'Female'),
  mrDotted: mod.formatPatientHeader('MR. RANJITH', '31', 'Male'),
  msDotted: mod.formatPatientHeader('MS. PRIYA', '24', 'Female'),
  missSpaced: mod.formatPatientHeader('MISS KAVYA', '19', 'Female'),
  drDotted: mod.formatPatientHeader('DR. KUMAR', '42', 'Male'),
  master: mod.formatPatientHeader('MASTER ARJUN', '4', 'Male'),
  babyOf: mod.formatPatientHeader('BABY OF PAVITHRA', '0', 'Female'),
  smtDotted: mod.formatPatientHeader('SMT. LAKSHMI', '55', 'Female'),
  noTitleFemale: mod.formatPatientHeader('JOTHI', '31', 'Female'),
  noTitleMale: mod.formatPatientHeader('RANJITH', '31', 'Male'),
  messageFirstLine: mod.buildDischargeIntimationMessage({
    patient_name: 'MRS. JOTHI',
    age: '31',
    sex: 'Female',
    diagnosis: 'LEFT VUJ CALCULI',
    procedure_done: 'URSL',
  }).split('\n')[0],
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

        $this->assertSame('*MRS. JOTHI*, 31 | Female', $results['mrsDotted']);
        $this->assertSame('*MRS JOTHI*, 31 | Female', $results['mrsSpaced']);
        $this->assertSame('*MRS.JOTHI*, 31 | Female', $results['mrsCompact']);
        $this->assertSame('*MR. RANJITH*, 31 | Male', $results['mrDotted']);
        $this->assertSame('*MS. PRIYA*, 24 | Female', $results['msDotted']);
        $this->assertSame('*MISS KAVYA*, 19 | Female', $results['missSpaced']);
        $this->assertSame('*DR. KUMAR*, 42 | Male', $results['drDotted']);
        $this->assertSame('*MASTER ARJUN*, 4 | Male', $results['master']);
        $this->assertSame('*BABY OF PAVITHRA*, 0 | Female', $results['babyOf']);
        $this->assertSame('*SMT. LAKSHMI*, 55 | Female', $results['smtDotted']);
        $this->assertSame('*Mrs. JOTHI*, 31 | Female', $results['noTitleFemale']);
        $this->assertSame('*Mr. RANJITH*, 31 | Male', $results['noTitleMale']);
        $this->assertSame('*MRS. JOTHI*, 31 | Female', $results['messageFirstLine']);
    }
}
