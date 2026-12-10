export type WhatsappCategory = 'discharge_intimation' | 'follow_up_reminder' | 'greeting' | 'custom';

export function normalizeWhatsAppPhone(raw?: string | null): string {
  const digits = String(raw || '').replace(/\D+/g, '');
  if (!digits) return '';

  if (digits.length === 11 && digits.startsWith('0')) {
    return `91${digits.slice(1)}`;
  }

  if (digits.length === 10) {
    return `91${digits}`;
  }

  if (digits.length >= 11 && digits.length <= 15) {
    return digits;
  }

  return '';
}

export function formatWhatsAppPhoneDisplay(raw?: string | null): string {
  const norm = normalizeWhatsAppPhone(raw);
  if (!norm) return '';
  if (norm.startsWith('91') && norm.length === 12) {
    return `+91 ${norm.slice(2, 7)} ${norm.slice(7)}`;
  }
  return `+${norm}`;
}

export function buildWhatsAppWebUrl(phone?: string | null, message?: string | null): string {
  const normalized = normalizeWhatsAppPhone(phone);
  const text = String(message || '').trim();

  if (!normalized) {
    return 'https://web.whatsapp.com/';
  }

  const params = new URLSearchParams();
  params.set('phone', normalized);
  if (text) {
    params.set('text', text);
  }
  return `https://web.whatsapp.com/send?${params.toString()}`;
}

export function readCsrfHeaders(includeJsonContentType = true): Record<string, string> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
  };
  if (includeJsonContentType) {
    headers['Content-Type'] = 'application/json';
  }
  if (typeof document === 'undefined') return headers;

  const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  if (xsrfMatch?.[1]) {
    try {
      headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfMatch[1]);
      return headers;
    } catch {
      headers['X-XSRF-TOKEN'] = xsrfMatch[1];
      return headers;
    }
  }

  const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  if (metaToken) {
    headers['X-CSRF-TOKEN'] = metaToken;
  }
  return headers;
}

export interface SendWhatsAppInAppOptions {
  phone?: string | null;
  message?: string | null;
  category: WhatsappCategory;
  admissionId?: number | null;
  patientName?: string | null;
  source: string;
  attachPdf?: '' | 'discharge-summary' | 'pack';
  attachmentFile?: File | null;
}

export interface SendWhatsAppInAppResult {
  ok: boolean;
  message?: string;
  bridgeRequired?: boolean;
  fallbackUrl?: string;
  log?: any;
}

/**
 * Send a WhatsApp message (and optional hospital PDF/attachment) directly from the backend
 * linked-device bridge without opening a new browser window or tab.
 */
export async function sendWhatsAppInApp(options: SendWhatsAppInAppOptions): Promise<SendWhatsAppInAppResult> {
  const normalized = normalizeWhatsAppPhone(options.phone);
  if (!normalized) {
    return {
      ok: false,
      message: 'Enter a valid 10-digit mobile or international phone number before sending.',
    };
  }

  const cleanMsg = String(options.message || '').trim();
  if (!cleanMsg && !options.attachPdf && !options.attachmentFile) {
    return {
      ok: false,
      message: 'Enter message text or attach a document before sending.',
    };
  }

  try {
    let response: Response;

    if (options.attachmentFile) {
      const formData = new FormData();
      formData.append('phone', normalized);
      formData.append('message_text', cleanMsg);
      formData.append('category', options.category);
      if (options.admissionId) formData.append('admission_id', String(options.admissionId));
      if (options.patientName) formData.append('patient_name', options.patientName);
      formData.append('source', options.source);
      formData.append('attachment', options.attachmentFile);

      response = await fetch('/whatsapp/send', {
        method: 'POST',
        headers: readCsrfHeaders(false),
        credentials: 'same-origin',
        body: formData,
      });
    } else {
      response = await fetch('/whatsapp/send', {
        method: 'POST',
        headers: readCsrfHeaders(true),
        credentials: 'same-origin',
        body: JSON.stringify({
          phone: normalized,
          message_text: cleanMsg,
          category: options.category,
          admission_id: options.admissionId ?? null,
          patient_name: options.patientName ?? null,
          source: options.source,
          attach_pdf: options.attachPdf || '',
        }),
      });
    }

    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload?.ok) {
      const firstValidationErr =
        payload?.errors && typeof payload.errors === 'object'
          ? String(Object.values(payload.errors).flat()[0] || '')
          : '';
      return {
        ok: false,
        message: firstValidationErr || payload?.message || 'Unable to deliver message via Linked WhatsApp.',
        bridgeRequired: Boolean(payload?.bridge_required),
        fallbackUrl: payload?.fallback_url,
        log: payload?.log,
      };
    }

    return {
      ok: true,
      log: payload.log,
    };
  } catch {
    return {
      ok: false,
      message: 'Network error communicating with Guru Hospital server.',
    };
  }
}

export interface FollowUpReminderInput {
  patient_name: string;
  uhid?: string | null;
  ip_no?: string | null;
  type_label?: string | null;
  scheduled_date_display?: string | null;
  doctor_name?: string | null;
  procedure_done?: string | null;
  follow_up?: string | null;
}

export function buildFollowUpReminderMessage(ev: FollowUpReminderInput): string {
  const lines: string[] = [
    '*GURU HOSPITAL — FOLLOW-UP REMINDER*',
    '',
    `Dear *${ev.patient_name}*,`,
  ];

  const ids = [ev.uhid ? `UHID: ${ev.uhid}` : null, ev.ip_no ? `IP No: ${ev.ip_no}` : null].filter(Boolean);
  if (ids.length > 0) {
    lines.push(ids.join(' | '));
  }

  lines.push('');
  lines.push(
    `This is a reminder for your scheduled *${ev.type_label || 'Follow-Up Review'}* on *${
      ev.scheduled_date_display || 'the scheduled date'
    }*.`
  );

  if (ev.doctor_name) {
    lines.push(`*Consultant:* ${ev.doctor_name}`);
  }
  if (ev.procedure_done) {
    lines.push(`*Procedure:* ${ev.procedure_done}`);
  }
  if (ev.follow_up) {
    lines.push(`*Instructions:* ${ev.follow_up}`);
  }

  lines.push('');
  lines.push('Kindly bring your Discharge Summary when visiting the hospital.');
  lines.push('Thank you — *Guru Hospital*');

  return lines.join('\n');
}

export interface WhatsappTemplateItem {
  id: number;
  name: string;
  slug: string;
  category: WhatsappCategory;
  category_label?: string;
  body: string;
  description?: string;
  is_active: boolean;
  sort_order: number;
  updated_at?: string | null;
}

export interface WhatsappTemplatePatientContext {
  patient_name?: string | null;
  uhid?: string | null;
  ip_no?: string | null;
  consultant?: string | null;
  diagnosis?: string | null;
  procedure_done?: string | null;
  procedure_name?: string | null;
  follow_up?: string | null;
}

export function renderWhatsappTemplateBody(
  body: string,
  patient?: WhatsappTemplatePatientContext | null
): string {
  const name = String(patient?.patient_name || '').trim() || 'Patient';
  const uhid = String(patient?.uhid || '').trim();
  const ipNo = String(patient?.ip_no || '').trim();
  const doctor = String(patient?.consultant || '').trim();
  const diagnosis = String(patient?.diagnosis || '').trim();
  const procedure = String(patient?.procedure_done || patient?.procedure_name || '').trim();
  const followUp = String(patient?.follow_up || '').trim();

  return String(body || '')
    .replaceAll('{patient_name}', name)
    .replaceAll('{uhid}', uhid)
    .replaceAll('{ip_no}', ipNo)
    .replaceAll('{doctor}', doctor)
    .replaceAll('{diagnosis}', diagnosis)
    .replaceAll('{procedure}', procedure)
    .replaceAll('{follow_up}', followUp)
    .trim();
}
