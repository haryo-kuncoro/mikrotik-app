<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Pemetaan pengguna → router. users.all_routers = 1 (default) berarti semua router; 0 berarti hanya yang ada di user_routers. */
class CreateUserRouters extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'user_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'router_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
        ]);
        $this->forge->addKey(['user_id', 'router_id'], true);
        $this->forge->addKey('router_id');
        $this->forge->createTable('user_routers', true);

        if (! $this->db->fieldExists('all_routers', 'users')) {
            $this->forge->addColumn('users', ['all_routers' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1]]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('user_routers', true);
        if ($this->db->fieldExists('all_routers', 'users')) {
            $this->forge->dropColumn('users', 'all_routers');
        }
    }
}
