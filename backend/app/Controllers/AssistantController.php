<?php

namespace App\Controllers;

use App\Services\Assistant\{Agent, Safety, Tools, Voice};

final class AssistantController extends BaseController
{
    public function index()
    {
        return view('assistant/index', ['voice' => Voice::enabled(), 'online' => (bool) env('OPENAI_API_KEY')]);
    }

    private function field(string $key): string
    {
        $value = $this->request->getPost($key);

        return is_string($value) ? trim($value) : '';
    }

    private function respond(callable $operation)
    {
        $user = (int) session('user_id');
        try {
            $data = $operation($user);
        } catch (\Throwable $e) {
            $data = ['error' => match ($e->getMessage()) {
                'VOICE_PERMISSION' => 'Voice access is not enabled for this service key. Please contact the administrator.',
                'VOICE' => 'The voice service is unavailable. Try again later.',
                'BUDGET' => 'Daily chat allowance reached. Please use My appointments.',
                'EXPIRED' => 'This approval has expired or was already used.',
                'RATE' => 'Please wait a minute before trying again.',
                default => 'Request unavailable. Check My appointments before trying again.',
            }];
        }

        return $this->response->setJSON($data + ['csrf' => csrf_hash(), 'disclaimer' => Safety::DISCLAIMER]);
    }

    public function chat()
    {
        return $this->respond(function ($user) {
            $text = $this->field('message');
            if (preg_match('/^review ([a-f0-9]{48})$/D', $text, $match)) {
                return ['reply' => 'Review this request before approving.', 'action' => (new Tools())->review($user, $match[1])];
            }
            if ($stop = Safety::guard($text)) {
                return ['reply' => $stop];
            }
            if (!$text || strlen($text) > 2000) {
                return ['error' => 'Enter a shorter message.'];
            }
            if (!service('throttler')->check("assistant_$user", 15, 60)) {
                throw new \DomainException('RATE');
            }
            $key = "chat_$user";
            $history = session($key) ?? [];
            $result = (new Agent())->chat($user, $text, $history);
            // Re-query document facts after a replacement or audience change.
            if (isset($result['source'])) {
                return $result;
            }
            $history[] = ['role' => 'user', 'content' => Safety::redact($text)];
            $history[] = ['role' => 'assistant', 'content' => Safety::redact($result['reply'])];
            while (count($history) > 8 || strlen(json_encode($history)) > 4000) {
                array_splice($history, 0, 2);
            }
            session()->set($key, $history);

            return $result;
        });
    }

    public function decision()
    {
        return $this->respond(fn ($user) => ['reply' => (new Tools())->decide($user, $this->field('token'), $this->field('choice'))]);
    }

    public function start()
    {
        return $this->respond(fn ($user) => (new Voice())->start($user));
    }

    public function finish()
    {
        return $this->respond(fn ($user) => (new Voice())->finish($user, $this->field('reference'),
            $this->field('conversation'), $this->field('status'), $this->field('transcript')));
    }

    public function admin()
    {
        $db = db_connect();
        $days = $db->table('llm_calls')->select('DATE(created_at) AS day, COUNT(*) AS calls, SUM(cost_usd) AS cost,
            AVG(latency_ms) AS latency, AVG(CASE WHEN error IS NULL THEN 0 ELSE 100 END) AS errors', false)
            ->where('created_at >=', gmdate('Y-m-d 00:00:00', strtotime('-29 days')))
            ->groupBy('day')->orderBy('day', 'DESC')->get()->getResultArray();
        $sessions = $db->table('voice_sessions')->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();

        $audit = $db->table('mcp_audit')->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();
        return view('assistant/admin', compact('days', 'sessions', 'audit'));
    }
}
