<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLogsAlertsTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'fingerprint' => ['type' => 'CHAR', 'constraint' => 40],
            'log_time'    => ['type' => 'DATETIME'],
            'topics'      => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'message'     => ['type' => 'TEXT'],
            'severity'    => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'info'],
            'is_risky'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['router_id', 'fingerprint']);
        $this->forge->addKey(['is_risky', 'log_time']);
        $this->forge->addKey('log_time');
        $this->forge->createTable('router_logs', true);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'router_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'type'        => ['type' => 'VARCHAR', 'constraint' => 40],
            'severity'    => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'warning'],
            'title'       => ['type' => 'VARCHAR', 'constraint' => 150],
            'message'     => ['type' => 'TEXT', 'null' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'open'],
            'notified'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'notified_at' => ['type' => 'DATETIME', 'null' => true],
            'ack_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'ack_at'      => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('status');
        $this->forge->addKey(['router_id', 'type', 'created_at']);
        $this->forge->createTable('alerts', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('alerts', true);
        $this->forge->dropTable('router_logs', true);
    }
}
