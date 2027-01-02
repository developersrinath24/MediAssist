<?php

namespace App\Services\Assistant;

use DomainException;

final class Voice
{
    public static function enabled(): bool
    {
        return env('ELEVENLABS_API_KEY') && env('ELEVENLABS_AGENT_ID');
    }

    public function start(int $user): array
    {
        if (!self::enabled() || !service('throttler')->check("voice_$user", 3, 60)) {
            throw new DomainException('RATE');
        }
        $ch = curl_init('https://api.elevenlabs.io/v1/convai/conversation/get-signed-url?agent_id='
            . rawurlencode(env('ELEVENLABS_AGENT_ID')));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['xi-api-key: ' . env('ELEVENLABS_API_KEY')]]);
        $data = json_decode((string) curl_exec($ch), true);
        if (($data['detail']['status'] ?? '') === 'missing_permissions') {
            throw new DomainException('VOICE_PERMISSION');
        }
        $url = $data['signed_url'] ?? '';
        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200 || !str_starts_with($url, 'wss://')) {
            throw new DomainException('VOICE');
        }
        $ref = bin2hex(random_bytes(16));
        db_connect()->table('voice_sessions')->insert(['reference' => $ref, 'user_id' => $user,
            'duration_seconds' => 0, 'created_at' => gmdate('Y-m-d H:i:s'), 'status' => 'started']);

        return ['signedUrl' => $url, 'reference' => $ref, 'dynamicVariables' => [
            'language' => 'English', 'patient_alias' => hash_hmac('sha256', (string) $user, env('ELEVENLABS_API_KEY')),
        ]];
    }

    public function finish(int $user, string $ref, string $conversation, string $status, string $transcript): array
    {
        $db = db_connect();
        $match = ['user_id' => $user, 'reference' => $ref, 'status' => 'started'];
        $row = $db->table('voice_sessions')->where($match)->get()->getRowArray();
        if (!$row || !preg_match('/^[a-zA-Z0-9_-]{0,128}$/D', $conversation)
            || !in_array($status, ['ended', 'timeout', 'disconnected', 'failed'], true)) {
            throw new DomainException('VOICE');
        }
        $db->table('voice_sessions')->where($match)->update(['conversation_id' => $conversation ?: null,
            'duration_seconds' => max(0, time() - strtotime($row['created_at'] . ' UTC')), 'status' => $status,
            'transcript' => $transcript ? Safety::redact(mb_substr($transcript, 0, 10000)) : null]);
        if ($db->affectedRows() !== 1) {
            throw new DomainException('VOICE');
        }

        return ['saved' => true];
    }
}
