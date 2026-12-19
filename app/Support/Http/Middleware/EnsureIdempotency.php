<?php

namespace App\Support\Http\Middleware;

use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Idempotency\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantees a money-moving request is executed at most once per Idempotency-Key.
 *
 *  - Same key + same payload  → the stored response is replayed (header Idempotent-Replayed: true).
 *  - Same key + other payload → 422 idempotency_key_reused.
 *  - Same key still running   → 409 idempotency_request_in_progress.
 *
 * Keys are scoped per user, so two users can never collide. 5xx responses are not stored,
 * letting the client retry safely after a server failure.
 *
 * `idempotent` requires the header; `idempotent:optional` uses it only when it is sent.
 */
class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $key = trim((string) $request->header(self::HEADER));

        if ($key === '' && $mode === 'optional') {
            return $next($request);
        }

        if ($key === '' || strlen($key) > 255) {
            throw ApiException::forField(ErrorCode::IdempotencyKeyRequired, self::HEADER);
        }

        $userId = $request->user()?->getAuthIdentifier();
        $hash = $this->fingerprint($request);
        $lock = Cache::lock('idempotency:'.($userId ?? 'guest').':'.sha1($key), 60);

        if (! $lock->get()) {
            throw ApiException::of(ErrorCode::IdempotencyRequestInProgress);
        }

        try {
            $stored = IdempotencyKey::query()
                ->where('user_id', $userId)
                ->where('key', $key)
                ->first();

            if ($stored !== null) {
                if (! hash_equals($stored->request_hash, $hash)) {
                    throw ApiException::forField(ErrorCode::IdempotencyKeyReused, self::HEADER);
                }

                return response($stored->response_body, $stored->status_code, [
                    'Content-Type' => 'application/json',
                    'Idempotent-Replayed' => 'true',
                ]);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                IdempotencyKey::create([
                    'user_id' => $userId,
                    'key' => $key,
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'request_hash' => $hash,
                    'status_code' => $response->getStatusCode(),
                    'response_body' => (string) $response->getContent(),
                ]);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function fingerprint(Request $request): string
    {
        $payload = $request->all();
        $this->ksortRecursive($payload);

        return hash('sha256', $request->method().'|'.$request->path().'|'.json_encode($payload));
    }

    private function ksortRecursive(array &$data): void
    {
        ksort($data);
        foreach ($data as &$value) {
            if (is_array($value)) {
                $this->ksortRecursive($value);
            }
        }
    }
}
