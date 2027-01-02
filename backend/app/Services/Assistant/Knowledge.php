<?php

namespace App\Services\Assistant;

use RuntimeException;

class Knowledge
{
    public const UNKNOWN = "I don't know based on the approved documents.";

    public function request(string $method, string $path, array $data = []): array
    {
        $ch = curl_init('http://rag:8000/' . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        if ($data) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_THROW_ON_ERROR));
        }
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status !== 200) {
            throw new RuntimeException('Knowledge service unavailable', $status);
        }

        return json_decode($body, true, 12, JSON_THROW_ON_ERROR);
    }

    public function search(string $question): array
    {
        $rows = $this->request('POST', 'search', ['query' => Safety::redact($question)]);
        $results = [];
        foreach ($rows as $row) {
            $text = $row['text'];
            $source = $row['title'] . ' · ' . $row['location'] . ' · v' . $row['version'];
            if ($row['role'] === 'patient' && Safety::output($text) === $text && Safety::output($source) === $source) {
                $results[] = compact('text', 'source');
            }
        }

        return $results;
    }
}
