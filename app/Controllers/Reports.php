<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\ReportBuilder;

class Reports extends BaseController
{
    private function params(): array
    {
        $rid    = (int) $this->request->getGet('router');
        $period = (string) $this->request->getGet('period');
        $date   = (string) $this->request->getGet('date');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        return [$rid ?: null, isset(ReportBuilder::PERIODS[$period]) ? $period : 'daily', $date];
    }

    public function index()
    {
        $routers = \App\Libraries\RouterScope::apply(db_connect()->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();

        return view('reports/index', ['routers' => $routers, 'periods' => ReportBuilder::PERIODS]);
    }

    public function data()
    {
        [$rid, $period, $date] = $this->params();

        return $this->json(ReportBuilder::build($rid, $period, $date));
    }

    public function csv()
    {
        [$rid, $period, $date] = $this->params();
        $rep = ReportBuilder::build($rid, $period, $date);
        Audit::log('ekspor', 'laporan', $rep['title'], 'Ekspor laporan ' . $rep['period_label'] . ' ke CSV');

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['Laporan ' . $rep['period_label'], $rep['title']]);
        fputcsv($fh, ['Periode', 'Download (byte)', 'Upload (byte)', 'Total (byte)', 'Puncak Download (bps)', 'Puncak Upload (bps)', 'CPU rata-rata (%)', 'CPU maks (%)', 'Memori rata-rata (%)', 'Pengguna aktif rata-rata', 'Pengguna aktif puncak']);
        foreach ($rep['rows'] as $r) {
            fputcsv($fh, [self::safe($r['label']), $r['rx'], $r['tx'], $r['rx'] + $r['tx'], $r['rx_peak'], $r['tx_peak'], $r['cpu_avg'], $r['cpu_max'], $r['mem_avg'], $r['users_avg'], $r['users_max']]);
        }
        $t = $rep['totals'];
        fputcsv($fh, ['TOTAL', $t['rx'], $t['tx'], $t['total'], $t['rx_peak'], $t['tx_peak']]);
        fputcsv($fh, []);
        fputcsv($fh, ['10 perangkat trafik tertinggi']);
        fputcsv($fh, ['Peringkat', 'Perangkat', 'IP', 'MAC', 'Router', 'Sumber', 'Download (byte)', 'Upload (byte)', 'Total (byte)', 'Puncak Download (bps)', 'Puncak Upload (bps)']);
        foreach ($rep['top_devices']['rows'] as $i => $d) {
            fputcsv($fh, [$i + 1, self::safe($d['name']), $d['ip'], $d['mac'], self::safe((string) $d['nama']), $d['source'], $d['down'], $d['up'], $d['total'], $d['peak_down'], $d['peak_up']]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="laporan-' . $period . '-' . $rep['from'] . '.csv"')
            ->setBody($csv);
    }

    /** Cegah CSV/formula injection. */
    public static function safe(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }
}
