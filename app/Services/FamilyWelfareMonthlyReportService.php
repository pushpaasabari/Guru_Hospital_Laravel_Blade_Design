<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\FamilyWelfareMonthlyReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FamilyWelfareMonthlyReportService
{
    public const DEFAULT_INSTITUTION = 'GURU HOSPITAL, DHARMAPURI';

    public function __construct(
        protected DeliveryReportService $deliveryReportService
    ) {}

    /**
     * Canonical schema for all "During the Month" tables matching the 6-page
     * Tamil Nadu Institutional Monthly Progress Report on Family Welfare Programme
     * (Private Facilities). All "Upto the Month" columns and duplicate tables are omitted.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $demoCols = [
            ['key' => 'vas_nsv', 'label' => 'Vas/NSV', 'group' => 'ster'],
            ['key' => 'tub', 'label' => 'Tub.', 'group' => 'ster'],
            ['key' => 'minilap_tat', 'label' => 'Mini-Lap/TAT', 'group' => 'ster'],
            ['key' => 'lap', 'label' => 'Lap.', 'group' => 'ster'],
            ['key' => 'total_ster', 'label' => 'Total Sterilisation', 'group' => 'ster', 'computed' => ['vas_nsv', 'tub', 'minilap_tat', 'lap']],
            ['key' => 'interval_iucd', 'label' => 'Interval IUCD', 'group' => 'iucd'],
            ['key' => 'ppiucd', 'label' => 'PPIUCD', 'group' => 'iucd'],
            ['key' => 'paiucd', 'label' => 'PAIUCD', 'group' => 'iucd'],
            ['key' => 'total_iucd', 'label' => 'TOTAL IUCD', 'group' => 'iucd', 'computed' => ['interval_iucd', 'ppiucd', 'paiucd']],
        ];

        $ageDemoRows = [
            ['key' => '15_19', 'label' => '15-19 Years'],
            ['key' => '20_24', 'label' => '20-24 Years'],
            ['key' => '25_29', 'label' => '25-29 Years'],
            ['key' => '30_34', 'label' => '30-34 Years'],
            ['key' => '35_39', 'label' => '35-39 Years'],
            ['key' => '40_44', 'label' => '40-44 Years'],
            ['key' => '45_49', 'label' => '45-49 Years'],
        ];

        $livingChildKeys = [
            ['key' => '0', 'label' => '0'],
            ['key' => '1_0', 'label' => '1+0'],
            ['key' => '0_1', 'label' => '0+1'],
            ['key' => '2_0', 'label' => '2+0'],
            ['key' => '0_2', 'label' => '0+2'],
            ['key' => '1_1', 'label' => '1+1'],
            ['key' => '3_0', 'label' => '3+0'],
            ['key' => '0_3', 'label' => '0+3'],
            ['key' => '1_2', 'label' => '1+2'],
            ['key' => '2_1', 'label' => '2+1'],
            ['key' => '4_plus', 'label' => '4+'],
        ];

        $antaraRows = [
            ['key' => 'a', 'sl' => 'a', 'label' => 'No. of First Dose'],
            ['key' => 'b', 'sl' => 'b', 'label' => 'No. of First Dose to Disabled mothers'],
            ['key' => 'c', 'sl' => 'c', 'label' => 'No. of Second Dose'],
            ['key' => 'd', 'sl' => 'd', 'label' => 'No. of Second Dose to Disabled mothers'],
            ['key' => 'e', 'sl' => 'e', 'label' => 'No. of Third Dose'],
            ['key' => 'f', 'sl' => 'f', 'label' => 'No. of Third Dose to Disabled mothers'],
            ['key' => 'g', 'sl' => 'g', 'label' => 'No. of Fourth or more than fourth dose'],
            ['key' => 'h', 'sl' => 'h', 'label' => 'No. of Fourth or more than fourth dose to Disabled mothers'],
        ];

        return [
            'fw_sections' => [
                [
                    'id' => 'male_ster',
                    'sl' => '1',
                    'title' => 'No. of Male Sterilisation done',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Vasectomy (Conventional Method)'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'NSV'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'No. of Disabled Person underwent Vasectomy/NSV'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total Male Sterilisation (a+b+c)', 'sum' => ['a', 'b', 'c']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'female_ster',
                    'sl' => '2',
                    'title' => 'No. of Female Sterilisation done',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Tubectomy (Post partum Sterilisation)'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of Disabled mothers underwent Tubectomy'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'Interval Mini-Lap/TAT'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'No. of Disabled mothers underwent Interval Mini-Lap/TAT'],
                        ['key' => 'e', 'sl' => 'e', 'label' => 'MTP with - Mini-Lap/TAT'],
                        ['key' => 'f', 'sl' => 'f', 'label' => 'No. of Disabled mothers underwent MTP with - Mini-Lap/TAT'],
                        ['key' => 'g', 'sl' => 'g', 'label' => 'Interval Laparoscopic'],
                        ['key' => 'h', 'sl' => 'h', 'label' => 'No. of Disabled mothers underwent Interval Laparoscopic'],
                        ['key' => 'i', 'sl' => 'i', 'label' => 'MTP with – Laparoscopic'],
                        ['key' => 'j', 'sl' => 'j', 'label' => 'No. of Disabled mothers underwent MTP with - Laparoscopic'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total Female Sterilisation (a+b+c+d+e+f+g+h+i+j)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'ster_rejected',
                    'sl' => '3',
                    'title' => 'Sterilisation cases rejected',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of sterilisation cases rejected'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of Disabled mothers rejected for sterilisation'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total No. of sterilisation cases rejected (a+b)', 'sum' => ['a', 'b']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'iucd_insertion',
                    'sl' => '4',
                    'title' => 'I.U.C.D Insertion',
                    'repeat_header' => true,
                    'columns' => [['key' => 'c380a', 'label' => '380-A'], ['key' => 'c375', 'label' => '375']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of Interval IUCD inserted in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of Interval IUCD inserted to Disabled mothers'],
                        ['key' => 'total_4a', 'sl' => '4A', 'label' => 'Total Interval IUCD (a+b)', 'is_total' => true, 'sum' => ['a', 'b']],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'No. of PPIUCD inserted'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'No. of PPIUCD inserted to Disabled mothers'],
                        ['key' => 'e', 'sl' => 'e', 'label' => 'No. of PAIUCD inserted'],
                        ['key' => 'f', 'sl' => 'f', 'label' => 'No. of PAIUCD inserted to Disabled mothers'],
                        ['key' => 'total_4b', 'sl' => '4B', 'label' => 'Total PPIUCD+PAIUCD (c+d+e+f)', 'is_total' => true, 'sum' => ['c', 'd', 'e', 'f']],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total IUCD (4A+4B)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'ppiucd_breakup',
                    'sl' => '5',
                    'title' => 'PPIUCD BREAK UP',
                    'repeat_header' => true,
                    'columns' => [['key' => 'c380a', 'label' => '380-A'], ['key' => 'c375', 'label' => '375']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'PPIUCD-within 10 Minutes'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'PPIUCD-within 48 Hours'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'PPIUCD-Intra-Cesarean'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total PPIUCD (a+b+c)', 'sum' => ['a', 'b', 'c']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'iucd_removal',
                    'sl' => '6',
                    'title' => 'IUCD removal',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of IUCD removed (before discharged in the hospital after delivery - PPIUCD)'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of IUCD removed during interval period at Institution'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'No. of IUCD removed to Disabled mothers'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total No. of IUCD removed (a+b+c)', 'sum' => ['a', 'b', 'c']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'nirodh',
                    'sl' => '7',
                    'title' => 'NIRODH DISTRIBUTION',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Total Condoms Distributed in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'Total Condoms Distributed to Disabled Person'],
                        ['key' => 'total_ab', 'sl' => '', 'label' => 'Total No. of condoms Distributed (a+b)', 'is_total' => true, 'sum' => ['a', 'b']],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'Net Condoms Distributed in Institution'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'Net Condoms Distributed to Disabled Person'],
                        ['key' => 'total_cd', 'sl' => '', 'label' => 'No. of Net condoms Distributed (c+d)', 'is_total' => true, 'sum' => ['c', 'd']],
                    ],
                    'totals' => [],
                    'page' => 1,
                ],
                [
                    'id' => 'op_cycles',
                    'sl' => '8',
                    'title' => 'O.P. Cycles distributed',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of O.P. Cycles Distributed in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of O.P. Cycles Distributed to Disabled mothers'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total No. of OP Cycles distributed (a+b)', 'sum' => ['a', 'b']],
                    ],
                    'page' => 1,
                ],
                [
                    'id' => 'ecp',
                    'sl' => '9',
                    'title' => 'EMERGENCY CONTRACEPTIVE PILLS',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of E-Pills pack Distributed in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of E-Pills pack Distributed to Disabled mothers'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total No. of E-Pills Pack Distributed (a+b)', 'sum' => ['a', 'b']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'antara_im',
                    'sl' => '10A',
                    'title' => 'Injectable Contraceptive-Antara IM in Institution (No. of Antara IM Acceptors)',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => $antaraRows,
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total Antara (a+b+c+d+e+f+g+h)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'antara_sc',
                    'sl' => '10B',
                    'title' => 'Injectable Contraceptive-Antara SC in Institution (No. of Antara SC Acceptors)',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => $antaraRows,
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total Antara (a+b+c+d+e+f+g+h)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'chhaya',
                    'sl' => '11',
                    'title' => 'Centchroman (Chhaya)',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of Centchroman Pills strip Distributed in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of Centchroman Pills strip Distributed to Disabled mothers'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total No. of Centchroman strip distributed (a+b)', 'sum' => ['a', 'b']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'ptk',
                    'sl' => '12',
                    'title' => 'Pregnancy Test Kits (PTK) used',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Number of Pregnancy Test Kits (PTK) used in Institution'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'Number of Pregnancy Test Kits (PTK) used to Disabled mothers'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total Number of Pregnancy Test Kits (a+b)', 'sum' => ['a', 'b']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'implant',
                    'sl' => '13',
                    'title' => null,
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '13', 'label' => 'Subdermal Contraceptive Implant (Single Rod) – No. of Beneficiaries', 'bold' => true],
                    ],
                    'totals' => [],
                    'page' => 2,
                ],
                [
                    'id' => 'mma_kit',
                    'sl' => '14',
                    'title' => null,
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '14', 'label' => 'No. of MMA Kit Utilized', 'bold' => true],
                    ],
                    'totals' => [],
                    'page' => 2,
                ],
                [
                    'id' => 'iucd_comp',
                    'sl' => '15',
                    'title' => null,
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '15', 'label' => 'Number of complications following IUCD Insertion', 'bold' => true],
                    ],
                    'totals' => [],
                    'page' => 2,
                ],
                [
                    'id' => 'ster_quality',
                    'sl' => '16',
                    'title' => 'Quality in Sterilisation services',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Complication following male Sterilisation'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'Complication following female Sterilisation'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'Failure following male Sterilisation'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'Failure following female Sterilisation'],
                        ['key' => 'e', 'sl' => 'e', 'label' => 'Death following male Sterilisation'],
                        ['key' => 'f', 'sl' => 'f', 'label' => 'Death following female sterilization'],
                    ],
                    'totals' => [],
                    'page' => 2,
                ],
            ],
            'delivery_sections' => [
                [
                    'id' => 'del_mode',
                    'sl' => '1',
                    'title' => 'NO. OF DELIVERIES CONDUCTED IN THE FACILITY',
                    'columns' => [['key' => 'male', 'label' => 'Male'], ['key' => 'female', 'label' => 'Female']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Normal Deliveries'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'Emergency Caesarean Delivery'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'Elective Caesarean Delivery'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'Assisted Deliveries'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total (a+b+c+d)', 'sum' => ['a', 'b', 'c', 'd']],
                    ],
                    'page' => 2,
                ],
                [
                    'id' => 'del_age',
                    'sl' => '2',
                    'title' => 'Deliveries by Age Group of Delivered mother',
                    'columns' => [['key' => 'male', 'label' => 'Male'], ['key' => 'female', 'label' => 'Female']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => '15-19'],
                        ['key' => 'b', 'sl' => 'b', 'label' => '20-24'],
                        ['key' => 'c', 'sl' => 'c', 'label' => '25-29'],
                        ['key' => 'd', 'sl' => 'd', 'label' => '30-34'],
                        ['key' => 'e', 'sl' => 'e', 'label' => '35-39'],
                        ['key' => 'f', 'sl' => 'f', 'label' => '40-44'],
                        ['key' => 'g', 'sl' => 'g', 'label' => '45-49'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total (a+b+c+d+e+f+g)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g']],
                    ],
                    'page' => 3,
                ],
                [
                    'id' => 'del_order',
                    'sl' => '3',
                    'title' => 'Order of live births in the Facility',
                    'columns' => [['key' => 'male', 'label' => 'Male'], ['key' => 'female', 'label' => 'Female']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'Primi'],
                        ['key' => 'b', 'sl' => 'b', 'label' => '2nd Para'],
                        ['key' => 'c', 'sl' => 'c', 'label' => '3rd Para'],
                        ['key' => 'd', 'sl' => 'd', 'label' => '4th Para'],
                        ['key' => 'e', 'sl' => 'e', 'label' => '5th Para'],
                        ['key' => 'f', 'sl' => 'f', 'label' => '6 and above para'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL (a+b+c+d+e+f)', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f']],
                    ],
                    'page' => 3,
                ],
                [
                    'id' => 'birth_details',
                    'sl' => '4',
                    'title' => 'BIRTH Details',
                    'columns' => [['key' => 'male', 'label' => 'Male'], ['key' => 'female', 'label' => 'Female']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => 'No. of Still Birth'],
                        ['key' => 'b', 'sl' => 'b', 'label' => 'No. of newborns weighed at birth'],
                        ['key' => 'c', 'sl' => 'c', 'label' => 'No. of newborns having weight less than 2.5 kg'],
                        ['key' => 'd', 'sl' => 'd', 'label' => 'No. of newborns breast fed within 1 hour of birth'],
                        ['key' => 'e', 'sl' => 'e', 'label' => 'C-Section, performed at night (8PM-8AM)'],
                    ],
                    'totals' => [],
                    'page' => 3,
                ],
                [
                    'id' => 'birth_spacing',
                    'sl' => '',
                    'title' => 'Birth Spacing to previous delivery',
                    'single_column' => true,
                    'columns' => [['key' => 'count', 'label' => 'During the Month']],
                    'rows' => [
                        ['key' => 'a', 'sl' => 'a', 'label' => '< 12 months'],
                        ['key' => 'b', 'sl' => 'b', 'label' => '12 to 24 months'],
                        ['key' => 'c', 'sl' => 'c', 'label' => '24 to 36 months'],
                        ['key' => 'd', 'sl' => 'd', 'label' => '> 36+ months'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'Total', 'sum' => ['a', 'b', 'c', 'd']],
                    ],
                    'page' => 3,
                ],
            ],
            'demographic_sections' => [
                [
                    'id' => 'demo_age',
                    'sl' => 'I',
                    'title' => 'Classification of acceptors by Age Group',
                    'columns' => $demoCols,
                    'rows' => $ageDemoRows,
                    'totals' => [
                        ['key' => 'total', 'label' => 'Total', 'sum' => array_column($ageDemoRows, 'key')],
                    ],
                    'page' => 3,
                ],
                [
                    'id' => 'demo_religion',
                    'sl' => 'II',
                    'title' => 'Classification by Religion',
                    'columns' => $demoCols,
                    'rows' => [
                        ['key' => 'hindu', 'label' => 'Hindu'],
                        ['key' => 'christian', 'label' => 'Christian'],
                        ['key' => 'muslim', 'label' => 'Muslim'],
                        ['key' => 'sikh', 'label' => 'Sikh'],
                        ['key' => 'others', 'label' => 'Others'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'label' => 'Total', 'sum' => ['hindu', 'christian', 'muslim', 'sikh', 'others']],
                    ],
                    'page' => 3,
                ],
                [
                    'id' => 'demo_living',
                    'sl' => 'III',
                    'title' => 'Classification of acceptors by No. of Living Children',
                    'columns' => $demoCols,
                    'rows' => $livingChildKeys,
                    'totals' => [
                        ['key' => 'total', 'label' => 'Total', 'sum' => array_column($livingChildKeys, 'key')],
                    ],
                    'page' => 4,
                ],
                [
                    'id' => 'demo_community',
                    'sl' => 'IV',
                    'title' => 'Classification by Community/BPL/APL',
                    'columns' => $demoCols,
                    'rows' => [
                        ['key' => 'sc', 'label' => 'SC'],
                        ['key' => 'st', 'label' => 'ST'],
                        ['key' => 'others', 'label' => 'Others'],
                        ['key' => 'total_comm', 'label' => 'Total', 'is_total' => true, 'sum' => ['sc', 'st', 'others']],
                        ['key' => 'bpl', 'label' => 'BPL'],
                        ['key' => 'apl', 'label' => 'APL'],
                        ['key' => 'total_bpl', 'label' => 'Total', 'is_total' => true, 'sum' => ['bpl', 'apl']],
                    ],
                    'totals' => [],
                    'page' => 4,
                ],
            ],
            'mtp_sections' => [
                [
                    'id' => 'mtp_total',
                    'sl' => '1',
                    'title' => null,
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '1', 'label' => 'Total No. of MTPs done in the facility', 'bold' => true],
                    ],
                    'totals' => [],
                    'page' => 4,
                ],
                [
                    'id' => 'mtp_tech',
                    'sl' => '2',
                    'title' => 'Break-up of MTP by Technique',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '(a)', 'label' => 'MMA'],
                        ['key' => 'b', 'sl' => '(b)', 'label' => 'MVA'],
                        ['key' => 'c', 'sl' => '(c)', 'label' => 'EVA'],
                        ['key' => 'd', 'sl' => '(d)', 'label' => 'D&C'],
                        ['key' => 'e', 'sl' => '(e)', 'label' => 'Other technique'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 2[(a)+(b)+(c)+(d)+(e)]', 'sum' => ['a', 'b', 'c', 'd', 'e']],
                    ],
                    'page' => 4,
                ],
                [
                    'id' => 'mtp_duration',
                    'sl' => '3',
                    'title' => 'Break-up of MTP by Duration of Pregnancy',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'hdr_a', 'sl' => '(a)', 'label' => 'Upto 9 weeks', 'is_header' => true],
                        ['key' => 'a_i', 'sl' => '(i)', 'label' => 'MMA (Medical method of Abortion only)', 'indent' => true],
                        ['key' => 'a_ii', 'sl' => '(ii)', 'label' => 'MVA / EVA / D&C / Others', 'indent' => true],
                        ['key' => 'b', 'sl' => '(b)', 'label' => 'Between 9 weeks to 12 weeks'],
                        ['key' => 'c', 'sl' => '(c)', 'label' => 'Between 12 to 20 weeks'],
                        ['key' => 'd', 'sl' => '(d)', 'label' => 'Between 20 to 24 weeks'],
                        ['key' => 'e', 'sl' => '(e)', 'label' => 'Beyond 24 weeks'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 3[(a(i)+a(ii))+(b)+(c)+(d)+(e)]', 'sum' => ['a_i', 'a_ii', 'b', 'c', 'd', 'e']],
                    ],
                    'page' => 4,
                ],
                [
                    'id' => 'mtp_age',
                    'sl' => '4',
                    'title' => 'Breakup of MTP by Age-Group',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '(a)', 'label' => 'Less than 15 years'],
                        ['key' => 'b', 'sl' => '(b)', 'label' => '15-19'],
                        ['key' => 'c', 'sl' => '(c)', 'label' => '20-24'],
                        ['key' => 'd', 'sl' => '(d)', 'label' => '25-29'],
                        ['key' => 'e', 'sl' => '(e)', 'label' => '30-34'],
                        ['key' => 'f', 'sl' => '(f)', 'label' => '35-39'],
                        ['key' => 'g', 'sl' => '(g)', 'label' => '40-44'],
                        ['key' => 'h', 'sl' => '(h)', 'label' => '45 and above'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 4[(a)+(b)+(c)+(d)+(e)+(f)+(g)+(h)]', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']],
                    ],
                    'page' => 4,
                ],
                [
                    'id' => 'mtp_religion',
                    'sl' => '5',
                    'title' => 'Break up of MTP by Religion of woman',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '(a)', 'label' => 'Hindu'],
                        ['key' => 'b', 'sl' => '(b)', 'label' => 'Christian'],
                        ['key' => 'c', 'sl' => '(c)', 'label' => 'Muslim'],
                        ['key' => 'd', 'sl' => '(d)', 'label' => 'Others'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 5[(a)+(b)+(c)+(d)]', 'sum' => ['a', 'b', 'c', 'd']],
                    ],
                    'page' => 5,
                ],
                [
                    'id' => 'mtp_reasons',
                    'sl' => '6',
                    'title' => 'Reasons for Termination',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'hdr_6a', 'sl' => '6A', 'label' => 'Upto 20 weeks of gestation', 'is_header' => true],
                        ['key' => '6a_a', 'sl' => '(a)', 'label' => 'Danger to the life of the Pregnant women'],
                        ['key' => '6a_b', 'sl' => '(b)', 'label' => 'Grave injury to the physical and mental health of the pregnant women'],
                        ['key' => '6a_c', 'sl' => '(c)', 'label' => 'Pregnancy caused by rape'],
                        ['key' => '6a_d', 'sl' => '(d)', 'label' => 'Substantial risk that if the child was born it would suffer from such physical or mental abnormalities as to be seriously handicapped'],
                        ['key' => '6a_e', 'sl' => '(e)', 'label' => 'Failure of any contraceptive device or method'],
                        ['key' => 'total_6a', 'sl' => '', 'label' => 'TOTAL – 6A [(a)+(b)+(c)+(d)+(e)]', 'is_total' => true, 'sum' => ['6a_a', '6a_b', '6a_c', '6a_d', '6a_e']],
                        ['key' => 'hdr_6b', 'sl' => '6B', 'label' => 'Between 20 – 24 weeks of gestation', 'is_header' => true],
                        ['key' => '6b_a', 'sl' => '(a)', 'label' => 'Survivors of Sexual Assault / Rape / Incest'],
                        ['key' => '6b_b', 'sl' => '(b)', 'label' => 'Minors'],
                        ['key' => '6b_c', 'sl' => '(c)', 'label' => 'Change of Marital status during the ongoing pregnancy (widowhood and divorce)'],
                        ['key' => '6b_d', 'sl' => '(d)', 'label' => 'Women with physical disabilities [major disability as per criteria laid down under the Rights of Persons with Disabilities Act, 2016 (49 of 2016)]'],
                        ['key' => '6b_e', 'sl' => '(e)', 'label' => 'Mentally ill women including mental retardation'],
                        ['key' => '6b_f', 'sl' => '(f)', 'label' => 'The foetal malformation that has substantial risk of being incompatible with life or if the child is born it may suffer from such physical or mental abnormalities to be seriously handicapped'],
                        ['key' => '6b_g', 'sl' => '(g)', 'label' => 'Women with pregnancy in humanitarian settings or disasters or emergency situations as declared by Government'],
                        ['key' => 'total_6b', 'sl' => '', 'label' => 'TOTAL – 6B [(a)+(b)+(c)+(d)+(e)+(f)+(g)]', 'is_total' => true, 'sum' => ['6b_a', '6b_b', '6b_c', '6b_d', '6b_e', '6b_f', '6b_g']],
                        ['key' => 'hdr_6c', 'sl' => '6C', 'label' => 'Beyond 24 weeks of gestation', 'is_header' => true],
                        ['key' => '6c_a', 'sl' => '(a)', 'label' => 'The foetal malformation that has substantial risk of being incompatible with life or if the child is born it may suffer from such physical or mental abnormalities to be seriously handicapped'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 6A + 6B + 6C', 'sum' => ['6a_a', '6a_b', '6a_c', '6a_d', '6a_e', '6b_a', '6b_b', '6b_c', '6b_d', '6b_e', '6b_f', '6b_g', '6c_a']],
                    ],
                    'page' => 5,
                ],
                [
                    'id' => 'mtp_contra',
                    'sl' => '7',
                    'title' => 'Termination with acceptance of contraception',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'a', 'sl' => '(a)', 'label' => 'MTP with Minilap / TAT'],
                        ['key' => 'b', 'sl' => '(b)', 'label' => 'MTP with Laparoscopic'],
                        ['key' => 'c', 'sl' => '(c)', 'label' => 'PA IUCD'],
                        ['key' => 'd', 'sl' => '(d)', 'label' => 'Oral Contraceptive Pills / Weekly Pills (Chhaya)'],
                        ['key' => 'e', 'sl' => '(e)', 'label' => 'Condoms'],
                        ['key' => 'f', 'sl' => '(f)', 'label' => 'Injectable (Antara)'],
                        ['key' => 'g', 'sl' => '(g)', 'label' => 'Plain MTP'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 7[(a)+(b)+(c)+(d)+(e)+(f)+(g)]', 'sum' => ['a', 'b', 'c', 'd', 'e', 'f', 'g']],
                    ],
                    'page' => 5,
                ],
                [
                    'id' => 'mtp_living',
                    'sl' => '8',
                    'title' => 'Break-up by No. of Living Children (Male + Female)',
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => '0', 'sl' => '(a)', 'label' => '0'],
                        ['key' => '1_0', 'sl' => '(b)', 'label' => '1+0'],
                        ['key' => '0_1', 'sl' => '(c)', 'label' => '0+1'],
                        ['key' => '2_0', 'sl' => '(d)', 'label' => '2+0'],
                        ['key' => '0_2', 'sl' => '(e)', 'label' => '0+2'],
                        ['key' => '1_1', 'sl' => '(f)', 'label' => '1+1'],
                        ['key' => '3_0', 'sl' => '(g)', 'label' => '3+0'],
                        ['key' => '0_3', 'sl' => '(h)', 'label' => '0+3'],
                        ['key' => '1_2', 'sl' => '(i)', 'label' => '1+2'],
                        ['key' => '2_1', 'sl' => '(j)', 'label' => '2+1'],
                        ['key' => '4_plus', 'sl' => '(k)', 'label' => '4+'],
                    ],
                    'totals' => [
                        ['key' => 'total', 'sl' => '', 'label' => 'TOTAL – 8[(a)+(b)+(c)+(d)+(e)+(f)+(g)+(h)+(i)+(j)+(k)]', 'sum' => array_column($livingChildKeys, 'key')],
                    ],
                    'page' => 5,
                ],
                [
                    'id' => 'mtp_comp',
                    'sl' => '',
                    'title' => null,
                    'columns' => [['key' => 'rural', 'label' => 'Rural'], ['key' => 'urban', 'label' => 'Urban']],
                    'rows' => [
                        ['key' => 'c9', 'sl' => '9', 'label' => 'No. of Post Abortion / MTP complications identified', 'bold' => true],
                        ['key' => 'c10', 'sl' => '10', 'label' => 'No. of Post Abortion / MTP complications treated', 'bold' => true],
                        ['key' => 'c11', 'sl' => '11', 'label' => 'No. of Death due to MTP/Abortion', 'bold' => true],
                    ],
                    'totals' => [],
                    'page' => 6,
                ],
            ],
            'coverage_delivered' => [
                'id' => 'cov_del',
                'title' => 'COVERAGE OF DELIVERED MOTHERS (DURING THE MONTH)',
                'columns' => [
                    ['key' => 'total_deliveries', 'label' => 'Total Deliveries'],
                    ['key' => 'sterilisation', 'label' => 'Sterilisation'],
                    ['key' => 'ppiucd', 'label' => 'PPIUCD'],
                    ['key' => 'chhaya', 'label' => 'CHHAYA'],
                    ['key' => 'condom', 'label' => 'CONDOM'],
                    ['key' => 'total_coverage', 'label' => 'Total Coverage', 'computed' => ['sterilisation', 'ppiucd', 'chhaya', 'condom']],
                ],
                'rows' => [
                    ['key' => '0_1', 'label' => '0 and 1 Child'],
                    ['key' => '2', 'label' => '2 Children'],
                    ['key' => '3', 'label' => '3 Children'],
                    ['key' => '4_plus', 'label' => '4 and above'],
                ],
                'page' => 6,
            ],
            'coverage_abortions' => [
                'id' => 'cov_ab',
                'title' => 'COVERAGE OF ABORTIONS (MTP+OTHER THAN MTP) (DURING THE MONTH)',
                'columns' => [
                    ['key' => 'mtp_total', 'label' => 'No. of Total MTP', 'group' => 'mtp'],
                    ['key' => 'mtp_ster', 'label' => 'Ster.', 'group' => 'mtp'],
                    ['key' => 'mtp_iucd', 'label' => 'IUCD', 'group' => 'mtp'],
                    ['key' => 'mtp_antara', 'label' => 'Antara', 'group' => 'mtp'],
                    ['key' => 'mtp_chhaya', 'label' => 'Chhaya', 'group' => 'mtp'],
                    ['key' => 'mtp_condom', 'label' => 'Condom', 'group' => 'mtp'],
                    ['key' => 'mtp_coverage', 'label' => 'Total Coverage', 'group' => 'mtp', 'computed' => ['mtp_ster', 'mtp_iucd', 'mtp_antara', 'mtp_chhaya', 'mtp_condom']],
                    ['key' => 'other_total', 'label' => 'No. of Other than MTP', 'group' => 'other'],
                    ['key' => 'other_ster', 'label' => 'Ster.', 'group' => 'other'],
                    ['key' => 'other_iucd', 'label' => 'IUCD', 'group' => 'other'],
                    ['key' => 'other_antara', 'label' => 'Antara', 'group' => 'other'],
                    ['key' => 'other_chhaya', 'label' => 'Chhaya', 'group' => 'other'],
                    ['key' => 'other_condom', 'label' => 'Condom', 'group' => 'other'],
                    ['key' => 'other_coverage', 'label' => 'Total Coverage', 'group' => 'other', 'computed' => ['other_ster', 'other_iucd', 'other_antara', 'other_chhaya', 'other_condom']],
                ],
                'rows' => [
                    ['key' => '0', 'label' => '0 Child'],
                    ['key' => '1', 'label' => '1 Child'],
                    ['key' => '2', 'label' => '2 Children'],
                    ['key' => '3', 'label' => '3 Children'],
                    ['key' => '4_plus', 'label' => '4 and above'],
                ],
                'page' => 6,
            ],
        ];
    }

    /**
     * Collect all editable cell keys defined in the schema (for validation & sanitization).
     *
     * @return array<int, string>
     */
    public static function allowedCellKeys(): array
    {
        $schema = self::schema();
        $keys = [];

        foreach (['fw_sections', 'delivery_sections', 'mtp_sections'] as $group) {
            foreach ($schema[$group] as $section) {
                $cols = array_column($section['columns'], 'key');
                foreach ($section['rows'] as $row) {
                    if (!empty($row['is_header']) || !empty($row['is_total'])) {
                        continue;
                    }
                    foreach ($cols as $col) {
                        $keys[] = "{$section['id']}.{$row['key']}.{$col}";
                    }
                }
            }
        }

        foreach ($schema['demographic_sections'] as $section) {
            $cols = array_column(
                array_filter($section['columns'], fn ($c) => empty($c['computed'])),
                'key'
            );
            foreach ($section['rows'] as $row) {
                if (!empty($row['is_total'])) {
                    continue;
                }
                foreach ($cols as $col) {
                    $keys[] = "{$section['id']}.{$row['key']}.{$col}";
                }
            }
        }

        foreach (['coverage_delivered', 'coverage_abortions'] as $covKey) {
            $section = $schema[$covKey];
            $cols = array_column(
                array_filter($section['columns'], fn ($c) => empty($c['computed'])),
                'key'
            );
            foreach ($section['rows'] as $row) {
                foreach ($cols as $col) {
                    $keys[] = "{$section['id']}.{$row['key']}.{$col}";
                }
            }
        }

        return $keys;
    }

    /**
     * Resolve and sanitize a YYYY-MM month parameter (defaults to current month in hospital timezone).
     */
    public function resolveMonth(?string $rawMonth): string
    {
        $tz = config('app.timezone') ?: 'Asia/Kolkata';
        $month = trim((string) $rawMonth);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $month;
        }

        return Carbon::now($tz)->format('Y-m');
    }

    /**
     * Build the complete "During the Month" payload for the selected month,
     * merging live DB auto-computed counts with saved manual overrides.
     *
     * @return array<string, mixed>
     */
    public function build(?string $rawMonth = null): array
    {
        $tz = config('app.timezone') ?: 'Asia/Kolkata';
        $month = $this->resolveMonth($rawMonth);
        $start = Carbon::createFromFormat('Y-m', $month, $tz)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $startStr = $start->format('Y-m-d H:i:s');
        $endStr = $end->format('Y-m-d H:i:s');

        $saved = FamilyWelfareMonthlyReport::with('updater:id,name')
            ->where('report_month', $month)
            ->first();

        $institutionName = trim((string) ($saved?->institution_name ?? '')) ?: self::DEFAULT_INSTITUTION;
        $remarks = (string) ($saved?->remarks ?? '');
        $allowedKeys = array_flip(self::allowedCellKeys());

        $overrides = [];
        foreach ((array) ($saved?->overrides ?? []) as $key => $val) {
            if (isset($allowedKeys[$key]) && is_numeric($val) && (int) $val >= 0) {
                $overrides[$key] = (int) $val;
            }
        }

        [$autoValues, $autoSummary] = $this->computeAutoValues($startStr, $endStr);

        $values = [];
        foreach ($allowedKeys as $key => $_) {
            $values[$key] = array_key_exists($key, $overrides)
                ? $overrides[$key]
                : ($autoValues[$key] ?? 0);
        }

        $schema = self::schema();

        return [
            'month' => $month,
            'month_label' => $start->format('F Y'),
            'period_from' => $start->toDateString(),
            'period_to' => $end->toDateString(),
            'institution_name' => $institutionName,
            'remarks' => $remarks,
            'updated_at' => $saved?->updated_at?->toIso8601String(),
            'updated_by_name' => $saved?->updater?->name,
            'overrides_count' => count($overrides),
            'auto_summary' => $autoSummary,
            'schema' => $schema,
            'auto_values' => $autoValues,
            'overrides' => (object) $overrides,
            'values' => $values,
            'computed' => $this->computeDerivedTotals($schema, $values),
        ];
    }

    /**
     * Compute all live values derivable from admissions & newborns for [startStr, endStr].
     *
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    protected function computeAutoValues(string $startStr, string $endStr): array
    {
        $auto = [];
        $inc = static function (string $key, int $by = 1) use (&$auto): void {
            if ($by === 0) {
                return;
            }
            $auto[$key] = ($auto[$key] ?? 0) + $by;
        };

        $summary = [
            'deliveries' => 0,
            'live_births' => 0,
            'still_births' => 0,
            'twins' => 0,
            'lbw' => 0,
            'lscs_night' => 0,
            'sterilisation' => 0,
            'iucd' => 0,
            'mtp' => 0,
            'other_abortions' => 0,
        ];

        // 1. Obstetric Delivery & Birth cohort — strictly filtered by newborn birth_at
        //    (falling back to procedure_at -> admission_at only when birth_at is absent).
        $deliveryAdmissions = Admission::query()
            ->with('newborns')
            ->where('status', '!=', 'superseded')
            ->where(function ($q) {
                $q->whereNull('format')->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
            })
            ->where(function ($q) {
                $q->where('surgery_type', Admission::WORKFLOW_DELIVERY)
                    ->orWhereHas('newborns');
            })
            ->where(function ($q) use ($startStr, $endStr) {
                $q->whereHas('newborns', fn ($nb) => $nb->whereBetween('birth_at', [$startStr, $endStr]))
                    ->orWhere(function ($fb) use ($startStr, $endStr) {
                        $fb->whereDoesntHave('newborns', fn ($nb) => $nb->whereNotNull('birth_at'))
                            ->where(function ($dt) use ($startStr, $endStr) {
                                $dt->whereBetween('procedure_at', [$startStr, $endStr])
                                    ->orWhere(function ($adm) use ($startStr, $endStr) {
                                        $adm->whereNull('procedure_at')
                                            ->whereBetween('admission_at', [$startStr, $endStr]);
                                    });
                            });
                    });
            })
            ->get();

        foreach ($deliveryAdmissions as $adm) {
            $classification = $this->deliveryReportService->classifyAdmission($adm);
            if ($classification['is_mtp']) {
                continue;
            }

            $newborns = $adm->newborns ?? collect();
            $hasBirthInWindow = $newborns->filter(function ($nb) use ($startStr, $endStr) {
                if (!$nb->birth_at) {
                    return false;
                }
                $ts = Carbon::parse($nb->birth_at)->format('Y-m-d H:i:s');
                return $ts >= $startStr && $ts <= $endStr;
            });
            $scopedBabies = $hasBirthInWindow->isNotEmpty()
                ? $hasBirthInWindow
                : $newborns->filter(fn ($nb) => !$nb->birth_at);

            $deliverySexCol = $this->resolvePrimarySexCol($scopedBabies);
            $modeKey = $this->classifyDeliveryModeKey($adm);
            $ageKey = $this->mapDeliveryAgeRowKey($adm->age);
            $orderKey = $this->mapOrderRowKey($adm, $classification['gravida_group']);
            $covChildKey = $this->mapCoverageDeliveredChildKey($adm, $classification['gravida_group'], $this->isStillBirthAdmission($adm));
            $isStillBirth = $this->isStillBirthAdmission($adm);

            $summary['deliveries']++;
            if ($scopedBabies->count() >= 2 || $classification['is_twins']) {
                $summary['twins']++;
            }

            $inc("del_mode.{$modeKey}.{$deliverySexCol}");

            if ($ageKey !== null) {
                $inc("del_age.{$ageKey}.{$deliverySexCol}");
            }

            if ($orderKey !== null && !$isStillBirth) {
                $inc("del_order.{$orderKey}.{$deliverySexCol}");
            }

            if ($covChildKey !== null) {
                $inc("cov_del.{$covChildKey}.total_deliveries");
            }

            // C-Section performed at night (8 PM – 8 AM)
            if (in_array($modeKey, ['b', 'c'], true)) {
                $csTimestamp = $adm->procedure_at ?: ($scopedBabies->first()?->birth_at ?? $adm->admission_at);
                if ($csTimestamp) {
                    $hour = Carbon::parse($csTimestamp)->hour;
                    if ($hour >= 20 || $hour < 8) {
                        $inc("birth_details.e.{$deliverySexCol}");
                        $summary['lscs_night']++;
                    }
                }
            }

            // Newborn-level details (each baby counted individually)
            foreach ($scopedBabies as $nb) {
                $babySexCol = $this->normalizeSexCol($nb->sex);
                $babyText = strtolower(trim(($nb->notes ?? '') . ' ' . ($nb->neonatal_care ?? '')));
                $babyStill = $isStillBirth || (bool) preg_match('/\b(still\s*birth|still\s*born|iud|intra\s*uterine\s*death|fetal\s*demise|macerated|fresh\s*sb)\b/i', $babyText);

                if ($babyStill) {
                    $inc("birth_details.a.{$babySexCol}");
                    $summary['still_births']++;
                } else {
                    $summary['live_births']++;
                }

                $weight = $nb->birth_weight_kg !== null ? (float) $nb->birth_weight_kg : 0.0;
                if ($weight > 0) {
                    $inc("birth_details.b.{$babySexCol}");
                    if ($weight < 2.5) {
                        $inc("birth_details.c.{$babySexCol}");
                        $summary['lbw']++;
                    }
                }
            }

            if ($scopedBabies->isEmpty() && $isStillBirth) {
                $inc("birth_details.a.{$deliverySexCol}");
                $summary['still_births']++;
            }
        }

        // 2. Family Welfare Procedures (Sterilisation, IUCD, MTP, Other Abortions)
        //    Scoped by procedure_at -> earliest birth_at -> admission_at inside selected month.
        $procedureAdmissions = Admission::query()
            ->with('newborns')
            ->where('status', '!=', 'superseded')
            ->where(function ($q) {
                $q->whereNull('format')->orWhere('format', '!=', Admission::FORMAT_CANCELLED);
            })
            ->where(function ($q) use ($startStr, $endStr) {
                $q->whereBetween('procedure_at', [$startStr, $endStr])
                    ->orWhere(function ($fb) use ($startStr, $endStr) {
                        $fb->whereNull('procedure_at')
                            ->whereHas('newborns', fn ($nb) => $nb->whereBetween('birth_at', [$startStr, $endStr]));
                    })
                    ->orWhere(function ($fb2) use ($startStr, $endStr) {
                        $fb2->whereNull('procedure_at')
                            ->whereDoesntHave('newborns', fn ($nb) => $nb->whereNotNull('birth_at'))
                            ->whereBetween('admission_at', [$startStr, $endStr]);
                    });
            })
            ->get();

        foreach ($procedureAdmissions as $adm) {
            $text = $this->clinicalText($adm);
            if ($text === '') {
                continue;
            }

            $residence = $this->classifyResidence($adm);
            $classification = $this->deliveryReportService->classifyAdmission($adm);
            $isDelivery = $adm->surgery_type === Admission::WORKFLOW_DELIVERY
                || ($adm->newborns && $adm->newborns->count() > 0);
            $isMtp = $classification['is_mtp'];
            $isOtherAbortion = !$isMtp && !$isDelivery && $this->isOtherAbortion($text);

            $demoAgeKey = $this->mapDemoAgeKey($adm->age);
            $livingKey = $this->parseLivingChildrenKey($adm);
            $covChildDelKey = $this->mapCoverageDeliveredChildKey($adm, $classification['gravida_group'], $this->isStillBirthAdmission($adm));
            $covChildAbKey = $this->mapCoverageAbortionChildKey($adm, $classification['gravida_group']);

            // Male Sterilisation
            $isMale = strtolower(trim((string) $adm->sex)) === 'male';
            if ($isMale && preg_match('/\b(nsv|no[\s-]*scalpel\s+vasectomy)\b/i', $text)) {
                $inc("male_ster.b.{$residence}");
                $this->incDemographic($inc, 'vas_nsv', $demoAgeKey, $livingKey);
                $summary['sterilisation']++;
            } elseif ($isMale && preg_match('/\bvasectomy\b/i', $text)) {
                $inc("male_ster.a.{$residence}");
                $this->incDemographic($inc, 'vas_nsv', $demoAgeKey, $livingKey);
                $summary['sterilisation']++;
            }

            // Female Sterilisation
            $sterDetected = !$isMale && (bool) preg_match(
                '/\b(sterili[sz]ation|tubectomy|tubal\s+ligation|b\/l\s*tubal|b\/l\s*tl|pps\b|post[\s-]*partum\s+steril|mini[\s-]*lap|tat\b|falope|laparoscopic\s+(?:steril|tubal|tl|occlusion))\b/i',
                $text
            );
            $isLap = (bool) preg_match('/\b(laparoscop|lap\.?\s*(?:tl|steril|tubal))\b/i', $text);
            $sterDemoCol = null;

            if ($sterDetected) {
                if ($isMtp) {
                    if ($isLap) {
                        $inc("female_ster.i.{$residence}");
                        $inc("mtp_contra.b.{$residence}");
                        $sterDemoCol = 'lap';
                    } else {
                        $inc("female_ster.e.{$residence}");
                        $inc("mtp_contra.a.{$residence}");
                        $sterDemoCol = 'minilap_tat';
                    }
                } elseif ($isDelivery) {
                    $inc("female_ster.a.{$residence}");
                    $sterDemoCol = 'tub';
                    if ($covChildDelKey !== null) {
                        $inc("cov_del.{$covChildDelKey}.sterilisation");
                    }
                } elseif ($isLap) {
                    $inc("female_ster.g.{$residence}");
                    $sterDemoCol = 'lap';
                } else {
                    $inc("female_ster.c.{$residence}");
                    $sterDemoCol = 'minilap_tat';
                }

                $this->incDemographic($inc, $sterDemoCol, $demoAgeKey, $livingKey);
                $summary['sterilisation']++;
            }

            // IUCD Removal
            $isIucdRemoval = (bool) preg_match('/\b(iucd|cu[\s-]*t|copper[\s-]*t|ppiucd)\s*(?:removal|removed|extraction)\b|\bremoval\s+of\s+(?:iucd|cu[\s-]*t|copper[\s-]*t)\b/i', $text);
            if ($isIucdRemoval) {
                if ($isDelivery || stripos($text, 'ppiucd') !== false) {
                    $inc("iucd_removal.a.{$residence}");
                } else {
                    $inc("iucd_removal.b.{$residence}");
                }
            }

            // IUCD Insertion
            $hasIucdInsert = !$isIucdRemoval && (bool) preg_match('/\b(pp[\s-]*iucd|pa[\s-]*iucd|iucd|cu[\s-]*t\s*380|cu[\s-]*t\s*375|copper[\s-]*t|multiload)\b/i', $text);
            if ($hasIucdInsert) {
                $cuCol = preg_match('/\b(375|multiload)\b/i', $text) ? 'c375' : 'c380a';
                if ($isDelivery || preg_match('/\bpp[\s-]*iucd\b/i', $text)) {
                    $inc("iucd_insertion.c.{$cuCol}");
                    $this->incDemographic($inc, 'ppiucd', $demoAgeKey, $livingKey);
                    if ($covChildDelKey !== null) {
                        $inc("cov_del.{$covChildDelKey}.ppiucd");
                    }
                    if ($this->classifyDeliveryModeKey($adm) === 'b' || $this->classifyDeliveryModeKey($adm) === 'c' || preg_match('/intra[\s-]*(?:ca?esarean|lscs)/i', $text)) {
                        $inc("ppiucd_breakup.c.{$cuCol}");
                    } elseif (preg_match('/10\s*min/i', $text)) {
                        $inc("ppiucd_breakup.a.{$cuCol}");
                    } else {
                        $inc("ppiucd_breakup.b.{$cuCol}");
                    }
                } elseif ($isMtp || $isOtherAbortion || preg_match('/\bpa[\s-]*iucd\b/i', $text)) {
                    $inc("iucd_insertion.e.{$cuCol}");
                    $this->incDemographic($inc, 'paiucd', $demoAgeKey, $livingKey);
                    if ($isMtp) {
                        $inc("mtp_contra.c.{$residence}");
                    }
                } else {
                    $inc("iucd_insertion.a.{$cuCol}");
                    $this->incDemographic($inc, 'interval_iucd', $demoAgeKey, $livingKey);
                }
                $summary['iucd']++;
            }

            // MTP Section
            if ($isMtp) {
                $summary['mtp']++;
                $inc("mtp_total.a.{$residence}");

                $techKey = $this->classifyMtpTechniqueKey($text);
                $inc("mtp_tech.{$techKey}.{$residence}");

                if ($techKey === 'a') {
                    $inc("mma_kit.a.{$residence}");
                }

                $durKey = $this->classifyMtpDurationKey($text, $techKey === 'a');
                if ($durKey !== null) {
                    $inc("mtp_duration.{$durKey}.{$residence}");
                }

                $mtpAgeKey = $this->mapMtpAgeRowKey($adm->age);
                if ($mtpAgeKey !== null) {
                    $inc("mtp_age.{$mtpAgeKey}.{$residence}");
                }

                if (!$sterDetected && !$hasIucdInsert) {
                    if (preg_match('/\b(chhaya|oc\s*pill|oral\s+contraceptive)\b/i', $text)) {
                        $inc("mtp_contra.d.{$residence}");
                    } elseif (preg_match('/\b(condom|nirodh)\b/i', $text)) {
                        $inc("mtp_contra.e.{$residence}");
                    } elseif (preg_match('/\bantara\b/i', $text)) {
                        $inc("mtp_contra.f.{$residence}");
                    } else {
                        $inc("mtp_contra.g.{$residence}");
                    }
                }

                if ($livingKey !== null) {
                    $inc("mtp_living.{$livingKey}.{$residence}");
                }

                if ($covChildAbKey !== null) {
                    $inc("cov_ab.{$covChildAbKey}.mtp_total");
                    if ($sterDetected) {
                        $inc("cov_ab.{$covChildAbKey}.mtp_ster");
                    } elseif ($hasIucdInsert) {
                        $inc("cov_ab.{$covChildAbKey}.mtp_iucd");
                    } elseif (preg_match('/\bantara\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.mtp_antara");
                    } elseif (preg_match('/\b(chhaya|oc\s*pill)\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.mtp_chhaya");
                    } elseif (preg_match('/\b(condom|nirodh)\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.mtp_condom");
                    }
                }
            } elseif ($isOtherAbortion) {
                $summary['other_abortions']++;
                if ($covChildAbKey !== null) {
                    $inc("cov_ab.{$covChildAbKey}.other_total");
                    if ($sterDetected) {
                        $inc("cov_ab.{$covChildAbKey}.other_ster");
                    } elseif ($hasIucdInsert) {
                        $inc("cov_ab.{$covChildAbKey}.other_iucd");
                    } elseif (preg_match('/\bantara\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.other_antara");
                    } elseif (preg_match('/\b(chhaya|oc\s*pill)\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.other_chhaya");
                    } elseif (preg_match('/\b(condom|nirodh)\b/i', $text)) {
                        $inc("cov_ab.{$covChildAbKey}.other_condom");
                    }
                }
            }
        }

        return [$auto, $summary];
    }

    /**
     * Compute every derived subtotal, row total, column total, and grand total from merged values.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, int>  $values
     * @return array<string, mixed>
     */
    public function computeDerivedTotals(array $schema, array $values): array
    {
        $rowTotals = [];
        $sectionTotals = [];

        foreach (['fw_sections', 'delivery_sections', 'mtp_sections'] as $group) {
            foreach ($schema[$group] as $section) {
                $sid = $section['id'];
                $cols = array_column($section['columns'], 'key');
                $isSingle = !empty($section['single_column']);

                $computedRows = [];
                foreach ($section['rows'] as $row) {
                    if (!empty($row['is_header'])) {
                        continue;
                    }
                    $rk = $row['key'];
                    if (!empty($row['is_total']) && !empty($row['sum'])) {
                        $sumCols = [];
                        $rowSum = 0;
                        foreach ($cols as $col) {
                            $cVal = 0;
                            foreach ($row['sum'] as $srcRow) {
                                $cVal += (int) ($values["{$sid}.{$srcRow}.{$col}"] ?? 0);
                            }
                            $sumCols[$col] = $cVal;
                            $rowSum += $cVal;
                        }
                        $computedRows[$rk] = ['cols' => $sumCols, 'total' => $rowSum];
                    } else {
                        $rowSum = 0;
                        foreach ($cols as $col) {
                            $rowSum += (int) ($values["{$sid}.{$rk}.{$col}"] ?? 0);
                        }
                        $rowTotals["{$sid}.{$rk}"] = $isSingle ? $rowSum : $rowSum;
                    }
                }

                $footerTotals = [];
                foreach ($section['totals'] as $tot) {
                    $sumCols = [];
                    $grand = 0;
                    foreach ($cols as $col) {
                        $cVal = 0;
                        foreach ($tot['sum'] as $srcRow) {
                            $cVal += (int) ($values["{$sid}.{$srcRow}.{$col}"] ?? 0);
                        }
                        $sumCols[$col] = $cVal;
                        $grand += $cVal;
                    }
                    $footerTotals[$tot['key']] = ['cols' => $sumCols, 'total' => $grand];
                }

                $sectionTotals[$sid] = [
                    'subtotal_rows' => $computedRows,
                    'totals' => $footerTotals,
                ];
            }
        }

        // Demographic matrix sections (I–IV)
        $demoComputed = [];
        foreach ($schema['demographic_sections'] as $section) {
            $sid = $section['id'];
            $cols = $section['columns'];
            $editableCols = array_values(array_filter($cols, fn ($c) => empty($c['computed'])));
            $rowsOut = [];

            foreach ($section['rows'] as $row) {
                $rk = $row['key'];
                if (!empty($row['is_total']) && !empty($row['sum'])) {
                    $colVals = [];
                    foreach ($editableCols as $c) {
                        $s = 0;
                        foreach ($row['sum'] as $srcRow) {
                            $s += (int) ($values["{$sid}.{$srcRow}.{$c['key']}"] ?? 0);
                        }
                        $colVals[$c['key']] = $s;
                    }
                    foreach ($cols as $c) {
                        if (!empty($c['computed'])) {
                            $colVals[$c['key']] = array_sum(array_map(fn ($k) => $colVals[$k] ?? 0, $c['computed']));
                        }
                    }
                    $rowsOut[$rk] = $colVals;
                } else {
                    $colVals = [];
                    foreach ($editableCols as $c) {
                        $colVals[$c['key']] = (int) ($values["{$sid}.{$rk}.{$c['key']}"] ?? 0);
                    }
                    foreach ($cols as $c) {
                        if (!empty($c['computed'])) {
                            $colVals[$c['key']] = array_sum(array_map(fn ($k) => $colVals[$k] ?? 0, $c['computed']));
                        }
                    }
                    $rowsOut[$rk] = $colVals;
                }
            }

            $totalsOut = [];
            foreach ($section['totals'] as $tot) {
                $colVals = [];
                foreach ($cols as $c) {
                    $s = 0;
                    foreach ($tot['sum'] as $srcRow) {
                        $s += (int) ($rowsOut[$srcRow][$c['key']] ?? 0);
                    }
                    $colVals[$c['key']] = $s;
                }
                $totalsOut[$tot['key']] = $colVals;
            }

            $demoComputed[$sid] = ['rows' => $rowsOut, 'totals' => $totalsOut];
        }

        // Coverage tables (Page 6)
        $coverageComputed = [];
        foreach (['coverage_delivered', 'coverage_abortions'] as $covKey) {
            $section = $schema[$covKey];
            $sid = $section['id'];
            $cols = $section['columns'];
            $rowsOut = [];
            $colSums = array_fill_keys(array_column($cols, 'key'), 0);

            foreach ($section['rows'] as $row) {
                $rk = $row['key'];
                $colVals = [];
                foreach ($cols as $c) {
                    if (empty($c['computed'])) {
                        $colVals[$c['key']] = (int) ($values["{$sid}.{$rk}.{$c['key']}"] ?? 0);
                    }
                }
                foreach ($cols as $c) {
                    if (!empty($c['computed'])) {
                        $colVals[$c['key']] = array_sum(array_map(fn ($k) => $colVals[$k] ?? 0, $c['computed']));
                    }
                    $colSums[$c['key']] += $colVals[$c['key']];
                }
                $rowsOut[$rk] = $colVals;
            }

            $coverageComputed[$sid] = ['rows' => $rowsOut, 'total' => $colSums];
        }

        return [
            'row_totals' => $rowTotals,
            'sections' => $sectionTotals,
            'demographics' => $demoComputed,
            'coverage' => $coverageComputed,
        ];
    }

    /**
     * Build flat CSV rows containing every "During the Month" table.
     *
     * @param  array<string, mixed>  $report
     * @return array<int, array<int, string|int>>
     */
    public function buildCsvRows(array $report): array
    {
        $schema = $report['schema'];
        $values = $report['values'];
        $computed = $report['computed'];
        $out = [];

        $out[] = ['INSTITUTIONAL MONTHLY PROGRESS REPORT ON FAMILY WELFARE PROGRAMME (PRIVATE FACILITIES)'];
        $out[] = ['Name of the Institution', $report['institution_name'], 'Month', $report['month_label']];
        $out[] = ['Scope', 'During the Month ONLY'];
        $out[] = [];

        foreach (['fw_sections' => 'FAMILY WELFARE PROGRAMME', 'delivery_sections' => 'INSTITUTIONAL DELIVERY REPORT', 'mtp_sections' => 'MEDICAL TERMINATION OF PREGNANCY [MTP]'] as $group => $groupTitle) {
            $out[] = [$groupTitle];
            foreach ($schema[$group] as $section) {
                $sid = $section['id'];
                $cols = $section['columns'];
                $isSingle = !empty($section['single_column']);
                $header = ['Sl. No.', $section['title'] ?: 'Particulars'];
                foreach ($cols as $c) {
                    $header[] = $c['label'];
                }
                if (!$isSingle) {
                    $header[] = 'Total';
                }
                $out[] = $header;

                foreach ($section['rows'] as $row) {
                    if (!empty($row['is_header'])) {
                        $out[] = [$row['sl'] ?? '', $row['label']];
                        continue;
                    }
                    $rk = $row['key'];
                    $line = [$row['sl'] ?? '', $row['label']];
                    if (!empty($row['is_total'])) {
                        $sub = $computed['sections'][$sid]['subtotal_rows'][$rk] ?? ['cols' => [], 'total' => 0];
                        foreach ($cols as $c) {
                            $line[] = (int) ($sub['cols'][$c['key']] ?? 0);
                        }
                        if (!$isSingle) {
                            $line[] = (int) $sub['total'];
                        }
                    } else {
                        foreach ($cols as $c) {
                            $line[] = (int) ($values["{$sid}.{$rk}.{$c['key']}"] ?? 0);
                        }
                        if (!$isSingle) {
                            $line[] = (int) ($computed['row_totals']["{$sid}.{$rk}"] ?? 0);
                        }
                    }
                    $out[] = $line;
                }

                foreach ($section['totals'] as $tot) {
                    $totData = $computed['sections'][$sid]['totals'][$tot['key']] ?? ['cols' => [], 'total' => 0];
                    $line = [$tot['sl'] ?? '', $tot['label']];
                    foreach ($cols as $c) {
                        $line[] = (int) ($totData['cols'][$c['key']] ?? 0);
                    }
                    if (!$isSingle) {
                        $line[] = (int) $totData['total'];
                    }
                    $out[] = $line;
                }
                $out[] = [];
            }
        }

        $out[] = ['INSTITUTIONAL FAMILY WELFARE ACCEPTORS - DEMOGRAPHIC CLASSIFICATION (DURING THE MONTH)'];
        foreach ($schema['demographic_sections'] as $section) {
            $sid = $section['id'];
            $cols = $section['columns'];
            $out[] = array_merge([$section['sl'], $section['title']], array_column($cols, 'label'));
            foreach ($section['rows'] as $row) {
                $rVals = $computed['demographics'][$sid]['rows'][$row['key']] ?? [];
                $out[] = array_merge(['', $row['label']], array_map(fn ($c) => (int) ($rVals[$c['key']] ?? 0), $cols));
            }
            foreach ($section['totals'] as $tot) {
                $tVals = $computed['demographics'][$sid]['totals'][$tot['key']] ?? [];
                $out[] = array_merge(['', $tot['label']], array_map(fn ($c) => (int) ($tVals[$c['key']] ?? 0), $cols));
            }
            $out[] = [];
        }

        foreach (['coverage_delivered', 'coverage_abortions'] as $covKey) {
            $section = $schema[$covKey];
            $sid = $section['id'];
            $cols = $section['columns'];
            $out[] = [$section['title']];
            $out[] = array_merge(['Category'], array_map(fn ($c) => (isset($c['group']) ? strtoupper($c['group']) . ' - ' : '') . $c['label'], $cols));
            foreach ($section['rows'] as $row) {
                $rVals = $computed['coverage'][$sid]['rows'][$row['key']] ?? [];
                $out[] = array_merge([$row['label']], array_map(fn ($c) => (int) ($rVals[$c['key']] ?? 0), $cols));
            }
            $tVals = $computed['coverage'][$sid]['total'] ?? [];
            $out[] = array_merge(['Total'], array_map(fn ($c) => (int) ($tVals[$c['key']] ?? 0), $cols));
            $out[] = [];
        }

        return $out;
    }

    /**
     * Increment demographic classification cells (Age Group & Living Children when known).
     */
    protected function incDemographic(callable $inc, string $methodCol, ?string $demoAgeKey, ?string $livingKey): void
    {
        if ($demoAgeKey !== null) {
            $inc("demo_age.{$demoAgeKey}.{$methodCol}");
        }
        if ($livingKey !== null) {
            $inc("demo_living.{$livingKey}.{$methodCol}");
        }
    }

    protected function clinicalText(Admission $adm): string
    {
        return trim(implode("\n", array_filter([
            $adm->diagnosis,
            $adm->procedure_done,
            $adm->procedure_name,
            $adm->post_operative_diagnosis,
            $adm->icd_code,
            $adm->clinical_history,
            $adm->findings,
        ])));
    }

    protected function classifyResidence(Admission $adm): string
    {
        $addr = trim(implode(' ', array_filter([
            $adm->address,
            $adm->address_line1,
            $adm->address_line2,
            $adm->address_line3,
        ])));

        if ($addr === '') {
            return 'urban';
        }

        $isRural = (bool) preg_match('/\b(rural|vill?(?:age)?|panchayat|gram|p\.?o\.?|post|halli|patti|puram|kuppam|palayam|thottam)\b/i', $addr);
        $isUrban = (bool) preg_match('/\b(urban|town|municipal|municipality|corporation|city)\b/i', $addr);

        if ($isRural && !$isUrban) {
            return 'rural';
        }

        return 'urban';
    }

    protected function normalizeSexCol(?string $sex): string
    {
        $s = strtolower(trim((string) $sex));
        return in_array($s, ['male', 'boy', 'm'], true) ? 'male' : 'female';
    }

    protected function resolvePrimarySexCol(Collection $babies): string
    {
        $first = $babies->first();
        return $this->normalizeSexCol($first?->sex ?? null);
    }

    protected function classifyDeliveryModeKey(Admission $adm): string
    {
        $proc = strtolower(trim(implode(' ', array_filter([
            $adm->procedure_done,
            $adm->procedure_name,
            $adm->diagnosis,
            $adm->icd_code,
        ]))));

        if (preg_match('/\b(lscs|caesarean|cesarean|c[\s-]*section|o82)\b/i', $proc)) {
            if (preg_match('/\b(elective|el\.?\s*lscs|planned)\b/i', $proc) && !preg_match('/\b(emergency|em\.?\s*lscs|stat)\b/i', $proc)) {
                return 'c';
            }
            return 'b';
        }

        if (preg_match('/\b(forceps|vacuum|ventouse|assisted|instrumental|o81)\b/i', $proc)) {
            return 'd';
        }

        return 'a';
    }

    protected function isStillBirthAdmission(Admission $adm): bool
    {
        $hay = strtolower(trim(implode(' ', array_filter([
            $adm->diagnosis,
            $adm->procedure_done,
            $adm->procedure_name,
            $adm->findings,
            $adm->post_operative_diagnosis,
        ]))));

        return (bool) preg_match('/\b(still\s*birth|still\s*born|iud\b|intra[\s-]*uterine\s+death|fetal\s+demise|macerated|fresh\s+sb)\b/i', $hay);
    }

    protected function isOtherAbortion(string $text): bool
    {
        return (bool) preg_match('/\b(incomplete\s+abortion|missed\s+abortion|spontaneous\s+abortion|septic\s+abortion|blighted\s+ovum|inevitable\s+abortion|threatened\s+abortion|anembryonic|o02|o03|o05|o06)\b/i', $text);
    }

    protected function parseAgeYears(mixed $age): ?int
    {
        if ($age === null) {
            return null;
        }
        if (preg_match('/(\d{1,3})/', (string) $age, $m)) {
            $n = (int) $m[1];
            return ($n > 0 && $n < 120) ? $n : null;
        }

        return null;
    }

    protected function mapDeliveryAgeRowKey(mixed $age): ?string
    {
        $n = $this->parseAgeYears($age);
        if ($n === null) {
            return null;
        }
        if ($n < 20) return 'a';
        if ($n <= 24) return 'b';
        if ($n <= 29) return 'c';
        if ($n <= 34) return 'd';
        if ($n <= 39) return 'e';
        if ($n <= 44) return 'f';
        return 'g';
    }

    protected function mapDemoAgeKey(mixed $age): ?string
    {
        $n = $this->parseAgeYears($age);
        if ($n === null) {
            return null;
        }
        if ($n < 20) return '15_19';
        if ($n <= 24) return '20_24';
        if ($n <= 29) return '25_29';
        if ($n <= 34) return '30_34';
        if ($n <= 39) return '35_39';
        if ($n <= 44) return '40_44';
        return '45_49';
    }

    protected function mapMtpAgeRowKey(mixed $age): ?string
    {
        $n = $this->parseAgeYears($age);
        if ($n === null) {
            return null;
        }
        if ($n < 15) return 'a';
        if ($n <= 19) return 'b';
        if ($n <= 24) return 'c';
        if ($n <= 29) return 'd';
        if ($n <= 34) return 'e';
        if ($n <= 39) return 'f';
        if ($n <= 44) return 'g';
        return 'h';
    }

    protected function mapOrderRowKey(Admission $adm, ?string $gravidaGroup): ?string
    {
        if ($gravidaGroup === DeliveryReportService::CATEGORY_G5) {
            $text = implode(' ', array_filter([$adm->diagnosis, $adm->clinical_history, $adm->examination]));
            if (preg_match('/(?<![A-Z0-9])G\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m) && (int) $m[1] >= 6) {
                return 'f';
            }
            return 'e';
        }

        return match ($gravidaGroup) {
            DeliveryReportService::CATEGORY_PRIMI => 'a',
            DeliveryReportService::CATEGORY_G2 => 'b',
            DeliveryReportService::CATEGORY_G3 => 'c',
            DeliveryReportService::CATEGORY_G4 => 'd',
            default => $this->parseOrderFallback($adm),
        };
    }

    protected function parseOrderFallback(Admission $adm): ?string
    {
        $text = implode(' ', array_filter([$adm->diagnosis, $adm->clinical_history, $adm->examination]));
        if (preg_match('/(?:\b|(?<=\d))G\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m)) {
            $g = (int) $m[1];
            if ($g >= 6) return 'f';
            if ($g === 5) return 'e';
            if ($g === 4) return 'd';
            if ($g === 3) return 'c';
            if ($g === 2) return 'b';
            if ($g === 1) return 'a';
        }
        if (preg_match('/(?:\b|(?<=\d))P\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m)) {
            $p = (int) $m[1];
            if ($p >= 5) return 'f';
            if ($p === 4) return 'e';
            if ($p === 3) return 'd';
            if ($p === 2) return 'c';
            if ($p === 1) return 'b';
            if ($p === 0) return 'a';
        }

        return null;
    }

    protected function mapCoverageDeliveredChildKey(Admission $adm, ?string $gravidaGroup, bool $isStillBirth = false): ?string
    {
        $text = implode(' ', array_filter([$adm->diagnosis, $adm->clinical_history, $adm->examination]));
        $count = null;
        if (preg_match('/(?:\b|(?<=\d))L\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m)) {
            // Prior living children recorded on admission diagnosis (e.g. G2P1L1) plus this delivery's live birth
            $count = (int) $m[1] + ($isStillBirth ? 0 : 1);
        } elseif ($gravidaGroup !== null) {
            $count = match ($gravidaGroup) {
                DeliveryReportService::CATEGORY_PRIMI => 1,
                DeliveryReportService::CATEGORY_G2 => 2,
                DeliveryReportService::CATEGORY_G3 => 3,
                DeliveryReportService::CATEGORY_G4, DeliveryReportService::CATEGORY_G5 => 4,
                default => null,
            };
        }

        if ($count === null) {
            return null;
        }
        if ($count <= 1) return '0_1';
        if ($count === 2) return '2';
        if ($count === 3) return '3';
        return '4_plus';
    }

    protected function mapCoverageAbortionChildKey(Admission $adm, ?string $gravidaGroup): ?string
    {
        $text = implode(' ', array_filter([$adm->diagnosis, $adm->clinical_history, $adm->examination]));
        $count = null;
        if (preg_match('/(?:\b|(?<=\d))L\s*[-]?\s*(\d{1,2})(?![0-9])/i', $text, $m)) {
            $count = (int) $m[1];
        } elseif ($gravidaGroup === DeliveryReportService::CATEGORY_PRIMI) {
            $count = 0;
        }

        if ($count === null) {
            return null;
        }
        if ($count <= 0) return '0';
        if ($count === 1) return '1';
        if ($count === 2) return '2';
        if ($count === 3) return '3';
        return '4_plus';
    }

    protected function parseLivingChildrenKey(Admission $adm): ?string
    {
        $text = implode(' ', array_filter([$adm->diagnosis, $adm->clinical_history, $adm->examination]));
        if (preg_match('/(\d)\s*[MB]\s*[,\/+\s&]*\s*(\d)\s*[FG]/i', $text, $m)) {
            $male = (int) $m[1];
            $female = (int) $m[2];
            $total = $male + $female;
            if ($total === 0) return '0';
            if ($total >= 4) return '4_plus';
            return "{$male}_{$female}";
        }
        if (preg_match('/\b(L\s*0|PRIMI|G1P0)\b/i', $text)) {
            return '0';
        }

        return null;
    }

    protected function classifyMtpTechniqueKey(string $text): string
    {
        if (preg_match('/\b(mma|mifepristone|misoprostol|medical\s+method|medical\s+abortion)\b/i', $text)) {
            return 'a';
        }
        if (preg_match('/\b(mva|manual\s+vacuum)\b/i', $text)) {
            return 'b';
        }
        if (preg_match('/\b(eva|electric\s+vacuum|suction\s+evacuation|s\s*&\s*e)\b/i', $text)) {
            return 'c';
        }
        if (preg_match('/\b(d\s*&\s*c|dilatation\s+and\s+curettage|curettage)\b/i', $text)) {
            return 'd';
        }

        return 'e';
    }

    protected function classifyMtpDurationKey(string $text, bool $isMma): ?string
    {
        if (!preg_match('/(\d{1,2})\s*(?:weeks?|wks?)\b/i', $text, $m)) {
            return null;
        }
        $wks = (int) $m[1];
        if ($wks <= 9) {
            return $isMma ? 'a_i' : 'a_ii';
        }
        if ($wks <= 12) return 'b';
        if ($wks <= 20) return 'c';
        if ($wks <= 24) return 'd';
        return 'e';
    }
}
