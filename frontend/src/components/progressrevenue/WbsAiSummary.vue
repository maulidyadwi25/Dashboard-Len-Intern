<script setup lang="ts">
import { computed, ref, watch } from "vue";
import {
  Check,
  FileText,
  LoaderCircle,
  Pencil,
  RefreshCw,
  X,
} from "lucide-vue-next";
import { wbsService } from "../../services/wbsService.js";

interface Recommendation {
  priority: string;
  title: string;
  detail: string;
}

interface SummaryContent {
  executive_summary: string;
  recommendations: Recommendation[];
  risks: string[];
}

interface AiSummary {
  content: SummaryContent;
  source: "ai" | "manual" | string;
  summary_date: string;
  generated_at: string | null;
}

interface SummaryError extends Error {
  status?: number;
  previousSummary?: AiSummary | null;
}

const props = withDefaults(
  defineProps<{
    projectId?: number | string | null;
  }>(),
  { projectId: null },
);

const summary = ref<AiSummary | null>(null);
const loading = ref(true);
const generating = ref(false);
const saving = ref(false);
const editing = ref(false);
const errorMessage = ref("");
const syncWarning = ref("");
const confirmManualGenerate = ref(false);
const executiveSummaryDraft = ref("");
const recommendationsDraft = ref("");
const risksDraft = ref("");
const priorityLabels: Record<string, string> = {
  high: "Tinggi",
  medium: "Sedang",
  low: "Rendah",
};
const priorityClasses: Record<string, string> = {
  high: "bg-error-container text-error",
  medium: "bg-amber-100 text-amber-900",
  low: "bg-surface-container text-on-surface-variant",
};

const updatedAt = computed(() => {
  if (!summary.value) return "";
  const rawDate =
    summary.value.generated_at ?? `${summary.value.summary_date}T00:00:00`;
  const date = new Date(rawDate);
  return Number.isNaN(date.getTime())
    ? summary.value.summary_date
    : date.toLocaleString("id-ID", {
        dateStyle: "medium",
        timeStyle: "short",
      });
});

function errorMessageFor(error: unknown): string {
  const requestError = error as SummaryError;
  if (requestError.status === 404) return "Project WBS tidak ditemukan.";
  if (requestError.status === 409) {
    return "Ringkasan AI sedang diproses. Coba lagi sebentar.";
  }
  if (requestError.status === 429) {
    return "Permintaan terlalu sering. Tunggu sebentar sebelum mencoba lagi.";
  }
  if (requestError.status === 502) {
    return "AI gagal membuat ringkasan. Ringkasan lama tetap ditampilkan.";
  }
  return requestError.message || "Terjadi kesalahan saat memuat ringkasan WBS.";
}

async function loadSummary(projectId: number | string): Promise<void> {
  loading.value = true;
  errorMessage.value = "";

  try {
    const response = await wbsService.getAiSummary(projectId);
    summary.value = response.data?.data ?? null;
  } catch (error) {
    errorMessage.value = errorMessageFor(error);
  } finally {
    loading.value = false;
  }
}

function populateDrafts(content: SummaryContent): void {
  executiveSummaryDraft.value = content.executive_summary ?? "";
  recommendationsDraft.value = (content.recommendations ?? [])
    .map(
      (recommendation) =>
        `${recommendation.priority} | ${recommendation.title} | ${recommendation.detail}`,
    )
    .join("\n");
  risksDraft.value = (content.risks ?? []).join("\n");
}

function beginEdit(): void {
  if (!summary.value) return;
  populateDrafts(summary.value.content);
  errorMessage.value = "";
  editing.value = true;
}

function cancelEdit(): void {
  if (summary.value) populateDrafts(summary.value.content);
  editing.value = false;
  errorMessage.value = "";
}

function parseRecommendations(): Recommendation[] | null {
  const lines = recommendationsDraft.value
    .split("\n")
    .map((line) => line.trim())
    .filter(Boolean);
  const recommendations: Recommendation[] = [];

  for (const line of lines) {
    const [priority, title, ...detailParts] = line
      .split("|")
      .map((part) => part.trim());
    const detail = detailParts.join(" | ");
    if (!priority && !title && !detail) continue;
    if (!priority || !title || !detail) return null;
    recommendations.push({ priority, title, detail });
  }

  return recommendations;
}

async function saveEdit(): Promise<void> {
  errorMessage.value = "";
  const recommendations = parseRecommendations();
  if (recommendations === null) {
    errorMessage.value =
      "Setiap rekomendasi harus berisi prioritas, judul, dan detail.";
    return;
  }

  const content: SummaryContent = {
    executive_summary: executiveSummaryDraft.value.trim(),
    recommendations,
    risks: risksDraft.value
      .split("\n")
      .map((risk) => risk.trim())
      .filter(Boolean),
  };

  saving.value = true;
  try {
    const response = await wbsService.saveAiSummary(props.projectId, content);
    summary.value = response.data?.data ?? null;
    editing.value = false;
    syncWarning.value = "";
  } catch (error) {
    errorMessage.value = errorMessageFor(error);
  } finally {
    saving.value = false;
  }
}

function requestGenerate(): void {
  errorMessage.value = "";
  if (summary.value?.source === "manual") {
    confirmManualGenerate.value = true;
    return;
  }
  void generateSummary();
}

async function generateSummary(): Promise<void> {
  confirmManualGenerate.value = false;
  generating.value = true;
  errorMessage.value = "";
  syncWarning.value = "";

  try {
    const response = await wbsService.generateAiSummary(props.projectId);
    const result = response.data?.data;
    if (result) {
      summary.value = result;
      syncWarning.value = result.sync_warning ?? "";
    }
    editing.value = false;
  } catch (error) {
    const requestError = error as SummaryError;
    errorMessage.value = errorMessageFor(error);
    if (requestError.previousSummary) {
      summary.value = requestError.previousSummary;
    }
  } finally {
    generating.value = false;
  }
}

watch(
  () => props.projectId,
  (projectId) => {
    summary.value = null;
    errorMessage.value = "";
    syncWarning.value = "";
    if (projectId === null || projectId === undefined) {
      loading.value = false;
      return;
    }
    void loadSummary(projectId);
  },
  { immediate: true },
);
</script>

<template>
  <section
    aria-label="Ringkasan dan rekomendasi AI"
    class="flex min-h-[30rem] max-h-[70vh] flex-col overflow-hidden rounded-2xl bg-surface-container-lowest transition-all"
  >
    <!-- Header Wrapper -->
    <header
      class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 bg-surface-container-low px-5 py-3.5 text-on-surface"
    >
      <!-- Judul Section -->
      <div class="min-w-0 flex-1">
        <h3 class="text-title-md font-semibold text-on-surface leading-snug">
          Ringkasan &amp; Rekomendasi AI
        </h3>
      </div>

      <!-- Action Buttons (State Normal) -->
      <div v-if="!editing" class="flex shrink-0 items-center gap-2">
        <button
          type="button"
          class="group inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg bg-primary px-3.5 text-sm font-semibold text-on-primary shadow-xs transition-all duration-150 hover:bg-primary-600 hover:shadow-sm hover:ring-2 hover:ring-primary/25 active:scale-95 disabled:pointer-events-none disabled:opacity-50 disabled:shadow-none disabled:ring-0 disabled:active:scale-100"
          :class="
            generating ? 'disabled:cursor-wait' : 'disabled:cursor-not-allowed'
          "
          :disabled="generating || loading"
          aria-label="Generate ulang ringkasan AI"
          title="Generate ulang"
          @click="requestGenerate"
        >
          <LoaderCircle v-if="generating" class="h-4 w-4 animate-spin" />
          <RefreshCw
            v-else
            class="h-4 w-4 transition-transform duration-200 group-hover:rotate-90"
          />
          <span>Generate ulang</span>
        </button>

        <button
          v-if="summary"
          type="button"
          class="group inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg bg-surface-container px-3.5 text-sm font-medium text-on-surface transition-all duration-150 hover:bg-blue-50 hover:text-blue-600 active:scale-95 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="generating || loading"
          aria-label="Edit ringkasan AI"
          title="Edit ringkasan"
          @click="beginEdit"
        >
          <Pencil
            class="h-4 w-4 text-on-surface-variant transition-colors duration-150 group-hover:text-blue-500"
          />
          <span>Edit</span>
        </button>
      </div>

      <!-- Action Buttons (State Edit Mode) -->
      <div v-else class="flex shrink-0 items-center gap-2">
        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700 transition-colors duration-150 hover:bg-emerald-500 hover:text-white disabled:opacity-50"
          :disabled="saving"
          aria-label="Simpan ringkasan manual"
          title="Simpan"
          @click="saveEdit"
        >
          <LoaderCircle v-if="saving" class="h-4 w-4 animate-spin" />
          <Check v-else class="h-4 w-4" />
        </button>
        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-transparent text-red-700 transition-colors duration-150 group-hover:bg-red-50 hover:bg-red-500 hover:text-white disabled:opacity-50"
          :disabled="saving"
          aria-label="Batalkan edit ringkasan"
          title="Batal"
          @click="cancelEdit"
        >
          <X class="h-4 w-4" />
        </button>
      </div>
    </header>

    <!-- Garis Pemisah Tipis Tanpa Border Komponen Luar -->
    <div class="mx-5 border-b border-surface-container"></div>

    <!-- Body Content -->
    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
      <p
        v-if="errorMessage"
        role="alert"
        class="rounded-xl bg-error-container p-3 text-body-sm text-error"
      >
        {{ errorMessage }}
        <span v-if="errorMessage.includes('AI gagal') && summary">
          Diperbarui: {{ updatedAt }}.
        </span>
      </p>
      <p
        v-if="syncWarning"
        role="status"
        class="rounded-xl bg-amber-50 p-3 text-sm text-amber-950"
      >
        {{ syncWarning }}
      </p>
      <p
        v-if="generating"
        role="status"
        class="inline-flex items-center gap-2 text-sm text-on-surface-variant"
      >
        <LoaderCircle class="h-4 w-4 animate-spin text-primary" />
        Menyinkronkan data dan membuat rekomendasi...
      </p>
      <p
        v-if="loading"
        role="status"
        class="inline-flex items-center gap-2 text-sm text-on-surface-variant"
      >
        <LoaderCircle class="h-4 w-4 animate-spin text-primary" />
        Memuat ringkasan...
      </p>
      <p
        v-else-if="!summary && !editing"
        class="text-sm text-on-surface-variant italic"
      >
        Belum ada ringkasan
      </p>

      <!-- Edit Mode - Opsi 2: Minimalist Seamless Input -->
      <template v-if="editing">
        <div class="space-y-4">
          <div class="space-y-2">
            <div class="flex items-center gap-2">
              <span
                class="rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary"
              >
                Ringkasan
              </span>
              <span class="text-xs text-on-surface-variant"
                >Poin utama kondisi proyek</span
              >
            </div>
            <textarea
              id="wbs-ai-executive"
              v-model="executiveSummaryDraft"
              rows="4"
              placeholder="Jelaskan ringkasan proyek di sini..."
              class="w-full resize-none rounded-2xl bg-surface-container-lowest p-4 text-sm text-on-surface outline-none transition-all focus:bg-white focus:ring-2 focus:ring-primary/20 placeholder:text-on-surface-variant/40"
            />
          </div>

          <div class="space-y-2">
            <div class="flex items-center gap-2">
              <span
                class="rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary"
              >
                Rekomendasi
              </span>
              <span class="text-xs text-on-surface-variant"
                >Langkah strategis yang disarankan</span
              >
            </div>
            <textarea
              id="wbs-ai-recommendations"
              v-model="recommendationsDraft"
              rows="5"
              placeholder="Tuliskan rekomendasi tindakan..."
              class="w-full resize-none rounded-2xl bg-surface-container-lowest p-4 text-sm text-on-surface outline-none transition-all focus:bg-white focus:ring-2 focus:ring-primary/20 placeholder:text-on-surface-variant/40"
            />
          </div>

          <div class="space-y-2">
            <div class="flex items-center gap-2">
              <span
                class="rounded-lg bg-error-container/60 px-2.5 py-1 text-xs font-bold text-error"
              >
                Risiko
              </span>
              <span class="text-xs text-on-surface-variant"
                >Hambatan yang perlu diantisipasi</span
              >
            </div>
            <textarea
              id="wbs-ai-risks"
              v-model="risksDraft"
              rows="4"
              placeholder="Identifikasi potensi risiko..."
              class="w-full resize-none rounded-2xl bg-surface-container-lowest p-4 text-sm text-on-surface outline-none transition-all focus:bg-white focus:ring-2 focus:ring-primary/20 placeholder:text-on-surface-variant/40"
            />
          </div>
        </div>
      </template>

      <!-- View Mode -->
      <template v-else-if="summary">
        <section class="space-y-2">
          <h4
            class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-on-surface-variant"
          >
            <FileText class="h-4 w-4 text-primary" />
            Ringkasan Eksekutif
          </h4>
          <p
            class="whitespace-pre-wrap text-sm leading-relaxed text-on-surface text-justify"
          >
            {{ summary.content.executive_summary?.trim() || "-" }}
          </p>
        </section>

        <section class="space-y-2">
          <h4
            class="text-xs font-semibold uppercase tracking-wider text-on-surface-variant"
          >
            Rekomendasi Tindakan
          </h4>
          <ol
            v-if="summary.content.recommendations.length"
            class="space-y-3 pl-0"
          >
            <li
              v-for="(recommendation, index) in summary.content.recommendations"
              :key="`${recommendation.title}-${index}`"
              class="group rounded-2xl bg-slate-50 p-4 transition-all duration-200 hover:translate-x-0.5"
            >
              <div class="flex items-start gap-3.5">
                <span
                  class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-primary text-xs font-bold text-on-primary"
                >
                  {{ index + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                  <p
                    class="text-sm font-semibold text-on-surface flex flex-wrap items-center gap-2"
                  >
                    <span
                      class="rounded-md bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary"
                    >
                      {{
                        priorityLabels[recommendation.priority] ??
                        recommendation.priority
                      }}
                    </span>
                    {{ recommendation.title?.trim() || "-" }}
                  </p>
                  <p
                    class="mt-1.5 text-sm leading-relaxed text-on-surface-variant text-justify"
                  >
                    {{ recommendation.detail?.trim() || "-" }}
                  </p>
                </div>
              </div>
            </li>
          </ol>
          <p v-else class="text-sm text-on-surface-variant italic">-</p>
        </section>

        <section class="space-y-2">
          <h4
            class="text-xs font-semibold uppercase tracking-wider text-on-surface-variant"
          >
            Risiko
          </h4>
          <ul
            v-if="summary.content.risks.length"
            class="space-y-2 pl-4 text-sm text-on-surface"
          >
            <li
              v-for="(risk, index) in summary.content.risks"
              :key="index"
              class="list-disc marker:text-primary leading-relaxed"
            >
              {{ risk?.trim() || "-" }}
            </li>
          </ul>
          <p v-else class="text-sm text-on-surface-variant italic">-</p>
        </section>
      </template>
    </div>

    <!-- Footer -->
    <footer
      v-if="summary"
      class="flex flex-wrap items-center justify-between gap-2 bg-surface-container-low px-5 py-3 text-body-sm text-on-surface-variant"
    >
      <span
        class="rounded-md bg-surface-container px-2.5 py-1 text-xs font-medium text-on-surface-variant"
      >
        {{ summary.source === "ai" ? "AI Generated" : "Manual Edit" }}
      </span>
      <span>Diperbarui: {{ updatedAt }}</span>
    </footer>

    <!-- Confirmation Modal -->
    <div
      v-if="confirmManualGenerate"
      class="fixed inset-0 z-[110] flex items-center justify-center bg-on-surface/40 backdrop-blur-xs p-4"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="wbs-ai-confirm-title"
    >
      <section
        class="w-full max-w-md rounded-2xl bg-surface-container-lowest p-6 shadow-2xl transition-all"
      >
        <h4
          id="wbs-ai-confirm-title"
          class="text-base font-semibold text-on-surface"
        >
          Generate ulang akan menimpa koreksi manual. Lanjutkan?
        </h4>
        <div class="mt-6 flex justify-end gap-3">
          <button
            type="button"
            class="h-9 rounded-lg bg-surface-container px-4 text-body-sm font-medium text-on-surface-variant transition-all hover:bg-surface-container-high"
            @click="confirmManualGenerate = false"
          >
            Batal
          </button>
          <button
            type="button"
            class="inline-flex h-9 items-center gap-2 rounded-lg bg-primary px-4 text-body-sm font-medium text-on-primary transition-all hover:bg-primary-600"
            @click="generateSummary"
          >
            <RefreshCw class="h-4 w-4" />
            Generate ulang
          </button>
        </div>
      </section>
    </div>
  </section>
</template>
