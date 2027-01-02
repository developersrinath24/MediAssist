<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Care assistant · MediAssist</title>
<link rel="stylesheet" href="<?= base_url('assets/agent/voice.css') ?>">
<style>
body{background:#f1f7f6;color:#173c40}.container{max-width:1080px}a{color:#08685d}
#messages{height:clamp(270px,40vh,500px);overflow:auto}
#messages p,#transcript p{white-space:pre-wrap;overflow-wrap:anywhere}
#messages p{background:#eff6f5;padding:14px 18px;border-radius:18px;max-width:90%;width:fit-content}
#messages .mine{margin-left:auto;background:#095950;color:white}
#chat{border:1px solid #bfdad4;border-radius:50px;background:#f7fbfa;padding:6px;display:flex;align-items:center}
#chat:focus-within{border-color:#087666;box-shadow:0 0 0 4px #08766618}
#message{border:0;background:transparent;border-radius:50px;min-width:0;box-shadow:none;padding-left:16px}
#chat button{border-radius:50px;background:#095950;padding-block:10px}
#transcript{max-height:250px;overflow:auto}.voice{background:#103e42;color:white}
</style></head>
<body><main class="container py-4" data-url="<?= esc(site_url('patient/assistant'), 'attr') ?>">
<nav class="d-flex flex-wrap gap-3 mb-5"><a class="fw-bold me-auto" href="<?= site_url('dashboard') ?>">MediAssist</a>
<a id="booking" href="<?= site_url('patient/doctors') ?>">Find a doctor</a>
<a id="appointments" href="<?= site_url('patient/appointments') ?>">My appointments</a></nav>
<h1 class="fw-bold">Care assistant</h1>
<p><?= esc(\App\Services\Assistant\Safety::DISCLAIMER) ?> For emergencies, contact local emergency services now.</p>
<div class="row g-4"><div class="col-lg-8">
<section class="rounded-4 shadow-sm bg-white p-4">
<div class="small text-secondary mb-3"><?= $online ? 'AI chat · Messages and appointment context are sent to OpenAI.' : 'Local scheduling and document search.' ?>
<?php if (env('GEMINI_RAG_ENABLED', false) && env('GEMINI_API_KEY')): ?>Gemini receives policy questions and matching passages.<?php endif ?>
Avoid sharing private health details.</div>
<div id="messages" role="log" aria-live="polite"><p>How can I help? Check upcoming appointments, find a time or ask about refunds.</p></div>
<div id="suggestions" class="d-flex flex-wrap gap-2 my-3">
<?php foreach (['My appointments', 'Slots ' . (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'), 'Refunds'] as $prompt): ?>
<button class="btn btn-sm btn-outline-success rounded-pill"><?= esc($prompt) ?></button>
<?php endforeach ?></div>
<form id="chat"><?= csrf_field() ?>
<input class="form-control" required maxlength="1000" aria-label="Message" placeholder="Ask a question" id="message" autocomplete="off">
<button class="btn btn-success px-4">Send</button></form>
<small class="text-secondary">Try Book slot 12, Status &lt;reference&gt; or Cancel &lt;reference&gt;. Changes require approval.</small>
</section></div>
<aside class="col-lg-4"><section class="voice p-4 rounded-4">
<h2 class="h4">Voice conversation</h2>
<p class="small">ElevenLabs processes and may retain call audio and transcripts. The checkbox below controls only the copy saved in MediAssist. Use fictional details in this demo.</p>
<p role="status" id="state"><?= $voice ? 'Ready' : 'Voice is not configured.' ?></p>
<label class="small mb-3"><input type="checkbox" id="share"> Save a transcript for admin review</label>
<div class="d-flex gap-2"><button class="btn btn-light" id="talk" <?= $voice ? '' : 'disabled' ?>>Start voice</button>
<button class="btn btn-outline-light" id="mute" disabled>Mute</button></div>
<div class="mt-3" id="transcript" role="log"></div>
<form id="voice-text" hidden class="mt-3">
<label for="utterance" class="small mb-2">Type to the voice agent</label>
<div class="d-flex gap-2"><input class="form-control rounded-pill" id="utterance" maxlength="500" required autocomplete="off">
<button class="btn btn-light rounded-pill">Ask</button></div>
</form></section></aside></div>
</main><script src="<?= base_url('assets/agent/voice.js') ?>"></script></body></html>
