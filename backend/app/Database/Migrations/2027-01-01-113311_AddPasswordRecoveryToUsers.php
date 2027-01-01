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

        $this->forge->addUniqueKey('reset_token_hash', 'users_reset_token_unique');
        $this->forge->processIndexes('users');
    }

    public function down()
    {
        $this->forge->dropKey('users', 'users_reset_token_unique', false);

        $this->forge->dropColumn('users', [
            'reset_token_hash',
            'reset_token_expires_at',
            'session_version',
        ]);
    }
}
