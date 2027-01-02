<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\Assistant\Tools;

final class McpController extends BaseController
{
    public function session()
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['authenticated' => true]);
    }

    public function dispatch()
    {
        $user = service('jwtService')->getCurrentUser();
        $id = (int) $user['id'];
        $response = $this->response->setHeader('Cache-Control', 'no-store');
        $start = hrtime(true);
        $name = 'invalid';
        $outcome = 'invalid';
        $body = $this->request->getBody();
        try {
            $key = hash('sha256', trim(substr(trim($this->request->getHeaderLine('Authorization')), 6)));
            if (!service('throttler')->check('mcp_token_' . $key, 30, 60)
                || !service('throttler')->check('mcp_' . $id, 30, 60)) {
                $outcome = 'limited';
                return $response->setStatusCode(429)->setJSON(['error' => 'Rate limited']);
            }
            $input = strlen($body) <= 4096 ? json_decode($body, false, 8) : null;
            $schemas = Tools::schemas();
            unset($schemas['answer']);
            if (!$input instanceof \stdClass || !is_string($input->name ?? null)
                || !isset($schemas[$input->name]) || !is_object($input->arguments ?? null)
                || array_diff(array_keys((array) $input), ['name', 'arguments'])) {
                throw new \DomainException();
            }
            $name = $input->name;
            $args = Tools::validate($name, json_encode($input->arguments));
            $tools = new Tools();
            $result = match ($name) {
                'create_booking_request' => $tools->propose($id, 'book', (string) $args['slot_id']),
                'cancel_consultation' => $tools->propose($id, 'cancel', $args['reference']),
                default => $tools->read($id, $name, $args),
            };
            if (isset($result['token'])) {
                $result = ['pending' => true, 'review' => $result['label'],
                    'instruction' => 'Paste this into your patient chat within five minutes to review: review ' . $result['token']];
            }
            $outcome = 'ok';
            return $response->setJSON(['result' => $result]);
        } catch (\DomainException $e) {
            return $response->setStatusCode(422)->setJSON(['error' => 'Invalid input or unavailable record']);
        } catch (\Throwable $e) {
            $outcome = 'failed';
            return $response->setStatusCode(503)->setJSON(['error' => 'Service unavailable']);
        } finally {
            db_connect()->table('mcp_audit')->insert([
                'user_id' => $id, 'tool' => $name, 'outcome' => $outcome,
                'arguments' => json_encode(array_keys($args ?? [])),
                'latency_ms' => (int) ((hrtime(true) - $start) / 1000000), 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }
}
