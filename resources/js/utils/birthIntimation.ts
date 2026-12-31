import { formatDateTime } from './dateFormatter';
import { hasPatientNamePrefix } from './inputNormalizers';

export type BirthMessageTemplateKey = 'family_en' | 'family_ta' | 'vhn_en';

export interface BirthNewbornItem {
  id?: number;
  sex?: string | null;
  birth_at?: string | null;
  birth_weight_kg?: string | number | null;
  discharge_weight_kg?: string | number | null;
  apgar_1_min?: string | number | null;
  apgar_5_min?: string | number | null;
  neonatal_care?: string | null;
  notes?: string | null;
  birth_vaccines?: string[] | null;
  vaccine_date?: string | null;
  vaccine_dates?: Record<string, string> | null;
}

export interface BirthAdmissionContext {
  id: number;
  patient_name: string;
  uhid: string;
  ip_no: string;
  age?: string | number | null;
  sex?: string | null;
  contact?: string | null;
  attender_name?: string | null;
  attender_relation?: string | null;
  address_line1?: string | null;
  address_line2?: string | null;
  address_line3?: string | null;
  address?: string | null;
  picme_no?: string | null;
  vhn_name?: string | null;
  phc?: string | null;
  procedure_done?: string | null;
  procedure_name?: string | null;
  surgeon?: string | null;
  consultant?: string | null;
  pediatrician_name?: string | null;
}

export interface BirthWhatsappPromptPayload {
  admission: BirthAdmissionContext;
  newborns: BirthNewbornItem[];
  prompt_id: string;
}

const HOSPITAL_CONTACT = '04342-262266 | +91-7418084266';

function formatMotherName(name?: string | null): string {
  const clean = String(name || '').trim();
  if (!clean) return 'Mother';
  return hasPatientNamePrefix(clean) ? clean : `Mrs. ${clean}`;
}

export function formatBabySexLabel(raw?: string | null, lang: 'en' | 'ta' = 'en'): string {
  const s = String(raw || '').trim().toLowerCase();
  if (s === 'male' || s === 'm' || s === 'boy') {
    return lang === 'ta' ? 'ஆண் குழந்தை (Boy)' : 'Male (Baby Boy)';
  }
  if (s === 'female' || s === 'f' || s === 'girl') {
    return lang === 'ta' ? 'பெண் குழந்தை (Girl)' : 'Female (Baby Girl)';
  }
  if (!s) return lang === 'ta' ? 'பதிவு செய்யப்படவில்லை' : 'Not recorded';
  return String(raw).trim();
}

export function formatBabyWeight(raw?: string | number | null): string {
  if (raw === null || raw === undefined || String(raw).trim() === '') return '';
  const num = Number(raw);
  if (!Number.isFinite(num) || num <= 0) return '';
  return `${num.toFixed(2)} kg`;
}

export function formatBirthTimestamp(raw?: string | null): string {
  if (!raw || !String(raw).trim()) return '';
  return formatDateTime(String(raw));
}

export function hasBirthDetailsEntered(newborns?: BirthNewbornItem[] | null): boolean {
  if (!Array.isArray(newborns) || newborns.length === 0) return false;
  return newborns.some((nb) => {
    const sex = String(nb?.sex || '').trim();
    const birthAt = String(nb?.birth_at || '').trim();
    const weight = String(nb?.birth_weight_kg ?? '').trim();
    return Boolean(sex || birthAt || weight);
  });
}

export function buildBirthWhatsappMessage(
  admission: BirthAdmissionContext,
  newborns: BirthNewbornItem[],
  template: BirthMessageTemplateKey = 'family_en'
): string {
  const motherName = formatMotherName(admission.patient_name);
  const ageText = admission.age ? `${String(admission.age).replace(/\s*yrs?\s*/i, '').trim()} Yrs` : '';
  const procedureText = String(admission.procedure_done || admission.procedure_name || 'Delivery').trim();
  const doctorText = String(admission.surgeon || admission.consultant || '').trim();
  const pedText = String(admission.pediatrician_name || '').trim();

  const validBabies = (newborns || []).filter(
    (nb) =>
      String(nb?.sex || '').trim() ||
      String(nb?.birth_at || '').trim() ||
      String(nb?.birth_weight_kg ?? '').trim()
  );

  if (template === 'family_ta') {
    const lines: string[] = [
      '*குரு மருத்துவமனை — பிறப்பு நல்வாழ்த்துக்கள்*',
      '',
      'மனமார்ந்த நல்வாழ்த்துக்கள்! குரு மருத்துவமனையில் ஆரோக்கியமான குழந்தை பிறந்துள்ளது.',
      '',
      `*தாய்:* ${motherName}`,
    ];

    if (validBabies.length > 0) {
      lines.push('');
      validBabies.forEach((baby, idx) => {
        const label = validBabies.length > 1 ? `குழந்தை #${idx + 1}` : 'குழந்தை விபரம்';
        const parts = [
          formatBabySexLabel(baby.sex, 'ta'),
          formatBirthTimestamp(baby.birth_at) ? `நேரம்: ${formatBirthTimestamp(baby.birth_at)}` : '',
          formatBabyWeight(baby.birth_weight_kg) ? `எடை: ${formatBabyWeight(baby.birth_weight_kg)}` : '',
        ].filter(Boolean);
        lines.push(`*${label}:* ${parts.join(' | ')}`);
      });
    }

    lines.push('', 'தாயும் சேயும் நலமுடன் இருக்க மனமார்ந்த வாழ்த்துக்கள்!');
    lines.push(`தொடர்புக்கு: ${HOSPITAL_CONTACT}`);
    return lines.join('\n');
  }

  if (template === 'vhn_en') {
    const addressParts = [admission.address_line1, admission.address_line2, admission.address_line3]
      .map((s) => String(s || '').trim())
      .filter(Boolean);
    const addrLine = addressParts.length > 0 ? addressParts.join(', ') : String(admission.address || '').trim();

    const lines: string[] = [
      '*BIRTH INTIMATION*',
      '',
      `*${motherName}*${ageText ? `, ${ageText}` : ''}`,
    ];
    if (admission.attender_name) {
      lines.push(`C/O ${admission.attender_name}${admission.attender_relation ? ` (${admission.attender_relation})` : ''}`);
    }
    if (addrLine) lines.push(addrLine);
    if (admission.contact) lines.push(`*Ph.no:* ${admission.contact}`);
    if (admission.picme_no) lines.push(`*RCH ID:* ${admission.picme_no}`);
    if (admission.vhn_name) lines.push(`*VHN Name:* ${admission.vhn_name}`);
    if (admission.phc) lines.push(`*PHC:* ${admission.phc}`);
    lines.push('', `*Delivery:* ${procedureText}`);

    if (validBabies.length > 0) {
      validBabies.forEach((baby, idx) => {
        const parts = [
          formatBabySexLabel(baby.sex, 'en'),
          formatBirthTimestamp(baby.birth_at),
          formatBabyWeight(baby.birth_weight_kg),
        ].filter(Boolean);
        lines.push(`*Baby #${idx + 1}:* ${parts.join(' | ')}`);
      });
    }
    if (doctorText) lines.push(`*Obstetrician:* ${doctorText}`);
    if (pedText) lines.push(`*Pediatrician:* ${pedText}`);
    lines.push('', 'Kindly update birth registration / VHN follow-up.', '', 'Thank you.');
    return lines.join('\n');
  }

  // Default: family_en
  const lines: string[] = [
    '*GURU HOSPITAL — BIRTH WISHES*',
    '',
    'Hearty Congratulations! We are delighted to share the joyful news of a newborn arrival at Guru Hospital, Dharmapuri.',
    '',
    `*Mother:* ${motherName}`,
  ];

  if (validBabies.length > 0) {
    lines.push('');
    validBabies.forEach((baby, idx) => {
      const label = validBabies.length > 1 ? `Baby #${idx + 1}` : 'Birth Details';
      const parts = [
        formatBabySexLabel(baby.sex, 'en'),
        formatBirthTimestamp(baby.birth_at) ? `Birth Time: ${formatBirthTimestamp(baby.birth_at)}` : '',
        formatBabyWeight(baby.birth_weight_kg) ? `Weight: ${formatBabyWeight(baby.birth_weight_kg)}` : '',
      ].filter(Boolean);
      lines.push(`*${label}:* ${parts.join(' | ')}`);
    });
  }

  lines.push('', 'Wishing mother and baby good health, happiness, and a speedy recovery!');
  lines.push(`Contact: ${HOSPITAL_CONTACT}`);
  return lines.join('\n');
}
