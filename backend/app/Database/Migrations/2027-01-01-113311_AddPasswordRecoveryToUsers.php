<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPasswordRecoveryToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'reset_token_hash' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'null'       => true,
            ],

            'reset_token_expires_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],

            'session_version' => [
                'type'     => 'INT',
                'unsigned' => true,
                'default'  => 1,
            ],
        ]);

        $this->db->query(
            'CREATE UNIQUE INDEX users_reset_token_unique
             ON users (reset_token_hash)'
        );
    }

    public function down()
    {
        $this->db->query(
            'DROP INDEX users_reset_token_unique ON users'
        );

        $this->forge->dropColumn('users', [
            'reset_token_hash',
            'reset_token_expires_at',
            'session_version',
        ]);
    }
}