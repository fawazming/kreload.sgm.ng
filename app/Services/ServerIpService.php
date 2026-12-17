<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Support\Settings;

/**
 * Detect the server's public outbound IPv4 address for provider allowlisting.
 *
 * The IP is confirmed only when at least two independent plain-text echo services
 * agree. The confirmed value is cached in settings so the admin dashboard stays
 * fast and keeps showing the last confirmed address if a later check fails.
 */
final class ServerIpService
{
    /** @var array<string, string> */
    private const ENDPOINTS = [
        'api.ipify.org' => 'https://api.ipify.org',
        'ifconfig.me' => 'https://ifconfig.me/ip',
        'icanhazip.com' => 'https://ipv4.icanhazip.com',
    ];

    private const CACHE_SECONDS = 600;

    /**
     * Return the current confirmed outbound IPv4, probing only when forced or stale.
     *
     * @param callable|null $prober Optional test hook returning [source => ip].
     * @return array{ip:string, confirmed:bool, checked_at:string, sources:int, error:string}
     */
    public static function current(bool $force = false, ?callable $prober = null): array
    {
        $storedIp = trim((string) Settings::get('server_public_ip', ''));
        $checkedAt = (string) Settings::get('server_public_ip_checked_at', '');
        $sources = (int) Settings::get('server_public_ip_sources', '0');
        $lastAttempt = (string) Settings::get('server_public_ip_last_attempt_at', '');
        $lastError = (string) Settings::get('server_public_ip_last_error', '');
        $validCached = $storedIp !== '' && filter_var($storedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;

        if (!$force) {
            if ($validCached && self::isFresh($lastAttempt !== '' ? $lastAttempt : $checkedAt, self::CACHE_SECONDS)) {
                return self::state($storedIp, $storedIp !== '', $checkedAt, $sources, $lastError);
            }
            if (!$validCached && self::isFresh($lastAttempt, 60)) {
                return self::state('', false, '', 0, $lastError);
            }
        }

        $observations = $prober !== null ? $prober() : self::probe();
        $resolved = self::resolveObservations($observations);
        $now = gmdate('Y-m-d H:i:s');

        if ($resolved['confirmed']) {
            Settings::setMany([
                'server_public_ip' => $resolved['ip'],
                'server_public_ip_checked_at' => $now,
                'server_public_ip_sources' => (string) $resolved['sources'],
                'server_public_ip_last_attempt_at' => $now,
                'server_public_ip_last_error' => '',
            ]);
            return self::state($resolved['ip'], true, $now, $resolved['sources'], '');
        }

        $error = $resolved['sources'] > 0
            ? 'IP checkers did not confirm a single address (' . $resolved['sources'] . ' of ' . count(self::ENDPOINTS) . ' sources agreed' . ($resolved['candidate'] !== '' ? '; observed ' . $resolved['candidate'] : '') . ').'
            : 'No IP checker returned a valid IPv4 address.';
        Settings::setMany([
            'server_public_ip_last_attempt_at' => $now,
            'server_public_ip_last_error' => $error,
        ]);
        Logger::warning('Server egress IP could not be confirmed', [
            'valid_sources' => $resolved['sources'],
            'distinct_candidates' => $resolved['candidate'] !== '' ? 1 : 0,
        ]);

        // Keep showing the last confirmed IP, clearly flagged as not current, if one exists.
        return self::state(
            $validCached ? $storedIp : '',
            $validCached,
            $validCached ? $checkedAt : '',
            $validCached ? $sources : 0,
            $error
        );
    }

    /**
     * Resolve observations from IP checkers. At least two sources must agree.
     *
     * @param array<string, mixed> $observations
     * @return array{confirmed:bool, ip:string, sources:int, candidate:string}
     */
    public static function resolveObservations(array $observations): array
    {
        $valid = [];
        foreach ($observations as $value) {
            $ip = trim(is_scalar($value) ? (string) $value : '');
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $valid[] = $ip;
            }
        }
        if (!$valid) {
            return ['confirmed' => false, 'ip' => '', 'sources' => 0, 'candidate' => ''];
        }
        $counts = array_count_values($valid);
        arsort($counts);
        $topIp = (string) array_key_first($counts);
        $topCount = (int) current($counts);
        if ($topCount >= 2) {
            return ['confirmed' => true, 'ip' => $topIp, 'sources' => $topCount, 'candidate' => $topIp];
        }
        return ['confirmed' => false, 'ip' => '', 'sources' => $topCount, 'candidate' => $valid[0]];
    }

    /**
     * @return array{ip:string, confirmed:bool, checked_at:string, sources:int, error:string}
     */
    private static function state(string $ip, bool $confirmed, string $checkedAt, int $sources, string $error): array
    {
        return [
            'ip' => $ip,
            'confirmed' => $confirmed,
            'checked_at' => $checkedAt,
            'sources' => $sources,
            'error' => $error,
        ];
    }

    private static function isFresh(string $utc, int $seconds): bool
    {
        if ($utc === '') return false;
        try {
            $ts = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Throwable) {
            return false;
        }
        return (time() - $ts) < $seconds;
    }

    /** @return array<string, string> */
    private static function probe(): array
    {
        $observations = array_fill_keys(array_keys(self::ENDPOINTS), '');
        if (!function_exists('curl_multi_init')) return $observations;

        $mh = curl_multi_init();
        $handles = [];
        foreach (self::ENDPOINTS as $name => $url) {
            $ch = curl_init($url);
            if ($ch === false) continue;
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT => 'KhaleefahReload/1.0',
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_HTTPHEADER => ['Accept: text/plain'],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$name] = $ch;
        }

        $running = null;
        $status = CURLM_OK;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                if (curl_multi_select($mh, 0.25) === -1) usleep(100000);
            }
        } while ($running && $status === CURLM_OK);

        foreach ($handles as $name => $ch) {
            $body = curl_multi_getcontent($ch);
            if (curl_errno($ch) === 0 && is_string($body)) {
                $observations[$name] = trim($body);
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $observations;
    }
}
