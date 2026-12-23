<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Services\FinanceExport;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads for bookkeeping. Bookings need "View bookings", payments and
 * refunds "View payments", and every export also needs "View reports"
 * (route middleware). Each download is recorded in the audit log.
 */
class ExportController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly FinanceExport $export) {}

    public function __invoke(Request $request, string $type, AccessControl $access, AuditLogger $audit): StreamedResponse
    {
        abort_unless(in_array($type, FinanceExport::TYPES, true), 404);
        $agency = $this->context->require();
        $needed = $type === 'bookings' ? 'bookings.view' : 'payments.view';
        if (! $access->agencyCan($request->user(), $agency, $needed)) {
            throw ApiException::forbidden('You do not have permission to perform this action.', 'permission_denied');
        }

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', Rule::date()->beforeOrEqual(now()->addDay()->toDateString())],
        ]);
        $tz = (string) ($agency->timezone ?: 'UTC');
        $from = CarbonImmutable::createFromFormat('Y-m-d', $data['from'], $tz)->startOfDay();
        $to = CarbonImmutable::createFromFormat('Y-m-d', $data['to'], $tz)->endOfDay();
        if ($from->diffInDays($to) > 366) {
            abort(response()->json(['message' => 'Export at most one year at a time.', 'errors' => ['to' => ['Export at most one year at a time.']]], 422));
        }

        $rows = $this->export->query($type, $from, $to)->count();
        $audit->log('report.exported', null, [], [], ['type' => $type, 'from' => $data['from'], 'to' => $data['to'], 'rows' => $rows]);

        return response()->streamDownload(function () use ($agency, $type, $from, $to, $tz) {
            $this->context->runAs($agency, function () use ($type, $from, $to, $tz) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names correctly
                fputcsv($out, $this->export->headers($type), ',', '"', '');
                foreach ($this->export->query($type, $from, $to)->lazyById(500) as $model) {
                    fputcsv($out, array_map(FinanceExport::cell(...), $this->export->row($type, $model, $tz)), ',', '"', '');
                }
                fclose($out);
            });
        }, FinanceExport::filename($agency, $type, $from, $to), ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
