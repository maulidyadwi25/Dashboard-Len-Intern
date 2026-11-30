<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import {
  Bell,
  Check,
  CheckCircle2,
  Clock3,
  MoreHorizontal,
  Trash2,
  X,
  XCircle,
} from "lucide-vue-next";
import { useAuth } from "@/composables/useAuth";
import { useProject } from "@/composables/useProject";
import { wbsService } from "@/services/wbsService.js";

const router = useRouter();
const { user } = useAuth();
const { activeProjectId, fetchProjects } = useProject();
const notifications = ref([]);
const counts = ref({ pending: 0, approved: 0, rejected: 0 });
const loading = ref(false);
const busyId = ref(null);
const reviewModal = ref(null);
const dismissModal = ref(null);
const reviewNote = ref("");
const reviewNoteError = ref("");
const error = ref("");
const isOpen = ref(false);
const activeInboxTab = ref("inbox");
const activeStatus = ref("all");
const readNotificationIds = ref([]);
const openNotificationMenuId = ref(null);
const root = ref(null);
let refreshTimer;
let requestSequence = 0;

const isVp = computed(() => user.value?.role === "VP");
const readStorageKey = computed(
  () =>
    `wbs-notification-read:${user.value?.id ?? "user"}:${activeProjectId.value ?? "project"}`,
);
const visibleNotifications = computed(() => {
  return notifications.value.filter((item) => {
    const matchesReadTab =
      activeInboxTab.value !== "unread" ||
      !readNotificationIds.value.includes(String(item.id));
    const matchesStatus =
      activeStatus.value === "all" || item.status === activeStatus.value;
    return matchesReadTab && matchesStatus;
  });
});
const unreadCount = computed(
  () =>
    notifications.value.filter(
      (item) => !readNotificationIds.value.includes(String(item.id)),
    ).length,
);
const unreadCountsByStatus = computed(() => {
  const unread = notifications.value.filter(
    (item) => !readNotificationIds.value.includes(String(item.id)),
  );
  return {
    pending: unread.filter((item) => item.status === "pending").length,
    approved: unread.filter((item) => item.status === "approved").length,
    rejected: unread.filter((item) => item.status === "rejected").length,
  };
});
const notificationCount = computed(() =>
  isVp.value
    ? counts.value.pending
    : counts.value.pending + counts.value.approved + counts.value.rejected,
);
const buttonLabel = computed(() =>
  isVp.value ? "Notifikasi pengajuan progres" : "Status pengajuan progres saya",
);

function statusLabel(status) {
  if (status === "approved") return "Disetujui";
  if (status === "rejected") return "Ditolak";
  return "Menunggu persetujuan";
}

function loadReadState() {
  try {
    readNotificationIds.value = JSON.parse(
      localStorage.getItem(readStorageKey.value) || "[]",
    );
  } catch {
    readNotificationIds.value = [];
  }
}

function toggleRead(notification) {
  const id = String(notification.id);
  const ids = new Set(readNotificationIds.value);
  ids.has(id) ? ids.delete(id) : ids.add(id);
  readNotificationIds.value = [...ids];
  localStorage.setItem(
    readStorageKey.value,
    JSON.stringify(readNotificationIds.value),
  );
}

function markAllAsRead() {
  readNotificationIds.value = [
    ...new Set([
      ...readNotificationIds.value,
      ...notifications.value.map((notification) => String(notification.id)),
    ]),
  ];
  localStorage.setItem(
    readStorageKey.value,
    JSON.stringify(readNotificationIds.value),
  );
  if (activeInboxTab.value === "unread") activeInboxTab.value = "inbox";
}

function statusClass(status) {
  if (status === "approved") return "bg-emerald-50 text-emerald-700";
  if (status === "rejected") return "bg-rose-50 text-rose-700";
  return "bg-amber-50 text-amber-800";
}

function formatPercent(value) {
  if (value === null || value === undefined) return "Belum ada";
  return `${Number(value).toLocaleString("id-ID")}%`;
}

function formatDate(value) {
  if (!value) return "-";
  return new Intl.DateTimeFormat("id-ID", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(new Date(value));
}

async function loadNotifications() {
  const projectId = activeProjectId.value;
  const role = user.value?.role;
  const sequence = ++requestSequence;

  if (!projectId || !["PA", "VP"].includes(role)) {
    notifications.value = [];
    counts.value = { pending: 0, approved: 0, rejected: 0 };
    error.value = "";
    return;
  }

  loading.value = true;
  error.value = "";

  try {
    const response = isVp.value
      ? await wbsService.getProgressChangeRequests(projectId, 1, "pending")
      : await wbsService.getMyProgressChangeRequests(projectId, 1, "all");

    if (sequence !== requestSequence) return;

    const body = response.data ?? {};
    notifications.value = body.data ?? [];
    counts.value = {
      pending: Number(body.meta?.counts?.pending ?? 0),
      approved: Number(body.meta?.counts?.approved ?? 0),
      rejected: Number(body.meta?.counts?.rejected ?? 0),
    };
  } catch (requestError) {
    if (sequence === requestSequence) {
      error.value = requestError.message || "Notifikasi progres gagal dimuat.";
    }
  } finally {
    if (sequence === requestSequence) loading.value = false;
  }
}

async function reviewNotification(notification, decision) {
  if (decision === "rejected" && !reviewNote.value.trim()) {
    reviewNoteError.value = "Alasan penolakan wajib diisi.";
    return;
  }
  if (busyId.value) return;
  busyId.value = notification.id;
  error.value = "";
  try {
    await wbsService.reviewProgressChangeRequest(
      activeProjectId.value,
      notification.id,
      decision,
      reviewNote.value,
    );
    reviewModal.value = null;
    reviewNote.value = "";
    await loadNotifications();
  } catch (requestError) {
    error.value =
      requestError.response?.data?.message ||
      requestError.message ||
      "Pengajuan gagal diproses.";
  } finally {
    busyId.value = null;
  }
}

function openReviewModal(notification, decision) {
  reviewModal.value = { notification, decision };
  reviewNote.value = "";
  reviewNoteError.value = "";
}

async function dismissNotification(notification) {
  if (busyId.value) return;
  busyId.value = notification.id;
  error.value = "";
  try {
    await wbsService.dismissProgressNotification(
      activeProjectId.value,
      notification.id,
    );
    await loadNotifications();
  } catch (requestError) {
    error.value =
      requestError.response?.data?.message ||
      requestError.message ||
      "Notifikasi gagal dihapus.";
  } finally {
    busyId.value = null;
  }
}

function requestDismiss(notification) {
  dismissModal.value = notification;
  openNotificationMenuId.value = null;
}

async function confirmDismiss() {
  const notification = dismissModal.value;
  if (!notification) return;
  dismissModal.value = null;
  await dismissNotification(notification);
}

function openApprovalQueue() {
  isOpen.value = false;
  void router.push({
    name: "ProgressApproval",
    query: { project: activeProjectId.value, tab: "pending" },
  });
}

function handleOutsideClick(event) {
  if (root.value && !root.value.contains(event.target)) isOpen.value = false;
}

function handleKeydown(event) {
  if (event.key === "Escape") isOpen.value = false;
}

watch([activeProjectId, () => user.value?.role], () => {
  loadReadState();
  void loadNotifications();
});

onMounted(async () => {
  await fetchProjects();
  loadReadState();
  await loadNotifications();
  refreshTimer = window.setInterval(() => {
    void loadNotifications();
  }, 60_000);
  document.addEventListener("click", handleOutsideClick);
  document.addEventListener("keydown", handleKeydown);
});

onBeforeUnmount(() => {
  if (refreshTimer) window.clearInterval(refreshTimer);
  document.removeEventListener("click", handleOutsideClick);
  document.removeEventListener("keydown", handleKeydown);
});
</script>

<template>
  <div
    v-if="user?.role === 'PA' || user?.role === 'VP'"
    ref="root"
    class="relative"
  >
    <button
      type="button"
      class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
      :aria-label="buttonLabel"
      :aria-expanded="isOpen"
      aria-haspopup="dialog"
      @click="isOpen = !isOpen"
    >
      <Bell class="h-4 w-4" />
      <span
        v-if="notificationCount > 0"
        class="absolute -right-1 -top-1 inline-flex min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[9px] font-bold leading-4 text-white"
      >
        {{ notificationCount > 99 ? "99+" : notificationCount }}
      </span>
    </button>

    <section
      v-if="isOpen"
      class="absolute right-0 top-full z-[80] mt-2 w-[min(92vw,23rem)] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
      role="dialog"
      aria-label="Notifikasi progres"
    >
      <header class="border-b border-slate-100 px-3.5 py-3">
        <div class="flex items-start justify-between gap-2">
          <h2 class="text-sm font-semibold text-slate-900">
            {{ isVp ? "Antrean Persetujuan" : "Status pengajuan saya" }}
          </h2>
          <button
            v-if="unreadCount > 0"
            type="button"
            class="shrink-0 rounded-md px-2 py-1 text-[10px] font-semibold text-primary hover:bg-primary/5"
            @click.stop="markAllAsRead"
          >
            ✓ Tandai semua dibaca
          </button>
        </div>
        <div
          v-if="!isVp"
          class="mt-2 flex flex-wrap gap-1.5 text-[10px] font-medium"
        >
          <span
            class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-800"
            ><i class="h-1.5 w-1.5 rounded-full bg-amber-500" />{{
              counts.pending
            }}
            Menunggu</span
          >
          <span
            class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700"
            ><i class="h-1.5 w-1.5 rounded-full bg-emerald-500" />{{
              counts.approved
            }}
            Disetujui</span
          >
          <span
            class="inline-flex items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700"
            ><i class="h-1.5 w-1.5 rounded-full bg-rose-500" />{{
              counts.rejected
            }}
            Ditolak</span
          >
        </div>
        <p v-else class="mt-1 text-xs text-slate-500">
          {{ counts.pending }} menunggu persetujuan
        </p>
      </header>

      <nav class="flex gap-4 px-3.5 py-1.5" aria-label="Kategori notifikasi">
        <button
          type="button"
          class="border-b-2 px-1 py-2 text-[10px] font-semibold transition-colors"
          :class="
            activeInboxTab === 'inbox'
              ? 'border-primary text-primary'
              : 'border-transparent text-on-surface-variant hover:text-primary'
          "
          @click="activeInboxTab = 'inbox'"
        >
          Semua
        </button>
        <button
          type="button"
          class="border-b-2 px-1 py-2 text-[10px] font-semibold transition-colors"
          :class="
            activeInboxTab === 'unread'
              ? 'border-primary text-primary'
              : 'border-transparent text-on-surface-variant hover:text-primary'
          "
          @click="activeInboxTab = 'unread'"
        >
          Belum dibaca <span>({{ unreadCount }})</span>
        </button>
        <select
          v-if="!isVp"
          v-model="activeStatus"
          aria-label="Filter status pengajuan"
          class="ml-auto h-7 w-fit max-w-full rounded-md border border-slate-200 bg-white px-2 pr-5 text-[10px] font-medium text-slate-600 focus:outline-none focus:ring-2 focus:ring-primary/20"
        >
          <option value="all">
            Semua status ({{
              counts.pending + counts.approved + counts.rejected
            }})
          </option>
          <option value="pending">Menunggu ({{ counts.pending }})</option>
          <option value="approved">Disetujui ({{ counts.approved }})</option>
          <option value="rejected">Ditolak ({{ counts.rejected }})</option>
        </select>
      </nav>

      <p
        v-if="error"
        role="alert"
        class="m-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700"
      >
        {{ error }}
      </p>
      <p
        v-else-if="loading && notifications.length === 0"
        class="px-4 py-8 text-center text-xs text-slate-500"
      >
        Memuat notifikasi...
      </p>
      <p
        v-else-if="visibleNotifications.length === 0"
        class="px-4 py-8 text-center text-xs text-slate-500"
      >
        {{
          activeInboxTab === "unread"
            ? "Tidak ada notifikasi belum dibaca."
            : isVp
              ? "Tidak ada pengajuan yang perlu ditindaklanjuti."
              : "Belum ada pengajuan progres."
        }}
      </p>

      <ul
        v-else
        class="max-h-[min(60vh,26rem)] divide-y divide-slate-100 overflow-y-auto"
      >
        <li
          v-for="notification in visibleNotifications"
          :key="notification.id"
          class="px-3.5 py-2.5"
          :class="
            readNotificationIds.includes(String(notification.id))
              ? 'bg-white'
              : 'bg-slate-50/70'
          "
        >
          <div class="flex items-start gap-2">
            <component
              :is="
                notification.status === 'approved'
                  ? CheckCircle2
                  : notification.status === 'rejected'
                    ? XCircle
                    : Clock3
              "
              class="mt-0.5 h-3.5 w-3.5 shrink-0"
              :class="
                notification.status === 'approved'
                  ? 'text-emerald-600'
                  : notification.status === 'rejected'
                    ? 'text-rose-600'
                    : 'text-amber-600'
              "
            />
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span
                  v-if="!readNotificationIds.includes(String(notification.id))"
                  class="h-1.5 w-1.5 rounded-full bg-primary"
                  aria-label="Belum dibaca"
                />
                <span
                  class="font-mono text-[11px] font-semibold text-slate-600"
                >
                  WBS {{ notification.wbs_no }}
                </span>
                <span
                  class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                  :class="statusClass(notification.status)"
                >
                  {{ statusLabel(notification.status) }}
                </span>
              </div>
              <p
                class="mt-0.5 truncate text-[11px] font-semibold text-slate-800"
              >
                {{
                  notification.activity_name || "Nama aktivitas tidak tersedia"
                }}
              </p>
              <p class="mt-0.5 text-[10px] text-slate-500">
                {{ formatPercent(notification.previous_percent) }}
                <span aria-hidden="true">→</span>
                {{ formatPercent(notification.requested_percent) }}
                ·
                {{
                  formatDate(
                    notification.reviewed_at || notification.created_at,
                  )
                }}
              </p>
              <p
                v-if="!isVp && notification.comment"
                class="mt-1 line-clamp-2 text-[11px] text-slate-500"
              >
                Alasan: {{ notification.comment }}
              </p>
              <div class="mt-1.5 flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                  <template v-if="isVp && notification.status === 'pending'">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md bg-primary px-2 py-1 text-[10px] font-semibold text-white hover:bg-primary-700 disabled:opacity-50"
                      :disabled="busyId === notification.id"
                      @click="openReviewModal(notification, 'approved')"
                    >
                      <Check class="h-3.5 w-3.5" /> Accept
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-md border border-outline-variant px-2 py-1 text-[10px] font-semibold text-slate-700 hover:bg-slate-200 disabled:opacity-50"
                      :disabled="busyId === notification.id"
                      @click="openReviewModal(notification, 'rejected')"
                    >
                      <X class="h-3.5 w-3.5" /> Decline
                    </button>
                  </template>
                </div>
                <div class="flex items-center gap-1">
                  <div class="relative">
                    <button
                      type="button"
                      class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100"
                      :aria-label="`Opsi notifikasi WBS ${notification.wbs_no}`"
                      :aria-expanded="
                        openNotificationMenuId === notification.id
                      "
                      @click="
                        openNotificationMenuId =
                          openNotificationMenuId === notification.id
                            ? null
                            : notification.id
                      "
                    >
                      <MoreHorizontal class="h-4 w-4" />
                    </button>
                    <div
                      v-if="openNotificationMenuId === notification.id"
                      class="absolute right-0 bottom-full z-10 mb-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
                    >
                      <button
                        type="button"
                        class="w-full px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50"
                        @click.stop="
                          toggleRead(notification);
                          openNotificationMenuId = null;
                        "
                      >
                        {{
                          readNotificationIds.includes(String(notification.id))
                            ? "Tandai belum dibaca"
                            : "Tandai sudah dibaca"
                        }}
                      </button>
                    </div>
                  </div>
                  <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md text-slate-400 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-50"
                    :aria-label="`Hapus notifikasi WBS ${notification.wbs_no}`"
                    title="Hapus notifikasi"
                    :disabled="busyId === notification.id"
                    @click="requestDismiss(notification)"
                  >
                    <Trash2 class="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </li>
      </ul>

      <footer v-if="isVp" class="border-t border-slate-100 p-3">
        <button
          type="button"
          class="w-full rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800"
          @click="openApprovalQueue"
        >
          Buka antrean persetujuan
        </button>
      </footer>
    </section>

    <Teleport to="body">
      <div
        v-if="dismissModal"
        class="fixed inset-0 z-[121] flex items-center justify-center bg-black/40 p-4"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="dismiss-notification-title"
      >
        <section class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl">
          <h2
            id="dismiss-notification-title"
            class="text-sm font-bold text-slate-900"
          >
            Hapus notifikasi?
          </h2>
          <p class="mt-2 text-xs leading-relaxed text-slate-600">
            Notifikasi WBS {{ dismissModal.wbs_no }} akan disembunyikan dari
            daftar Anda. Request dan riwayat persetujuan tetap tersimpan.
          </p>
          <div class="mt-5 flex justify-end gap-2">
            <button
              type="button"
              class="h-9 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50"
              @click="dismissModal = null"
            >
              Batal
            </button>
            <button
              type="button"
              class="h-9 rounded-lg bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700"
              @click="confirmDismiss"
            >
              Hapus notifikasi
            </button>
          </div>
        </section>
      </div>
      <div
        v-if="reviewModal"
        class="fixed inset-0 z-[120] flex items-center justify-center bg-black/40 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="notification-review-title"
      >
        <section
          class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl"
        >
          <header class="border-b border-slate-100 px-5 py-4">
            <h2
              id="notification-review-title"
              class="text-sm font-bold"
              :class="
                reviewModal.decision === 'approved'
                  ? 'text-emerald-700'
                  : 'text-red-700'
              "
            >
              {{
                reviewModal.decision === "approved"
                  ? "✅ Konfirmasi Persetujuan"
                  : "❌ Konfirmasi Penolakan"
              }}
            </h2>
            <p class="mt-1 text-xs text-slate-500">
              WBS {{ reviewModal.notification.wbs_no }} —
              {{
                reviewModal.notification.activity_name ||
                "Nama aktivitas tidak tersedia"
              }}
            </p>
          </header>
          <div class="space-y-3 px-5 py-4">
            <div
              class="rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-700"
            >
              Perubahan progres:
              {{ formatPercent(reviewModal.notification.previous_percent) }} →
              {{ formatPercent(reviewModal.notification.requested_percent) }}
              <p v-if="reviewModal.notification.comment" class="mt-2">
                Alasan PA: {{ reviewModal.notification.comment }}
              </p>
            </div>
            <label class="block text-xs font-semibold text-slate-700">
              Catatan
              <span
                v-if="reviewModal.decision === 'rejected'"
                class="text-red-600"
                >*</span
              ><span v-else class="font-normal text-slate-400">(opsional)</span>
              <textarea
                v-model="reviewNote"
                rows="3"
                class="mt-1.5 w-full resize-none rounded-lg border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"
                :placeholder="
                  reviewModal.decision === 'approved'
                    ? 'Tambahkan catatan persetujuan (opsional)…'
                    : 'Tuliskan alasan penolakan…'
                "
                @input="reviewNoteError = ''"
              />
            </label>
            <p v-if="reviewNoteError" class="text-xs text-red-600">
              {{ reviewNoteError }}
            </p>
          </div>
          <footer
            class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4"
          >
            <button
              type="button"
              class="h-9 rounded-lg border border-slate-200 px-4 text-xs font-semibold text-slate-600"
              :disabled="busyId !== null"
              @click="reviewModal = null"
            >
              Batal
            </button>
            <button
              type="button"
              class="h-9 rounded-lg px-4 text-xs font-semibold text-white disabled:opacity-50"
              :class="
                reviewModal.decision === 'approved'
                  ? 'bg-emerald-600 hover:bg-emerald-700'
                  : 'bg-red-600 hover:bg-red-700'
              "
              :disabled="busyId !== null"
              @click="
                reviewNotification(
                  reviewModal.notification,
                  reviewModal.decision,
                )
              "
            >
              {{
                reviewModal.decision === "approved"
                  ? "Ya, Setujui"
                  : "Ya, Tolak"
              }}
            </button>
          </footer>
        </section>
      </div>
    </Teleport>
  </div>
</template>
