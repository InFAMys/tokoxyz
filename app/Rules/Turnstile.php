<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;

class Turnstile implements ValidationRule
{
    public function __construct(
        protected string $action = '',
        protected ?string $ip = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secret = (string) config('services.turnstile.secret_key');
        $hostnames = (array) config('services.turnstile.hostnames', []);

        if ($secret === '') {
            if (app()->environment('local', 'testing')) {
                return;
            }

            $fail('Verifikasi keamanan belum dikonfigurasi. Hubungi administrator.');

            return;
        }

        if (! is_string($value) || $value === '' || strlen($value) > 2048 || $hostnames === []) {
            $fail('Verifikasi keamanan gagal. Silakan muat ulang halaman.');

            return;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                    'secret' => $secret,
                    'response' => $value,
                    'remoteip' => $this->ip,
                ]));

            $result = $response->json();
        } catch (\Throwable) {
            $fail('Verifikasi keamanan gagal. Silakan coba lagi.');

            return;
        }

        $ok = ($result['success'] ?? false) === true
            && (($result['action'] ?? '') === $this->action)
            && in_array($result['hostname'] ?? '', $hostnames, true);

        if (! $ok) {
            $fail('Verifikasi keamanan gagal. Silakan muat ulang halaman.');
        }
    }
}
