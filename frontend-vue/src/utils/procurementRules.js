/**
 * Aturan bersama Procurement Monitoring (revisi PMO).
 * Dipakai oleh ProcurementTable3, ProcurementDetailView, DetailWorkflowTracker.
 */

// Urutan tahapan progress pengadaan (index = posisi tahap)
export const PROGRESS_STAGES = ['SPH', 'HPS', 'RKS', 'PR', 'RFQ', 'NEGOSIASI', 'PO', 'KONTRAK', 'PRODUCTION', 'DELIVERED'];

export const PO_STAGE = 'PO';

/**
 * Index tahap progress, -1 bila tidak dikenal.
 */
export function progressIndex(progress) {
  const idx = PROGRESS_STAGES.indexOf(String(progress || '').trim().toUpperCase());
  return idx === false ? -1 : idx;
}

/**
 * Parse tanggal dari sheet (ISO, dd/mm/yyyy, dd-mm-yyyy, dd MMM yyyy) -> Date | null.
 */
export function parseSheetDate(value) {
  if (!value && value !== 0) return null;
  if (value instanceof Date) return isNaN(value.getTime()) ? null : value;

  const s = String(value).trim();
  if (!s || s === '-') return null;

  // ISO: 2026-12-08
  let m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
  if (m) return buildDate(+m[1], +m[2], +m[3]);

  // dd/mm/yyyy atau dd-mm-yyyy
  m = s.match(/^(\d{1,2})[/-](\d{1,2})[/-](\d{2,4})/);
  if (m) {
    let year = +m[3];
    if (year < 100) year += 2000;
    return buildDate(year, +m[2], +m[1]);
  }

  // dd MMM yyyy (08 Jan 2026)
  m = s.match(/^(\d{1,2})\s+([A-Za-z]{3,})\s+(\d{2,4})/);
  if (m) {
    const monthMap = {
      jan: 1, januari: 1, feb: 2, februari: 2, mar: 3, march: 3,
      apr: 4, april: 4, mei: 5, may: 5, jun: 6, june: 6,
      jul: 7, july: 7, agu: 8, aug: 8, august: 8,
      sep: 9, sept: 9, september: 9, okt: 10, oct: 10, october: 10,
      nov: 11, november: 11, des: 12, dec: 12, december: 12,
    };
    const month = monthMap[m[2].toLowerCase()];
    if (month) {
      let year = +m[3];
      if (year < 100) year += 2000;
      return buildDate(year, month, +m[1]);
    }
  }

  const parsed = new Date(s);
  return isNaN(parsed.getTime()) ? null : parsed;
}

function buildDate(year, month, day) {
  if (!year || !month || !day) return null;
  const d = new Date(year, month - 1, day);
  return isNaN(d.getTime()) ? null : d;
}

function startOfToday(now = new Date()) {
  return new Date(now.getFullYear(), now.getMonth(), now.getDate());
}

/**
 * Delivery status efektif: SELALU diturunkan dari tahap progress.
 * Nilai mentah di sheet (kolom BD) diabaikan bila tidak konsisten:
 * progress DELIVERED -> DELIVERED, selain itu -> NOT YET.
 */
export function effectiveDelivery(item) {
  return autoDeliveryFor(item?.progress);
}

/**
 * Status Done hanya boleh setelah tahap progress DELIVERED.
 */
export function canSetDone(item) {
  return String(item?.progress || '').trim().toUpperCase() === 'DELIVERED';
}

/**
 * Status kontrak hanya bisa diubah setelah tahap PO.
 */
export function canEditKontrak(item) {
  return progressIndex(item?.progress) >= progressIndex(PO_STAGE);
}

function isDocFilled(value) {
  const s = String(value ?? '').trim();
  return s !== '' && s !== '-';
}

/**
 * Validasi kenaikan tahap progress (aturan mentor PMO): naik maksimal
 * 1 tahap per perubahan — tidak boleh loncat. Mundur / nilai sama selalu
 * diizinkan. Pengecualian: loncat yang dijamin aturan otomatis (No HPS /
 * RKS terisi -> tahap HPS / RKS).
 */
export function canAdvanceProgress(currentProgress, nextProgress, item = null) {
  const cur = progressIndex(currentProgress);
  const next = progressIndex(nextProgress);
  if (next < 0) return false;
  if (next <= cur + 1) return true;

  let autoTarget = -1;
  if (item) {
    if (isDocFilled(item.noHps ?? item.no_hps)) {
      autoTarget = Math.max(autoTarget, progressIndex('HPS'));
    }
    if (isDocFilled(item.rks)) {
      autoTarget = Math.max(autoTarget, progressIndex('RKS'));
    }
  }
  return next === autoTarget;
}

/**
 * Overdue dihitung dari dueDate vs hari ini (bukan dari isi kolom status).
 * Tidak overdue bila sudah Done / DELIVERED / tanpa dueDate.
 */
export function isOverdue(item, now = new Date()) {
  if (!item) return false;
  const st = String(item.status || '').trim().toLowerCase();
  if (st === 'done' || st.includes('completed')) return false;
  if (effectiveDelivery(item) === 'DELIVERED') return false;

  const due = parseSheetDate(item.dueDate);
  if (!due) return false;
  return due < startOfToday(now);
}

/**
 * Status tampilan: Overdue bila dueDate sudah lewat, selain itu status tersimpan.
 */
export function effectiveStatus(item, now = new Date()) {
  if (isOverdue(item, now)) return 'Overdue';
  const st = String(item?.status || '').trim();
  return st && st !== '-' ? st : '-';
}

/**
 * Aturan maju tahap otomatis (hanya maju) saat field tertentu diubah.
 * Mengembalikan progress baru atau null bila tidak ada perubahan.
 */
export function autoProgressFor(field, value, currentProgress) {
  if (!isDocFilled(value)) return null;

  const cur = progressIndex(currentProgress);
  let target = null;

  if (field === 'no_hps' || field === 'noHps') target = progressIndex('HPS');
  if (field === 'rks') target = progressIndex('RKS');
  if (target === null || target < 0) return null;

  if (cur < target) return PROGRESS_STAGES[target];
  return null;
}

/**
 * Delivery status mengikuti tahap progress:
 * DELIVERED -> DELIVERED, selain itu -> NOT YET.
 */
export function autoDeliveryFor(progress) {
  return String(progress || '').trim().toUpperCase() === 'DELIVERED' ? 'DELIVERED' : 'NOT YET';
}

/**
 * Pemetaan field draft FE -> field API backend.
 */
export const FIELD_API_MAP = {
  vendor: 'vendor',
  targetToa: 'target_tgl',
  status: 'status',
  progress: 'progress',
  priority: 'priority',
  jenis: 'jenis',
  paymentType: 'payment_type',
  procPolicy: 'proc_policy',
  noHps: 'no_hps',
  tanggalHps: 'tanggal_hps',
  rks: 'rks',
  tanggalRks: 'tanggal_rks',
  picOme: 'pic_ome',
  noPr: 'no_pr',
  procOps: 'proc_ops',
  noPo: 'no_po',
  kontrakStatus: 'kontrak_status',
  paymentPriority: 'payment_priority',
};

/**
 * Field yang bebas diedit di tabel (sampai NO PO + field inti).
 */
export const EDITABLE_FIELDS = [
  'status',
  'progress',
  'priority',
  'vendor',
  'targetToa',
  'jenis',
  'paymentType',
  'procPolicy',
  'noHps',
  'tanggalHps',
  'rks',
  'tanggalRks',
  'picOme',
  'noPr',
  'procOps',
  'noPo',
  'kontrakStatus',
  'paymentPriority',
];

/**
 * Urutan kirim saat simpan draft: dokumen No HPS/RKS paling dulu
 * (backend memicu aturan maju tahap dari dokumen), lalu progress,
 * status paling akhir (backend memvalidasi Done terhadap progress tersimpan).
 */
export function orderSaveRequests(fields) {
  const weight = (f) => {
    if (f === 'no_hps' || f === 'rks') return 0;
    if (f === 'progress') return 1;
    if (f === 'status') return 2;
    return 1;
  };
  return [...fields].sort((a, b) => weight(a) - weight(b));
}

/**
 * Kumpulkan perubahan draft vs nilai asli item.
 * @returns Array<{ field: string, api: string, value: string }>
 */
export function collectDraftChanges(item, draft) {
  const changes = [];
  for (const key of EDITABLE_FIELDS) {
    if (!(key in draft)) continue;
    const a = String(draft[key] ?? '').trim();
    const b = String(item?.[key] ?? '').trim();
    if (a !== b) {
      changes.push({ field: key, api: FIELD_API_MAP[key] || key, value: draft[key] ?? '' });
    }
  }
  return changes;
}

/**
 * Terapkan aturan otomatis ke draft (preview sebelum simpan).
 * - isi No HPS -> maju ke HPS
 * - isi RKS -> maju ke RKS
 */
export function applyAutoRulesToDraft(draft) {
  const hp = autoProgressFor('no_hps', draft.noHps, draft.progress);
  if (hp) draft.progress = hp;
  const rp = autoProgressFor('rks', draft.rks, draft.progress);
  if (rp) draft.progress = rp;
  return draft;
}
