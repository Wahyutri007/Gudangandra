<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class FarmDashboard
{
    public function data(array $filters): array
    {
        $financials = collect(app(Reports::class)->farms($filters))->keyBy('farm_id');
        $farms = DB::table('farms')->when($filters['farm_id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->when($filters['q'], fn ($q, $name) => $q->where('name', 'like', '%'.$name.'%'))->orderBy('name')->get();
        $plants = DB::table('farm_products as fp')->join('products as p', 'p.id', '=', 'fp.product_id')
            ->whereIn('fp.farm_id', $farms->pluck('id'))->select('fp.farm_id', 'p.name')->orderBy('p.name')->get()->groupBy('farm_id');
        if (! empty($filters['farm_period_id'])) {
            $plants = DB::table('farm_period_products as pp')->join('farm_periods as fp', 'fp.id', '=', 'pp.farm_period_id')->join('products as p', 'p.id', '=', 'pp.product_id')
                ->where('fp.id', $filters['farm_period_id'])->select('fp.farm_id', 'p.name')->orderBy('p.name')->get()->groupBy('farm_id');
        }
        $totals = array_fill_keys(['production', 'harvest', 'transferred', 'revenue', 'cogs', 'loss', 'profit', 'wip', 'difference'], '0.00');
        $totals['harvest'] = '0.000';
        $empty = $totals;
        $rows = [];
        foreach ($farms as $farm) {
            $row = $financials[$farm->id] ?? $empty + ['farm_id' => $farm->id, 'farm' => $farm->name, 'categories' => ''];
            $row['plants'] = ($plants[$farm->id] ?? collect())->pluck('name')->implode(', ');
            $row['difference'] = bcsub($row['revenue'], $row['production'], 2);
            foreach ($totals as $key => $amount) {
                $totals[$key] = bcadd($amount, $row[$key], $key === 'harvest' ? 3 : 2);
            }
            $rows[] = $row;
        }
        // Preserve legacy shared wages; classified warehouse costs stay in warehouse reports.
        $wages = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('documents as posted', 'posted.id', '=', 'j.document_id')
            ->join('documents as original', 'original.id', '=', DB::raw("CASE WHEN posted.type='reversal' THEN posted.reference_id ELSE posted.id END"))
            ->where('original.type', 'payroll')->where('l.account_code', 'OPEX')->whereBetween('j.operational_date', [$filters['from'], $filters['to']])
            ->whereNull('original.payload->payroll_allocation')
            ->selectRaw('COALESCE(SUM(l.debit-l.credit),0) as amount')->value('amount');
        $wages = bcadd((string) $wages, '0', 2);

        return ['rows' => $rows, 'totals' => $totals, 'shared_wages' => $wages,
            'after_wages' => empty($filters['farm_id']) ? bcsub($totals['profit'], $wages, 2) : null];
    }

    private function postings(array $filters): Builder
    {
        return DB::table('documents as posted')
            ->join('documents as d', 'd.id', '=', DB::raw("CASE WHEN posted.type='reversal' THEN posted.reference_id ELSE posted.id END"))
            ->join('crop_cycles as c', 'c.id', '=', 'd.crop_cycle_id')->join('farms as farm', 'farm.id', '=', 'c.farm_id')
            ->leftJoin('farm_periods as period', 'period.id', '=', 'c.farm_period_id')
            ->whereNotNull('posted.finalized_at')->whereBetween('posted.operational_date', [$filters['from'], $filters['to']])
            ->when($filters['farm_period_id'] ?? null, fn ($q, $id) => $q->where('c.farm_period_id', $id))
            ->when($filters['farm_id'] ?? null, fn ($q, $id) => $q->where('farm.id', $id));
    }

    public function harvests(array $filters): Builder
    {
        return $this->postings($filters)->where('d.type', 'harvest')->join('document_items as i', 'i.document_id', '=', 'd.id')
            ->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')->join('products as p', 'p.id', '=', 'g.product_id')
            ->when($filters['harvest_number'] ?? null, fn ($q, $number) => $q->where('i.harvest_number', $number))
            ->select('posted.id', 'posted.number', 'posted.operational_date', 'posted.type', 'farm.name as farm', 'p.name as product', 'i.harvest_number', 'period.number as period_number')
            ->selectRaw("SUM(CASE WHEN i.disposition='saleable' THEN i.quantity ELSE 0 END) * CASE WHEN posted.type='reversal' THEN -1 ELSE 1 END as quantity")
            ->selectRaw("SUM(CASE WHEN i.disposition<>'saleable' THEN i.quantity ELSE 0 END) * CASE WHEN posted.type='reversal' THEN -1 ELSE 1 END as rejected")
            ->selectRaw("SUM(i.total) * CASE WHEN posted.type='reversal' THEN -1 ELSE 1 END as cost")
            ->groupBy('posted.id', 'posted.number', 'posted.operational_date', 'posted.type', 'farm.name', 'p.id', 'p.name', 'i.harvest_number', 'period.number')
            ->orderByDesc('posted.operational_date')->orderByDesc('posted.id')->orderBy('p.name');
    }

    public function expenses(array $filters): Builder
    {
        return $this->postings($filters)->leftJoin('categories as category', 'category.id', '=', 'd.category_id')
            ->where(fn ($q) => $q->where('d.type', 'farm_expense')->orWhere(fn ($q) => $q->where('d.type', 'payroll')->where('d.payload->payroll_allocation', 'farm')))
            ->select('posted.id', 'posted.number', 'posted.operational_date', 'posted.type', 'farm.name as farm', 'd.notes')
            ->selectRaw("CASE WHEN d.type='payroll' THEN 'Gaji ditanggung ladang' ELSE category.name END as category")
            ->selectRaw("d.total * CASE WHEN posted.type='reversal' THEN -1 ELSE 1 END as amount")
            ->orderByDesc('posted.operational_date')->orderByDesc('posted.id');
    }
}
