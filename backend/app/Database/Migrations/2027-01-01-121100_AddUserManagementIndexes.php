<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUserManagementIndexes extends Migration
{
    public function up()
    {
        $this->forge->addKey(
            ['deleted_at', 'status'],
            false,
            false,
            'users_deleted_status_idx'
        );

        $this->forge->addKey(
            'created_at',
            false,
            false,
            'users_created_at_idx'
        );

        $this->forge->addKey(
            'name',
            false,
            false,
            'users_name_idx'
        );

        $this->forge->processIndexes('users');
    }

    public function down()
    {
        $this->forge->dropKey(
            'users',
            'users_deleted_status_idx',
            false
        );

        $this->forge->dropKey(
            'users',
            'users_created_at_idx',
            false
        );

        $this->forge->dropKey(
            'users',
            'users_name_idx',
            false
        );
    }
}