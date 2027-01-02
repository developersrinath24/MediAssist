<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddRazorpayIdentifiers extends Migration
{
    public function up()
    {
        $this->db->query('ALTER TABLE ' . $this->db->prefixTable('payments') . ' RENAME COLUMN intent_id TO order_id');
        $this->forge->addColumn('payments', [
            'payment_id' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
        ]);
        $table = $this->db->prefixTable('payments');
        $this->db->query("CREATE UNIQUE INDEX uq_gateway_payment ON $table (payment_id)");
    }

    public function down()
    {
        $table = $this->db->prefixTable('payments');
        $this->db->query('DROP INDEX uq_gateway_payment' . ($this->db->DBDriver === 'MySQLi' ? " ON $table" : ''));
        $this->db->query("ALTER TABLE $table DROP COLUMN payment_id");
        $this->db->query("ALTER TABLE $table RENAME COLUMN order_id TO intent_id");
    }
}
