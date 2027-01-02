<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateConsultations extends Migration
{
    public function up()
    {
        $key = ['type' => 'INT', 'unsigned' => true];
        $date = ['type' => 'DATETIME'];
        $this->forge->addField([
            'id'              => $key + ['auto_increment' => true],
            'reference'       => ['type' => 'CHAR', 'constraint' => 32],
            'slot_id'         => $key,
            'patient_id'      => $key,
            'status'          => ['type' => 'VARCHAR', 'constraint' => 24],
            // Only the current booking gets 1. Historical rows use NULL.
            'active'          => ['type' => 'TINYINT', 'null' => true],
            'fee'             => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'currency'        => ['type' => 'CHAR', 'constraint' => 3],
            'hold_expires_at' => $date,
            'created_at'      => $date,
            'updated_at'      => $date,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('reference');
        $this->forge->addUniqueKey(['slot_id', 'active'], 'uq_current_consultation');
        $this->forge->addKey(['status', 'hold_expires_at']);
        $this->forge->addKey(['patient_id', 'id']);
        $this->forge->addForeignKey('slot_id', 'availability_slots', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('patient_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('consultations');
    }

    public function down()
    {
        $this->forge->dropTable('consultations');
    }
}
