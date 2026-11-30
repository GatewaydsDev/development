<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesTakeoffs;
use App\Http\Controllers\Controller;
use App\Models\Takeoff;
use App\Services\Documents\AnalysisDashboard;
use App\Support\TakeoffAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalysisDashboardController extends Controller
{
    use AuthorizesTakeoffs;

    public function show(Request $request, Takeoff $takeoff, AnalysisDashboard $dashboard): InertiaResponse
    {
        $user = $this->takeoffUser($request);
        abort_unless(TakeoffAccess::canView($user), 403);

        return Inertia::render('Admin/Takeoffs/Analysis', [
            'takeoffUuid' => $takeoff->uuid,
            'canEdit' => TakeoffAccess::canUpdate($user) && $takeoff->status !== 'archived',
            'report' => $dashboard->present($takeoff),
        ]);
    }

    public function csv(Request $request, Takeoff $takeoff, AnalysisDashboard $dashboard): StreamedResponse
    {
        abort_unless(TakeoffAccess::canView($this->takeoffUser($request)), 403);
        $rows = $dashboard->present($takeoff)['doors'];

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $this->headings());

            foreach ($rows as $row) {
                fputcsv($out, $this->cells($row));
            }

            fclose($out);
        }, 'door-schedule.csv', ['Content-Type' => 'text/csv']);
    }

    public function excel(Request $request, Takeoff $takeoff, AnalysisDashboard $dashboard): Response
    {
        abort_unless(TakeoffAccess::canView($this->takeoffUser($request)), 403);
        $rows = $dashboard->present($takeoff)['doors'];
        $headings = $this->headings();
        $xml = '<?xml version="1.0"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Door schedule"><Table>';
        $xml .= '<Row>'.implode('', array_map(fn (string $heading): string => '<Cell><Data ss:Type="String">'.$this->xml($heading).'</Data></Cell>', $headings)).'</Row>';

        foreach ($rows as $row) {
            $xml .= '<Row>'.implode('', array_map(fn (string $cell): string => '<Cell><Data ss:Type="String">'.$this->xml($cell).'</Data></Cell>', $this->cells($row))).'</Row>';
        }

        $xml .= '</Table></Worksheet></Workbook>';

        return response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel',
            'Content-Disposition' => 'attachment; filename="door-schedule.xls"',
        ]);
    }

    public function report(Request $request, Takeoff $takeoff, AnalysisDashboard $dashboard): Response
    {
        abort_unless(TakeoffAccess::canView($this->takeoffUser($request)), 403);
        $report = $dashboard->present($takeoff);

        return Pdf::loadView('admin.takeoffs.analysis-report', ['report' => $report])
            ->setPaper('letter', 'landscape')
            ->download('construction-analysis.pdf');
    }

    /**
     * @return list<string>
     */
    private function headings(): array
    {
        return ['Opening', 'Asset ID', 'Page', 'Drawing', 'Schedule row', 'Type', 'Assembly', 'Leaves', 'Opening width', 'Active leaf', 'Inactive leaf', 'Height', 'Thickness', 'Material', 'Frame', 'Fire rating', 'Hardware', 'Threshold', 'Head', 'Jamb', 'Specification', 'Manufacturer', 'Comments', 'Confidence', 'Verification', 'Source text'];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function cells(array $row): array
    {
        return array_map(fn (mixed $value): string => $this->plain($value), [
            $row['door_number'],
            $row['asset_id'],
            $row['page'],
            $row['drawing_number'],
            $row['schedule_row'],
            $row['door_type'],
            $row['assembly'],
            $row['leaf_count'],
            $row['opening_width'],
            $row['active_leaf_width'],
            $row['inactive_leaf_width'],
            $row['height'],
            $row['thickness'],
            $row['door_material'],
            $row['frame_type'],
            $row['fire_rating'],
            $row['hardware_set'],
            $row['threshold'],
            $row['head_detail'],
            $row['jamb_detail'],
            $row['specification_section'],
            $row['manufacturer'],
            $row['comments'],
            $row['confidence'] === null ? '' : (string) round(((float) $row['confidence']) * 100).'%',
            $row['verification_status'],
            $row['source_text'],
        ]);
    }

    private function plain(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));

        return preg_match('/^[=+\-@]/', $text) === 1 ? "'".$text : $text;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
