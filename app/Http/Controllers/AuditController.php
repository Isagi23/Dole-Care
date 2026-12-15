<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $query = $this->buildFilteredQuery($request);

        $logs = $query->latest('created_at')->paginate($this->resolvePerPage($request, 10))->withQueryString();
        $users = User::orderBy('name')->get(['id', 'name']);
        $actions = AuditLog::distinct()->orderBy('action')->pluck('action');

        return view('audit.index', compact('logs', 'users', 'actions'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $logs = $this->buildFilteredQuery($request)->latest('created_at')->get();

        AuditLog::log([
            'action' => 'export_audit_logs',
            'description' => 'Exported '.$logs->count().' audit trail entries to CSV',
        ]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="dole_audit_trail_'.date('Y-m-d_His').'.csv"',
        ];

        $callback = static function () use ($logs): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['TIMESTAMP (PHT)', 'STAFF USER', 'EMAIL', 'ACTION', 'DESCRIPTION', 'IP ADDRESS']);

            foreach ($logs as $log) {
                fputcsv($file, [
                    $log->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s') ?? '',
                    ExportController::sanitizeCsvCell((string) ($log->user?->name ?? 'System')),
                    ExportController::sanitizeCsvCell((string) ($log->user?->email ?? '')),
                    ExportController::sanitizeCsvCell(strtoupper(str_replace('_', ' ', (string) $log->action))),
                    ExportController::sanitizeCsvCell((string) $log->description),
                    (string) ($log->ip_address ?? ''),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * @return Builder<AuditLog>
     */
    private function buildFilteredQuery(Request $request): Builder
    {
        $query = AuditLog::with('user');

        if ($action = trim((string) $request->input('action'))) {
            $query->where('action', $action);
        }

        if ($userId = $request->input('user_id')) {
            $query->where('user_id', $userId);
        }

        if ($dateFrom = trim((string) $request->input('date_from'))) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->input('date_to'))) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where('description', 'like', "%{$search}%");
        }

        return $query;
    }
}
