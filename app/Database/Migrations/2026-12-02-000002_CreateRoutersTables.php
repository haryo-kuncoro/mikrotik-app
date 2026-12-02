<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRoutersTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'nama'           => ['type' => 'VARCHAR', 'constraint' => 100],
            'host'           => ['type' => 'VARCHAR', 'constraint' => 150],
            'port'           => ['type' => 'INT', 'constraint' => 6, 'default' => 8728],
            'api_username'   => ['type' => 'VARCHAR', 'constraint' => 60],
            'api_password'   => ['type' => 'TEXT', 'null' => true],
            'use_ssl'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'ssl_verify'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'poll_interval'  => ['type' => 'INT', 'constraint' => 6, 'default' => 60],
            'wan_interface'  => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'lokasi'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'catatan'        => ['type' => 'TEXT', 'null' => true],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'status'         => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'unknown'],
            'last_poll'      => ['type' => 'DATETIME', 'null' => true],
            'last_seen'      => ['type' => 'DATETIME', 'null' => true],
            'last_error'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'fail_count'     => ['type' => 'INT', 'constraint' => 6, 'default' => 0],
            'identity'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'board_name'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'version'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'uptime'         => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'created_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('status');
        $this->forge->createTable('routers', true);

        $this->forge->addField([
            'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'      => ['type' => 'VARCHAR', 'constraint' => 60],
            'type'      => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'running'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'disabled'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'comment'   => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'rx_byte'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_byte'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'rx_bps'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'tx_bps'    => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'is_total'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'polled_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'name']);
        $this->forge->createTable('interface_state', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('interface_state', true);
        $this->forge->dropTable('routers', true);
    }
}
