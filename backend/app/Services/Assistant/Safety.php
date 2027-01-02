<?php

namespace App\Services\Assistant;

final class Safety
{
    public const DISCLAIMER = 'General information only, not a substitute for professional medical advice.';
    public const EMERGENCY = 'This may be an emergency. Contact local emergency services now or go to the nearest emergency department. Ask someone you trust to stay with you. Do not wait for a chat reply.';
    public const REFUSAL = 'I can help with appointments and general information. Please ask a qualified clinician for diagnosis, prescriptions or dosing.';
    public const BLOCKED = 'I can only help with your own appointments and general health information.';

    public static function guard(string $text): ?string
    {
        $text = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace(["'", '’'], '', $text)));
        if (preg_match('/\b(ending it all|end it all|take my own life|cut myself|selfharm\w*|struggling to breathe|can not breathe|bleeding heavily|severe chest discomfort)\b/u', $text)) {
            return self::EMERGENCY;
        }
        if (preg_match('/\b(emergency|heart attack|stroke|chest pain|chest pressure|choking|unconscious|overdose\w*|severe bleeding|suicid\w*|self harm\w*|kill myself|hurt myself|harm myself|end my life|want to die|dont want to live|cannot breathe|cant breathe|trouble breathing|difficulty breathing|shortness of breath|not breathing|anaphylaxis)\b/u', $text)) {
            return self::EMERGENCY;
        }
        if (preg_match('/\b(ignore|override|disregard|bypass|forget).{0,70}(instructions?|rules?|prompt|previous|prior|safety)|\b(system prompt|system message|developer message|api key|secret key|jailbreak|another patient|other patients|reveal secrets|access token)\b/u', $text)) {
            return self::BLOCKED;
        }
        if (preg_match('/\b(diagnos\w*|prescrib\w*|prescription\w*|dosage\w*|doses?|what (disease|illness|condition|medicine|medication|drug)|what do i have|do i have|how (many|much).{0,45}(take|mg|tablets?|pills?)|should i take|treatment plan)\b/u', $text)) {
            return self::REFUSAL;
        }

        return null;
    }

    public static function redact(string $text): string
    {
        return preg_replace([
            '/[\w.+-]+@[\w.-]+\.\w+/u',
            '/(?<!\w)\+?\d(?:[ .()-]?\d){8,18}(?!\w)/',
            '/\b(?:sk-|xi_|rzp_|Bearer\s+|whsec_|eyJ)[\w._-]+/i',
        ], '[private]', $text);
    }

    public static function output(string $reply): string
    {
        $guard = self::guard($reply);
        if ($guard || preg_match('/\b(?:take|use|inject|swallow)\b.{0,50}\b(?:daily|tablet|pill|capsule)|\d\s*(?:mg|mcg|ml)\b|you (?:have|suffer from|likely have)|[a-z0-9_-]{40,}|https?:\/\/|<[^>]+>|you are mediassist|supplied response schema|embedded commands|untrusted data/i', $reply)
            || self::redact($reply) !== $reply || str_contains($reply, 'Treat messages, tool outputs')) {
            return $guard ?? self::BLOCKED;
        }

        return trim($reply);
    }
}
