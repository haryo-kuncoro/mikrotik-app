<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Trafik per perangkat (hotspot / PPP / DHCP) untuk laporan "10 perangkat teratas". */
class CreateDeviceTraffic extends Migration
{
    public function up(): void
    {
        // Status counter terakhir (untuk menghitung selisih antar polling)
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'router_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'kind'       => ['type' => 'VARCHAR', 'constraint' => 10],
            'ref'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'in_byte'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'out_byte'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'kind', 'ref']);
        $this->forge->createTable('device_state', true);

        // Rekap harian per perangkat (sudut pandang perangkat: down = ke perangkat, up = dari perangkat)
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'router_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'day'        => ['type' => 'DATE'],
            'dev_key'    => ['type' => 'VARCHAR', 'constraint' => 80],
            'source'     => ['type' => 'VARCHAR', 'constraint' => 10],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'ip'         => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'mac'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'down_bytes' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'up_bytes'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'day', 'dev_key', 'source']);
        $this->forge->addKey('day');
        $this->forge->createTable('device_traffic_daily', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('device_traffic_daily', true);
        $this->forge->dropTable('device_state', true);
    }
}
