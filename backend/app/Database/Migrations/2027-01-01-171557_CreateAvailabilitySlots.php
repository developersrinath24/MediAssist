<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAvailabilitySlots extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],

            'doctor_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],

            'start_time' => [
                'type' => 'DATETIME',
            ],

            'end_time' => [
                'type' => 'DATETIME',
            ],

            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'available',
            ],

            'created_at' => [
                'type' => 'DATETIME',
            ],

            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);

        // Prevent identical slots for the same doctor.
        $this->forge->addUniqueKey(
            ['doctor_id', 'start_time'],
            'uq_doctor_slot_start'
        );

        // Doctor-specific availability searches.
        $this->forge->addKey(
            ['doctor_id', 'status', 'start_time'],
            false,
            false,
            'idx_doctor_status_start'
        );

        // Patient searches across all doctors.
        $this->forge->addKey(
            ['status', 'start_time'],
            false,
            false,
            'idx_slot_status_start'
        );

        $this->forge->addForeignKey(
            'doctor_id',
            'doctors',
            'id',
            'CASCADE',
            'RESTRICT'
        );

        $this->forge->createTable('availability_slots');
    }

    public function down()
    {
        $this->forge->dropTable('availability_slots');
    }
}