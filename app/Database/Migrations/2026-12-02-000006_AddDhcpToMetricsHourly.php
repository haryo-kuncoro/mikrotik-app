<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Rekap per jam untuk jumlah DHCP lease berstatus "bound" (grafik & laporan jangka panjang). */
class AddDhcpToMetricsHourly extends Migration
{
    public function up(): void
    {
        $fields = $this->db->getFieldNames('metrics_hourly');
        $add    = [];
        if (! in_array('dhcp_sum', $fields, true)) {
            $add['dhcp_sum'] = ['type' => 'INT', 'constraint' => 11, 'default' => 0, 'null' => false];
        }
        if (! in_array('dhcp_max', $fields, true)) {
            $add['dhcp_max'] = ['type' => 'INT', 'constraint' => 8, 'default' => 0, 'null' => false];
        }
        if ($add) {
            $this->forge->addColumn('metrics_hourly', $add);
        }

        // Isi ulang dari sampel mentah yang masih tersimpan (rata-rata × jumlah sampel rekap)
        $rows = $this->db->table('router_metrics')
            ->select('router_id, SUBSTR(recorded_at, 1, 13) AS g, AVG(dhcp_leases) AS a, MAX(dhcp_leases) AS m', false)
            ->groupBy('router_id, g')->get()->getResultArray();
        foreach ($rows as $r) {
            $hour = $r['g'] . ':00:00';
            $h    = $this->db->table('metrics_hourly')->select('samples')->where('router_id', $r['router_id'])->where('hour_start', $hour)->get()->getRowArray();
            if ($h) {
                $this->db->table('metrics_hourly')->where('router_id', $r['router_id'])->where('hour_start', $hour)
                    ->update(['dhcp_sum' => (int) round($r['a'] * max(1, (int) $h['samples'])), 'dhcp_max' => (int) $r['m']]);
            }
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('metrics_hourly', ['dhcp_sum', 'dhcp_max']);
    }
}
