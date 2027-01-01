<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDoctors extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],

            'user_id' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],

            'specialization' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],

            'qualification' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],

            'experience_years' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'default'  => 0,
            ],

            'consultation_fee' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'unsigned'   => true,
            ],

            'currency' => [
                'type'       => 'CHAR',
                'constraint' => 3,
                'default'    => 'INR',
            ],

            'slot_duration' => [
                'type'     => 'SMALLINT',
                'unsigned' => true,
                'default'  => 30,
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

        $this->forge->addUniqueKey('user_id');

        $this->forge->addKey('specialization');

        $this->forge->addForeignKey(
            'user_id',
            'users',
            'id',
            'CASCADE',
            'RESTRICT'
        );

        $this->forge->createTable('doctors');
    }

    public function down()
    {
        $this->forge->dropTable('doctors');
    }
}