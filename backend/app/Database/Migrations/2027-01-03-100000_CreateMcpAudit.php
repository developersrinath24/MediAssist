<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMcpAudit extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'tool' => ['type' => 'VARCHAR', 'constraint' => 64],
            'arguments' => ['type' => 'TEXT'],
            'outcome' => ['type' => 'VARCHAR', 'constraint' => 16],
            'latency_ms' => ['type' => 'INT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('mcp_audit');
    }

    public function down()
    {
        $this->forge->dropTable('mcp_audit');
    }
}
