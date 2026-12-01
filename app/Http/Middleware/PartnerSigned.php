<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use App\Services\Partner\PartnerSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class PartnerSigned
{
    public function handle(Request $request, Closure $next): Response
    {
        $kode = (string) $request->header('X-Partner-Key', '');
        $timestamp = (string) $request->header('X-Partner-Timestamp', '');
        $nonce = (string) $request->header('X-Partner-Nonce', '');
        $signature = (string) $request->header('X-Partner-Signature', '');

        if ($kode === '' || $timestamp === '' || $nonce === '' || $signature === '') {
            return response()->json(['success' => false, 'code' => 'partner_unknown', 'message' => 'Header signature partner tidak lengkap'], 401);
        }

        /** @var Partner|null $partner */
        $partner = Partner::where('kode', $kode)->first();

        if (! $partner || ! $partner->isAktif()) {
            return response()->json(['success' => false, 'code' => 'partner_unknown', 'message' => 'Partner tidak dikenal atau nonaktif'], 401);
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return response()->json(['success' => false, 'code' => 'timestamp_expired', 'message' => 'Timestamp kedaluwarsa'], 401);
        }

        $nonceKey = 'partner:nonce:'.$partner->id.':'.$nonce;
        if (! Cache::add($nonceKey, 1, 600)) {
            return response()->json(['success' => false, 'code' => 'nonce_reused', 'message' => 'Nonce sudah dipakai'], 409);
        }

        try {
            $secret = decrypt($partner->hmac_secret_enc);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'code' => 'signature_invalid', 'message' => 'Signature tidak valid'], 401);
        }

        $rawBody = $request->getContent() ?: '';
        $path = '/'.ltrim(parse_url($request->getRequestUri(), PHP_URL_PATH) ?? $request->path(), '/');
        $candidates = [$rawBody];
        if ($request->isMethodCacheable() === false && (count($request->allFiles()) > 0 || str_contains((string) $request->headers->get('Content-Type'), 'multipart'))) {
            $candidates[] = '';
            $normalized = $request->except(array_keys($request->allFiles()));
            ksort($normalized);
            $candidates[] = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $expected = null;
        foreach ($candidates as $candidate) {
            $expected = PartnerSignature::sign($request->getMethod(), $path, $candidate, $timestamp, $nonce, $secret);
            if (hash_equals($expected, strtolower($signature)) || hash_equals($expected, $signature)) {
                break;
            }
        }

        if ($expected === null || (! hash_equals($expected, strtolower($signature)) && ! hash_equals($expected, $signature))) {
            return response()->json(['success' => false, 'code' => 'signature_invalid', 'message' => 'Signature tidak valid'], 401);
        }

        if ($partner->allow_ip) {
            $allowed = (array) $partner->allow_ip;
            if (count($allowed) > 0 && ! $this->ipAllowed($request->ip(), $allowed)) {
                return response()->json(['success' => false, 'code' => 'ip_not_allowed', 'message' => 'IP tidak diizinkan'], 403);
            }
        }

        $rateKey = 'partner:rate:'.$partner->id;
        if (RateLimiter::tooManyAttempts($rateKey, 60)) {
            $retry = RateLimiter::availableIn($rateKey);

            return response()->json(['success' => false, 'code' => 'rate_limited', 'message' => 'Terlalu banyak request'], 429)
                ->header('Retry-After', (string) $retry);
        }
        RateLimiter::hit($rateKey, 60);

        if (in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && ! $partner->bolehKlaimLunas()) {
            if (! $request->is('api/partner/v1/ping') && ! $request->is('api/partner/v1/settlements*')) {
                if ($request->is('api/partner/v1/iklan*')) {
                    return response()->json(['success' => false, 'code' => 'declare_paid_disabled', 'message' => 'Partner belum diizinkan klaim lunas'], 403);
                }
            }
            if ($request->is('api/partner/v1/iklan*') || $request->is('api/partner/v1/settlements/*/bukti-bayar')) {
                // Bukti bayar tetap butuh izin klaim lunas agar hanya partner tepercaya yang menulis.
                if (! $partner->bolehKlaimLunas() && $request->is('api/partner/v1/iklan*')) {
                    return response()->json(['success' => false, 'code' => 'declare_paid_disabled', 'message' => 'Partner belum diizinkan klaim lunas'], 403);
                }
            }
        }

        $partner->forceFill(['last_used_at' => now()])->saveQuietly();

        $request->attributes->set('partner', $partner);

        return $next($request);
    }

    private function ipAllowed(?string $ip, array $allowed): bool
    {
        if (! $ip) {
            return false;
        }

        foreach ($allowed as $rule) {
            $rule = trim((string) $rule);
            if ($rule === '') {
                continue;
            }
            if ($rule === $ip) {
                return true;
            }
            if (str_contains($rule, '/')) {
                if ($this->ipInCidr($ip, $rule)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($subnet === null || $bits === null) {
            return false;
        }
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }
        $bits = (int) $bits;
        if ($bits < 0 || $bits > 32) {
            return false;
        }
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }
}
