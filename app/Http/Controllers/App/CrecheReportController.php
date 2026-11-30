<?php

namespace App\Http\Controllers\App;

use App\Exports\CrecheReportExport;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\School;
use App\Models\SchoolClass;
use App\Services\CrecheReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Crèche > Rapports (§51) et exports PDF / Excel / CSV (§52). Réservé à la gestion de la crèche ;
 * les exports suivent exactement les mêmes filtres et les mêmes droits que l'écran, et chaque
 * export est inscrit au journal (données personnelles d'enfants).
 */
class CrecheReportController extends Controller
{
    public function __construct(private CrecheReportService $reports) {}

    public function index(Request $request)
    {
        [$school, $type, $groupIds, $from, $to, $groups] = $this->filters($request);

        return view('app.creche.reports.index', [
            'report' => $this->reports->build($type, $school, $groupIds, $from, $to),
            'type' => $type,
            'types' => CrecheReportService::TYPES,
            'hasPeriod' => in_array($type, CrecheReportService::PERIOD_TYPES, true),
            'groups' => $groups,
            'groupId' => $request->integer('group') ?: null,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['pdf', 'xlsx', 'csv'], true), 404);
        [$school, $type, $groupIds, $from, $to] = $this->filters($request);

        $report = $this->reports->build($type, $school, $groupIds, $from, $to);
        $filename = 'creche-'.Str::slug(CrecheReportService::TYPES[$type]).'-'.now()->format('Y-m-d');

        ActivityLog::audit('creche.report.exported', "Export {$format} : {$report['title']}", $school, ['type' => $type, 'format' => $format, 'rows' => count($report['rows'])]);

        return match ($format) {
            'xlsx' => Excel::download(new CrecheReportExport($report), $filename.'.xlsx'),
            'csv' => $this->csv($report, $filename.'.csv'),
            'pdf' => Pdf::loadView('app.creche.reports.pdf', ['report' => $report, 'school' => $school])
                ->setPaper('a4', count($report['headings']) > 6 ? 'landscape' : 'portrait')
                ->download($filename.'.pdf'),
        };
    }

    /** CSV lisible par Excel en français : séparateur « ; » et BOM UTF-8 (accents). */
    private function csv(array $report, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $report['headings'], ';');
            foreach ($report['rows'] as $row) {
                fputcsv($out, $row, ';');
            }
            if ($report['totals']) {
                fputcsv($out, $report['totals'], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Filtres communs à l'écran et aux exports : type, groupe, période (bornée à 1 an). */
    private function filters(Request $request): array
    {
        $school = School::findOrFail(session('current_school_id'));
        abort_unless($school->isCreche(), 404);

        $request->validate([
            'type' => 'nullable|in:'.implode(',', array_keys(CrecheReportService::TYPES)),
            'group' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $type = $request->query('type', 'presence');
        $groups = SchoolClass::where('school_id', $school->id)->creche()->orderBy('name')->get();
        $groupId = $request->integer('group') ?: null;
        abort_if($groupId && ! $groups->contains('id', $groupId), 404);
        $groupIds = $groupId ? [$groupId] : $groups->pluck('id')->all();

        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : today()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->startOfDay() : today();
        if ($to->isFuture()) {
            $to = today();
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subYear();
        }

        return [$school, $type, $groupIds, $from, $to, $groups];
    }
}
