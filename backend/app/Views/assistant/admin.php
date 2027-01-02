<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>AI usage · MediAssist</title><link rel="stylesheet" href="<?= base_url('assets/agent/voice.css') ?>"></head>
<body class="bg-light"><main class="container py-5">
<a href="<?= site_url('dashboard') ?>">← Dashboard</a>
<h1 class="my-4">AI usage</h1><h2 class="h5">Text model · Last 30 days (UTC)</h2>
<div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Calls</th><th>Estimated USD</th><th>Mean latency</th><th>Errors</th></tr></thead><tbody>
<?php foreach ($days as $row): ?>
<tr><td><?= esc($row['day']) ?></td><td><?= (int) $row['calls'] ?></td><td><?= number_format($row['cost'], 6) ?></td>
<td><?= round($row['latency']) ?> ms</td><td><?= round($row['errors'], 1) ?>%</td></tr>
<?php endforeach ?></tbody></table></div>
<?php if (!$days): ?><p>No model calls yet.</p><?php endif ?>
<h2 class="h5 mt-5">MCP tool calls (UTC)</h2>
<div class="table-responsive"><table class="table">
<thead><tr><th>Time</th><th>Patient</th><th>Tool</th><th>Argument names</th><th>Result</th><th>Latency</th></tr></thead>
<tbody>
<?php foreach ($audit as $entry): ?>
<tr><td><?= esc($entry['created_at']) ?></td><td>#<?= (int) $entry['user_id'] ?></td>
<td><?= esc($entry['tool']) ?></td><td><?= esc($entry['arguments']) ?></td>
<td><?= esc($entry['outcome']) ?></td><td><?= (int) $entry['latency_ms'] ?> ms</td></tr>
<?php endforeach ?>
</tbody></table></div>
<h2 class="h5 mt-5">Recent voice sessions (UTC)</h2><p>Conversation IDs and optional transcripts are reported by the client.</p>
<?php foreach ($sessions as $row): ?>
<details class="bg-white p-3 border rounded text-break"><summary><?= esc($row['created_at']) ?> · Patient #<?= (int) $row['user_id'] ?> · <?= esc($row['status']) ?> · <?= (int) $row['duration_seconds'] ?> s</summary>
<p><?= esc($row['conversation_id'] ?? 'No conversation ID') ?></p>
<?= nl2br(esc($row['transcript'] ?? 'No transcript saved')) ?></details>
<?php endforeach ?></main></body></html>
