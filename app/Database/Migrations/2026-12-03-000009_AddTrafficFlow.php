<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Dukungan Traffic Flow (NetFlow v5): IP sumber ekspor per router + peta IP→perangkat. */
class AddTrafficFlow extends Migration
{
    public function up(): void
    {
        if (! in_array('flow_ip', $this->db->getFieldNames('routers'), true)) {
            $this->forge->addColumn('routers', ['flow_ip' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true]]);
        }

        $this->forge->addField([
            'id'        => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'router_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'ip'        => ['type' => 'VARCHAR', 'constraint' => 45],
            'mac'       => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'name'      => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'source'    => ['type' => 'VARCHAR', 'constraint' => 10],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'ip']);
        $this->forge->createTable('device_ip_map', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('device_ip_map', true);
        $this->forge->dropColumn('routers', 'flow_ip');
    }
}
