<?php
// ABOUTME: 告警控制器，管理溫度告警的查詢、確認和解決操作
// ABOUTME: 整合 AlertService 處理告警生命週期，支援分頁和多條件篩選

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AlertController extends Controller
{
    public function __construct(private AlertService $alertService) {}

    /**
     * 取得告警列表（支援分頁與多條件篩選）
     */
    public function index(Request $request): JsonResponse
    {
        $query = Alert::with(['batteryPack.storageUnit.container'])
            ->orderBy('triggered_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('level')) {
            $query->where('level', $request->level);
        }

        if ($request->filled('container_id')) {
            $query->whereHas('batteryPack.storageUnit.container', fn($q) =>
                $q->where('id', $request->integer('container_id'))
            );
        }

        if ($request->filled('storage_unit_id')) {
            $query->whereHas('batteryPack', fn($q) =>
                $q->where('storage_unit_id', $request->integer('storage_unit_id'))
            );
        }

        $perPage = $request->integer('per_page', 20);
        $alerts  = $query->paginate($perPage);

        return response()->json([
            'success'      => true,
            'data'         => $alerts->items(),
            'total'        => $alerts->total(),
            'current_page' => $alerts->currentPage(),
            'last_page'    => $alerts->lastPage(),
            'per_page'     => $alerts->perPage(),
        ]);
    }

    /**
     * 確認告警（將狀態從 active 改為 acknowledged）
     */
    public function acknowledge(Alert $alert): JsonResponse
    {
        if (!$alert->isActive()) {
            return response()->json([
                'success' => false,
                'message' => '僅活動中的告警可以確認',
            ], 422);
        }

        $userId = (string) auth()->user()?->id;
        $this->alertService->acknowledgeAlert($alert->id, $userId);

        return response()->json([
            'success' => true,
            'message' => '告警已確認',
            'data'    => $alert->fresh(),
        ]);
    }

    /**
     * 解決告警（將狀態改為 resolved）
     */
    public function resolve(Alert $alert): JsonResponse
    {
        if ($alert->isResolved()) {
            return response()->json([
                'success' => false,
                'message' => '告警已解決',
            ], 422);
        }

        $userId = (string) auth()->user()?->id;
        $this->alertService->resolveAlert($alert->id, $userId);

        return response()->json([
            'success' => true,
            'message' => '告警已解決',
            'data'    => $alert->fresh(),
        ]);
    }

    /**
     * 取得告警統計摘要
     */
    public function stats(): JsonResponse
    {
        $stats = [
            'active'         => Alert::where('status', 'active')->count(),
            'acknowledged'   => Alert::where('status', 'acknowledged')->count(),
            'resolved_today' => Alert::where('status', 'resolved')
                ->whereDate('resolved_at', today())
                ->count(),
            'critical_active' => Alert::where('status', 'active')->where('level', 'critical')->count(),
            'warning_active'  => Alert::where('status', 'active')->where('level', 'warning')->count(),
        ];

        return response()->json(['success' => true, 'data' => $stats]);
    }
}
