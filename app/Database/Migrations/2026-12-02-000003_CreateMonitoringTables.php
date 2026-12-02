<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMonitoringTables extends Migration
{
    public function up(): void
    {
        // Metrik sistem per polling (CPU, memori, pengguna aktif, total trafik)
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'cpu_load'       => ['type' => 'INT', 'constraint' => 4, 'default' => 0],
            'mem_used'       => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'mem_total'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'active_hotspot' => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
            'active_ppp'     => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
            'dhcp_leases'    => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
            'rx_bps'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_bps'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'recorded_at'    => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['router_id', 'recorded_at']);
        $this->forge->addKey('recorded_at');
        $this->forge->createTable('router_metrics', true);

        // Sampel trafik mentah per interface (disimpan sesuai masa retensi)
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'iface'       => ['type' => 'VARCHAR', 'constraint' => 60],
            'rx_bps'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_bps'      => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'rx_delta'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_delta'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'is_total'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'recorded_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['router_id', 'recorded_at']);
        $this->forge->addKey(['router_id', 'iface', 'recorded_at']);
        $this->forge->createTable('traffic_samples', true);

        // Rekap trafik per jam: disimpan permanen untuk laporan harian/mingguan/bulanan/tahunan
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'iface'       => ['type' => 'VARCHAR', 'constraint' => 60],
            'hour_start'  => ['type' => 'DATETIME'],
            'rx_bytes'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_bytes'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'rx_peak_bps' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_peak_bps' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'samples'     => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
            'is_total'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'iface', 'hour_start']);
        $this->forge->addKey(['router_id', 'is_total', 'hour_start']);
        $this->forge->createTable('traffic_hourly', true);

        // Rekap CPU / memori / pengguna aktif per jam
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'hour_start' => ['type' => 'DATETIME'],
            'cpu_sum'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'cpu_max'    => ['type' => 'INT', 'constraint' => 4, 'default' => 0],
            'mem_sum'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'mem_max'    => ['type' => 'INT', 'constraint' => 4, 'default' => 0],
            'users_sum'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'users_max'  => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
            'samples'    => ['type' => 'INT', 'constraint' => 8, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'hour_start']);
        $this->forge->createTable('metrics_hourly', true);
    }

    public function down(): void
    {
        foreach (['metrics_hourly', 'traffic_hourly', 'traffic_samples', 'router_metrics'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
