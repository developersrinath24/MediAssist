<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRefreshTokens extends Migration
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

            'family_id' => [
                'type'       => 'CHAR',
                'constraint' => 32,
            ],

            'token_hash' => [
                'type'       => 'CHAR',
                'constraint' => 64,
            ],

            'session_version' => [
                'type'     => 'INT',
                'unsigned' => true,
            ],

            'expires_at' => [
                'type' => 'DATETIME',
            ],

            'revoked_at' => [
                'type' => 'DATETIME',
                'null' => true,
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

        $this->forge->addUniqueKey('token_hash');

        $this->forge->addKey('user_id');

        $this->forge->addKey('family_id');

        $this->forge->addKey('expires_at');

        $this->forge->addForeignKey(
            'user_id',
            'users',
            'id',
            'CASCADE',
            'CASCADE'
        );

        $this->forge->createTable('refresh_tokens');
    }

    public function down()
    {
        $this->forge->dropTable('refresh_tokens');
    }
}