<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * CpanelDatabaseService — Otomatisasi pembuatan database MySQL & pemberian
 * hak akses (ALL PRIVILEGES) melalui cPanel UAPI Token (contoh: cPanel Rumahweb).
 *
 * Aktif otomatis apabila CPANEL_HOST, CPANEL_USER, dan CPANEL_API_TOKEN diisi di .env.
 * Di lokal (XAMPP) atau VPS, biarkan kosong sehingga aplikasi tetap memakai
 * `CREATE DATABASE IF NOT EXISTS` secara langsung.
 */
class CpanelDatabaseService
{
    /** @var array<string, bool> */
    protected static array $ensuredInRequest = [];

    /**
     * Cek apakah integrasi cPanel UAPI sudah dikonfigurasi di .env / config.
     */
    public static function isConfigured(): bool
    {
        return self::host() !== ''
            && self::username() !== ''
            && self::apiToken() !== '';
    }

    public static function host(): string
    {
        return trim((string) config('akuntansi.cpanel.host', ''));
    }

    public static function port(): int
    {
        $port = (int) config('akuntansi.cpanel.port', 2083);

        return $port > 0 ? $port : 2083;
    }

    public static function username(): string
    {
        return trim((string) config('akuntansi.cpanel.username', ''));
    }

    public static function apiToken(): string
    {
        return trim((string) config('akuntansi.cpanel.api_token', ''));
    }

    public static function dbUser(): string
    {
        $override = trim((string) config('akuntansi.cpanel.db_user', ''));
        if ($override !== '') {
            return $override;
        }

        return trim((string) config('database.connections.akuntansi.username', config('database.connections.mysql.username', '')));
    }

    /**
     * Bangun base URL cPanel UAPI, misalnya: https://ngobar.kreasipati.com:2083
     */
    public static function baseUrl(): string
    {
        $rawHost = self::host();
        if ($rawHost === '') {
            throw new RuntimeException('CPANEL_HOST belum diisi di .env.');
        }

        if (! preg_match('#^https?://#i', $rawHost)) {
            $rawHost = 'https://' . $rawHost;
        }

        $parsed = parse_url($rawHost);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = $parsed['port'] ?? self::port();

        if ($host === '') {
            throw new RuntimeException("Format CPANEL_HOST tidak valid: {$rawHost}");
        }

        return rtrim("{$scheme}://{$host}:{$port}", '/');
    }

    /**
     * Tentukan verifikasi sertifikat SSL.
     * Jika CPANEL_VERIFY_SSL tidak diset secara eksplisit, otomatis false untuk 127.0.0.1/localhost
     * (karena sertifikat SSL cPanel terdaftar atas domain/hostname server, bukan localhost).
     */
    public static function shouldVerifySsl(): bool
    {
        $setting = config('akuntansi.cpanel.verify_ssl');
        if ($setting !== null && $setting !== '') {
            return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
        }

        $parsedHost = strtolower((string) parse_url(self::baseUrl(), PHP_URL_HOST));

        return ! in_array($parsedHost, ['127.0.0.1', 'localhost'], true);
    }

    /**
     * Panggil endpoint cPanel UAPI: /execute/{module}/{function}
     *
     * @param  array<string, scalar|null>  $params
     * @return array<string, mixed>
     */
    public static function callUapi(string $module, string $function, array $params = []): array
    {
        if (! self::isConfigured()) {
            throw new RuntimeException('Konfigurasi cPanel UAPI belum lengkap (CPANEL_HOST, CPANEL_USER, CPANEL_API_TOKEN).');
        }

        $url = self::baseUrl() . "/execute/{$module}/{$function}";
        $timeout = max(5, (int) config('akuntansi.cpanel.timeout', 20));

        $request = Http::withHeaders([
            'Authorization' => 'cpanel ' . self::username() . ':' . self::apiToken(),
            'Accept' => 'application/json',
        ])->timeout($timeout);

        if (! self::shouldVerifySsl()) {
            $request = $request->withoutVerifying();
        }

        $response = $request->get($url, $params);

        if (! $response->successful()) {
            throw new RuntimeException(
                "cPanel UAPI {$module}/{$function} HTTP {$response->status()}: " . trim($response->body())
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException("Respons cPanel UAPI {$module}/{$function} bukan JSON yang valid.");
        }

        return $json;
    }

    /**
     * Uji koneksi & autentikasi API Token cPanel dengan membaca daftar database MySQL.
     *
     * @return array<int, string>
     */
    public static function listDatabases(): array
    {
        $res = self::callUapi('Mysql', 'list_databases');

        if ((int) ($res['status'] ?? 0) !== 1) {
            throw new RuntimeException('cPanel UAPI list_databases gagal: ' . self::formatErrors($res));
        }

        $data = $res['data'] ?? [];
        if (! is_array($data)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($item) => is_array($item) ? (string) ($item['database'] ?? '') : '',
            $data
        )));
    }

    /**
     * Pastikan database fisik ada di cPanel dan user MySQL memiliki ALL PRIVILEGES.
     * Idempoten: aman dipanggil berulang untuk database yang sudah ada.
     */
    public static function ensureDatabaseAndPrivileges(string $dbName, ?string $dbUser = null): void
    {
        $targetUser = trim((string) ($dbUser ?? self::dbUser()));
        $cacheKey = $dbName . '|' . $targetUser;

        if (! empty(self::$ensuredInRequest[$cacheKey])) {
            return;
        }

        // 1. Buat database fisik di cPanel (abaikan bila sudah ada)
        $createRes = self::callUapi('Mysql', 'create_database', [
            'name' => $dbName,
        ]);

        if ((int) ($createRes['status'] ?? 0) !== 1) {
            $errorText = self::formatErrors($createRes);
            if (! self::isAlreadyExistsError($errorText)) {
                throw new RuntimeException("cPanel gagal membuat database '{$dbName}': {$errorText}");
            }
        } else {
            Log::info("cPanel UAPI berhasil membuat database akuntansi: {$dbName}");
        }

        // 2. Berikan ALL PRIVILEGES ke user MySQL aplikasi
        if ($targetUser === '') {
            throw new RuntimeException("User MySQL (DB_USERNAME / CPANEL_DB_USER) kosong saat assign hak akses ke '{$dbName}'.");
        }

        $privRes = self::callUapi('Mysql', 'set_privileges_on_database', [
            'user' => $targetUser,
            'database' => $dbName,
            'privileges' => 'ALL PRIVILEGES',
        ]);

        if ((int) ($privRes['status'] ?? 0) !== 1) {
            $errorText = self::formatErrors($privRes);
            throw new RuntimeException("cPanel gagal memberi ALL PRIVILEGES ke '{$targetUser}' pada '{$dbName}': {$errorText}");
        }

        Log::info("cPanel UAPI berhasil memberi ALL PRIVILEGES user '{$targetUser}' ke database '{$dbName}'.");
        self::$ensuredInRequest[$cacheKey] = true;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected static function formatErrors(array $response): string
    {
        $errors = $response['errors'] ?? null;
        if (is_array($errors) && $errors !== []) {
            return implode('; ', array_map('strval', $errors));
        }
        if (is_string($errors) && trim($errors) !== '') {
            return trim($errors);
        }

        return 'Kesalahan tidak diketahui dari cPanel UAPI.';
    }

    protected static function isAlreadyExistsError(string $errorText): bool
    {
        $lower = strtolower($errorText);

        return str_contains($lower, 'already exists')
            || str_contains($lower, 'sudah ada');
    }
}
