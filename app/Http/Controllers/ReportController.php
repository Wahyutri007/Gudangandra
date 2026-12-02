<?php

namespace App\Http\Controllers;

use App\Services\Reports;
use App\Support\Decimal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends Controller
{
    public function index(Request $r, Reports $reports)
    {
        Gate::authorize('reports');
        $mode = $this->mode($r);
        $f = $this->filters($r, $reports);
        $page = max(1, (int) $r->query('page', 1));
        $count = $reports->countRows($mode, $f);
        $all = $reports->exportRows($mode, $f + ['_page' => $page]);
        $head = null;
        $data = [];
        foreach ($all as $row) {
            if ($head === null) {
                $head = $row;
            } else {
                $data[] = $row;
            }
        }
        $isPayroll = in_array($mode, ['payroll_warehouse', 'payroll_farm']);
        $payrollSummary = $isPayroll ? [
            'accrued' => Decimal::sum(array_column($data, 4)),
            'paid' => Decimal::sum(array_column($data, 5)),
            'due' => Decimal::sum(array_column($data, 7)),
        ] : null;
        if (in_array($mode, ['financial', 'farms', 'payroll_warehouse', 'payroll_farm'])) {
            $data = array_slice($data, ($page - 1) * 30, 30);
        }
        $rows = new LengthAwarePaginator($data, $count, 30, $page, ['path' => $r->url(), 'query' => $r->query()]);
        $operatingTotal = $mode === 'operations' ? Decimal::round((string) $reports->operations($f)->sum(DB::raw('l.debit - l.credit'))) : null;

        return view('warehouse.reports', compact('mode', 'f', 'head', 'rows', 'payrollSummary', 'operatingTotal') + ['summary' => $isPayroll || in_array($mode, ['operations', 'harvests']) ? [] : $reports->summary($f['from'], $f['to'], $f['party_id'], $f['product_grade_id'])]);
    }

    private function mode(Request $r): string
    {
        return $r->validate(['mode' => 'nullable|in:financial,transactions,stock,items,sorting,ledger,loss,farms,payroll_warehouse,payroll_farm,operations,harvests'])['mode'] ?? 'financial';
    }

    private function filters(Request $request, Reports $reports): array
    {
        $input = $request->query();
        if (! array_intersect_key($input, array_flip(['period', 'day', 'month', 'year', 'from', 'to', 'farm_period_id']))) {
            $input += ['period' => 'day', 'day' => today()->toDateString()];
        }

        return $reports->filters($input);
    }

    public function export(Request $r, Reports $reports, string $format)
    {
        Gate::authorize('reports');
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf']), 404);
        $mode = $this->mode($r);
        $f = $this->filters($r, $reports);
        $name = 'gudang-andra-'.$mode.'-'.$f['from'].'-'.$f['to'];
        $rows = $reports->exportRows($mode, $f);
        $settings = DB::table('settings')->pluck('value', 'key');
        if (config('warehouse.simulation')) {
            $name = 'SIMULASI-'.$name;
            $settings['warehouse_name'] = 'SIMULASI — '.$settings['warehouse_name'];
        }
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($rows, $settings, $f) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, [$settings['warehouse_name'], $f['from'].' s.d. '.$f['to'], now()->format('d/m/Y H:i').' WIB'], ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+@\t\r-]/', $v) && ! preg_match('/^-?\d+(?:\.\d+)?$/D', $v) ? "'".$v : $v, $row), ',', '"', '');
                } fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
        $data = [];
        foreach ($rows as $row) {
            abort_if(count($data) >= 5001, 422, 'Ekspor PDF/Excel dibatasi 5.000 baris; persempit filter atau gunakan CSV.');
            $data[] = $row;
        }
        if ($format === 'pdf') {
            $pdf = Pdf::loadView('print.report', compact('data', 'settings', 'f', 'mode'))->setPaper('a4', 'landscape');
            $pdf->render();
            $dom = $pdf->getDomPDF();
            $font = $dom->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $dom->getCanvas()->page_text(700, 575, 'Halaman {PAGE_NUM} / {PAGE_COUNT}', $font, 8);

            return $r->boolean('print') ? $pdf->stream($name.'.pdf') : $pdf->download($name.'.pdf');
        }

        return response()->streamDownload(function () use ($data, $settings, $f) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            $sheet->setCellValueExplicit('A1', $settings['warehouse_name'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('A2', $f['from'].' s.d. '.$f['to'].' | '.now()->format('d/m/Y H:i').' WIB', DataType::TYPE_STRING);
            foreach ($data as $i => $row) {
                foreach ($row as $j => $value) {
                    $cell = Coordinate::stringFromColumnIndex($j + 1).($i + 4);
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
            $sheet->getStyle('A1:A2')->getFont()->setBold(true);
            $sheet->getStyle('A4:'.$sheet->getHighestColumn().'4')->getFont()->setBold(true);
            $sheet->freezePane('A5');
            $sheet->setAutoFilter('A4:'.$sheet->getHighestColumn().$sheet->getHighestRow());
            foreach (range('A', $sheet->getHighestColumn()) as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }
}
