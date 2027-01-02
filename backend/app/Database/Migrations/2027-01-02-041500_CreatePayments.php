<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePayments extends Migration
{
    public function up()
    {
        $key = ['type' => 'INT', 'unsigned' => true];
        $id = $key + ['auto_increment' => true];
        $token = ['type' => 'VARCHAR', 'constraint' => 128];
        $time = ['type' => 'DATETIME'];
        $this->forge->addField([
            'id' => $id,
            'consultation_id' => $key,
            'intent_id' => $token + ['null' => true],
            'amount' => ['type' => 'BIGINT', 'unsigned' => true],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'status' => $token,
            'created_at' => $time,
            'updated_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('consultation_id');
        $this->forge->addUniqueKey('intent_id');
        $this->forge->addForeignKey('consultation_id', 'consultations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('payments');

        $this->forge->addField([
            'id' => $id,
            'event_id' => $token,
            'event_type' => $token,
            'object_id' => $token,
            'outcome' => $token,
            'created_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_id');
        $this->forge->addKey('object_id');
        $this->forge->createTable('payment_events');
    }

    public function down()
    {
        $this->forge->dropTable('payment_events');
        $this->forge->dropTable('payments');
    }
}
