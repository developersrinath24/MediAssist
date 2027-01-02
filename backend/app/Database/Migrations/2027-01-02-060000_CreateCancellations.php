<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCancellations extends Migration
{
    public function up()
    {
        $key = ['type' => 'INT', 'unsigned' => true];
        $id = $key + ['auto_increment' => true];
        $time = ['type' => 'DATETIME'];
        $label = ['type' => 'VARCHAR', 'constraint' => 48];
        $this->forge->addField([
            'id' => $id,
            'consultation_id' => $key,
            'payment_id' => $key,
            'refund_id' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
            'amount' => ['type' => 'BIGINT', 'unsigned' => true],
            'status' => $label,
            'created_at' => $time,
            'updated_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        foreach (['consultation_id', 'payment_id', 'refund_id'] as $field) {
            $this->forge->addUniqueKey($field);
        }
        $this->forge->addKey(['status', 'updated_at']);
        $this->forge->addForeignKey('consultation_id', 'consultations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('cancellations');

        $this->forge->addField([
            'id' => $id,
            'consultation_id' => $key,
            'actor_id' => $key + ['null' => true],
            'action' => $label,
            'source' => $label,
            'created_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['consultation_id', 'id']);
        $this->forge->addForeignKey('consultation_id', 'consultations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('audit_logs');
    }

    public function down()
    {
        $this->forge->dropTable('audit_logs');
        $this->forge->dropTable('cancellations');
    }
}
