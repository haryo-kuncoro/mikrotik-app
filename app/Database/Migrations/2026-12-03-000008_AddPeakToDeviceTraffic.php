<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Laju puncak (bps) per perangkat per hari: rata-rata laju pada selang polling tertinggi. */
class AddPeakToDeviceTraffic extends Migration
{
    public function up(): void
    {
        $fields = $this->db->getFieldNames('device_traffic_daily');
        $add    = [];
        foreach (['peak_down_bps', 'peak_up_bps'] as $c) {
            if (! in_array($c, $fields, true)) {
                $add[$c] = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0];
            }
        }
        if ($add) {
            $this->forge->addColumn('device_traffic_daily', $add);
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('device_traffic_daily', ['peak_down_bps', 'peak_up_bps']);
    }
}
