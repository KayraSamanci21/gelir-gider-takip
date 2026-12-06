<?php
/**
 * Raporlar: aylık gelir/gider eğilimi, geçen aya göre kategori karşılaştırması ve yıllık özet.
 * Yalnızca okuma yapar; tüm tutarlar kuruş cinsinden tam sayıdır.
 */

class ReportService
{
    /** @var JsonRecordStore */
    private $records;

    public function __construct(JsonRecordStore $records)
    {
        $this->records = $records;
    }

    /**
     * @param string $month  Raporun bittiği ay (YYYY-AA)
     * @param int    $months Eğilim grafiğindeki ay sayısı (3-24)
     * @return array<string, mixed>
     */
    public function build(string $month, int $months): array
    {
        $months = max(3, min(24, $months));

        // Ay ve kategori bazında toplamlar (tek geçişte)
        $byMonth = [];
        $byMonthCategory = [];
        foreach ($this->records->all() as $r) {
            $m = substr($r['date'], 0, 7);
            if (!isset($byMonth[$m])) {
                $byMonth[$m] = ['income' => 0, 'expense' => 0, 'count' => 0];
            }
            $byMonth[$m][$r['type']] += $r['amount_cents'];
            $byMonth[$m]['count']++;
            if ($r['type'] === 'expense') {
                $byMonthCategory[$m][$r['category']] = ($byMonthCategory[$m][$r['category']] ?? 0) + $r['amount_cents'];
            }
        }

        return [
            'month' => $month,
            'series' => $this->series($byMonth, $month, $months),
            'comparison' => $this->comparison($byMonthCategory, $month),
            'year' => $this->year($byMonth, $byMonthCategory, $month),
        ];
    }

    /**
     * @param array<string, array<string, int>> $byMonth
     * @return array<int, array<string, mixed>>
     */
    private function series(array $byMonth, string $month, int $months): array
    {
        $list = [];
        $m = $month;
        for ($i = 0; $i < $months; $i++) {
            $income = $byMonth[$m]['income'] ?? 0;
            $expense = $byMonth[$m]['expense'] ?? 0;
            array_unshift($list, [
                'month' => $m,
                'income_cents' => $income,
                'expense_cents' => $expense,
                'net_cents' => $income - $expense,
            ]);
            $m = BudgetService::previousMonth($m);
        }
        return $list;
    }

    /**
     * Seçili ay ile bir önceki ayın kategori bazında gider karşılaştırması.
     *
     * @param array<string, array<string, int>> $byMonthCategory
     * @return array<string, mixed>
     */
    private function comparison(array $byMonthCategory, string $month): array
    {
        $previous = BudgetService::previousMonth($month);
        $current = $byMonthCategory[$month] ?? [];
        $prev = $byMonthCategory[$previous] ?? [];

        $rows = [];
        foreach (array_unique(array_merge(array_keys($current), array_keys($prev))) as $category) {
            $c = $current[$category] ?? 0;
            $p = $prev[$category] ?? 0;
            $rows[] = [
                'category' => (string) $category,
                'current_cents' => $c,
                'previous_cents' => $p,
                'change_cents' => $c - $p,
                // Geçen ay harcama yoksa yüzde hesaplanamaz
                'change_percent' => $p > 0 ? round(($c - $p) * 100 / $p, 1) : null,
            ];
        }
        usort($rows, function ($a, $b) {
            $diff = abs($b['change_cents']) - abs($a['change_cents']);
            return $diff !== 0 ? ($diff > 0 ? 1 : -1) : strcmp($a['category'], $b['category']);
        });

        // Öne çıkan değişimler: en az %10 ve 50 ₺ fark
        $highlights = [];
        foreach ($rows as $row) {
            if ($row['change_percent'] !== null && abs($row['change_percent']) >= 10 && abs($row['change_cents']) >= 5000) {
                $highlights[] = $row;
            }
            if (count($highlights) >= 3) {
                break;
            }
        }

        $currentTotal = array_sum($current);
        $previousTotal = array_sum($prev);
        return [
            'month' => $month,
            'previous_month' => $previous,
            'rows' => $rows,
            'highlights' => $highlights,
            'current_total_cents' => $currentTotal,
            'previous_total_cents' => $previousTotal,
            'total_change_percent' => $previousTotal > 0 ? round(($currentTotal - $previousTotal) * 100 / $previousTotal, 1) : null,
        ];
    }

    /**
     * Seçili ayın yılı için yıl başından seçili aya kadar özet.
     *
     * @param array<string, array<string, int>> $byMonth
     * @param array<string, array<string, int>> $byMonthCategory
     * @return array<string, mixed>
     */
    private function year(array $byMonth, array $byMonthCategory, string $month): array
    {
        $year = substr($month, 0, 4);
        $income = 0;
        $expense = 0;
        $monthsWithData = 0;
        $categories = [];
        $best = null;
        $worst = null;
        for ($i = 1; $i <= (int) substr($month, 5, 2); $i++) {
            $m = $year . '-' . sprintf('%02d', $i);
            if (!isset($byMonth[$m])) {
                continue;
            }
            $monthsWithData++;
            $inc = $byMonth[$m]['income'];
            $exp = $byMonth[$m]['expense'];
            $income += $inc;
            $expense += $exp;
            $net = $inc - $exp;
            if ($best === null || $net > $best['net_cents']) {
                $best = ['month' => $m, 'net_cents' => $net];
            }
            if ($worst === null || $net < $worst['net_cents']) {
                $worst = ['month' => $m, 'net_cents' => $net];
            }
            foreach ($byMonthCategory[$m] ?? [] as $cat => $cents) {
                $categories[$cat] = ($categories[$cat] ?? 0) + $cents;
            }
        }
        arsort($categories);
        $top = [];
        foreach (array_slice($categories, 0, 5, true) as $cat => $cents) {
            $top[] = [
                'category' => (string) $cat,
                'total_cents' => $cents,
                'share_percent' => $expense > 0 ? round($cents * 100 / $expense, 1) : 0,
            ];
        }

        return [
            'year' => (int) $year,
            'until_month' => $month,
            'income_cents' => $income,
            'expense_cents' => $expense,
            'net_cents' => $income - $expense,
            'savings_rate_percent' => $income > 0 ? round(($income - $expense) * 100 / $income, 1) : null,
            'months_with_data' => $monthsWithData,
            'average_expense_cents' => $monthsWithData > 0 ? intdiv($expense, $monthsWithData) : 0,
            'top_categories' => $top,
            'best_month' => $best,
            'worst_month' => $worst !== null && $best !== null && $worst['month'] !== $best['month'] ? $worst : null,
        ];
    }
}
