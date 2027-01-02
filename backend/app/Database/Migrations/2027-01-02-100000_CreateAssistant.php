<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAssistant extends Migration
{
    public function up()
    {
        $key = ['type' => 'INT', 'unsigned' => true];
        $time = ['type' => 'DATETIME'];
        $label = ['type' => 'VARCHAR', 'constraint' => 128];
        $base = ['id' => $key + ['auto_increment' => true], 'user_id' => $key, 'created_at' => $time];
        foreach ([
            'assistant_actions' => [
                'token_hash' => $label, 'kind' => $label, 'target' => $label, 'snapshot' => $label,
                'expires_at' => $time, 'status' => $label,
            ],
            'llm_calls' => [
                'model' => $label, 'prompt_tokens' => $key, 'completion_tokens' => $key,
                'latency_ms' => $key, 'reserved' => $key,
                'cost_usd' => ['type' => 'DECIMAL', 'constraint' => '14,8'],
                'tools' => $label, 'error' => $label + ['null' => true],
            ],
            'voice_sessions' => [
                'reference' => $label, 'conversation_id' => $label + ['null' => true],
                'duration_seconds' => $key, 'status' => $label,
                'transcript' => ['type' => 'TEXT', 'null' => true],
            ],
        ] as $table => $fields) {
            $this->forge->addField($base + $fields);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['user_id', 'created_at']);
            $this->forge->addKey('created_at');
            if ($table !== 'llm_calls') {
                $this->forge->addUniqueKey($table === 'assistant_actions' ? 'token_hash' : 'reference');
            }
            $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'RESTRICT');
            $this->forge->createTable($table);
        }
    }

    public function down()
    {
        foreach (['voice_sessions', 'llm_calls', 'assistant_actions'] as $table) {
            $this->forge->dropTable($table);
        }
    }
}
