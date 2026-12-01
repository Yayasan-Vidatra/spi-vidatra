<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mengunggah salinan log harian ke folder Shared Drive lewat service account Google Cloud (US-25), tanpa paket: token
 * akses diminta dengan JWT RS256 yang ditandatangani openssl. Service account cukup berperan Kontributor di Shared Drive,
 * sehingga bisa menambah berkas tetapi tidak menghapusnya. Nonaktif sampai berkas kunci dan ID folder diisi di .env.
 */
class GoogleDriveUploader
{
    private const string Scope = 'https://www.googleapis.com/auth/drive';

    private const string UploadUrl = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id';

    public function isConfigured(): bool
    {
        return filled(config('audit.google_drive.credentials_path')) && filled(config('audit.google_drive.folder_id'));
    }

    /**
     * @return string the Drive file id
     *
     * @throws RuntimeException when the credentials are unreadable or Google refuses the request
     */
    public function upload(string $name, string $content, string $mimeType = 'application/json'): string
    {
        $boundary = 'salinan-log-'.Str::random(24);
        $metadata = json_encode(['name' => $name, 'parents' => [config('audit.google_drive.folder_id')]], JSON_THROW_ON_ERROR);
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$metadata}\r\n"
            ."--{$boundary}\r\nContent-Type: {$mimeType}\r\n\r\n{$content}\r\n--{$boundary}--";

        $response = Http::withToken($this->accessToken())
            ->timeout(60)
            ->withBody($body, "multipart/related; boundary={$boundary}")
            ->post(self::UploadUrl);

        if ($response->failed() || ! is_string($response->json('id'))) {
            throw new RuntimeException("Unggah ke Google Drive gagal (HTTP {$response->status()}): ".Str::limit($response->body(), 300));
        }

        return $response->json('id');
    }

    private function accessToken(): string
    {
        $path = (string) config('audit.google_drive.credentials_path');
        $credentials = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($credentials) || ! isset($credentials['client_email'], $credentials['private_key'])) {
            throw new RuntimeException("Berkas kunci service account di {$path} tidak bisa dibaca atau tidak lengkap.");
        }

        $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();
        $segments = [
            self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
            self::base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::Scope,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR)),
        ];

        if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kunci privat service account tidak bisa dipakai untuk menandatangani.');
        }

        $response = Http::asForm()->timeout(30)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => implode('.', [...$segments, self::base64Url($signature)]),
        ]);

        if ($response->failed() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException("Token Google ditolak (HTTP {$response->status()}): ".Str::limit($response->body(), 300));
        }

        return $response->json('access_token');
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
