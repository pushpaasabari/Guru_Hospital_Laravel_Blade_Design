import React, { useEffect, useRef, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import StaffSelect, { ClinicalStaffMember } from '../../Components/StaffSelect';
import { ADMISSION_MULTILINE_KEYS, parseBoundedInt, sanitizePayloadDeep, toUpperCaseValue } from '../../utils/inputNormalizers';
import { joinMultiValues, parseMultiValues } from '../../utils/multiSelect';
import { getClinicalTeamLabels, isNaturalDeliveryCase } from '../../utils/deliveryMode';
import { isNonSurgicalWorkflow, splitPostoperativeOrderLines } from '../../utils/dischargeFormatter';
import AnesthesiaSelect, { AnesthesiaTypeItem } from '../../Components/AnesthesiaSelect';
import QuickAddTeamModal, { QuickAddModalConfig } from '../../Components/QuickAddTeamModal';
import QuickAddDropdownModal, {
  QuickAddDropdownConfig,
  SavedDropdownOption,
} from '../../Components/QuickAddDropdownModal';
import AdmissionStageNav from '../../Components/AdmissionStageNav';
import BirthWhatsappModal from '../../Components/BirthWhatsappModal';
import { BirthWhatsappPromptPayload, hasBirthDetailsEntered } from '../../utils/birthIntimation';
import QuickPanelToggle, { useQuickPanelVisibility } from '../../Components/QuickPanelToggle';
import { openDocumentPreview } from '../../utils/documentPreviewModal';
import { PROCEDURE_TEMPLATES, ProcedureTemplate } from '../../constants/procedureTemplates';
import {
  COMPLICATION_PRESETS,
  DRAIN_PRESETS,
  INCISION_PRESETS,
  OPERATIVE_FINDING_GROUPS,
  OperativeSpecialtyId,
  ProcedureSide,
  QUICK_PROCEDURE_PRESETS,
  QuickProcedurePreset,
  SPECIMEN_PRESETS,
  applyProcedureLaterality,
  isFindingPresetSelected,
  toggleFindingPreset,
} from '../../utils/operativeNotesPresets';
import Icd10SelectorModal from '../../Components/Icd10SelectorModal';
import { COMMON_ICD10_QUICK_LIST } from '../../constants/commonIcd10Codes';
import { addDaysToIsoDate, formatDate } from '../../utils/dateFormatter';
import { matchProcedureTemplate } from '../../utils/procedureSchedule';

const BIRTH_VACCINES = ['Vitamin K', 'BCG', 'OPV', 'HEP-B1'] as const;

interface PostopOrderGroup {
  group: string;
  is_custom?: boolean;
  options: string[];
}

const DEFAULT_POSTOP_ORDER_GROUPS: PostopOrderGroup[] = [
  {
    group: 'Post-Op Medications & Injections',
    is_custom: false,
    options: [
      'Inj - Cefbact 1.5g BD IV',
      'Inj - Diclo IM (sos)',
      'Inj - Metrogyl 100mg TDS IV',
      'Inj - Pan 40mg IV BD',
      'Inj. Tramadol 50mg IV SOS (severe pain)',
      'Inj. Ondansetron 4mg IV SOS (vomiting)',
      'Inj - Oxytocin 10 IU in 500ml RL (post-LSCS)',
    ],
  },
  {
    group: 'IV Fluids',
    is_custom: false,
    options: [
      'IV Fluids: RL @ 100 ml/hr',
      'IV Fluids: DNS @ 100 ml/hr',
      'IV Fluids: NS 500ml @ 75 ml/hr',
    ],
  },
  {
    group: 'Nursing & Patient Care Orders',
    is_custom: false,
    options: [
      'NPO for 6 hours',
      'Sips of water after 6 hours if bowel sounds present',
      'Monitor vitals q1h x 4h, then q4h (BP, Pulse, SpO2, Temp)',
      'Catheter care & monitor hourly urine output',
      'Check dressing site for soakage / bleeding',
      'Semi-fowler position',
    ],
  },
];

interface Newborn {
  id?: number;
  sex?: string;
  birth_at?: string;
  birth_weight_kg?: string | number;
  discharge_weight_kg?: string | number;
  apgar_1_min?: number;
  apgar_5_min?: number;
  neonatal_care?: string;
  notes?: string;
  birth_vaccines?: string[];
  vaccine_date?: string;
  vaccine_dates?: Record<string, string>;
}

interface AdmissionData {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  picme_no?: string | null;
  age?: string | null;
  sex?: string | null;
  address?: string | null;
  contact?: string | null;
  admission_at: string;
  procedure_at?: string | null;
  discharge_at?: string | null;
  consultant?: string | null;
  department?: string | null;
  ward_room_no?: string | null;
  format: string;
  surgery_type: string;
  diagnosis: string;
  investigations?: string | null;
  procedure_name?: string | null;
  procedure_done?: string | null;
  icd_code?: string | null;
  surgeon?: string | null;
  assisted_surgeon?: string | null;
  pediatrician_name?: string | null;
  anaesthetist?: string | null;
  assisted_anaesthetist?: string | null;
  assistant?: string | null;
  assisted_by?: string | null;
  staff_nurse?: string | null;
  ot_technician?: string | null;
  anaesthesia_type?: string | null;
  procedure_note?: string | null;
  incision?: string | null;
  findings?: string | null;
  complications?: string | null;
  blood_loss_ml?: string | number | null;
  specimen?: string | null;
  drain?: string | null;
  postoperative_orders?: string | null;
  post_operative_diagnosis?: string | null;
  stent_removal_date?: string | null;
  status: string;
  newborns?: Newborn[];
}

export interface ServerProcedureTemplate extends Omit<ProcedureTemplate, 'id' | 'category'> {
  id: number | string;
  slug?: string | null;
  key?: string;
  category: string;
}

interface Props {
  admission: AdmissionData;
  clinicalStaff?: ClinicalStaffMember[];
  anesthesiaTypes?: AnesthesiaTypeItem[];
  postopOrderGroups?: PostopOrderGroup[];
  procedureTemplates?: ServerProcedureTemplate[];
}

export default function AdmissionsSurgery({
  admission,
  clinicalStaff = [],
  anesthesiaTypes = [],
  postopOrderGroups = [],
  procedureTemplates,
}: Props) {
  const { auth, flash } = usePage<{
    auth?: { user?: { is_admin?: boolean } };
    flash?: { birth_whatsapp_prompt?: BirthWhatsappPromptPayload | null };
  }>().props;
  const isAdmin = Boolean(auth?.user?.is_admin);
  const [birthModalOpen, setBirthModalOpen] = useState<boolean>(false);
  const lastPromptIdRef = useRef<string | null>(null);

  useEffect(() => {
    const prompt = flash?.birth_whatsapp_prompt;
    if (prompt?.prompt_id && prompt.prompt_id !== lastPromptIdRef.current) {
      lastPromptIdRef.current = prompt.prompt_id;
      setBirthModalOpen(true);
    }
  }, [flash?.birth_whatsapp_prompt]);
  const activeProcedureTemplates: ServerProcedureTemplate[] =
    procedureTemplates !== undefined ? procedureTemplates : PROCEDURE_TEMPLATES;
  const matchesSurgeryType = (categoryOrSpecialty?: string | null) => {
    const cat = (categoryOrSpecialty || '').toLowerCase();
    if (admission.surgery_type === 'delivery') {
      return cat.includes('obst') || cat.includes('gyn');
    }
    if (admission.surgery_type === 'urology') {
      return cat.includes('uro');
    }
    if (admission.surgery_type === 'other') {
      return !cat.includes('uro');
    }
    return true;
  };
  const filteredProcedureTemplates = (() => {
    const matched = activeProcedureTemplates.filter((t) => matchesSurgeryType(t.category));
    return matched.length > 0 ? matched : activeProcedureTemplates;
  })();
  const filteredQuickPresets = (() => {
    const matched = QUICK_PROCEDURE_PRESETS.filter((p) => matchesSurgeryType(p.specialty));
    return matched.length > 0 ? matched : QUICK_PROCEDURE_PRESETS;
  })();
  const procedureNameSuggestions = Array.from(
    new Set([
      ...filteredProcedureTemplates.map((t) => t.procedureName).filter(Boolean),
      ...(procedureTemplates === undefined
        ? filteredQuickPresets.map((p) => p.procedureName)
        : []),
    ])
  );
  const procedureDoneSuggestions = Array.from(
    new Set([
      ...filteredProcedureTemplates.map((t) => t.procedureDone).filter(Boolean),
      ...(procedureTemplates === undefined
        ? filteredQuickPresets.map((p) => p.procedureDone)
        : []),
    ])
  );
  const isDelivery = admission.surgery_type === 'delivery';
  const isMedical = admission.surgery_type === 'medical';
  const isObservation = admission.surgery_type === 'observation';
  const isNonSurgical = isNonSurgicalWorkflow(admission.surgery_type);

  const initialNewborns: Newborn[] =
    admission.newborns && admission.newborns.length > 0
      ? admission.newborns.map((nb) => {
        const selectedVax = Array.isArray(nb.birth_vaccines) ? nb.birth_vaccines : [];
        const fallbackDate = nb.vaccine_date ? String(nb.vaccine_date).slice(0, 10) : '';
        const perVaxDates: Record<string, string> = {};
        if (nb.vaccine_dates && typeof nb.vaccine_dates === 'object') {
          Object.entries(nb.vaccine_dates).forEach(([k, v]) => {
            if (v) perVaxDates[k] = String(v).slice(0, 10);
          });
        }
        selectedVax.forEach((v) => {
          if (!perVaxDates[v] && fallbackDate) {
            perVaxDates[v] = fallbackDate;
          }
        });

        return {
          ...nb,
          birth_at: nb.birth_at ? nb.birth_at.slice(0, 16) : '',
          discharge_weight_kg: nb.discharge_weight_kg ?? '',
          birth_vaccines: selectedVax,
          vaccine_date: fallbackDate,
          vaccine_dates: perVaxDates,
        };
      })
      : isDelivery
        ? [
          {
            sex: '',
            birth_at: '',
            birth_weight_kg: '',
            discharge_weight_kg: '',
            apgar_1_min: undefined,
            apgar_5_min: undefined,
            neonatal_care: 'Routine newborn care',
            notes: '',
            birth_vaccines: [],
            vaccine_date: '',
            vaccine_dates: {},
          },
        ]
        : [];

  const { data, setData, put, transform, processing, errors } = useForm({
    picme_no: admission.picme_no || '',
    procedure_at: admission.procedure_at ? admission.procedure_at.slice(0, 16) : '',
    procedure_name: admission.procedure_name || '',
    procedure_done: admission.procedure_done || '',
    icd_code: admission.icd_code || '',
    surgeon: isMedical ? '' : toUpperCaseValue(admission.surgeon || ''),
    assisted_surgeon: isMedical ? '' : toUpperCaseValue(admission.assisted_surgeon || ''),
    pediatrician_name: toUpperCaseValue(admission.pediatrician_name || ''),
    anaesthetist: toUpperCaseValue(admission.anaesthetist || ''),
    assisted_anaesthetist: toUpperCaseValue(admission.assisted_anaesthetist || ''),
    assistant: toUpperCaseValue(admission.assistant || ''),
    assisted_by: toUpperCaseValue(admission.assisted_by || ''),
    staff_nurse: toUpperCaseValue(admission.staff_nurse || ''),
    ot_technician: toUpperCaseValue(admission.ot_technician || ''),
    anaesthesia_type: admission.anaesthesia_type || '',
    procedure_note: admission.procedure_note || '',
    incision: admission.incision || '',
    findings: admission.findings || '',
    complications: admission.complications || '',
    blood_loss_ml: admission.blood_loss_ml || '',
    specimen: admission.specimen || '',
    drain: admission.drain || '',
    postoperative_orders: admission.postoperative_orders || '',
    post_operative_diagnosis: admission.post_operative_diagnosis || '',
    stent_removal_date: isMedical
      ? ''
      : admission.stent_removal_date
      ? String(admission.stent_removal_date).slice(0, 10)
      : '',
    newborns: initialNewborns,
    next_step: 'discharge',
  });

  // Parse existing postoperative orders into individual rows
  const parseOrders = (raw?: string | null): string[] => {
    if (!raw || !raw.trim()) {
      return [''];
    }
    const lines = splitPostoperativeOrderLines(raw)
      .map((s) => s.replace(/^[-*•\d+.\s]+/, '').trim())
      .filter(Boolean);
    if (lines.length === 0) {
      const commaParts = raw
        .split(',')
        .map((s) => s.replace(/^[-*•\d+.\s]+/, '').trim())
        .filter(Boolean);
      if (commaParts.length > 1) return commaParts;
      return [raw.trim()];
    }
    return lines;
  };

  const [orderRows, setOrderRows] = useState<string[]>(() => parseOrders(admission.postoperative_orders));

  // Stent detection in operative procedure
  const hasStentInText = Boolean(
    (admission.procedure_name || '').match(/stent/i) ||
    (admission.procedure_done || '').match(/stent/i) ||
    (admission.procedure_note || '').match(/stent/i) ||
    (admission.findings || '').match(/stent/i) ||
    (admission.drain || '').match(/stent/i)
  );
  const [hasStent, setHasStent] = useState<boolean>(!isMedical && hasStentInText);
  const lastAutoStentDateRef = useRef<string>('');
  const [selectedTemplateId, setSelectedTemplateId] = useState<string>('');
  const [procedureSpecialtyTab, setProcedureSpecialtyTab] = useState<'all' | OperativeSpecialtyId>(() => {
    if (isDelivery) return 'obstetrics';
    if (admission.surgery_type === 'urology') return 'urology';
    const dept = (admission.department || '').toLowerCase();
    if (dept.includes('uro')) return 'urology';
    if (dept.includes('gyn') || dept.includes('obst')) return 'gynaecology';
    if (dept.includes('surg')) return 'general';
    return 'all';
  });
  const [showAllFindingGroups, setShowAllFindingGroups] = useState<boolean>(false);
  const [showQuickProcedures, toggleQuickProcedures] = useQuickPanelVisibility('surgery_quick_procedure', false);
  const [showQuickFindings, toggleQuickFindings] = useQuickPanelVisibility('surgery_quick_findings', false);
  const [showQuickIncision, toggleQuickIncision] = useQuickPanelVisibility('surgery_quick_incision', false);
  const [showQuickComplications, toggleQuickComplications] = useQuickPanelVisibility('surgery_quick_complications', false);
  const [showQuickSpecimen, toggleQuickSpecimen] = useQuickPanelVisibility('surgery_quick_specimen', false);
  const [showQuickDrain, toggleQuickDrain] = useQuickPanelVisibility('surgery_quick_drain', false);
  const [showIcdModal, setShowIcdModal] = useState<boolean>(false);
  const [staffOptions, setStaffOptions] = useState<ClinicalStaffMember[]>(clinicalStaff);
  const [anesthesiaOptions, setAnesthesiaOptions] = useState<AnesthesiaTypeItem[]>(anesthesiaTypes);
  const [quickAddConfig, setQuickAddConfig] = useState<QuickAddModalConfig | null>(null);
  const [orderDropdownGroups, setOrderDropdownGroups] = useState<PostopOrderGroup[]>(() =>
    postopOrderGroups && postopOrderGroups.length > 0 ? postopOrderGroups : DEFAULT_POSTOP_ORDER_GROUPS
  );
  const [quickAddOrderModal, setQuickAddOrderModal] = useState<QuickAddDropdownConfig | null>(null);
  const [quickAddOrderRowIdx, setQuickAddOrderRowIdx] = useState<number | null>(null);

  const flatOrderOptions = orderDropdownGroups.flatMap((grp) => grp.options);
  const knownOrderKeys = new Set(flatOrderOptions.map((item) => item.trim().toLowerCase()));
  const [deliveryMode, setDeliveryMode] = useState<'surgical' | 'natural'>(() =>
    isNaturalDeliveryCase(admission) ? 'natural' : 'surgical'
  );

  const isNaturalDelivery =
    isDelivery &&
    (isNaturalDeliveryCase({
      surgery_type: admission.surgery_type,
      procedure_name: data.procedure_name,
      procedure_done: data.procedure_done,
    }) ||
      (deliveryMode === 'natural' && !/\b(lscs|caesarean|cesarean|c-section)\b/i.test(`${data.procedure_done} ${data.procedure_name}`)));

  const teamLabels = getClinicalTeamLabels(isNaturalDelivery, isMedical);

  const handleDeliveryModeSwitch = (mode: 'surgical' | 'natural') => {
    setDeliveryMode(mode);
    if (mode === 'natural' && !data.procedure_name.trim() && !data.procedure_done.trim()) {
      setData((prev) => ({
        ...prev,
        procedure_name: 'Normal Vaginal Delivery (FTND)',
        procedure_done: 'Normal Vaginal Delivery (FTND)',
      }));
    }
  };

  type TeamFieldKey =
    | 'surgeon'
    | 'assisted_surgeon'
    | 'anaesthetist'
    | 'assisted_anaesthetist'
    | 'anaesthesia_type'
    | 'staff_nurse'
    | 'ot_technician'
    | 'pediatrician_name'
    | 'assisted_by';

  const handleStaffAdded = (fieldKey: string, staff: ClinicalStaffMember, useUpper: boolean) => {
    setStaffOptions((prev) => {
      const idx = prev.findIndex((item) => item.id === staff.id);
      if (idx >= 0) {
        const next = [...prev];
        next[idx] = staff;
        return next;
      }
      return [...prev, staff];
    });

    const typedKey = fieldKey as TeamFieldKey;
    const normFn = useUpper ? toUpperCaseValue : (v: string) => v.trim();
    const existing = parseMultiValues(data[typedKey], [], normFn);
    setData(typedKey, joinMultiValues([...existing, staff.name], normFn));
  };

  const handleAnesthesiaAdded = (fieldKey: string, item: AnesthesiaTypeItem) => {
    setAnesthesiaOptions((prev) => {
      const idx = prev.findIndex((existingItem) => existingItem.id === item.id);
      if (idx >= 0) {
        const next = [...prev];
        next[idx] = item;
        return next;
      }
      return [...prev, item];
    });

    const typedKey = fieldKey as TeamFieldKey;
    const existing = parseMultiValues(data[typedKey], []);
    setData(typedKey, joinMultiValues([...existing, item.name]));
  };

  const findTemplateByProcedureDone = (rawValue: string): ServerProcedureTemplate | undefined => {
    const needle = rawValue.trim().toLowerCase();
    if (!needle) return undefined;
    return (
      filteredProcedureTemplates.find((t) => (t.procedureDone || '').trim().toLowerCase() === needle) ||
      activeProcedureTemplates.find((t) => (t.procedureDone || '').trim().toLowerCase() === needle)
    );
  };

  const applyProcedureTemplateFields = (
    prev: typeof data,
    tpl: ServerProcedureTemplate,
    overrides?: { procedure_name?: string; procedure_done?: string; preserveExistingMeta?: boolean }
  ): typeof data => {
    const preserve = Boolean(overrides?.preserveExistingMeta);
    const tplStentDays =
      tpl.stentRemovalDays !== undefined && tpl.stentRemovalDays !== null && tpl.stentRemovalDays > 0
        ? tpl.stentRemovalDays
        : null;
    const isStentTemplate = !isMedical && (Boolean(tpl.hasStent) || tplStentDays !== null);
    let nextStentRemovalDate = prev.stent_removal_date;
    if (isStentTemplate && tplStentDays !== null && prev.procedure_at) {
      const computed = addDaysToIsoDate(prev.procedure_at, tplStentDays);
      if (
        computed &&
        (!prev.stent_removal_date || prev.stent_removal_date === lastAutoStentDateRef.current || !preserve)
      ) {
        nextStentRemovalDate = computed;
        lastAutoStentDateRef.current = computed;
      }
    }
    return {
      ...prev,
      procedure_note: tpl.procedureNote || prev.procedure_note,
      procedure_name:
        overrides?.procedure_name !== undefined
          ? overrides.procedure_name
          : preserve && prev.procedure_name.trim()
          ? prev.procedure_name
          : tpl.procedureName || prev.procedure_name,
      procedure_done:
        overrides?.procedure_done !== undefined
          ? overrides.procedure_done
          : tpl.procedureDone || prev.procedure_done,
      incision: tpl.incision || prev.incision,
      findings: tpl.findings || prev.findings,
      complications: tpl.complications || prev.complications,
      specimen: tpl.specimen || prev.specimen,
      drain: tpl.drain || prev.drain,
      blood_loss_ml:
        tpl.bloodLossMl !== undefined && tpl.bloodLossMl !== null
          ? String(tpl.bloodLossMl)
          : prev.blood_loss_ml,
      icd_code:
        preserve && prev.icd_code.trim()
          ? prev.icd_code
          : tpl.icdCode || prev.icd_code,
      anaesthesia_type:
        preserve && prev.anaesthesia_type.trim()
          ? prev.anaesthesia_type
          : tpl.anesthesiaType || prev.anaesthesia_type,
      stent_removal_date: nextStentRemovalDate,
    };
  };

  const activeSelectedTemplate =
    (selectedTemplateId
      ? activeProcedureTemplates.find(
          (t) =>
            String(t.id) === String(selectedTemplateId) ||
            t.slug === selectedTemplateId ||
            t.key === selectedTemplateId
        )
      : undefined) ||
    matchProcedureTemplate(activeProcedureTemplates, data.procedure_done, data.procedure_name);

  const activeStentDays =
    activeSelectedTemplate?.stentRemovalDays !== undefined &&
    activeSelectedTemplate?.stentRemovalDays !== null &&
    activeSelectedTemplate.stentRemovalDays > 0
      ? activeSelectedTemplate.stentRemovalDays
      : null;

  const computedStentDate =
    !isMedical && activeStentDays !== null && data.procedure_at
      ? addDaysToIsoDate(data.procedure_at, activeStentDays)
      : '';

  const handleLoadProcedureTemplate = (templateId: string) => {
    setSelectedTemplateId(templateId);
    if (!templateId) return;
    const tpl = activeProcedureTemplates.find(
      (t) =>
        String(t.id) === String(templateId) ||
        t.slug === templateId ||
        t.key === templateId
    );
    if (!tpl) return;

    setData((prev) => applyProcedureTemplateFields(prev, tpl));

    if (!isMedical && (tpl.hasStent || (tpl.stentRemovalDays ?? 0) > 0)) {
      setHasStent(true);
    }

    if (isDelivery) {
      setDeliveryMode(
        isNaturalDeliveryCase({
          surgery_type: admission.surgery_type,
          procedure_name: tpl.procedureName,
          procedure_done: tpl.procedureDone,
        })
          ? 'natural'
          : 'surgical'
      );
    }
  };

  const handleSelectQuickProcedure = (preset: QuickProcedurePreset) => {
    const matchedTpl = preset.templateId
      ? activeProcedureTemplates.find(
          (t) =>
            t.slug === preset.templateId ||
            t.key === preset.templateId ||
            String(t.id) === String(preset.templateId)
        )
      : findTemplateByProcedureDone(preset.procedureDone);

    if (matchedTpl) {
      setSelectedTemplateId(String(matchedTpl.id));
      setData((prev) =>
        applyProcedureTemplateFields(prev, matchedTpl, {
          procedure_name: preset.procedureName,
          procedure_done: preset.procedureDone,
          preserveExistingMeta: true,
        })
      );
    } else {
      if (preset.templateId) {
        setSelectedTemplateId(preset.templateId);
      }
      setData((prev) => ({
        ...prev,
        procedure_name: preset.procedureName,
        procedure_done: preset.procedureDone,
        icd_code: prev.icd_code.trim() ? prev.icd_code : preset.icdCode || '',
      }));
    }

    if (!isMedical && (preset.hasStent || matchedTpl?.hasStent || (matchedTpl?.stentRemovalDays ?? 0) > 0)) {
      setHasStent(true);
    }
    if (isDelivery) {
      setDeliveryMode(
        isNaturalDeliveryCase({
          surgery_type: admission.surgery_type,
          procedure_name: preset.procedureName,
          procedure_done: preset.procedureDone,
        })
          ? 'natural'
          : 'surgical'
      );
    }
  };

  const handleApplyProcedureSide = (side: ProcedureSide) => {
    setData((prev) => ({
      ...prev,
      procedure_name: prev.procedure_name.trim()
        ? applyProcedureLaterality(prev.procedure_name, side)
        : prev.procedure_name,
      procedure_done: prev.procedure_done.trim()
        ? applyProcedureLaterality(prev.procedure_done, side)
        : prev.procedure_done,
    }));
  };

  const serializeOrders = (rows: string[]): string => {
    const valid = rows.map((r) => r.trim()).filter(Boolean);
    return valid.map((r, i) => `${i + 1}. ${r}`).join('\n');
  };

  const updateOrderRow = (idx: number, val: string) => {
    const updated = [...orderRows];
    updated[idx] = val;
    setOrderRows(updated);
  };

  const addOrderRow = (text = '') => {
    setOrderRows((prev) => {
      if (text.trim() && prev.length === 1 && !prev[0].trim()) {
        return [text];
      }
      return [...prev, text];
    });
  };

  const openQuickAddOrderModal = (prefill = '', rowIdx: number | null = null) => {
    setQuickAddOrderRowIdx(rowIdx);
    setQuickAddOrderModal({
      type: 'postop_order',
      title: 'Add New Immediate Postoperative Order',
      fieldLabel: 'Postoperative Order Instruction',
      placeholder: 'e.g. Inj. Ceftriaxone 1g IV BD or Check drain output q4h',
      helperText: 'Saves to Common Orders dropdown immediately & persists for future surgeries',
      submitLabel: rowIdx !== null ? 'Save to Dropdown' : 'Save & Add Order Row',
      initialValue: prefill,
    });
  };

  const handleSavedOrderOption = (option: SavedDropdownOption) => {
    const clean = option.label.trim();
    if (!clean) return;
    const key = clean.toLowerCase();

    setOrderDropdownGroups((prev) => {
      const exists = prev.some((g) => g.options.some((o) => o.trim().toLowerCase() === key));
      if (exists) return prev;

      const targetGroup = option.group_label || 'Saved Hospital Orders (Custom)';
      const customIdx = prev.findIndex((g) => g.group === targetGroup);
      if (customIdx >= 0) {
        return prev.map((g, i) => (i === customIdx ? { ...g, options: [clean, ...g.options] } : g));
      }
      return [{ group: targetGroup, is_custom: true, options: [clean] }, ...prev];
    });

    if (quickAddOrderRowIdx !== null) {
      updateOrderRow(quickAddOrderRowIdx, clean);
      setQuickAddOrderRowIdx(null);
      return;
    }

    addOrderRow(clean);
  };

  const removeOrderRow = (idx: number) => {
    const updated = orderRows.filter((_, i) => i !== idx);
    setOrderRows(updated.length > 0 ? updated : ['']);
  };

  const moveOrderRow = (idx: number, direction: 'up' | 'down') => {
    const targetIdx = direction === 'up' ? idx - 1 : idx + 1;
    if (targetIdx < 0 || targetIdx >= orderRows.length) return;
    const updated = [...orderRows];
    const [moved] = updated.splice(idx, 1);
    updated.splice(targetIdx, 0, moved);
    setOrderRows(updated);
  };

  const addBaby = () => {
    setData('newborns', [
      ...data.newborns,
      {
        sex: '',
        birth_at: '',
        birth_weight_kg: '',
        discharge_weight_kg: '',
        apgar_1_min: undefined,
        apgar_5_min: undefined,
        neonatal_care: 'Routine newborn care',
        notes: '',
        birth_vaccines: [],
        vaccine_date: '',
        vaccine_dates: {},
      },
    ]);
  };

  const removeBaby = (index: number) => {
    setData(
      'newborns',
      data.newborns.filter((_, i) => i !== index)
    );
  };

  const updateBaby = (index: number, field: keyof Newborn, val: any) => {
    const updated = [...data.newborns];
    updated[index] = { ...updated[index], [field]: val };
    setData('newborns', updated);
  };

  const toggleBabyVaccine = (index: number, vaccine: string) => {
    const currentBaby = data.newborns[index] || {};
    const current = Array.isArray(currentBaby.birth_vaccines) ? currentBaby.birth_vaccines : [];
    const nextDates = { ...(currentBaby.vaccine_dates || {}) };
    const isRemoving = current.includes(vaccine);
    const next = isRemoving
      ? current.filter((v) => v !== vaccine)
      : BIRTH_VACCINES.filter((v) => v === vaccine || current.includes(v));

    if (isRemoving) {
      delete nextDates[vaccine];
    }

    const updated = [...data.newborns];
    updated[index] = { ...currentBaby, birth_vaccines: next, vaccine_dates: nextDates };
    setData('newborns', updated);
  };

  const updateBabyVaccineDate = (index: number, vaccine: string, dateValue: string) => {
    const currentBaby = data.newborns[index] || {};
    const current = Array.isArray(currentBaby.birth_vaccines) ? currentBaby.birth_vaccines : [];
    const nextDates = { ...(currentBaby.vaccine_dates || {}) };

    if (dateValue) {
      nextDates[vaccine] = dateValue;
    } else {
      delete nextDates[vaccine];
    }

    const next =
      dateValue && !current.includes(vaccine)
        ? BIRTH_VACCINES.filter((v) => v === vaccine || current.includes(v))
        : current;

    const updated = [...data.newborns];
    updated[index] = { ...currentBaby, birth_vaccines: next, vaccine_dates: nextDates };
    setData('newborns', updated);
  };

  const submitStage = (step: 'stay' | 'discharge', e: React.FormEvent) => {
    e.preventDefault();
    const formEl = document.getElementById('surgeryForm') as HTMLFormElement | null;
    if (formEl && !formEl.reportValidity()) {
      return;
    }
    transform((current) =>
      sanitizePayloadDeep(
        {
          ...current,
          ...(isMedical
            ? {
                surgeon: '',
                assisted_surgeon: '',
                stent_removal_date: '',
              }
            : {}),
          postoperative_orders: serializeOrders(orderRows),
          next_step: step,
        },
        ADMISSION_MULTILINE_KEYS
      )
    );
    put(`/admissions/${admission.id}/surgery`);
  };

  const handleSaveOnly = (e: React.FormEvent) => submitStage('stay', e);

  const handleSaveAndNext = (e: React.FormEvent) => submitStage('discharge', e);

  return (
    <AppLayout>
      <Head title={`Stage 4: ${isNonSurgical ? 'Clinical Notes' : 'Labour / Surgery'} — ${admission.patient_name}`} />

      {/* 5-Stage Navigation Header */}
      <AdmissionStageNav currentStage="surgery" admission={admission} />

      {isNonSurgical && (
        <div className="alert alert-info d-flex flex-wrap align-items-center justify-content-between mb-4 border-0 shadow-sm p-3">
          <div className="d-flex align-items-center gap-2">
            <i className="bi bi-info-circle-fill fs-5 text-info"></i>
            <div>
              {isObservation ? (
                <>
                  <strong>Observation Case (Non-Surgical):</strong> This patient is admitted for clinical observation and monitoring. Operation theatre notes and newborn details are optional. You may record observation notes or proceed directly to Stage 5.
                </>
              ) : (
                <>
                  <strong>Medical Case (Non-Surgical):</strong> This patient is admitted for medical / conservative management. Operation theatre notes and newborn details are optional. You may record bedside notes or proceed directly to Stage 5.
                </>
              )}
            </div>
          </div>
          <Link
            href={`/admissions/${admission.id}/discharge`}
            className="btn btn-sm btn-info text-white text-nowrap fw-semibold mt-2 mt-md-0"
          >
            Skip to Stage 5: Discharge Summary <i className="bi bi-arrow-right ms-1"></i>
          </Link>
        </div>
      )}

      {admission.investigations && admission.investigations.trim().length > 0 && (
        <div className="card mb-4 border-0 shadow-sm bg-light">
          <div className="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div className="d-flex align-items-center gap-2">
              <span className="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
                <i className="bi bi-clipboard2-pulse me-1"></i> Stage 2 Pre-Op Labs
              </span>
              <span className="text-secondary small fw-medium text-truncate" style={{ maxWidth: '650px' }}>
                {admission.investigations.replace(/\r?\n/g, '  |  ')}
              </span>
            </div>
            <Link
              href={`/admissions/${admission.id}/test-reports`}
              className="btn btn-sm btn-link text-decoration-none text-primary fw-semibold p-0"
            >
              <i className="bi bi-pencil-square me-1"></i> Edit Lab Tests
            </Link>
          </div>
        </div>
      )}

      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h1 className="h3 fw-bold mb-1 text-dark" style={{ letterSpacing: '-0.02em' }}>
            Stage 4: {isObservation ? 'Observation & Monitoring Notes' : isNonSurgical ? 'Clinical & Bedside Notes' : 'Labour / LSCS / Surgery Notes'}
          </h1>
          <p className="text-muted mb-0">
            {isObservation
              ? 'Record clinical observation findings, monitoring notes, or treating clinician details.'
              : isNonSurgical
              ? 'Record any bedside procedures, conservative management notes, or clinical team details.'
              : 'Record Operation Theatre notes, surgical team members, procedure details, and newborn birth records.'}
          </p>
        </div>
        <div className="d-flex gap-2">
          <Link href={`/admissions/${admission.id}/test-reports`} className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-1"></i> Back to Stage 3: Test Reports
          </Link>
          <button
            type="button"
            onClick={() => openDocumentPreview(admission.id)}
            className="btn btn-outline-secondary"
          >
            <i className="bi bi-file-earmark-text me-1"></i> Preview Documents
          </button>
        </div>
      </div>

      <form id="surgeryForm">
        {/* Section 1: Procedure Info & Timing */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex align-items-center justify-content-between">
            <div>
              <span className="badge bg-primary me-2">4.1</span>{' '}
              {isObservation
                ? 'Observation & Monitoring Schedule'
                : isMedical
                ? 'Medical / Clinical Procedure & Schedule'
                : 'Operation Theatre & Procedure Schedule'}
            </div>
            <span className="text-muted small">Step 4 of 5</span>
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-md-4">
                <label className="form-label">
                  {isMedical ? 'Clinical Procedure Date & Time' : 'Procedure / Delivery Date & Time'}
                </label>
                <input
                  type="datetime-local"
                  className={`form-control ${errors.procedure_at ? 'is-invalid' : ''}`}
                  value={data.procedure_at}
                  onChange={(e) => {
                    const nextProcAt = e.target.value;
                    setData((prev) => {
                      let nextStentDate = prev.stent_removal_date;
                      if (!isMedical && hasStent && activeStentDays !== null && nextProcAt) {
                        const computed = addDaysToIsoDate(nextProcAt, activeStentDays);
                        if (
                          computed &&
                          (!prev.stent_removal_date || prev.stent_removal_date === lastAutoStentDateRef.current)
                        ) {
                          nextStentDate = computed;
                          lastAutoStentDateRef.current = computed;
                        }
                      }
                      return {
                        ...prev,
                        procedure_at: nextProcAt,
                        stent_removal_date: nextStentDate,
                      };
                    });
                  }}
                />
                {errors.procedure_at && <div className="invalid-feedback">{errors.procedure_at}</div>}
              </div>

              {isDelivery && (
                <div className="col-md-4">
                  <label className="form-label required">
                    RCH ID (PICME No)
                    <span className="badge bg-success-subtle text-success border border-success-subtle ms-2" style={{ fontSize: '0.68rem' }}>
                      DELIVERY / OBSTETRIC
                    </span>
                  </label>
                  <input
                    type="text"
                    className={`form-control ${errors.picme_no ? 'is-invalid' : ''}`}
                    value={data.picme_no}
                    onChange={(e) => setData('picme_no', e.target.value)}
                    placeholder="e.g. 331024567890 (12-digit PICME / RCH ID)"
                    maxLength={25}
                  />
                  {errors.picme_no && <div className="invalid-feedback">{errors.picme_no}</div>}
                </div>
              )}

              <div className={isDelivery ? 'col-md-4' : 'col-md-5'}>
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">
                    {isMedical ? 'Medical / Clinical Procedure Name' : 'Procedure / Surgery Name'}
                  </label>
                  {isAdmin && (
                    <Link
                      href="/procedure-templates"
                      className="small text-primary text-decoration-none fw-semibold"
                      style={{ fontSize: '11.5px' }}
                      title="Add, edit, or delete Procedure Templates & Surgery Names"
                    >
                      <i className="bi bi-sliders me-1"></i>Manage
                    </Link>
                  )}
                </div>
                <input
                  type="text"
                  list="procedure-name-datalist"
                  className="form-control"
                  value={data.procedure_name}
                  onChange={(e) => {
                    const val = e.target.value;
                    setData((prev) => ({
                      ...prev,
                      procedure_name: val,
                      procedure_done:
                        !prev.procedure_done || prev.procedure_done === prev.procedure_name ? val : prev.procedure_done,
                    }));
                  }}
                  onBlur={() =>
                    setData('procedure_name', data.procedure_name.replace(/\s{2,}/g, ' ').trim())
                  }
                  placeholder={
                    isMedical
                      ? 'e.g. Conservative Medical Management / IV Antibiotic Therapy / Ascitic Tap'
                      : 'e.g. Lower Segment Caesarean Section (LSCS) / Left URSL with DJ Stenting'
                  }
                />
                <datalist id="procedure-name-datalist">
                  {procedureNameSuggestions.map((opt) => (
                    <option key={opt} value={opt} />
                  ))}
                </datalist>
              </div>

              <div className={isDelivery ? 'col-md-4' : 'col-md-3'}>
                <label className="form-label">ICD-10 Code</label>
                <div className="input-group">
                  <input
                    type="text"
                    list="icd10-quick-datalist"
                    className="form-control border-end-0"
                    value={data.icd_code}
                    onChange={(e) => setData('icd_code', e.target.value)}
                    placeholder="e.g. O82 / N20.1 / K35.80"
                  />
                  <button
                    type="button"
                    className="btn bg-white border border-start-0 text-primary d-inline-flex align-items-center gap-1 px-2"
                    style={{ fontSize: '0.78rem', borderColor: 'var(--bs-border-color, #dee2e6)' }}
                    onClick={() => setShowIcdModal(true)}
                    title="Search ICD-10 Codes"
                    aria-label="Search ICD-10"
                  >
                    <i className="bi bi-search"></i>
                    <span className="d-none d-xl-inline">Search</span>
                  </button>
                </div>
                <datalist id="icd10-quick-datalist">
                  {COMMON_ICD10_QUICK_LIST.filter((item) => {
                    const q = (data.icd_code || '').trim().toLowerCase();
                    if (!q) return true;
                    return item.code.toLowerCase().includes(q) || item.description.toLowerCase().includes(q);
                  }).map((item) => (
                    <option key={item.code} value={item.code}>
                      {item.code} — {item.description}
                    </option>
                  ))}
                </datalist>
              </div>

              <div className="col-12">
                <label className="form-label">
                  {isMedical ? 'Clinical Procedure Done / Management Summary' : 'Procedure Done / Operation Summary'}
                </label>
                <input
                  type="text"
                  list="procedure-done-datalist"
                  className="form-control"
                  value={data.procedure_done}
                  onChange={(e) => {
                    const val = e.target.value;
                    const matchedTpl = findTemplateByProcedureDone(val);
                    if (matchedTpl) {
                      setSelectedTemplateId(String(matchedTpl.id));
                      setData((prev) =>
                        applyProcedureTemplateFields(prev, matchedTpl, {
                          procedure_done: val,
                          preserveExistingMeta: true,
                        })
                      );
                      if (!isMedical && (matchedTpl.hasStent || (matchedTpl.stentRemovalDays ?? 0) > 0)) {
                        setHasStent(true);
                      }
                      if (isDelivery) {
                        setDeliveryMode(
                          isNaturalDeliveryCase({
                            surgery_type: admission.surgery_type,
                            procedure_name: matchedTpl.procedureName,
                            procedure_done: val,
                          })
                            ? 'natural'
                            : 'surgical'
                        );
                      }
                      return;
                    }
                    setData('procedure_done', val);
                  }}
                  onBlur={() =>
                    setData('procedure_done', data.procedure_done.replace(/\s{2,}/g, ' ').trim())
                  }
                  placeholder={
                    isMedical
                      ? 'e.g. Managed conservatively with IV antibiotics, fluids, and close vital monitoring'
                      : 'e.g. Emergency LSCS with Pfannenstiel Incision & Bilateral Tubal Ligation'
                  }
                />
                <datalist id="procedure-done-datalist">
                  {procedureDoneSuggestions.map((opt) => (
                    <option key={opt} value={opt} />
                  ))}
                </datalist>
              </div>

              {/* Quick Procedure Pick & Laterality Bar */}
              <div className="col-12">
                <div className="p-2 p-md-3 bg-light rounded-3 border">
                  <div className={`d-flex flex-wrap justify-content-between align-items-center gap-2 ${showQuickProcedures ? 'mb-2' : ''}`}>
                    <div className="d-flex flex-wrap align-items-center gap-1">
                      <span className="small fw-bold text-dark me-1">
                        <i className="bi bi-lightning-charge text-primary me-1"></i>
                        Quick Procedure Pick
                      </span>
                      {showQuickProcedures &&
                        (
                          [
                            { id: 'obstetrics', label: 'Obstetrics' },
                            { id: 'urology', label: 'Urology' },
                            { id: 'gynaecology', label: 'Gynaecology' },
                            { id: 'general', label: 'General Surgery' },
                            { id: 'all', label: 'All' },
                          ] as const
                        ).map((tab) => (
                          <button
                            key={tab.id}
                            type="button"
                            onClick={() => setProcedureSpecialtyTab(tab.id)}
                            className={`btn btn-sm py-0 px-2 ${
                              procedureSpecialtyTab === tab.id ? 'btn-dark text-white' : 'btn-outline-secondary bg-white'
                            }`}
                            style={{ fontSize: '11px', borderRadius: '999px' }}
                          >
                            {tab.label}
                          </button>
                        ))}
                    </div>

                    <div className="d-flex flex-wrap align-items-center gap-1">
                      {showQuickProcedures && (
                        <>
                          <span className="text-muted small me-1" style={{ fontSize: '11px' }}>
                            Side:
                          </span>
                          {(['Left', 'Right', 'Bilateral'] as const).map((side) => (
                            <button
                              key={side}
                              type="button"
                              onClick={() => handleApplyProcedureSide(side)}
                              className="btn btn-sm btn-outline-secondary bg-white py-0 px-2"
                              style={{ fontSize: '11px', borderRadius: '6px' }}
                              title={`Set procedure side to ${side}`}
                            >
                              {side}
                            </button>
                          ))}
                          {selectedTemplateId && (
                            <button
                              type="button"
                              onClick={() => handleLoadProcedureTemplate(selectedTemplateId)}
                              className="btn btn-sm btn-primary py-0 px-2 ms-1"
                              style={{ fontSize: '11px', borderRadius: '8px' }}
                              title="Fill Section 4.3 Operative Narrative & Findings using this procedure's standard template"
                            >
                              <i className="bi bi-magic me-1"></i>Load 4.3 Note
                            </button>
                          )}
                        </>
                      )}
                      <QuickPanelToggle
                        visible={showQuickProcedures}
                        onToggle={toggleQuickProcedures}
                        label="Quick Procedure Pick"
                        className="ms-1"
                      />
                    </div>
                  </div>

                  {showQuickProcedures && (
                    <div className="d-flex flex-wrap gap-1">
                      {QUICK_PROCEDURE_PRESETS.filter(
                        (p) => procedureSpecialtyTab === 'all' || p.specialty === procedureSpecialtyTab
                      ).map((preset) => {
                        const isActive =
                          data.procedure_name.trim().toLowerCase() === preset.procedureName.toLowerCase() &&
                          data.procedure_done.trim().toLowerCase() === preset.procedureDone.toLowerCase();

                        return (
                          <button
                            key={preset.id}
                            type="button"
                            onClick={() => handleSelectQuickProcedure(preset)}
                            className={`btn btn-sm py-1 px-2 ${
                              isActive ? 'btn-primary text-white fw-semibold' : 'btn-outline-secondary bg-white text-dark'
                            }`}
                            style={{ fontSize: '11.5px', borderRadius: '8px' }}
                          >
                            {preset.label}
                          </button>
                        );
                      })}
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Section 2: Surgical / Delivery Team */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <span className="badge bg-primary me-2">4.2</span> {teamLabels.sectionTitle}
            </div>
            <div className="d-flex flex-wrap align-items-center gap-2 mw-100">
              {isDelivery && (
                <div className="btn-group btn-group-sm" role="group" aria-label="Delivery mode">
                  <button
                    type="button"
                    className={`btn ${!isNaturalDelivery ? 'btn-primary' : 'btn-outline-secondary'}`}
                    onClick={() => handleDeliveryModeSwitch('surgical')}
                  >
                    Surgical / LSCS
                  </button>
                  <button
                    type="button"
                    className={`btn ${isNaturalDelivery ? 'btn-success' : 'btn-outline-secondary'}`}
                    onClick={() => handleDeliveryModeSwitch('natural')}
                  >
                    Natural / Vaginal Delivery
                  </button>
                </div>
              )}
              <span className="badge bg-light text-muted border fw-normal text-wrap text-start" style={{ fontSize: '0.72rem' }}>
                Multiple choice enabled &bull; Open any dropdown to select or add new
              </span>
            </div>
          </div>
          <div className="card-body">
            <div className="row g-3">
              {([
                ...(!isMedical
                  ? ([
                      {
                        key: 'surgeon',
                        label: teamLabels.primaryDoctorLabel,
                        role: isNaturalDelivery ? 'delivery_conductor' : 'surgeon',
                        placeholder: isNaturalDelivery ? '-- Select Delivery Doctor(s) / Midwife --' : '-- Select Surgeon(s) --',
                      },
                      {
                        key: 'assisted_surgeon',
                        label: teamLabels.assistantDoctorLabel,
                        role: isNaturalDelivery ? 'delivery_assistant' : 'assisted_surgeon',
                        placeholder: isNaturalDelivery ? '-- Select Assisted Doctor(s) / Nurse --' : '-- Select Assisted Surgeon(s) --',
                      },
                    ] as const)
                  : []),
                { key: 'anaesthetist', label: teamLabels.anaesthetistLabel, role: 'anaesthetist', placeholder: '-- Select Anaesthetist(s) --' },
                { key: 'assisted_anaesthetist', label: teamLabels.assistedAnaesthetistLabel, role: 'assisted_anaesthetist', placeholder: '-- Select Assisted Anaesthetist(s) --' },
                {
                  key: 'anaesthesia_type',
                  label: teamLabels.anaesthesiaTypeLabel,
                  kind: 'anesthesia',
                  placeholder: isNaturalDelivery ? '-- Select Pain Relief / Local (if given) --' : isMedical ? '-- Select Sedation / Analgesia (Optional) --' : '-- Select Anaesthesia Type(s) --',
                },
                { key: 'staff_nurse', label: teamLabels.staffNurseLabel, role: 'staff_nurse', placeholder: '-- Select Staff Nurse(s) --' },
                { key: 'ot_technician', label: teamLabels.otTechLabel, role: 'ot_technician', placeholder: '-- Select Technician(s) / Assistant --' },
                { key: 'pediatrician_name', label: teamLabels.pediatricianLabel, role: 'consultant_pediatrician', placeholder: '-- Select Pediatrician(s) --' },
                { key: 'assisted_by', label: teamLabels.otherHelpLabel, role: 'all', placeholder: '-- Select Assistant(s) / Clinical Help --' },
              ] as const).map((field) => (
                <div key={field.key} className="col-md-4">
                  {'kind' in field && field.kind === 'anesthesia' ? (
                    <AnesthesiaSelect
                      label={field.label}
                      value={data.anaesthesia_type}
                      onChange={(val) => setData('anaesthesia_type', val)}
                      types={anesthesiaOptions}
                      anesthesiaList={anesthesiaOptions}
                      placeholder={field.placeholder}
                      multiple
                      onRequestAddNew={() =>
                        setQuickAddConfig({
                          fieldKey: field.key,
                          fieldLabel: field.label,
                          mode: 'anesthesia',
                        })
                      }
                    />
                  ) : (
                    <StaffSelect
                      label={field.label}
                      role={field.role}
                      value={data[field.key]}
                      onChange={(val) => setData(field.key, val)}
                      staffList={staffOptions}
                      placeholder={field.placeholder}
                      uppercase
                      multiple
                      onRequestAddNew={() =>
                        setQuickAddConfig({
                          fieldKey: field.key,
                          fieldLabel: field.label,
                          mode: 'staff',
                          defaultRole: field.role,
                          uppercase: true,
                        })
                      }
                    />
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* Section 3: Operative Notes & Findings */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <span className="badge bg-primary me-2">4.3</span>{' '}
            {isMedical ? 'Medical / Clinical Procedure Narrative & Findings' : 'Operative Narrative & Clinical Findings'}
          </div>
          <div className="card-body">
            <div className="row g-3">
              <div className="col-12">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">
                    {isMedical ? 'Detailed Medical / Clinical Procedure Note' : 'Detailed Operative Procedure Note'}
                  </label>
                  <span className="text-muted" style={{ fontSize: '11.5px' }}>
                    Standard concise format (max 5 lines recommended)
                  </span>
                </div>
                <textarea
                  className="form-control"
                  style={{ textAlign: 'justify', lineHeight: 1.55 }}
                  rows={5}
                  value={data.procedure_note}
                  onChange={(e) => setData('procedure_note', e.target.value)}
                  placeholder="Describe step-by-step operative technique, closure, and findings (auto-loaded when you select Procedure Done / Operation Summary)..."
                />
              </div>

              <div className="col-md-6">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">{isMedical ? 'Approach / Access Site' : 'Incision'}</label>
                  <QuickPanelToggle
                    visible={showQuickIncision}
                    onToggle={toggleQuickIncision}
                    label="Incision quick select"
                    compact
                  />
                </div>
                <input
                  type="text"
                  list="incision-quick-datalist"
                  className="form-control"
                  value={data.incision}
                  onChange={(e) => setData('incision', e.target.value)}
                  placeholder={
                    isMedical
                      ? 'e.g. Right subcostal / Lumbar L3-L4 / Peripheral IV / Nil'
                      : 'e.g. Suprapubic Transverse (Pfannenstiel / SPT) incision / Transurethral'
                  }
                />
                <datalist id="incision-quick-datalist">
                  {INCISION_PRESETS.map((inc) => (
                    <option key={inc} value={inc} />
                  ))}
                </datalist>
                {showQuickIncision && (
                  <div className="d-flex flex-wrap gap-1 mt-1">
                    {INCISION_PRESETS.slice(0, 4).map((inc) => (
                      <button
                        key={inc}
                        type="button"
                        onClick={() => setData('incision', inc)}
                        className={`btn btn-sm py-0 px-2 ${
                          data.incision.trim().toLowerCase() === inc.toLowerCase()
                            ? 'btn-primary text-white'
                            : 'btn-outline-secondary'
                        }`}
                        style={{ fontSize: '10.5px', borderRadius: '6px' }}
                      >
                        {inc.replace('Suprapubic Transverse (Pfannenstiel / SPT) incision', 'Pfannenstiel / SPT')}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              <div className="col-md-6">
                <label className="form-label">{isMedical ? 'Clinical Findings / Assessment' : 'Operative Findings'}</label>
                <input
                  type="text"
                  className="form-control"
                  value={data.findings}
                  onChange={(e) => setData('findings', e.target.value)}
                  placeholder={
                    isMedical
                      ? 'e.g. Clear straw-coloured pleural fluid aspirated / Vitals stable throughout procedure'
                      : 'e.g. Alive baby delivered, clear liquor / DJ stent in situ / Bulky uterus'
                  }
                />
                <div className="form-text text-muted" style={{ fontSize: '11px' }}>
                  Type custom findings or click quick predefined finding checkboxes below.
                </div>
              </div>

              {/* Quick Predefined Operative Findings Checkboxes */}
              <div className="col-12">
                <div className="p-3 bg-light rounded-3 border">
                  <div className={`d-flex flex-wrap justify-content-between align-items-center gap-2 ${showQuickFindings ? 'mb-2' : ''}`}>
                    <span className="small fw-bold text-dark">
                      <i className="bi bi-ui-checks-grid text-primary me-1"></i>
                      Quick Predefined Operative Findings (Check boxes to add/remove)
                    </span>
                    <div className="d-flex flex-wrap align-items-center gap-2">
                      {showQuickFindings && (
                        <button
                          type="button"
                          onClick={() => setShowAllFindingGroups((prev) => !prev)}
                          className="btn btn-sm btn-outline-secondary bg-white py-0 px-2"
                          style={{ fontSize: '11px', borderRadius: '999px' }}
                        >
                          {showAllFindingGroups ? 'Show Relevant Group Only' : 'Show All Specialty Findings'}
                        </button>
                      )}
                      <QuickPanelToggle
                        visible={showQuickFindings}
                        onToggle={toggleQuickFindings}
                        label="Quick Predefined Operative Findings"
                      />
                    </div>
                  </div>
                  {showQuickFindings && (
                  <div className="row g-2">
                    {OPERATIVE_FINDING_GROUPS.filter((grp) => {
                      if (showAllFindingGroups) return true;
                      if (isDelivery) return grp.id === 'obstetric';
                      if (admission.surgery_type === 'urology') return grp.id === 'urology';
                      return grp.id === 'urology' || grp.id === 'gynaec_general';
                    }).map((group) => (
                      <div
                        key={group.id}
                        className={showAllFindingGroups ? 'col-12 col-md-4' : (isDelivery || admission.surgery_type === 'urology') ? 'col-12' : 'col-12 col-md-6'}
                      >
                        <div className="bg-white rounded-3 border p-2 h-100">
                          <div className="small fw-bold text-secondary mb-2">
                            <i className={`bi ${group.icon} text-primary me-1`}></i>
                            {group.title}
                          </div>
                          <div className="d-flex flex-wrap gap-1">
                            {group.items.map((item) => {
                              const checked = isFindingPresetSelected(data.findings, item);
                              return (
                                <label
                                  key={item.id}
                                  className={`d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill border ${
                                    checked
                                      ? 'bg-primary-subtle border-primary text-primary fw-semibold'
                                      : 'bg-white border-secondary-subtle text-dark'
                                  }`}
                                  style={{ cursor: 'pointer', fontSize: '11.5px', userSelect: 'none' }}
                                >
                                  <input
                                    type="checkbox"
                                    className="form-check-input m-0"
                                    style={{ width: '13px', height: '13px' }}
                                    checked={checked}
                                    onChange={() => setData('findings', toggleFindingPreset(data.findings, item))}
                                  />
                                  <span>{item.label}</span>
                                </label>
                              );
                            })}
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                  )}
                </div>
              </div>

              <div className="col-md-3">
                <label className="form-label">Blood Loss (ml)</label>
                <input
                  type="number"
                  min={0}
                  max={20000}
                  step="0.1"
                  className={`form-control ${errors.blood_loss_ml ? 'is-invalid' : ''}`}
                  value={data.blood_loss_ml}
                  onChange={(e) => setData('blood_loss_ml', e.target.value)}
                  placeholder="e.g. 350"
                />
                {errors.blood_loss_ml && <div className="invalid-feedback">{errors.blood_loss_ml}</div>}
                <div className="d-flex flex-wrap gap-1 mt-1">
                  {['10', '25', '150', '350'].map((ml) => (
                    <button
                      key={ml}
                      type="button"
                      onClick={() => setData('blood_loss_ml', ml)}
                      className={`btn btn-sm py-0 px-2 ${
                        String(data.blood_loss_ml) === ml ? 'btn-primary text-white' : 'btn-outline-secondary'
                      }`}
                      style={{ fontSize: '10.5px', borderRadius: '6px' }}
                    >
                      {ml} ml
                    </button>
                  ))}
                </div>
              </div>

              <div className="col-md-3">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">Complications</label>
                  <QuickPanelToggle
                    visible={showQuickComplications}
                    onToggle={toggleQuickComplications}
                    label="Complications quick select"
                    compact
                  />
                </div>
                <input
                  type="text"
                  list="complications-quick-datalist"
                  className="form-control"
                  value={data.complications}
                  onChange={(e) => setData('complications', e.target.value)}
                  placeholder="e.g. Nil / None"
                />
                <datalist id="complications-quick-datalist">
                  {COMPLICATION_PRESETS.map((opt) => (
                    <option key={opt} value={opt} />
                  ))}
                </datalist>
                {showQuickComplications && (
                  <div className="d-flex flex-wrap gap-1 mt-1">
                    {['Nil', 'No intraoperative complications'].map((opt) => (
                      <button
                        key={opt}
                        type="button"
                        onClick={() => setData('complications', opt)}
                        className={`btn btn-sm py-0 px-2 ${
                          data.complications.trim().toLowerCase() === opt.toLowerCase()
                            ? 'btn-primary text-white'
                            : 'btn-outline-secondary'
                        }`}
                        style={{ fontSize: '10.5px', borderRadius: '6px' }}
                      >
                        {opt === 'Nil' ? 'Nil' : 'None / Uneventful'}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              <div className="col-md-3">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">Specimen Sent</label>
                  <QuickPanelToggle
                    visible={showQuickSpecimen}
                    onToggle={toggleQuickSpecimen}
                    label="Specimen Sent quick select"
                    compact
                  />
                </div>
                <input
                  type="text"
                  list="specimen-quick-datalist"
                  className="form-control"
                  value={data.specimen}
                  onChange={(e) => setData('specimen', e.target.value)}
                  placeholder="e.g. Placenta / Appendix / Nil"
                />
                <datalist id="specimen-quick-datalist">
                  {SPECIMEN_PRESETS.map((opt) => (
                    <option key={opt} value={opt} />
                  ))}
                </datalist>
                {showQuickSpecimen && (
                  <div className="d-flex flex-wrap gap-1 mt-1">
                    {['Nil', 'Placenta sent for HPE', 'Appendix sent for HPE'].map((opt) => (
                      <button
                        key={opt}
                        type="button"
                        onClick={() => setData('specimen', opt)}
                        className={`btn btn-sm py-0 px-2 ${
                          data.specimen.trim().toLowerCase() === opt.toLowerCase()
                            ? 'btn-primary text-white'
                            : 'btn-outline-secondary'
                        }`}
                        style={{ fontSize: '10.5px', borderRadius: '6px' }}
                      >
                        {opt === 'Nil' ? 'Nil' : opt.replace(' sent for HPE', ' HPE')}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              <div className="col-md-3">
                <div className="d-flex justify-content-between align-items-center mb-1">
                  <label className="form-label mb-0">Drain Placed</label>
                  <QuickPanelToggle
                    visible={showQuickDrain}
                    onToggle={toggleQuickDrain}
                    label="Drain Placed quick select"
                    compact
                  />
                </div>
                <input
                  type="text"
                  list="drain-quick-datalist"
                  className="form-control"
                  value={data.drain}
                  onChange={(e) => setData('drain', e.target.value)}
                  placeholder="e.g. Nil / 16F Foley / Abdominal DT"
                />
                <datalist id="drain-quick-datalist">
                  {DRAIN_PRESETS.map((opt) => (
                    <option key={opt} value={opt} />
                  ))}
                </datalist>
                {showQuickDrain && (
                  <div className="d-flex flex-wrap gap-1 mt-1">
                    {['Nil', '16F Foley catheter (clear urine drained)', 'Abdominal drain tube (DT) placed'].map((opt) => (
                      <button
                        key={opt}
                        type="button"
                        onClick={() => setData('drain', opt)}
                        className={`btn btn-sm py-0 px-2 ${
                          data.drain.trim().toLowerCase() === opt.toLowerCase()
                            ? 'btn-primary text-white'
                            : 'btn-outline-secondary'
                        }`}
                        style={{ fontSize: '10.5px', borderRadius: '6px' }}
                      >
                        {opt === 'Nil' ? 'Nil' : opt.startsWith('16F') ? '16F Foley' : 'Abdominal DT'}
                      </button>
                    ))}
                  </div>
                )}
              </div>

              {/* Stent Placement Detection / Toggle (Not required for medical cases) */}
              {!isMedical && (
                <div className="col-12 mt-2 pt-2 border-top">
                  <div className="card bg-light-subtle border">
                    <div className="card-body p-3">
                      <div className="form-check form-switch mb-1">
                        <input
                          className="form-check-input"
                          type="checkbox"
                          role="switch"
                          id="hasStentSwitch"
                          checked={hasStent}
                          onChange={(e) => {
                            const val = e.target.checked;
                            setHasStent(val);
                            if (val) {
                              setData((prev) => {
                                const updatedFindings = !prev.findings.toLowerCase().includes('stent')
                                  ? prev.findings.trim()
                                    ? `${prev.findings.replace(/[.;\s]+$/, '')}; DJ stent in situ`
                                    : 'DJ stent in situ'
                                  : prev.findings;
                                let nextStentDate = prev.stent_removal_date;
                                if (!nextStentDate && activeStentDays !== null && prev.procedure_at) {
                                  const computed = addDaysToIsoDate(prev.procedure_at, activeStentDays);
                                  if (computed) {
                                    nextStentDate = computed;
                                    lastAutoStentDateRef.current = computed;
                                  }
                                }
                                return {
                                  ...prev,
                                  findings: updatedFindings,
                                  stent_removal_date: nextStentDate,
                                };
                              });
                            }
                          }}
                        />
                        <label className="form-check-label fw-bold text-dark" htmlFor="hasStentSwitch">
                          <i className="bi bi-shield-plus text-primary me-1"></i> Patient has STENT (e.g. DJ Stent inserted)
                        </label>
                      </div>

                      {hasStent && (
                        <div className="alert alert-warning py-3 px-3 mb-0 border-0 rounded-2 mt-2">
                          <div className="row g-3 align-items-center">
                            <div className="col-md-5">
                              <label className="form-label fw-bold text-dark required mb-1">
                                <i className="bi bi-calendar-event me-1 text-danger"></i> Stent Removal Date
                              </label>
                              <input
                                type="date"
                                min={data.procedure_at ? data.procedure_at.slice(0, 10) : undefined}
                                className={`form-control fw-bold border-warning ${errors.stent_removal_date ? 'is-invalid' : ''}`}
                                value={data.stent_removal_date || ''}
                                onChange={(e) => setData('stent_removal_date', e.target.value)}
                                required={hasStent}
                              />
                              {errors.stent_removal_date && (
                                <div className="invalid-feedback">{errors.stent_removal_date}</div>
                              )}
                              <div className="form-text text-muted small">
                                Target date when DJ Stent must be removed at hospital.
                              </div>
                              {activeStentDays !== null && (
                                <div className="d-flex flex-wrap align-items-center gap-2 mt-1 small">
                                  {computedStentDate ? (
                                    <>
                                      <span className="text-primary fw-semibold">
                                        Template: +{activeStentDays} day{activeStentDays === 1 ? '' : 's'} ({formatDate(computedStentDate)})
                                      </span>
                                      {data.stent_removal_date !== computedStentDate && (
                                        <button
                                          type="button"
                                          className="btn btn-sm btn-outline-primary py-0 px-2"
                                          style={{ fontSize: '10.5px', borderRadius: '6px' }}
                                          onClick={() => {
                                            lastAutoStentDateRef.current = computedStentDate;
                                            setData('stent_removal_date', computedStentDate);
                                          }}
                                        >
                                          Reset to +{activeStentDays}d
                                        </button>
                                      )}
                                    </>
                                  ) : (
                                    <span className="text-muted">
                                      Set Date &amp; Time of Procedure above to auto-calculate (+{activeStentDays} days).
                                    </span>
                                  )}
                                </div>
                              )}
                            </div>
                            <div className="col-md-7">
                              <div className="small text-secondary">
                                <div className="fw-bold text-dark mb-1">Stent Removal Bilingual Notice (English &amp; Tamil):</div>
                                <div className="p-2 bg-white rounded border">
                                  <div className="mb-1 text-dark">
                                    &bull; <strong>En:</strong> The DJ Stent placed inside needs to be removed on <strong>{data.stent_removal_date ? formatDate(data.stent_removal_date) : '(Date)'}</strong>. Please contact the hospital one day prior to confirm the time.
                                  </div>
                                  <div className="text-dark">
                                    &bull; <strong>Ta:</strong> வயிற்றுக்குள் வைக்கப்பட்டிருக்கும் ஸ்டெண்ட் என்ற டியூபை எடுப்பதற்கு <strong>{data.stent_removal_date ? formatDate(data.stent_removal_date) : '(Date)'}</strong> அன்று வர வேண்டும். ஒரு நாள் முன்னர் மருத்துவமனையை தொடர்பு கொண்டு நேரம் அறிந்து கொள்ள வேண்டும்.
                                  </div>
                                </div>
                              </div>
                            </div>
                          </div>
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              )}

              {/* Immediate Postoperative Orders (Dropdown & Row by Row) */}
              <div className="col-12 mt-3">
                <div className="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                  <label className="form-label fw-bold text-dark mb-0">
                    <i className="bi bi-list-check text-primary me-1"></i>{' '}
                    {isMedical
                      ? 'Immediate Clinical / Treatment Orders (Row by Row)'
                      : 'Immediate Postoperative Orders (Row by Row)'}
                  </label>
                  <div className="d-flex flex-wrap align-items-center gap-2">
                    <select
                      className="form-select form-select-sm fg-responsive-select"
                      style={{ minWidth: '280px' }}
                      defaultValue=""
                      onChange={(e) => {
                        if (e.target.value) {
                          addOrderRow(e.target.value);
                          e.target.value = '';
                        }
                      }}
                      aria-label="Select Common Postoperative Order to Add"
                    >
                      <option value="">-- Add Order from Common Orders Dropdown --</option>
                      {orderDropdownGroups.map((grp, gIdx) => (
                        <optgroup key={gIdx} label={grp.group}>
                          {grp.options.map((opt, optIdx) => (
                            <option key={optIdx} value={opt}>
                              {opt}
                            </option>
                          ))}
                        </optgroup>
                      ))}
                    </select>
                    <button
                      type="button"
                      onClick={() => openQuickAddOrderModal('', null)}
                      className="btn btn-sm btn-outline-success fw-semibold"
                      title="Save a new reusable postoperative order to this dropdown"
                    >
                      <i className="bi bi-bookmark-plus me-1"></i> New Order
                    </button>
                    <button
                      type="button"
                      onClick={() => addOrderRow()}
                      className="btn btn-sm btn-outline-primary fw-semibold"
                    >
                      <i className="bi bi-plus-circle me-1"></i> Add Row
                    </button>
                  </div>
                </div>
                <div className="small text-muted mb-2">
                  Tip: Any custom postoperative order you type &amp; save here will automatically appear in the Common Orders dropdown next time.
                </div>

                {/* Order Rows Repeater */}
                <div className="bg-light p-2 rounded-3 border">
                  {orderRows.map((order, oIdx) => {
                    const trimmedOrder = order.trim();
                    const isNewOrder = trimmedOrder.length > 0 && !knownOrderKeys.has(trimmedOrder.toLowerCase());
                    return (
                      <div key={oIdx} className="input-group mb-2 shadow-xs">
                        <span className="input-group-text bg-white fw-bold text-secondary" style={{ width: '48px', justifyContent: 'center' }}>
                          #{oIdx + 1}
                        </span>
                        <input
                          type="text"
                          className="form-control"
                          value={order}
                          onChange={(e) => updateOrderRow(oIdx, e.target.value)}
                          list="common-postop-orders-list"
                          placeholder={`Order #${oIdx + 1} (e.g. Monitor vitals q1h x 4h, IV fluids RL @ 100ml/hr)`}
                        />
                        {isNewOrder && (
                          <button
                            type="button"
                            onClick={() => openQuickAddOrderModal(trimmedOrder, oIdx)}
                            className="btn btn-outline-success"
                            title="Save this order to the Common Orders dropdown now"
                          >
                            <i className="bi bi-bookmark-plus"></i>
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={() => moveOrderRow(oIdx, 'up')}
                          disabled={oIdx === 0}
                          className="btn btn-outline-secondary"
                          title="Move Up"
                        >
                          <i className="bi bi-arrow-up"></i>
                        </button>
                        <button
                          type="button"
                          onClick={() => moveOrderRow(oIdx, 'down')}
                          disabled={oIdx === orderRows.length - 1}
                          className="btn btn-outline-secondary"
                          title="Move Down"
                        >
                          <i className="bi bi-arrow-down"></i>
                        </button>
                        <button
                          type="button"
                          onClick={() => removeOrderRow(oIdx)}
                          disabled={orderRows.length <= 1 && !order.trim()}
                          className="btn btn-outline-danger"
                          title="Remove Order Row"
                        >
                          <i className="bi bi-trash"></i>
                        </button>
                      </div>
                    );
                  })}

                  <datalist id="common-postop-orders-list">
                    {flatOrderOptions.map((opt, optIdx) => (
                      <option key={optIdx} value={opt} />
                    ))}
                  </datalist>

                  <div className="mt-2 text-end">
                    <button
                      type="button"
                      onClick={() => addOrderRow()}
                      className="btn btn-sm btn-primary fw-semibold"
                    >
                      <i className="bi bi-plus-lg me-1"></i> Add Another Order Row
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Section 4: Newborn Details (Delivery Only) */}
        {isDelivery && (
          <div className="card mb-4 border-0 shadow-sm border-start border-4 border-primary">
            <div className="card-header bg-white py-3 fw-bold text-dark d-flex flex-wrap justify-content-between align-items-center gap-2">
              <div>
                <span className="badge bg-primary me-2">3.4</span> Newborn / Birth Information
                <span className="text-muted small ms-2">(Delivery / Obstetric Workflow)</span>
              </div>
              <div className="d-flex flex-wrap gap-2">
                {hasBirthDetailsEntered(data.newborns) && (
                  <button
                    type="button"
                    onClick={() => setBirthModalOpen(true)}
                    className="btn btn-sm btn-success fw-semibold"
                  >
                    <i className="bi bi-whatsapp me-1"></i> Send Birth WhatsApp
                  </button>
                )}
                <button type="button" onClick={addBaby} className="btn btn-sm btn-outline-primary">
                  <i className="bi bi-plus-circle me-1"></i> Add Another Baby (Twins / Multiples)
                </button>
              </div>
            </div>
            <div className="card-body">
              {data.newborns.length === 0 ? (
                <div className="text-center py-4 text-muted">
                  <p className="mb-2">No newborn baby records added yet.</p>
                  <button type="button" onClick={addBaby} className="btn btn-primary btn-sm">
                    <i className="bi bi-plus me-1"></i> Add Newborn Baby Details
                  </button>
                </div>
              ) : (
                data.newborns.map((baby, idx) => (
                  <div key={idx} className="p-3 bg-light rounded-3 mb-3 border">
                    <div className="d-flex justify-content-between align-items-center mb-3">
                      <h6 className="fw-bold mb-0 text-dark">
                        <i className="bi bi-person-heart text-primary me-2"></i>
                        Newborn Baby #{idx + 1}
                      </h6>
                      {data.newborns.length > 1 && (
                        <button
                          type="button"
                          onClick={() => removeBaby(idx)}
                          className="btn btn-sm btn-outline-danger"
                        >
                          <i className="bi bi-trash me-1"></i> Remove Baby #{idx + 1}
                        </button>
                      )}
                    </div>

                    <div className="row g-3">
                      <div className="col-md-4">
                        <label className="form-label required">Sex</label>
                        <select
                          className="form-select"
                          value={baby.sex || ''}
                          onChange={(e) => updateBaby(idx, 'sex', e.target.value)}
                          required
                        >
                          <option value="">Select Sex</option>
                          <option value="Female">Female</option>
                          <option value="Male">Male</option>
                          <option value="Other">Other</option>
                        </select>
                      </div>

                      <div className="col-md-4">
                        <label className="form-label">Birth Date &amp; Time</label>
                        <input
                          type="datetime-local"
                          className="form-control"
                          value={baby.birth_at || ''}
                          onChange={(e) => updateBaby(idx, 'birth_at', e.target.value)}
                        />
                      </div>

                      <div className="col-md-4">
                        <label className="form-label">Birth Weight (kg)</label>
                        <input
                          type="number"
                          step="0.01"
                          min="0.1"
                          max="8"
                          className="form-control"
                          value={baby.birth_weight_kg || ''}
                          onChange={(e) => updateBaby(idx, 'birth_weight_kg', e.target.value)}
                          placeholder="e.g. 2.85"
                        />
                      </div>

                      <div className="col-md-4">
                        <label className="form-label">Baby Weight on Discharge (kg)</label>
                        <input
                          type="number"
                          step="0.01"
                          min="0.1"
                          max="8"
                          className="form-control"
                          value={baby.discharge_weight_kg || ''}
                          onChange={(e) => updateBaby(idx, 'discharge_weight_kg', e.target.value)}
                          placeholder="e.g. 2.75"
                        />
                      </div>

                      <div className="col-md-4">
                        <label className="form-label">Apgar (1 min)</label>
                        <input
                          type="number"
                          min="0"
                          max="10"
                          className="form-control"
                          value={baby.apgar_1_min ?? ''}
                          onChange={(e) => {
                            const next = parseBoundedInt(e.target.value, 0, 10);
                            updateBaby(idx, 'apgar_1_min', next ?? undefined);
                          }}
                          placeholder="0-10"
                        />
                      </div>

                      <div className="col-md-4">
                        <label className="form-label">Apgar (5 min)</label>
                        <input
                          type="number"
                          min="0"
                          max="10"
                          className="form-control"
                          value={baby.apgar_5_min ?? ''}
                          onChange={(e) => {
                            const next = parseBoundedInt(e.target.value, 0, 10);
                            updateBaby(idx, 'apgar_5_min', next ?? undefined);
                          }}
                          placeholder="0-10"
                        />
                      </div>

                      <div className="col-md-6">
                        <label className="form-label">Neonatal Care / Immediate Outcome</label>
                        <input
                          type="text"
                          className="form-control"
                          value={baby.neonatal_care || ''}
                          onChange={(e) => updateBaby(idx, 'neonatal_care', e.target.value)}
                          placeholder="e.g. Routine newborn care, baby cried immediately at birth"
                        />
                      </div>

                      <div className="col-md-6">
                        <label className="form-label">Baby Notes / Presentation</label>
                        <input
                          type="text"
                          className="form-control"
                          value={baby.notes || ''}
                          onChange={(e) => updateBaby(idx, 'notes', e.target.value)}
                          placeholder="e.g. Cephalic presentation, clear liquor, no birth injuries"
                        />
                      </div>

                      <div className="col-12">
                        <div className="bg-white border rounded-3 p-3">
                          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                              <label className="form-label fw-semibold mb-0">
                                <i className="bi bi-shield-plus text-success me-1"></i>
                                Birth Vaccines Given &amp; Administration Dates
                              </label>
                              <div className="text-muted" style={{ fontSize: '11.5px' }}>
                                Select each vaccine given and enter its own administration date (e.g. Vitamin K on birth date, BCG / OPV / HEP-B1 on discharge date).
                              </div>
                            </div>
                            <div className="d-flex align-items-center gap-2">
                              <button
                                type="button"
                                className="btn btn-link btn-sm p-0 text-decoration-none"
                                onClick={() => {
                                  const allSelected = BIRTH_VACCINES.every((v) =>
                                    (baby.birth_vaccines || []).includes(v)
                                  );
                                  if (allSelected) {
                                    const updated = [...data.newborns];
                                    updated[idx] = { ...baby, birth_vaccines: [], vaccine_dates: {} };
                                    setData('newborns', updated);
                                  } else {
                                    updateBaby(idx, 'birth_vaccines', [...BIRTH_VACCINES]);
                                  }
                                }}
                              >
                                {BIRTH_VACCINES.every((v) => (baby.birth_vaccines || []).includes(v))
                                  ? 'Clear All'
                                  : 'Select All'}
                              </button>
                            </div>
                          </div>

                          <div className="row g-2">
                            {BIRTH_VACCINES.map((vaccine) => {
                              const checked = (baby.birth_vaccines || []).includes(vaccine);
                              const checkboxId = `newborn_${idx}_vax_${vaccine.replace(/[^a-zA-Z0-9]/g, '_')}`;
                              const vaxDateVal = baby.vaccine_dates?.[vaccine] || '';
                              const birthDateSrc = String(baby.birth_at || data.procedure_at || '').slice(0, 10);

                              return (
                                <div key={vaccine} className="col-md-6">
                                  <div className={`border rounded-2 p-2 d-flex align-items-center justify-content-between gap-2 ${checked ? 'border-success bg-success-subtle bg-opacity-10' : 'bg-light'}`}>
                                    <div className="form-check m-0">
                                      <input
                                        id={checkboxId}
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={checked}
                                        onChange={() => toggleBabyVaccine(idx, vaccine)}
                                      />
                                      <label
                                        htmlFor={checkboxId}
                                        className="form-check-label fw-semibold text-dark"
                                        style={{ cursor: 'pointer' }}
                                      >
                                        {vaccine}
                                      </label>
                                    </div>

                                    <div className="d-flex align-items-center gap-1">
                                      {birthDateSrc && (
                                        <button
                                          type="button"
                                          className="btn btn-outline-secondary btn-sm py-0 px-2"
                                          style={{ fontSize: '11px', height: '30px' }}
                                          title={`Set ${vaccine} date to Birth Date (${birthDateSrc})`}
                                          onClick={() => updateBabyVaccineDate(idx, vaccine, birthDateSrc)}
                                        >
                                          Birth Date
                                        </button>
                                      )}
                                      <input
                                        type="date"
                                        className="form-control form-control-sm"
                                        style={{ width: '145px' }}
                                        aria-label={`${vaccine} given date`}
                                        value={vaxDateVal}
                                        onChange={(e) => updateBabyVaccineDate(idx, vaccine, e.target.value)}
                                      />
                                    </div>
                                  </div>
                                </div>
                              );
                            })}
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        )}

        {/* Post Operative Diagnosis */}
        <div className="card mb-4 border-0 shadow-sm">
          <div className="card-header bg-white py-3 fw-bold text-dark">
            <i className="bi bi-clipboard2-pulse text-primary me-2"></i>
            Post Operative Diagnosis
          </div>
          <div className="card-body">
            <label htmlFor="postOperativeDiagnosis" className="form-label">
              Post Operative Diagnosis
            </label>
            <textarea
              id="postOperativeDiagnosis"
              rows={2}
              className={`form-control ${errors.post_operative_diagnosis ? 'is-invalid' : ''}`}
              value={data.post_operative_diagnosis}
              onChange={(e) => setData('post_operative_diagnosis', e.target.value)}
              placeholder="Enter final / post-operative diagnosis (leave blank if unchanged from pre-operative diagnosis)"
            />
            {errors.post_operative_diagnosis && (
              <div className="invalid-feedback">{errors.post_operative_diagnosis}</div>
            )}
          </div>
        </div>

        {/* Action Bar */}
        <div className="fg-stage-footer-bar d-flex justify-content-between align-items-center pb-5">
          <Link href={`/admissions/${admission.id}/test-reports`} className="btn btn-outline-secondary">
            <i className="bi bi-arrow-left me-1"></i> Back to Stage 3: Test Reports
          </Link>
          <div className="fg-stage-footer-actions d-flex gap-2">
            <button
              type="button"
              onClick={handleSaveOnly}
              disabled={processing}
              className="btn btn-outline-primary px-3 py-2 fw-semibold"
            >
              Save Stage 4 Changes
            </button>
            <button
              type="button"
              onClick={handleSaveAndNext}
              disabled={processing}
              className="btn btn-primary px-4 py-2 fw-semibold d-inline-flex align-items-center gap-2"
            >
              <span>Save &amp; Next: Stage 5 (Discharge Summary)</span>
              <i className="bi bi-arrow-right"></i>
            </button>
          </div>
        </div>
      </form>

      <Icd10SelectorModal
        isOpen={showIcdModal}
        onClose={() => setShowIcdModal(false)}
        onSelect={(code) => setData('icd_code', code)}
        currentCode={data.icd_code}
      />

      <QuickAddTeamModal
        config={quickAddConfig}
        onClose={() => setQuickAddConfig(null)}
        onStaffAdded={handleStaffAdded}
        onAnesthesiaAdded={handleAnesthesiaAdded}
      />

      <QuickAddDropdownModal
        config={quickAddOrderModal}
        onClose={() => {
          setQuickAddOrderModal(null);
          setQuickAddOrderRowIdx(null);
        }}
        onSaved={handleSavedOrderOption}
      />

      {isDelivery && (
        <BirthWhatsappModal
          show={birthModalOpen}
          onClose={() => setBirthModalOpen(false)}
          admission={{
            ...(flash?.birth_whatsapp_prompt?.admission || admission),
            procedure_done: data.procedure_done || admission.procedure_done,
            procedure_name: data.procedure_name || admission.procedure_name,
            surgeon: data.surgeon || admission.surgeon,
            pediatrician_name: data.pediatrician_name || admission.pediatrician_name,
          }}
          newborns={
            hasBirthDetailsEntered(data.newborns)
              ? data.newborns
              : flash?.birth_whatsapp_prompt?.newborns || []
          }
        />
      )}
    </AppLayout>
  );
}

