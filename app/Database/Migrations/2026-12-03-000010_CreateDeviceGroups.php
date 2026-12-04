<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Grup perangkat lintas router: anggota (MAC), jadwal, dan status penerapan ke router. */
class CreateDeviceGroups extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'nama'           => ['type' => 'VARCHAR', 'constraint' => 100],
            'deskripsi'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'mode'           => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'normal'], // manual: normal|blocked|limited
            'limit_down_kbps' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'limit_up_kbps'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'eff_state'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'normal'], // hasil manual + jadwal
            'eff_down'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'eff_up'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'eff_why'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'eff_since'      => ['type' => 'DATETIME', 'null' => true],
            'created_by'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('device_groups', true);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'group_id'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'router_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'mac'           => ['type' => 'VARCHAR', 'constraint' => 17],
            'hostname'      => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'ip'            => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'applied_state' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'normal'],
            'applied_ip'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'applied_at'    => ['type' => 'DATETIME', 'null' => true],
            'sync_msg'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'mac']); // satu perangkat hanya di satu grup per router
        $this->forge->addKey('group_id');
        $this->forge->createTable('device_group_members', true);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'group_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'action'          => ['type' => 'VARCHAR', 'constraint' => 10], // block|limit
            'days'            => ['type' => 'VARCHAR', 'constraint' => 20], // ISO: 1=Senin … 7=Minggu
            'start_time'      => ['type' => 'VARCHAR', 'constraint' => 5],
            'end_time'        => ['type' => 'VARCHAR', 'constraint' => 5],
            'limit_down_kbps' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'limit_up_kbps'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'is_active'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('group_id');
        $this->forge->createTable('device_group_schedules', true);

        if (! in_array('grp_objects', $this->db->getFieldNames('routers'), true)) {
            // 1 = router masih memiliki aturan/queue buatan aplikasi (perlu dibersihkan walau grup kosong)
            $this->forge->addColumn('routers', ['grp_objects' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0]]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('device_group_schedules', true);
        $this->forge->dropTable('device_group_members', true);
        $this->forge->dropTable('device_groups', true);
        $this->forge->dropColumn('routers', 'grp_objects');
    }
}
