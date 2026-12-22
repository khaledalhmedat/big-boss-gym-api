<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends push notifications with Firebase Cloud Messaging (HTTP v1 API).
 *
 * Needs the Firebase service-account key at FIREBASE_CREDENTIALS
 * (default storage/app/firebase/credentials.json). Without the file nothing is sent,
 * but notifications are still saved and shown in the app.
 */
class FcmClient
{
    public const SENT = 'sent';

    public const INVALID_TOKEN = 'invalid_token';

    public const FAILED = 'failed';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function isConfigured(): bool
    {
        return is_file($this->path());
    }

    /**
     * @param  array<string, mixed>  $data  sent as strings (FCM only accepts string values)
     * @return string one of SENT, INVALID_TOKEN, FAILED
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): string
    {
        $credentials = $this->credentials();

        $response = Http::withToken($this->accessToken($credentials))
            ->acceptJson()
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value), $data),
                ],
            ]);

        if ($response->successful()) {
            return self::SENT;
        }

        // The device uninstalled the app or the token is not a valid FCM token.
        $codes = collect($response->json('error.details', []))->pluck('errorCode');
        if ($response->status() === 404 || $codes->contains('UNREGISTERED')
            || ($codes->contains('INVALID_ARGUMENT') && str_contains((string) $response->json('error.message'), 'registration token'))) {
            return self::INVALID_TOKEN;
        }

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey($credentials));
        }

        Log::warning('FCM send failed', ['status' => $response->status(), 'error' => $response->json('error.message')]);

        return self::FAILED;
    }

    /** OAuth access token for the service account, cached for 50 minutes. */
    private function accessToken(array $credentials): string
    {
        return Cache::remember($this->cacheKey($credentials), now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $jwt = $this->jwt([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $credentials['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ], $credentials['private_key']);

            $response = Http::asForm()->timeout(10)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Could not get an FCM access token: '.$response->status());
            }

            return $response->json('access_token');
        });
    }

    /** A JWT signed with the service account's private key (RS256). */
    private function jwt(array $claims, string $privateKey): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode($claims);

        if (! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM token request.');
        }

        return $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }

    private function credentials(): array
    {
        $credentials = json_decode((string) file_get_contents($this->path()), true);

        if (! is_array($credentials) || ($credentials['type'] ?? null) !== 'service_account') {
            throw new RuntimeException('FIREBASE_CREDENTIALS is not a Firebase service-account key.');
        }

        return $credentials;
    }

    private function path(): string
    {
        $path = (string) config('services.fcm.credentials');

        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) ? $path : base_path($path);
    }

    private function cacheKey(array $credentials): string
    {
        return 'fcm:access-token:'.$credentials['client_email'];
    }
}
