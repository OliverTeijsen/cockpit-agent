<?php

namespace Oha\CockpitAgent;

/**
 * Handtekeningen volgens protocol v1.
 *
 * Verzoek:  HMAC-SHA256(geheim, "v1\nMETHOD\nhost\npad\ntijdstempel\nnonce\nsha256(body)")
 * Antwoord: HMAC-SHA256(geheim, "v1\nresponse\nnonce\nsha256(body)")
 *
 * Methode, host en pad zitten in de handtekening, dus een onderschepte handtekening werkt niet
 * op een andere URL. Het antwoord hangt aan de nonce van het verzoek, dus een vervalst of
 * oud antwoord wordt door de Cockpit herkend.
 */
final class Signature
{
    public const VERSION = 'v1';
    public const HEADER_TIMESTAMP = 'X-Cockpit-Timestamp';
    public const HEADER_NONCE = 'X-Cockpit-Nonce';
    public const HEADER_SIGNATURE = 'X-Cockpit-Signature';
    public const MAX_SKEW = 300;
    public const MIN_SECRET_LENGTH = 32;

    public static function canonicalRequest(string $method, string $host, string $path, string $timestamp, string $nonce, string $body = ''): string
    {
        return implode("\n", [
            self::VERSION,
            strtoupper($method),
            strtolower(preg_replace('/:\d+$/', '', $host)),
            '/'.ltrim($path, '/'),
            $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);
    }

    public static function signRequest(string $secret, string $method, string $host, string $path, string $timestamp, string $nonce, string $body = ''): string
    {
        return self::VERSION.'='.hash_hmac('sha256', self::canonicalRequest($method, $host, $path, $timestamp, $nonce, $body), $secret);
    }

    public static function verifyRequest(?string $secret, ?string $signature, string $method, string $host, string $path, ?string $timestamp, ?string $nonce, string $body = '', ?int $now = null): bool
    {
        if (! self::validSecret($secret) || ! $signature || ! self::validTimestamp($timestamp, $now) || ! self::validNonce($nonce)) {
            return false;
        }

        return hash_equals(self::signRequest($secret, $method, $host, $path, $timestamp, $nonce, $body), $signature);
    }

    public static function signResponse(string $secret, string $nonce, string $body): string
    {
        return self::VERSION.'='.hash_hmac('sha256', implode("\n", [self::VERSION, 'response', $nonce, hash('sha256', $body)]), $secret);
    }

    public static function verifyResponse(?string $secret, ?string $signature, string $nonce, string $body): bool
    {
        if (! self::validSecret($secret) || ! $signature) {
            return false;
        }

        return hash_equals(self::signResponse($secret, $nonce, $body), $signature);
    }

    public static function newNonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validNonce(?string $nonce): bool
    {
        return is_string($nonce) && preg_match('/^[a-f0-9]{32}$/', $nonce) === 1;
    }

    public static function validSecret(?string $secret): bool
    {
        return is_string($secret) && strlen($secret) >= self::MIN_SECRET_LENGTH;
    }

    private static function validTimestamp(?string $timestamp, ?int $now): bool
    {
        if (! is_string($timestamp) || ! ctype_digit($timestamp)) {
            return false;
        }

        return abs(($now ?? time()) - (int) $timestamp) <= self::MAX_SKEW;
    }
}
