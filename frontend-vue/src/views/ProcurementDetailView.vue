<template>
  <div class="min-h-screen bg-background text-on-surface font-sans pb-12 no-borders">
    <!-- Top Navigation -->
    <header class="bg-white border-b border-outline-variant sticky top-0 z-50">
      <div class="max-w-[1280px] mx-auto px-4 md:px-10 h-16 flex items-center justify-between">
        <div class="flex items-center space-x-6">
          <span class="text-2xl font-bold text-primary-500 tracking-tight">Executive Command</span>
          <nav class="flex items-center space-x-4 text-sm font-medium">
            <router-link :to="projectMonitoringLink" class="text-slate-500 hover:text-on-surface-variant pb-1">
              Project Monitoring
            </router-link>
            <router-link :to="procurementMonitoringLink" class="text-primary-500 font-semibold border-b-2 border-primary-500 pb-1">
              Procurement Monitoring
            </router-link>
          </nav>
        </div>
        <div class="flex items-center space-x-3">
          <div class="w-8 h-8 rounded-full bg-slate-200 border border-outline-variant overflow-hidden">
            <img src="https://ui-avatars.com/api/?name=User&background=1d4ed8&color=fff" alt="Profile" />
          </div>
        </div>
      </div>
    </header>

    <main class="max-w-[1280px] mx-auto px-4 md:px-10 pt-6 space-y-5">
      <!-- Breadcrumb & Title -->
      <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
        <div class="min-w-0">
          <div class="flex items-center space-x-1.5 text-label-caps text-slate-500 font-medium mb-1 tracking-wider">
            <router-link :to="procurementMonitoringLink" class="hover:underline text-primary-500">Procurement Monitoring</router-link>
            <span>&rsaquo;</span>
            <span class="text-on-surface-variant font-semibold">Detail Progress Pengadaan</span>
          </div>
          <h1 class="text-2xl md:text-3xl font-bold text-on-surface tracking-tight break-words">{{ item?.name || 'Memuat data...' }}</h1>
          <p v-if="item" class="text-body-sm text-slate-500 mt-1">
            No. {{ item.no }} • Vendor: {{ item.vendor }} • Jenis: {{ item.jenis }}
          </p>
        </div>
        <button
          @click="downloadData"
          class="shrink-0 self-start flex items-center gap-2 px-4 py-2.5 bg-primary-500 hover:bg-primary-600 text-white rounded-lg text-body-sm font-semibold transition-colors cursor-pointer shadow-xs"
          title="Download / Print halaman detail"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
          Download
        </button>
      </div>

      <!-- Error Message -->
      <div v-if="errorMessage" class="bg-error-container text-error p-4 rounded-xl border border-error/25 text-sm">
        {{ errorMessage }}
      </div>

      <!-- Loading State -->
      <div v-if="isLoading && !item" class="bg-white rounded-xl p-6 border border-outline-variant shadow-sm animate-pulse space-y-4">
        <div class="h-8 bg-slate-300 rounded w-1/3"></div>
        <div class="h-4 bg-slate-300 rounded w-1/2"></div>
        <div class="h-32 bg-slate-300 rounded"></div>
      </div>

      <!-- Not Found Message -->
      <div v-else-if="!isLoading && !item" class="bg-white rounded-xl p-10 border border-outline-variant shadow-sm text-center">
        <p class="font-bold text-on-surface">Data pengadaan No. {{ $route.params.no }} tidak ditemukan.</p>
        <router-link :to="procurementMonitoringLink" class="inline-block mt-3 text-primary-500 font-semibold text-body-sm hover:underline">
          &larr; Kembali ke Procurement Monitoring
        </router-link>
      </div>

      <template v-if="item">
        <!-- Key Status Highlights (dirapikan) -->
        <div class="flex flex-wrap gap-3 items-stretch">
          <!-- Status Pengadaan + Aksi Edit -->
          <div class="flex items-center gap-3 bg-white border border-outline-variant rounded-xl px-4 py-3 shadow-xs min-w-[260px] flex-1">
            <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="statusIconClass">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </span>
            <div class="min-w-0 flex-1">
              <p class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">Status Pengadaan</p>
              <p class="text-body-sm font-bold flex items-center gap-2 flex-wrap">
                <span class="px-2 py-0.5 text-label-caps font-bold rounded-full" :class="statusBadgeClass">{{ displayStatus }}</span>
                <span class="text-slate-500 font-semibold">• Tahap {{ displayProgressLabel }}</span>
              </p>
            </div>
            <button
              @click="openEdit"
              class="shrink-0 flex items-center gap-1.5 px-3 py-1.5 bg-primary-500 hover:bg-primary-600 text-white rounded-lg text-body-sm font-semibold shadow-xs cursor-pointer transition-colors"
              title="Ubah data pengadaan"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
              Edit
            </button>
          </div>

          <!-- Priority -->
          <div class="flex items-center gap-3 bg-white border border-outline-variant rounded-xl px-4 py-3 shadow-xs min-w-[180px]">
            <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="priorityIconClass">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">Priority</p>
              <p class="text-body-sm font-bold" :class="priorityTextClass">{{ displayPriority }}</p>
            </div>
          </div>

          <!-- Delivery Status (otomatis dari tahap progress) -->
          <div class="flex items-center gap-3 bg-white border border-outline-variant rounded-xl px-4 py-3 shadow-xs min-w-[240px]">
            <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="deliveryStatusIconClass">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">Delivery Status</p>
              <p class="text-body-sm font-bold" :class="deliveryStatusClass">{{ displayDeliveryStatus }}</p>
            </div>
          </div>

          <!-- Due Date (Overdue dari dueDate vs hari ini) -->
          <div class="flex items-center gap-3 bg-white border border-outline-variant rounded-xl px-4 py-3 shadow-xs min-w-[210px]">
            <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="isOverdueNow ? 'bg-error-container text-error' : 'bg-slate-100 text-slate-500'">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">Due Date</p>
              <p class="text-body-sm font-bold" :class="isOverdueNow ? 'text-error' : 'text-on-surface'">
                {{ item.dueDate || '-' }}
                <span v-if="isOverdueNow" class="text-label-caps font-bold">(Overdue)</span>
              </p>
            </div>
          </div>

          <!-- Payment Priority -->
          <div class="flex items-center gap-3 bg-white border border-outline-variant rounded-xl px-4 py-3 shadow-xs min-w-[210px]">
            <span class="w-9 h-9 rounded-lg bg-error-container text-error flex items-center justify-center shrink-0">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86a2 2 0 001.74-3l-6.93-12a2 2 0 00-3.48 0l-6.93 12A2 2 0 005.07 19z"></path></svg>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">Payment Priority</p>
              <p class="text-body-sm font-bold" :class="paymentPriorityClass">{{ displayPaymentPriority }}</p>
            </div>
          </div>
        </div>

        <!-- Workflow Tracker -->
        <DetailWorkflowTracker :item="item" />

        <!-- Down Payment & Payment Milestones -->
        <DetailPaymentMilestones
          :item="item"
          :masterProjectId="masterProjectId"
          @termin-saved="onTerminSaved"
        />

        <!-- AI Recommendations -->
        <DetailAiInsights :item="item" :masterProjectId="masterProjectId" />
      </template>
    </main>

    <!-- Modal Edit Pengadaan (edit bebas s/d NO PO) -->
    <transition enter-active-class="transition ease-out duration-200" enter-from-class="opacity-0" enter-to-class="opacity-100" leave-active-class="transition ease-in duration-150" leave-from-class="opacity-100" leave-to-class="opacity-0">
      <div v-if="editModal.show" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-slate-900/50" @click="closeEdit"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] overflow-y-auto custom-scrollbar">
          <div class="flex items-center justify-between px-5 py-4 border-b border-outline-variant sticky top-0 bg-white rounded-t-2xl">
            <div>
              <h3 class="text-sm font-bold text-on-surface">Edit Pengadaan No. {{ item?.no }}</h3>
              <p class="text-[10px] text-slate-500 font-semibold uppercase tracking-wider mt-0.5">Field sampai NO PO dapat diubah bebas</p>
            </div>
            <button @click="closeEdit" class="w-7 h-7 rounded-full hover:bg-[#737686]/15 text-slate-500 hover:text-on-surface-variant flex items-center justify-center cursor-pointer">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
          </div>

          <div class="px-5 py-4 space-y-4">
            <!-- Status & Tahapan -->
            <div>
              <p class="text-label-caps font-bold uppercase tracking-wider text-slate-500 mb-2">Status &amp; Tahapan</p>
              <div class="grid grid-cols-2 gap-3">
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Status</span>
                  <select v-model="editModal.draft.status" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-400 cursor-pointer">
                    <option
                      v-for="sOpt in statusOptions"
                      :key="sOpt"
                      :value="sOpt"
                      :disabled="sOpt.toLowerCase() === 'done' && !canSetDoneDraft"
                      :title="(sOpt.toLowerCase() === 'done' && !canSetDoneDraft) ? 'Status Done hanya bisa dipilih setelah progress DELIVERED' : ''"
                    >{{ sOpt }}</option>
                  </select>
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Status Tahapan</span>
                  <select v-model="editModal.draft.progress" @change="onEditDraftChange('progress')" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-400 cursor-pointer">
                    <option
                      v-for="pOpt in progressOptions"
                      :key="pOpt"
                      :value="pOpt"
                      :disabled="!canSelectProgress(pOpt)"
                      :title="canSelectProgress(pOpt) ? '' : 'Tahap hanya boleh naik maksimal 1 per satu kali simpan'"
                    >{{ pOpt }}</option>
                  </select>
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Priority</span>
                  <select v-model="editModal.draft.priority" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-400 cursor-pointer">
                    <option v-for="pOpt in priorityOptions" :key="pOpt" :value="pOpt">{{ pOpt }}</option>
                  </select>
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Status Kontrak</span>
                  <select
                    v-model="editModal.draft.kontrakStatus"
                    :disabled="!canEditKontrakDraft"
                    :title="canEditKontrakDraft ? '' : 'Hanya bisa diubah setelah tahap PO'"
                    class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary-400 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    <option value="">- (kosong)</option>
                    <option v-for="kOpt in kontrakOptions" :key="kOpt" :value="kOpt">{{ kOpt }}</option>
                  </select>
                </label>
              </div>
              <p v-if="!canEditKontrakDraft" class="text-[11px] text-amber-600 font-semibold mt-1.5">Status kontrak terkunci — hanya bisa diubah setelah tahap PO.</p>
              <p class="text-[11px] text-slate-500 mt-1.5">Delivery Status otomatis mengikuti tahap progress: <b>{{ autoDeliveryFor(editModal.draft.progress || item?.progress) }}</b></p>
            </div>

            <!-- Data Pengadaan (s/d NO PO) -->
            <div>
              <p class="text-label-caps font-bold uppercase tracking-wider text-slate-500 mb-2">Data Pengadaan</p>
              <div class="grid grid-cols-2 gap-3">
                <label class="block col-span-2">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Nama Vendor</span>
                  <input v-model="editModal.draft.vendor" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Target Tgl Pengadaan</span>
                  <input v-model="editModal.draft.targetToa" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Jenis</span>
                  <input v-model="editModal.draft.jenis" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Payment Type</span>
                  <input v-model="editModal.draft.paymentType" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Proc. Policy</span>
                  <input v-model="editModal.draft.procPolicy" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block" title="Mengisi No HPS otomatis maju tahap ke HPS">
                  <span class="text-body-sm font-semibold text-on-surface-variant">No HPS</span>
                  <input v-model="editModal.draft.noHps" type="text" @input="onEditDraftChange('noHps')" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Tanggal HPS</span>
                  <input v-model="editModal.draft.tanggalHps" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block" title="Mengisi RKS otomatis maju tahap ke RKS">
                  <span class="text-body-sm font-semibold text-on-surface-variant">RKS</span>
                  <input v-model="editModal.draft.rks" type="text" @input="onEditDraftChange('rks')" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Tanggal RKS</span>
                  <input v-model="editModal.draft.tanggalRks" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">PIC OME</span>
                  <input v-model="editModal.draft.picOme" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">No PR</span>
                  <input v-model="editModal.draft.noPr" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">Proc. Ops</span>
                  <input v-model="editModal.draft.procOps" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
                <label class="block">
                  <span class="text-body-sm font-semibold text-on-surface-variant">No PO</span>
                  <input v-model="editModal.draft.noPo" type="text" class="mt-1 w-full border border-outline-variant rounded-md px-2.5 py-1.5 text-body-sm focus:outline-none focus:ring-2 focus:ring-primary-400" />
                </label>
              </div>
            </div>
          </div>

          <div class="flex items-center justify-end gap-2 px-5 py-4 border-t border-outline-variant sticky bottom-0 bg-white rounded-b-2xl">
            <button @click="closeEdit" class="px-4 py-1.5 bg-[#737686]/15 hover:bg-[#737686] text-on-surface-variant rounded-lg text-body-sm font-semibold transition-colors cursor-pointer">Batal</button>
            <button @click="saveEdit" :disabled="editModal.saving" class="px-4 py-1.5 bg-primary-500 hover:bg-primary-600 disabled:opacity-50 text-white rounded-lg text-body-sm font-semibold transition-colors cursor-pointer">
              {{ editModal.saving ? 'Menyimpan...' : 'Simpan Perubahan' }}
            </button>
          </div>
        </div>
      </div>
    </transition>

    <!-- Toast -->
    <transition enter-active-class="transform transition ease-out duration-300" enter-from-class="translate-y-2 opacity-0" enter-to-class="translate-y-0 opacity-100" leave-active-class="transition ease-in duration-200" leave-from-class="opacity-100" leave-to-class="opacity-0">
      <div v-if="toast.show" class="fixed bottom-5 right-5 z-50 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-2xl text-body-sm font-semibold border transition-all" :class="toast.isError ? 'bg-error text-white border-error' : 'bg-emerald-500 text-white border-emerald-500'">
        <span>{{ toast.message }}</span>
      </div>
    </transition>

    <!-- Footer -->
    <footer class="max-w-[1280px] mx-auto px-4 md:px-10 mt-16 flex flex-col md:flex-row justify-between items-center text-label-caps text-slate-500 gap-2 tracking-wider">
      <span>© 2026 Corporate Performance Systems. All rights reserved.</span>
      <div class="flex items-center space-x-4">
        <a href="#" class="hover:underline">Privacy Policy</a>
        <a href="#" class="hover:underline">Terms of Service</a>
      </div>
    </footer>
  </div>
</template>

<script>
import axios from 'axios';
import DetailWorkflowTracker from '@/components/Monitoring/DetailWorkflowTracker.vue';
import DetailPaymentMilestones from '@/components/Monitoring/DetailPaymentMilestones.vue';
import DetailAiInsights from '@/components/Monitoring/DetailAiInsights.vue';
import { parseProcurementData } from '@/utils/procurementParser.js';
import {
  PROGRESS_STAGES,
  EDITABLE_FIELDS,
  applyAutoRulesToDraft,
  collectDraftChanges,
  orderSaveRequests,
  canSetDone,
  canEditKontrak,
  canAdvanceProgress,
  autoDeliveryFor,
  effectiveStatus,
  isOverdue,
} from '@/utils/procurementRules.js';

const API_BASE = 'http://127.0.0.1:8000/api';

export default {
  name: 'ProcurementDetailView',
  components: { DetailWorkflowTracker, DetailPaymentMilestones, DetailAiInsights },
  data() {
    return {
      isLoading: false,
      errorMessage: '',
      pollingTimer: null,
      projects: [],
      items: [],
      rawExchangeRates: null,
      statusOptions: ['In Progress', 'Done', 'Overdue', 'Warning'],
      progressOptions: [...PROGRESS_STAGES],
      priorityOptions: ['High', 'Medium', 'Low'],
      kontrakOptions: ['DONE', 'On Hold', 'In Progress', 'Draft'],
      editModal: {
        show: false,
        saving: false,
        draft: {},
      },
      toast: {
        show: false,
        message: '',
        isError: false,
        timer: null,
      },
    };
  },
  computed: {
    routeNo() {
      return String(this.$route.params.no || '');
    },
    projectIdParam() {
      return this.$route.query.id || 'all';
    },
    masterProjectId() {
      if (this.projectIdParam === 'all') {
        return this.projects.length > 0 ? this.projects[0].id : 1;
      }
      const found = this.projects.find(p => String(p.id) === String(this.projectIdParam) || p.spreadsheet_id === this.projectIdParam);
      return found ? found.id : (Number(this.projectIdParam) || 1);
    },
    item() {
      const flat = [];
      const walk = (list) => {
        list.forEach(it => {
          flat.push(it);
          if (it.children && it.children.length > 0) walk(it.children);
        });
      };
      walk(this.items);
      return flat.find(it => String(it.no) === this.routeNo) || null;
    },
    displayStatus() {
      return effectiveStatus(this.item);
    },
    displayPriority() {
      const v = String(this.item?.priority || '').trim();
      if (!v || v === '-') return 'No Data';
      const low = v.toLowerCase();
      if (low === 'high') return 'High';
      if (low === 'low') return 'Low';
      return 'Medium';
    },
    displayProgressLabel() {
      const p = String(this.item?.progress || '').trim();
      if (!p || p === '-') return '-';
      const idx = this.progressOptions.findIndex(o => String(o).toUpperCase() === p.toUpperCase());
      return idx === -1 ? p : `${p} (${idx + 1}/${this.progressOptions.length})`;
    },
    isOverdueNow() {
      return isOverdue(this.item);
    },
    statusBadgeClass() {
      const st = String(this.displayStatus).toLowerCase();
      if (st.includes('done') || st.includes('completed')) return 'bg-emerald-100 text-emerald-700 border border-emerald-200';
      if (st.includes('overdue')) return 'bg-error-container text-error border border-error/30';
      if (st.includes('warning')) return 'bg-amber-100 text-amber-700 border border-amber-200';
      if (st.includes('progress')) return 'bg-amber-100 text-amber-700 border border-amber-200';
      return 'bg-[#737686]/15 text-on-surface-variant border border-[#737686]/40';
    },
    statusIconClass() {
      const st = String(this.displayStatus).toLowerCase();
      if (st.includes('done') || st.includes('completed')) return 'bg-emerald-50 text-emerald-500';
      if (st.includes('overdue')) return 'bg-error-container text-error';
      return 'bg-blue-50 text-primary-500';
    },
    priorityIconClass() {
      const p = String(this.item?.priority || '').toLowerCase();
      if (p.includes('high')) return 'bg-error-container text-error';
      if (p.includes('low')) return 'bg-emerald-50 text-emerald-500';
      return 'bg-amber-50 text-amber-500';
    },
    priorityTextClass() {
      const p = String(this.item?.priority || '').toLowerCase();
      if (p.includes('high')) return 'text-error';
      if (p.includes('medium')) return 'text-amber-600';
      if (p.includes('low') || p.includes('normal')) return 'text-emerald-600';
      return 'text-slate-500';
    },
    canEditKontrakDraft() {
      if (!this.editModal.show) return true;
      return canEditKontrak({ progress: this.editModal.draft.progress ?? this.item?.progress });
    },
    canSetDoneDraft() {
      if (!this.editModal.show) return true;
      return canSetDone({ progress: this.editModal.draft.progress ?? this.item?.progress });
    },
    procurementMonitoringLink() {
      return this.projectIdParam !== 'all' ? { path: '/procurement-monitoring', query: { id: this.projectIdParam } } : '/procurement-monitoring';
    },
    projectMonitoringLink() {
      return this.projectIdParam !== 'all' ? { path: '/project-monitoring', query: { id: this.projectIdParam } } : '/project-monitoring';
    },
    displayPaymentPriority() {
      const v = String(this.item?.paymentPriority || '-').trim();
      if (v === '-' || v === '') return 'No Data';
      const low = v.toLowerCase();
      if (low === 'high') return 'High Priority';
      if (low === 'medium') return 'Medium Priority';
      if (low === 'low') return 'Low Priority';
      return v;
    },
    paymentPriorityClass() {
      const low = String(this.item?.paymentPriority || '').toLowerCase();
      if (low === 'high') return 'text-error';
      if (low === 'medium') return 'text-amber-600';
      if (low === 'low') return 'text-emerald-600';
      return 'text-slate-500';
    },
    displayDeliveryStatus() {
      const v = autoDeliveryFor(this.item?.progress);
      if (v === 'DELIVERED') return 'On Track (Sesuai Jadwal)';
      return 'Not Yet (Belum Terkirim)';
    },
    deliveryStatusClass() {
      return autoDeliveryFor(this.item?.progress) === 'DELIVERED' ? 'text-emerald-600' : 'text-slate-500';
    },
    deliveryStatusIconClass() {
      return autoDeliveryFor(this.item?.progress) === 'DELIVERED'
        ? 'bg-emerald-50 text-emerald-500'
        : 'bg-slate-100 text-slate-500';
    },
  },
  async created() {
    await this.fetchProjects();
    await this.fetchData();
    this.pollingTimer = setInterval(() => this.fetchData(true), 10000);
  },
  beforeUnmount() {
    if (this.pollingTimer) clearInterval(this.pollingTimer);
  },
  methods: {
    async fetchProjects() {
      try {
        const res = await axios.get(`${API_BASE}/projects?t=${Date.now()}`);
        this.projects = res.data?.data || [];
      } catch {
        this.projects = [];
      }
    },
    async fetchData(isSilent = false) {
      if (!isSilent) this.isLoading = true;
      this.errorMessage = '';
      try {
        // Load awal / ganti proyek: tarik data terbaru dari sheet; polling tetap pakai cache
        const syncParam = isSilent ? '' : '&sync=1';
        const res = await axios.get(`${API_BASE}/procurement-monitoring?id=${this.masterProjectId}&t=${Date.now()}${syncParam}`);
        const rows = res.data?.data || [];
        if (rows.length > 0) {
          this.items = parseProcurementData(rows).items;
        }
        this.rawExchangeRates = res.data?.exchange_rates || null;
        if (!isSilent && this.items.length > 0 && !this.item) {
          this.errorMessage = `Pengadaan No. ${this.routeNo} tidak ada di proyek ini. Coba pilih proyek lain di menu Procurement Monitoring.`;
        }
      } catch (error) {
        if (!isSilent) {
          this.errorMessage = error.response?.data?.message || 'Gagal mengambil data Procurement dari API.';
        }
      } finally {
        if (!isSilent) this.isLoading = false;
      }
    },
    onTerminSaved() {
      // refresh data dari server (cache ProjectLink sudah diupdate endpoint)
      this.fetchData(true);
    },
    showToast(message, isError = false) {
      if (this.toast.timer) clearTimeout(this.toast.timer);
      this.toast.show = true;
      this.toast.message = message;
      this.toast.isError = isError;
      this.toast.timer = setTimeout(() => {
        this.toast.show = false;
      }, 3500);
    },
    autoDeliveryFor(progress) {
      return autoDeliveryFor(progress);
    },
    openEdit() {
      if (!this.item) return;
      const draft = {};
      EDITABLE_FIELDS.forEach((f) => {
        draft[f] = this.item[f] ?? '';
      });
      if (!draft.kontrakStatus || draft.kontrakStatus === '-') draft.kontrakStatus = '';
      this.editModal.draft = draft;
      this.editModal.saving = false;
      this.editModal.show = true;
    },
    closeEdit() {
      this.editModal.show = false;
      this.editModal.draft = {};
      this.editModal.saving = false;
    },
    onEditDraftChange(field) {
      if (field === 'noHps' || field === 'rks') {
        applyAutoRulesToDraft(this.editModal.draft);
      }
    },
    /**
     * Opsi tahap boleh dipilih bila tidak loncat dari tahap asli
     * (maksimal +1), atau dijamin aturan otomatis No HPS / RKS.
     */
    canSelectProgress(pOpt) {
      if (!this.item) return true;
      return canAdvanceProgress(
        this.item.progress,
        pOpt,
        { ...this.item, ...this.editModal.draft },
      );
    },
    async saveEdit() {
      if (!this.item) return;
      const changes = collectDraftChanges(this.item, this.editModal.draft);
      if (changes.length === 0) {
        this.showToast('Tidak ada perubahan untuk disimpan');
        this.closeEdit();
        return;
      }

      // Validasi kenaikan tahap: maksimal +1 per simpan (tidak boleh loncat)
      const progressChange = changes.find((c) => c.field === 'progress');
      if (progressChange && !canAdvanceProgress(this.item.progress, progressChange.value, { ...this.item, ...this.editModal.draft })) {
        this.showToast('Tahap progress harus naik bertahap 1 per 1 — tidak boleh loncat dari ' + (String(this.item.progress || '').trim() || '-') + '.', true);
        return;
      }

      const statusChange = changes.find((c) => c.field === 'status');
      if (statusChange && String(statusChange.value).trim().toLowerCase() === 'done') {
        const finalProgress = this.editModal.draft.progress ?? this.item.progress;
        if (!canSetDone({ progress: finalProgress })) {
          this.showToast('Status Done hanya bisa diatur setelah delivery DELIVERED.', true);
          return;
        }
      }

      const ordered = orderSaveRequests(changes.map((c) => c.api));
      const byApi = {};
      changes.forEach((c) => { byApi[c.api] = c; });

      this.editModal.saving = true;
      try {
        for (const apiField of ordered) {
          const ch = byApi[apiField];
          const res = await axios.post(`${API_BASE}/procurements/update`, {
            master_project_id: this.masterProjectId,
            no: this.item.no,
            field: ch.api,
            value: ch.value ?? '',
          });
          if (res.data?.status !== 'success') {
            throw new Error(res.data?.message || `Gagal update ${ch.api}`);
          }
        }

        // Terapkan lokal agar tracker/workflow langsung sinkron
        const applied = {};
        changes.forEach((c) => { applied[c.field] = c.value; });
        const progressChanged = changes.some((c) => c.field === 'progress');
        Object.assign(this.item, applied);
        if (progressChanged) {
          this.item.deliveryStatus = autoDeliveryFor(this.item.progress);
        }

        this.showToast(`Perubahan No. ${this.item.no} tersimpan ✓`);
        this.closeEdit();
        this.fetchData(true);
      } catch (err) {
        console.error('Failed to save procurement:', err);
        this.showToast(`Gagal menyimpan: ${err.response?.data?.message || err.message}`, true);
      } finally {
        this.editModal.saving = false;
      }
    },
    downloadData() {
      window.print();
    },
  },
};
</script>

<style>
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
  height: 10px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: #f1f5f9;
  border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}

@media print {
  @page {
    size: landscape;
    margin: 8mm;
  }

  html, body, #app {
    max-width: none !important;
    width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
    background: white !important;
  }

  header, footer {
    display: none !important;
  }
}
</style>
