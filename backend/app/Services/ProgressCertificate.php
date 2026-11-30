<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Signed progress statement.
 *
 * Protection objective: INTEGRITY and AUTHENTICITY of a progress
 * statement a student hands to a coordinator or partner. The content is
 * not secret (the student already sees it), so it is signed, not encrypted.
 *
 * Mechanism: HMAC-SHA256 over the base64url-encoded canonical JSON payload.
 * The HMAC key is derived from APP_KEY with a fixed label, so this feature
 * adds no new secret to manage, and rotating APP_KEY invalidates all
 * outstanding statements (documented as a consequence in the ADR).
 *
 * Format: <base64url(payload)>.<base64url(hmac)>
 */
class ProgressCertificate
{
    private const VERSION = 'csht-progress-v1';

    public const VALID = 'valid';
    public const TAMPERED = 'tampered';
    public const EXPIRED = 'expired';
    public const MALFORMED = 'malformed';

    public function issue(array $summary, string $studentName): array
    {
        $issuedAt = CarbonImmutable::now();
        $expiresAt = $issuedAt->addDays(config('security.certificate_ttl_days'));

        // Data minimization: name, id and hour figures only. No email.
        $payload = [
            'v' => self::VERSION,
            'student_id' => $summary['student_id'],
            'student_name' => $studentName,
            'required_hours' => $summary['required_hours'],
            'approved_hours' => $summary['approved_hours'],
            'completed' => $summary['completed'],
            'issued_at' => $issuedAt->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
        ];

        $encoded = $this->base64UrlEncode($this->canonicalJson($payload));

        return [
            'certificate' => $encoded.'.'.$this->base64UrlEncode($this->mac($encoded)),
            'payload' => $payload,
        ];
    }

    /**
     * @return array{status: string, payload: array|null}
     */
    public function verify(string $certificate): array
    {
        $parts = explode('.', trim($certificate));

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return ['status' => self::MALFORMED, 'payload' => null];
        }

        [$encoded, $signature] = $parts;
        $givenMac = $this->base64UrlDecode($signature);

        // Constant-time comparison; check the MAC before trusting any content.
        if ($givenMac === null || ! hash_equals($this->mac($encoded), $givenMac)) {
            return ['status' => self::TAMPERED, 'payload' => null];
        }

        $json = $this->base64UrlDecode($encoded);
        $payload = $json === null ? null : json_decode($json, true);

        if (! is_array($payload) || ($payload['v'] ?? null) !== self::VERSION) {
            return ['status' => self::MALFORMED, 'payload' => null];
        }

        if (CarbonImmutable::parse($payload['expires_at'])->isPast()) {
            return ['status' => self::EXPIRED, 'payload' => $payload];
        }

        return ['status' => self::VALID, 'payload' => $payload];
    }

    private function mac(string $data): string
    {
        return hash_hmac('sha256', $data, $this->key(), true);
    }

    private function key(): string
    {
        $appKey = (string) config('app.key');

        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY is not configured.');
        }

        // Key separation: never use APP_KEY directly for a second purpose.
        return hash_hmac('sha256', self::VERSION, $appKey, true);
    }

    private function canonicalJson(array $payload): string
    {
        ksort($payload);

        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $data)) {
            return null;
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
