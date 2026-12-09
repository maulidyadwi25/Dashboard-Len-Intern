<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GanttActivity;
use App\Models\Procurement;
use App\Models\MasterProject;
use App\Models\ProjectLink;
use App\Models\ProjectProfile;
use App\Models\SystemSync;
use App\Services\CurrencyService;
use App\Services\GoogleSheetSyncService;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    protected GoogleSheetSyncService $syncService;

    public function __construct(GoogleSheetSyncService $syncService)
    {
        $this->syncService = $syncService;
    }

    public function getProjects()
    {
        return response()->json([
            'status' => 'success',
            'data' => MasterProject::select('id', 'project_name', 'type', 'project_code', 'spreadsheet_id', 'description')->get(),
        ]);
    }

    protected function resolveProject(Request $request): ?MasterProject
    {
        $idParam = $request->query('id') ?? $request->query('project_id') ?? $request->query('master_project_id');
        if ($idParam) {
            if (is_numeric($idParam)) {
                $project = MasterProject::find($idParam);
                if ($project) {
                    return $project;
                }
            }
            $project = MasterProject::where('spreadsheet_id', $idParam)->first();
            if ($project) {
                return $project;
            }
        }

        return MasterProject::first();
    }

    public function getMonitoringData(Request $request)
    {
        try {
            $project = $this->resolveProject($request);
            $projectId = $project?->id;

            $query = ProjectLink::where('sheet_key', 'progress_revenue');
            // Fallback bila sheet_key null (data ERD): cari by sheet_name
            $record = null;
            if ($projectId) {
                $record = (clone $query)->where('master_project_id', $projectId)->first()
                    ?? ProjectLink::where('master_project_id', $projectId)
                        ->where('sheet_name', 'like', '%Progress%')->first();
            }

            if (! $record || empty($record->data) || $request->has('sync')) {
                $syncRes = $this->syncService->syncProgressAndRevenue($projectId);
                if (! $syncRes['success']) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Gagal mengambil data dari Google Sheets API: ' . ($syncRes['message'] ?? ''),
                    ], 500);
                }
                $record = ProjectLink::where('master_project_id', $projectId)
                    ->where('sheet_key', 'progress_revenue')->first()
                    ?? ProjectLink::where('master_project_id', $projectId)->first();
            }

            return response()->json([
                'status' => 'success',
                'source' => 'sqlite_database',
                'project' => $project ? [
                    'id' => $project->id,
                    'project_name' => $project->project_name,
                    'type' => $project->type,
                    'project_code' => $project->project_code,
                    'spreadsheet_id' => $project->spreadsheet_id,
                    'description' => $project->description,
                ] : null,
                'profile' => $projectId ? (ProjectProfile::where('master_project_id', $projectId)->where('type', 'progress_revenue')->first() ?? ProjectProfile::where('master_project_id', $projectId)->first()) : null,
                'data' => $record->data ?? [],
                'last_synced_at' => $record->last_synced_at?->toIso8601String(),
            ], 200)
                ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
                ->header('Pragma', 'no-cache')
                ->header('Expires', '0');
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan server saat membaca database.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function getProcurementData(Request $request, CurrencyService $currencyService)
    {
        try {
            $project = $this->resolveProject($request);
            $projectId = $project?->id;

            $record = null;
            if ($projectId) {
                $record = ProjectLink::where('master_project_id', $projectId)
                    ->where('sheet_key', 'procurement')->first()
                    ?? ProjectLink::where('master_project_id', $projectId)
                        ->where('sheet_name', 'like', '%Procurement%')->first();
            }

            $syncFallback = false;
            if (! $record || empty($record->data) || $request->has('sync')) {
                $syncRes = $this->syncService->syncProcurement($projectId);
                $fresh = ProjectLink::where('master_project_id', $projectId)
                    ->where('sheet_key', 'procurement')->first();
                if ($syncRes['success']) {
                    $record = $fresh;
                } elseif ($fresh && ! empty($fresh->data)) {
                    // Sync gagal (mis. Google API tidak tersedia) -> pakai cache terakhir
                    $record = $fresh;
                    $syncFallback = true;
                } else {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Gagal mengambil data dari Google Sheets API: ' . ($syncRes['message'] ?? ''),
                    ], 500);
                }
            }

            $data = $record->data ?? [];
            $exchangeRates = $currencyService->getExchangeRates();

            return response()->json([
                'status' => 'success',
                'source' => 'sqlite_database',
                'sync_fallback' => $syncFallback,
                'project' => $project ? [
                    'id' => $project->id,
                    'project_name' => $project->project_name,
                    'type' => $project->type,
                    'project_code' => $project->project_code,
                    'spreadsheet_id' => $project->spreadsheet_id,
                    'description' => $project->description,
                ] : null,
                'profile' => $projectId ? (ProjectProfile::where('master_project_id', $projectId)->where('type', 'procurement')->first() ?? ProjectProfile::where('master_project_id', $projectId)->first()) : null,
                'data' => $data,
                'exchange_rates' => $exchangeRates,
                'last_synced_at' => $record->last_synced_at?->toIso8601String(),
            ], 200)
                ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
                ->header('Pragma', 'no-cache')
                ->header('Expires', '0');
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan server saat membaca database.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function syncSheets(Request $request)
    {
        $targetSheet = $request->input('sheet');
        $project = $this->resolveProject($request);
        $projectId = $project?->id;

        if ($targetSheet === 'progress_revenue') {
            $result = $this->syncService->syncProgressAndRevenue($projectId);
        } elseif ($targetSheet === 'procurement') {
            $result = $this->syncService->syncProcurement($projectId);
        } else {
            $result = $this->syncService->syncAll($projectId);
        }

        $statusCode = ($result['status'] ?? ($result['success'] ?? false)) ? 200 : 500;

        return response()->json([
            'status' => $statusCode === 200 ? 'success' : 'error',
            'result' => $result,
        ], $statusCode);
    }

    public function getDatabaseStats()
    {
        return response()->json([
            'status' => 'success',
            'database' => [
                'type' => 'SQLite',
                'file' => database_path('database.sqlite'),
                'projects_count' => MasterProject::count(),
                'master_projects_count' => MasterProject::count(),
                'gantt_activities_count' => GanttActivity::count(),
                'procurements_count' => Procurement::count(),
                'sheet_snapshots_count' => ProjectLink::count(),
                'project_links_count' => ProjectLink::count(),
                'sync_history' => SystemSync::all(),
            ],
        ]);
    }

    public function updateDescription(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'description' => 'nullable|string|max:1000',
        ]);

        $project = MasterProject::find($request->id);
        if (! $project) {
            return response()->json(['status' => 'error', 'message' => 'Project not found'], 404);
        }

        $project->update(['description' => $request->description]);

        return response()->json(['status' => 'success', 'description' => $project->description]);
    }

    /**
     * Urutan tahapan progress pengadaan (index = posisi tahap).
     */
    protected array $progressStages = ['SPH', 'HPS', 'RKS', 'PR', 'RFQ', 'NEGOSIASI', 'PO', 'KONTRAK', 'PRODUCTION', 'DELIVERED'];

    /**
     * Pemetaan field API -> kolom sheet (0-based index) untuk update procurement.
     * Index mengikuti parser frontend (procurementParser.js).
     */
    protected array $procurementFieldColumns = [
        'vendor' => 2,            // C
        'target_tgl' => 3,        // D
        'status' => 4,            // E
        'progress' => 5,          // F
        'priority' => 6,          // G
        'jenis' => 7,             // H
        'payment_type' => 8,      // I
        'proc_policy' => 9,       // J
        'no_hps' => 10,           // K
        'tanggal_hps' => 11,      // L
        'rks' => 12,              // M
        'tanggal_rks' => 13,      // N
        'pic_ome' => 14,          // O
        'no_pr' => 15,            // P
        'proc_ops' => 16,         // Q
        'no_po' => 17,            // R
        'kontrak_status' => 18,   // S
        'payment_priority' => 53, // BB
        'delivery_status' => 55,  // BD
    ];

    public function updateProcurement(Request $request)
    {
        $allowed = implode(',', array_keys($this->procurementFieldColumns));

        $request->validate([
            'master_project_id' => 'required',
            'no' => 'required|string',
            'field' => 'required|in:' . $allowed,
            'value' => 'nullable|string|max:255',
        ]);

        $mp = MasterProject::find($request->master_project_id)
            ?? MasterProject::where('spreadsheet_id', $request->master_project_id)->first()
            ?? MasterProject::first();
        $projectId = $mp?->id ?? (int) $request->master_project_id;

        $procurement = Procurement::where('master_project_id', $projectId)
            ->where('no', $request->no)
            ->first();

        $field = $request->field;
        $rawValue = $request->value;
        $dbValue = $rawValue;
        $sheetValue = $rawValue ?? '';

        // --- Format value sesuai aturan validasi Google Sheets dan Database ---
        if ($field === 'priority') {
            $p = strtolower(trim((string) $rawValue));
            if ($p === 'high') {
                $dbValue = 'High';
                $sheetValue = 'HIGH';
            } elseif ($p === 'low') {
                $dbValue = 'Low';
                $sheetValue = 'LOW';
            } else {
                $dbValue = 'Medium';
                $sheetValue = 'NORMAL';
            }
        } elseif ($field === 'payment_priority') {
            $p = strtolower(trim((string) $rawValue));
            if ($p === 'high') {
                $dbValue = 'High';
                $sheetValue = 'HIGH';
            } elseif ($p === 'low') {
                $dbValue = 'Low';
                $sheetValue = 'LOW';
            } else {
                $dbValue = 'Medium';
                $sheetValue = 'MEDIUM';
            }
        } elseif ($field === 'progress') {
            $dbValue = strtoupper(trim((string) $rawValue));
            $sheetValue = $dbValue;
        } elseif ($field === 'delivery_status') {
            $dbValue = strtoupper(trim((string) $rawValue));
            $sheetValue = $dbValue;
        }

        $currentProgress = strtoupper(trim((string) ($procurement->progress ?? '')));
        $progressIdx = array_search($currentProgress, $this->progressStages, true);
        $progressIdx = $progressIdx === false ? -1 : $progressIdx;

        // 0) Tahap progress hanya boleh naik maksimal 1 per perubahan
        //    (tidak boleh loncat, aturan mentor PMO). Pengecualian: loncat
        //    yang dijamin aturan otomatis (No HPS / RKS terisi).
        $isDocFilled = static fn (?string $v): bool => ($t = trim((string) ($v ?? ''))) !== '' && $t !== '-';
        if ($field === 'progress') {
            $newIdx = array_search($dbValue, $this->progressStages, true);
            $newIdx = $newIdx === false ? -1 : $newIdx;
            if ($newIdx >= 0 && $newIdx > $progressIdx + 1) {
                $autoTarget = -1;
                $hpsIdx = array_search('HPS', $this->progressStages, true);
                $rksIdx = array_search('RKS', $this->progressStages, true);
                if ($isDocFilled($procurement?->no_hps) && $hpsIdx !== false) {
                    $autoTarget = max($autoTarget, $hpsIdx);
                }
                if ($isDocFilled($procurement?->rks) && $rksIdx !== false) {
                    $autoTarget = max($autoTarget, $rksIdx);
                }
                if ($newIdx !== $autoTarget) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Tahap progress harus naik bertahap 1 per 1 (tidak boleh loncat dari ' . ($currentProgress !== '' ? $currentProgress : '-') . ').',
                    ], 422);
                }
            }
        }

        // --- Validasi aturan bisnis ---
        // 1) Status Done hanya boleh setelah tahap progress DELIVERED
        //    (source of truth = tahap progress; nilai mentah kolom BD diabaikan)
        if ($field === 'status' && strcasecmp(trim((string) $rawValue), 'done') === 0) {
            if ($currentProgress !== 'DELIVERED') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Status Done hanya bisa diatur setelah delivery DELIVERED.',
                ], 422);
            }
        }

        // 2) Status kontrak hanya bisa diubah setelah tahap PO
        if ($field === 'kontrak_status') {
            $poIdx = array_search('PO', $this->progressStages, true);
            if ($progressIdx < $poIdx) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Status kontrak hanya bisa diubah setelah tahap PO.',
                ], 422);
            }
        }

        // --- Aturan otomatis ---
        $autoUpdates = []; // field => ['db' =>, 'sheet' =>]

        // 3) Ubah No HPS / RKS -> progress tahapan maju otomatis (hanya maju)
        if ($field === 'no_hps' && $isDocFilled($rawValue)) {
            $hpsIdx = array_search('HPS', $this->progressStages, true);
            if ($progressIdx < $hpsIdx) {
                $autoUpdates['progress'] = ['db' => 'HPS', 'sheet' => 'HPS'];
            }
        }
        if ($field === 'rks' && $isDocFilled($rawValue)) {
            $rksIdx = array_search('RKS', $this->progressStages, true);
            if ($progressIdx < $rksIdx) {
                $autoUpdates['progress'] = ['db' => 'RKS', 'sheet' => 'RKS'];
            }
        }

        // 4) Delivery status SELALU diturunkan dari tahap progress (self-heal).
        //    Bila progress tahap valid dan nilai BD tidak konsisten, samakan.
        $effectiveProgress = $autoUpdates['progress']['db']
            ?? ($field === 'progress' ? $dbValue : $currentProgress);
        if ($field !== 'delivery_status' && in_array($effectiveProgress, $this->progressStages, true)) {
            $deliveryAuto = $effectiveProgress === 'DELIVERED' ? 'DELIVERED' : 'NOT YET';
            $deliveryNow = strtoupper(trim((string) ($procurement->delivery_status ?? '')));
            if ($deliveryNow !== $deliveryAuto) {
                $autoUpdates['delivery_status'] = ['db' => $deliveryAuto, 'sheet' => $deliveryAuto];
            }
        }

        // Gabungkan field utama + aturan otomatis
        $updates = [$field => ['db' => $dbValue, 'sheet' => $sheetValue]];
        foreach ($autoUpdates as $af => $av) {
            if ($af === $field) {
                continue;
            }
            $updates[$af] = $av;
        }

        // Simpan ke database + catat sebagai edit user (dipertahankan saat sync sheet)
        $dbUpdated = false;
        if ($procurement) {
            $dbAttrs = [];
            foreach ($updates as $af => $av) {
                $dbAttrs[$af] = $av['db'];
            }
            $procurement->update($dbAttrs);

            $editedFields = array_values(array_unique(array_merge(
                $procurement->user_edits ?? [],
                array_keys($updates)
            )));
            $procurement->update(['user_edits' => $editedFields]);
            $dbUpdated = true;
        }

        // Update cache ProjectLink.data agar GET /api/procurement-monitoring langsung segar
        $link = ProjectLink::where('master_project_id', $projectId)
            ->where('sheet_key', 'procurement')
            ->first()
            ?? ProjectLink::where('master_project_id', $projectId)
                ->where('sheet_name', 'like', '%Procurement%')
                ->first();

        if ($link && is_array($link->data)) {
            $rows = $link->data;
            foreach ($rows as $rIdx => $r) {
                if (isset($r[0]) && trim((string) $r[0]) === trim((string) $request->no)) {
                    foreach ($updates as $af => $av) {
                        $colIdx = $this->procurementFieldColumns[$af] ?? null;
                        if ($colIdx !== null) {
                            $rows[$rIdx][$colIdx] = $av['sheet'];
                        }
                    }
                    break;
                }
            }
            $link->data = $rows;
            $link->save();
        }

        // Write-back permanen ke sheet mentor
        $sheetWritten = [];
        $sheetRow = $this->syncService->findProcurementRow($projectId, trim((string) $request->no));
        if ($sheetRow !== null) {
            foreach ($updates as $af => $av) {
                $colIdx = $this->procurementFieldColumns[$af] ?? null;
                if ($colIdx === null) {
                    continue;
                }
                $letter = $this->columnLetter($colIdx);
                $sheetWritten[$af] = $this->syncService->writeBackToSheet('6. Procurement', "{$letter}{$sheetRow}", (string) $av['sheet'], $mp?->spreadsheet_id);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Updated',
            'sheet_written' => $sheetWritten,
            'db_updated' => $dbUpdated,
            'updated_fields' => array_keys($updates),
        ]);
    }

    /**
     * Simpan data termin (DP / Termin 1-6) + 2 kolom status dari halaman detail.
     * Update: cache ProjectLink.data + write-back ke Google Sheet (per blok termin).
     *
     * Blok kolom (0-based index di sheet):
     *   DP   = 25..28 (Z..AC),  Termin1 = 29..32 (AD..AG), ... Termin6 = 49..52 (AX..BA)
     *   Payment Status  = 56..62 (BE..BK)  -> dp,t1..t6
     *   Status Termin    = 63..69 (BL..BR) -> dp,t1..t6 (kolom baru)
     */
    public function updateProcurementTermin(Request $request)
    {
        $request->validate([
            'master_project_id' => 'required',
            'no' => 'required|string',
            'termin_key' => 'required|in:dp,t1,t2,t3,t4,t5,t6',
            'tanggal_submit' => 'nullable|string|max:64',
            'nilai' => 'nullable|string|max:64',
            'gr_ses' => 'nullable|string|max:64',
            'no_spp' => 'nullable|string|max:64',
            'status_termin' => 'nullable|string|max:32',
            'payment_status' => 'nullable|string|max:32',
            'force' => 'nullable|boolean',
        ]);

        $mp = MasterProject::find($request->master_project_id)
            ?? MasterProject::where('spreadsheet_id', $request->master_project_id)->first()
            ?? MasterProject::first();
        $projectId = $mp?->id ?? (int) $request->master_project_id;
        $no = trim((string) $request->no);
        $key = $request->termin_key;

        $blockStart = match ($key) {
            'dp' => 25,
            't1' => 29,
            't2' => 33,
            't3' => 37,
            't4' => 41,
            't5' => 45,
            't6' => 49,
        };
        $offset = $key === 'dp' ? 0 : (int) substr($key, 1); // 0..6
        $paymentStatusIdx = 56 + $offset;
        $terminStatusIdx = 63 + $offset;

        // Normalisasi status (sheet pakai huruf besar)
        $normStatus = function (?string $v): ?string {
            if ($v === null) {
                return null;
            }
            $t = strtoupper(trim($v));
            return $t === '' ? null : $t;
        };

        // Normalisasi nilai: buang pemisah ribuan, harus angka valid
        $nilaiNorm = null;
        if ($request->nilai !== null && trim((string) $request->nilai) !== '') {
            $clean = preg_replace('/[^\d.,-]/', '', trim((string) $request->nilai));
            if (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $clean)) {
                // "690.000.000" / "690,000,000" -> "690000000"
                $clean = preg_replace('/[.,]/', '', $clean);
            } else {
                // "690000000,5" -> "690000000.5"
                $clean = str_replace(',', '.', $clean);
            }
            if (! is_numeric($clean)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Nilai termin harus berupa angka yang valid.',
                ], 422);
            }
            $nilaiNorm = $clean;
        }

        $updates = [
            'tanggal_submit' => [$blockStart, $request->tanggal_submit],
            'nilai' => [$blockStart + 1, $nilaiNorm],
            'gr_ses' => [$blockStart + 2, $request->gr_ses],
            'no_spp' => [$blockStart + 3, $request->no_spp],
            'payment_status' => [$paymentStatusIdx, $normStatus($request->payment_status)],
            'status_termin' => [$terminStatusIdx, $normStatus($request->status_termin)],
        ];

        // 1) Update cache ProjectLink.data (sumber GET /api/procurement-monitoring)
        $link = ProjectLink::where('master_project_id', $projectId)
            ->where('sheet_key', 'procurement')
            ->first()
            ?? ProjectLink::where('master_project_id', $projectId)
                ->where('sheet_name', 'like', '%Procurement%')
                ->first();

        $rowIdx = null;
        if ($link && is_array($link->data)) {
            $rows = $link->data;
            foreach ($rows as $i => $r) {
                if (isset($r[0]) && trim((string) $r[0]) === $no) {
                    $rowIdx = $i;
                    break;
                }
            }
        }

        // Guard pemilihan slot: tolak bila slot sudah terisi dan tidak ada konfirmasi force
        $occupiedBefore = false;
        if ($rowIdx !== null && $link && is_array($link->data)) {
            $row = $link->data[$rowIdx];
            foreach ([$blockStart, $blockStart + 1] as $ci) {
                $cv = trim((string) ($row[$ci] ?? ''));
                if ($cv !== '' && $cv !== '-') {
                    $occupiedBefore = true;
                    break;
                }
            }
        }
        if ($occupiedBefore && ! $request->boolean('force')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Slot termin sudah terisi. Konfirmasi pembaruan (force) untuk menimpa data.',
                'code' => 'SLOT_OCCUPIED',
                'occupied' => true,
            ], 409);
        }

        if ($rowIdx !== null && $link && is_array($link->data)) {
            $rows = $link->data;
            foreach ($updates as [$colIdx, $val]) {
                if ($val !== null) {
                    $rows[$rowIdx][$colIdx] = $val;
                }
            }
            $link->data = $rows;
            $link->save();
        }

        // 2) Write-back permanen ke sheet mentor
        $sheetRow = $this->syncService->findProcurementRow($projectId, $no);
        $written = [];
        if ($sheetRow !== null) {
            $sid = $mp?->spreadsheet_id ?? config('services.google.sheet_id') ?? env('GOOGLE_SHEET_ID', '');
            // Kolom baru BL..BR: pastikan grid sheet cukup sebelum menulis status termin
            if (array_key_exists('status_termin', $updates) && $updates['status_termin'][1] !== null && $sid !== '') {
                $this->syncService->ensureProcurementColumnsPublic('6. Procurement', $sid);
            }
            foreach ($updates as $name => [$colIdx, $val]) {
                if ($val === null) {
                    continue;
                }
                $letter = $this->columnLetter($colIdx);
                $ok = $this->syncService->writeBackToSheet('6. Procurement', "{$letter}{$sheetRow}", (string) $val, $mp?->spreadsheet_id);
                $written[$name] = $ok;
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Termin updated',
            'sheet_written' => $written,
            'sheet_row' => $sheetRow,
            'occupied_before' => $occupiedBefore,
            'values' => [
                'termin_key' => $key,
                'tanggal_submit' => $request->tanggal_submit,
                'nilai' => $nilaiNorm,
                'gr_ses' => $request->gr_ses,
                'no_spp' => $request->no_spp,
                'status_termin' => $request->status_termin,
                'payment_status' => $request->payment_status,
            ],
        ]);
    }

    /** 0-based column index -> huruf kolom sheet (0=A, 25=Z, 26=AA, ...) */
    private function columnLetter(int $index): string
    {
        $letters = '';
        $i = $index;
        while ($i >= 0) {
            $letters = chr(65 + ($i % 26)) . $letters;
            $i = intdiv($i, 26) - 1;
        }
        return $letters;
    }

    public function destroyProcurement(Request $request)
    {
        $request->validate([
            'master_project_id' => 'required',
            'no' => 'required|string',
        ]);

        $mp = MasterProject::find($request->master_project_id)
            ?? MasterProject::where('spreadsheet_id', $request->master_project_id)->first()
            ?? MasterProject::first();
        $projectId = $mp?->id ?? (int) $request->master_project_id;
        $no = trim((string) $request->no);

        // Hapus baris + anak-anaknya (no = X atau X.*) dari tabel procurements
        $deleted = Procurement::where('master_project_id', $projectId)
            ->where(function ($q) use ($no) {
                $q->where('no', $no)->orWhere('no', 'like', $no . '.%');
            })
            ->delete();

        // Hapus juga dari cache ProjectLink.data agar GET langsung bersih
        $link = ProjectLink::where('master_project_id', $projectId)
            ->where('sheet_key', 'procurement')
            ->first()
            ?? ProjectLink::where('master_project_id', $projectId)
                ->where('sheet_name', 'like', '%Procurement%')
                ->first();

        if ($link && is_array($link->data)) {
            $rows = array_values(array_filter($link->data, function ($r) use ($no) {
                $cellNo = trim((string) ($r[0] ?? ''));
                return $cellNo !== '' && $cellNo !== $no && ! str_starts_with($cellNo, $no . '.');
            }));
            $link->data = $rows;
            $link->row_count = count($rows);
            $link->save();
        }

        // Sheet milik mentor tidak disentuh; sync penuh berikutnya akan memunculkan lagi baris ini
        return response()->json([
            'status' => 'success',
            'message' => 'Deleted',
            'deleted' => $deleted,
        ]);
    }
}
