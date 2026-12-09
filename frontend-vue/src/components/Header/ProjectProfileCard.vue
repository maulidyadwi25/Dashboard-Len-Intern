<template>
  <header
    v-if="profile"
    class="bg-surface-container-lowest border border-outline-variant/60 rounded-xl p-5 shadow-sm flex flex-col gap-4 transition-all"
  >
    <!-- TOP TIER: Project Title & Project Code -->
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="text-xl font-black tracking-tight text-slate-900 leading-tight sm:text-2xl">
        {{ val(profile.project_name) }}
      </h1>
      <span
        v-if="hasVal(profile.project_code)"
        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[12px] font-semibold bg-primary/10 text-primary border border-primary/20 tracking-wider font-label-caps shrink-0"
      >
        {{ profile.project_code }}
      </span>
    </div>

    <!-- BOTTOM TIER: Metadata Grid (1 Row 4 Kolom di Layar Besar) -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 items-center pt-2">
      <!-- Pimpinan Proyek -->
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-9 h-9 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">person</span>
        </div>
        <div class="min-w-0">
          <p class="font-label-caps text-[11px] text-on-surface-variant uppercase tracking-wider">Pimpinan Proyek</p>
          <p class="font-title-md text-sm font-semibold text-on-surface truncate" :title="val(profile.pimpro_name)">
            {{ val(profile.pimpro_name) }}
          </p>
        </div>
      </div>

      <!-- Project Analyst (PA) -->
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-9 h-9 rounded-lg bg-secondary-container text-primary flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">supervisor_account</span>
        </div>
        <div class="min-w-0">
          <p class="font-label-caps text-[11px] text-on-surface-variant uppercase tracking-wider">Project Analyst</p>
          <p class="font-title-md text-sm font-semibold text-on-surface truncate" :title="analystName">
            {{ analystName }}
          </p>
        </div>
      </div>

      <!-- Sumber Dana -->
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-9 h-9 rounded-lg bg-lime-100 text-lime-700 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">account_balance</span>
        </div>
        <div class="min-w-0">
          <p class="font-label-caps text-[11px] text-on-surface-variant uppercase tracking-wider">Sumber Dana</p>
          <p class="font-title-md text-sm font-semibold text-on-surface truncate" :title="val(profile.sumber_dana)">
            {{ val(profile.sumber_dana) }}
          </p>
        </div>
      </div>

      <!-- Net Contract Value (Highlighted) -->
      <div class="flex items-center gap-3 rounded-xl bg-gradient-to-r from-emerald-50/80 to-teal-50/50 px-4 py-2.5 min-w-0">
        <div class="w-9 h-9 rounded-lg bg-emerald-700 text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">payments</span>
        </div>
        <div class="min-w-0">
          <p class="font-label-caps text-[11px] text-emerald-800/80 uppercase tracking-wider">Net Contract Value</p>
          <p class="font-title-md text-sm font-bold text-emerald-950 truncate" :title="fullContractTooltip">
            {{ formattedContractValue }}
          </p>
        </div>
      </div>
    </div>
  </header>
</template>

<script>
export default {
  name: 'ProjectProfileCard',
  props: {
    profile: { type: Object, default: null },
  },
  computed: {
    hasVal() {
      return (v) => v !== null && v !== undefined && String(v).trim() !== '' && String(v).trim() !== '-';
    },
    val() {
      return (v) => (this.hasVal(v) ? String(v).trim() : '-');
    },
    analystName() {
      const p = this.profile || {};
      return this.val(p.project_analyst || p.report_pic);
    },
    parsedContractNumber() {
      const raw = String(this.profile?.contract_value ?? '').trim();
      if (!raw || raw === '-') return null;
      if (/[a-zA-Z]/.test(raw)) return null;
      const digits = raw.replace(/[^0-9]/g, '');
      if (!digits) return null;
      const num = Number(digits);
      return Number.isFinite(num) && num > 0 ? num : null;
    },
    formattedContractValue() {
      const num = this.parsedContractNumber;
      if (num === null) return this.val(this.profile?.contract_value);
      if (num >= 1_000_000_000_000) {
        const trillions = (num / 1_000_000_000_000).toFixed(2).replace(/\.?0+$/, '');
        return `Rp ${trillions} T`;
      }
      if (num >= 1_000_000_000) {
        const billions = (num / 1_000_000_000).toFixed(1).replace(/\.0$/, '');
        return `Rp ${billions} M`;
      }
      if (num >= 1_000_000) {
        const millions = (num / 1_000_000).toFixed(1).replace(/\.0$/, '');
        return `Rp ${millions} Jt`;
      }
      return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num)}`;
    },
    fullContractTooltip() {
      const num = this.parsedContractNumber;
      if (num === null) return this.val(this.profile?.contract_value);
      return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num)}`;
    },
  },
};
</script>
