<?php

namespace App\Controllers;

use App\Libraries\Charts;

class Dashboard extends BaseController
{
    public function index()
    {
        $routers = \App\Libraries\RouterScope::apply(db_connect()->table('routers')->select('id,nama')->where('deleted_at', null), 'id')->orderBy('nama')->get()->getResultArray();

        return view('dashboard/index', ['routers' => $routers]);
    }

    /** JSON untuk kartu ringkasan, grafik, dan tabel dashboard (di-cache singkat). */
    public function data()
    {
        $rid   = (int) $this->request->getGet('router');
        $range = (string) $this->request->getGet('range');
        if (! isset(Charts::RANGES[$range])) {
            $range = '1h';
        }
        $key  = 'dash_' . $rid . '_' . $range . '_' . \App\Libraries\RouterScope::sig();
        $data = cache()->get($key);
        if ($data === null) {
            $data = $this->build($rid ?: null, $range);
            cache()->save($key, $data, 8);
        }

        return $this->json($data);
    }

    /** Perangkat dengan laju tertinggi saat ini (cache dari Poller untuk hotspot/PPP dan dari collector Traffic Flow). */
    private function topNow(array $routers): array
    {
        $best = [];
        $age  = null;
        foreach ($routers as $r) {
            if ($r['status'] !== 'online') {
                continue;
            }
            foreach (['topnow_', 'topnow_flow_'] as $prefix) {
                $c = cache()->get($prefix . $r['id']);
                if (! $c || time() - $c['at'] > 120) {
                    continue;
                }
                $age = $age === null ? time() - $c['at'] : min($age, time() - $c['at']);
                foreach ($c['rows'] as $row) {
                    $k = $r['id'] . '|' . ($row['mac'] ?: ($row['ip'] ?: $row['name']));
                    if (! isset($best[$k]) || ($row['down_bps'] + $row['up_bps']) > ($best[$k]['down_bps'] + $best[$k]['up_bps'])) {
                        $best[$k] = $row + ['nama' => $r['nama']];
                    }
                }
            }
        }
        $all = array_values($best);
        usort($all, static fn ($a, $b) => ($b['down_bps'] + $b['up_bps']) <=> ($a['down_bps'] + $a['up_bps']));

        return ['age' => $age, 'rows' => array_slice($all, 0, 5)];
    }

    private function build(?int $rid, string $range): array
    {
        $db = db_connect();
        $rq = static function ($b) use ($rid, $db) {
            \App\Libraries\RouterScope::apply($b, 'router_id');

            return $rid ? $b->where('router_id', $rid) : $b;
        };

        $routers = \App\Libraries\RouterScope::apply($db->table('routers')->where('deleted_at', null), 'id');
        $routers = $rid ? $routers->where('id', $rid) : $routers;
        $routers = $routers->orderBy('nama')->get()->getResultArray();
        $ids     = array_column($routers, 'id');

        $online  = count(array_filter($routers, static fn ($r) => $r['status'] === 'online'));
        $offline = count(array_filter($routers, static fn ($r) => $r['status'] === 'offline'));

        // Metrik terbaru per router
        $latest = [];
        foreach ($ids as $id) {
            $row = $db->table('router_metrics')->where('router_id', $id)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
            if ($row) {
                $latest[$id] = $row;
            }
        }
        $cpuVals = [];
        $users   = 0;
        $dhcp    = 0;
        $rx      = 0;
        $tx      = 0;
        $rows    = [];
        foreach ($routers as $r) {
            $m   = $latest[$r['id']] ?? null;
            $live = $m && $r['status'] === 'online';
            if ($live) {
                $cpuVals[] = (int) $m['cpu_load'];
                $users    += (int) $m['active_hotspot'] + (int) $m['active_ppp'];
                $dhcp     += (int) $m['dhcp_leases'];
                $rx       += (int) $m['rx_bps'];
                $tx       += (int) $m['tx_bps'];
            }
            $rows[] = [
                'id' => (int) $r['id'], 'nama' => $r['nama'], 'host' => $r['host'], 'status' => $r['status'], 'version' => $r['version'],
                'uptime' => $r['uptime'], 'cpu' => $m ? (int) $m['cpu_load'] : null,
                'mem' => ($m && $m['mem_total'] > 0) ? (int) round($m['mem_used'] * 100 / $m['mem_total']) : null,
                'users' => $m ? (int) $m['active_hotspot'] + (int) $m['active_ppp'] : null,
                'dhcp' => $m ? (int) $m['dhcp_leases'] : null,
                'rx' => $m ? (int) $m['rx_bps'] : null, 'tx' => $m ? (int) $m['tx_bps'] : null,
                'last_poll' => $r['last_poll'] ? time_ago($r['last_poll']) : 'belum pernah', 'error' => $r['status'] === 'offline' ? $r['last_error'] : null,
            ];
        }

        $today = date('Y-m-d 00:00:00');
        $t = $rq($db->table('traffic_hourly')->select('SUM(rx_bytes) AS rx, SUM(tx_bytes) AS tx', false)->where('is_total', 1)->where('hour_start >=', $today))->get()->getRowArray();
        $m30 = $rq($db->table('traffic_hourly')->select('SUM(rx_bytes) AS rx, SUM(tx_bytes) AS tx', false)->where('is_total', 1)->where('hour_start >=', date('Y-m-01 00:00:00')))->get()->getRowArray();

        $riskyCount = $rq($db->table('router_logs')->where('is_risky', 1)->where('log_time >=', date('Y-m-d H:i:s', time() - 86400)))->countAllResults();
        $alertsOpen = $rq($db->table('alerts')->where('status', 'open'))->countAllResults();
        if (! $rid && ! \App\Libraries\RouterScope::restricted()) {
            $alertsOpen = $db->table('alerts')->where('status', 'open')->countAllResults(); // termasuk peringatan sistem
        }

        if ($rid) {
            $logs = $db->table('router_logs l')->select('l.log_time, l.topics, l.message, l.severity, r.nama')->join('routers r', 'r.id = l.router_id', 'left')->where('l.is_risky', 1)->where('l.router_id', $rid)->orderBy('l.log_time', 'DESC')->limit(8);
        } else {
            $logs = $db->table('router_logs l')->select('l.log_time, l.topics, l.message, l.severity, r.nama')->join('routers r', 'r.id = l.router_id', 'left')->where('l.is_risky', 1)->orderBy('l.log_time', 'DESC')->limit(8);
            \App\Libraries\RouterScope::apply($logs, 'l.router_id');
        }
        $riskyLogs = array_map(static function ($l) {
            $l['time'] = fmt_dt($l['log_time'], 'd/m H:i:s');

            return $l;
        }, $logs->get()->getResultArray());

        $al = $db->table('alerts a')->select('a.id,a.type,a.severity,a.title,a.created_at,a.status,r.nama')->join('routers r', 'r.id = a.router_id', 'left')->orderBy('a.id', 'DESC')->limit(6);
        \App\Libraries\RouterScope::apply($al, 'a.router_id');
        if ($rid) {
            $al->where('a.router_id', $rid);
        }
        $alerts = array_map(static function ($a) {
            $a['ago'] = time_ago($a['created_at']);

            return $a;
        }, $al->get()->getResultArray());

        $ti = $db->table('interface_state i')->select('r.nama, i.name, i.rx_bps, i.tx_bps')->join('routers r', 'r.id = i.router_id')->where('r.deleted_at', null)->where('i.disabled', 0);
        \App\Libraries\RouterScope::apply($ti, 'i.router_id');
        if ($rid) {
            $ti->where('i.router_id', $rid);
        }
        $topIf = $ti->orderBy('(i.rx_bps + i.tx_bps)', 'DESC', false)->limit(6)->get()->getResultArray();

        return [
            'generated' => date('H:i:s'),
            'cards' => [
                'routers_total' => count($routers), 'routers_online' => $online, 'routers_offline' => $offline,
                'cpu_avg' => $cpuVals ? (int) round(array_sum($cpuVals) / count($cpuVals)) : null,
                'users' => $users, 'dhcp' => $dhcp, 'rx_bps' => $rx, 'tx_bps' => $tx,
                'today_rx' => (int) ($t['rx'] ?? 0), 'today_tx' => (int) ($t['tx'] ?? 0),
                'month_total' => (int) ($m30['rx'] ?? 0) + (int) ($m30['tx'] ?? 0),
                'risky_24h' => $riskyCount, 'alerts_open' => $alertsOpen,
            ],
            'chart'    => Charts::series($rid, $range),
            'routers'  => $rows,
            'risky'    => $riskyLogs,
            'alerts'   => $alerts,
            'top_if'   => $topIf,
            'top_now'  => $this->topNow($routers),
            'groups'   => \App\Libraries\ReportBuilder::topGroups(date('Y-m-d'), date('Y-m-d'), 5),
        ];
    }
}
