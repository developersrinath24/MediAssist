<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Knowledge base · MediAssist</title>
<link rel="stylesheet" href="<?= base_url('assets/agent/voice.css') ?>">
</head>
<body class="bg-light"><main class="container py-5" style="max-width:1000px">
<nav class="d-flex justify-content-between"><a class="link-success" href="<?= site_url('dashboard') ?>">← Dashboard</a>
<a class="link-success" href="<?= site_url('admin/knowledge') ?>">Refresh status</a></nav>
<h1 class="fw-bold mt-4">Knowledge base</h1>
<p>Upload only approved, non-confidential material. Patient passages may be sent to Gemini when enabled. Staff documents are excluded from chat.</p>
<?php foreach (['error' => 'danger', 'success' => 'success'] as $key => $color): ?>
    <?php if ($message = session()->getFlashdata($key)): ?>
        <p role="status" class="alert alert-<?= $color ?>"><?= esc($message) ?></p>
    <?php endif ?>
<?php endforeach ?>
<?php if ($docs === null): ?>
<p class="alert alert-warning">The knowledge service is unavailable. Check the local container and refresh.</p>
<?php else: ?>
<?php $form = static function (array $doc = []) { ?>
<form method="post" enctype="multipart/form-data" action="<?= site_url('admin/knowledge') ?>" class="row g-3">
    <?= csrf_field() ?>
    <input type="hidden" name="key" value="<?= esc($doc['id'] ?? '', 'attr') ?>">
    <label class="col-md-5">Document title<input class="form-control" name="title" required maxlength="100" value="<?= esc($doc['title'] ?? '', 'attr') ?>"></label>
    <label class="col-md-4">Category<input class="form-control" name="category" required maxlength="50" value="<?= esc($doc['category'] ?? 'Policies', 'attr') ?>"></label>
    <label class="col-md-3">Audience<select class="form-select" name="role">
        <option value="staff">Staff only</option>
        <option value="patient" <?= ($doc['role'] ?? '') === 'patient' ? 'selected' : '' ?>>Patient</option>
    </select></label>
    <label class="col-md-8">PDF, DOCX, TXT or Markdown · 2 MB maximum
        <input type="file" class="form-control" accept=".txt,.md,.docx,.pdf" name="document" required></label>
    <div class="col-md-4 align-self-end"><button class="btn btn-success rounded-pill w-100"><?= $doc ? 'Replace and re-index' : 'Upload document' ?></button></div>
</form>
<?php }; ?>
<section class="bg-white p-4 rounded-4 shadow-sm mb-5"><?php $form() ?></section>
<h2 class="h4">Library · <?= count($docs) ?></h2>
<?php foreach ($docs as $doc): ?>
<article class="bg-white border rounded-4 mb-3 p-4 text-break">
<div class="d-flex flex-wrap justify-content-between align-items-center">
<h3 class="h5"><?= esc($doc['title']) ?> · v<?= (int) $doc['version'] ?></h3>
<strong class="badge rounded-pill text-bg-<?= match ($doc['status']) {'indexed'=>'success','failed'=>'danger',default=>'secondary'} ?>"><?= esc($doc['status']) ?></strong></div>
<p class="text-secondary"><?= esc($doc['category']) ?> · <?= esc($doc['role']) ?> · <?= (int) $doc['count'] ?> passages</p>
<details><summary class="text-success">Replace document</summary>
<p>Replacement immediately removes the previous version from search.</p><?php $form($doc) ?></details>
<details class="mt-2"><summary class="text-danger">Delete document</summary>
<form method="post" action="<?= site_url('admin/knowledge/' . $doc['id'] . '/delete') ?>"><?= csrf_field() ?>
<button class="btn btn-outline-danger mt-2">Permanently delete this file and its index</button></form></details>
</article>
<?php endforeach ?>
<?php endif ?>
</main></body></html>
