<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Réglages de la plateforme stockés en base (table settings), modifiables dans l'admin.
 * Ils sont appliqués par-dessus config() au démarrage : le code lit toujours config('dolisaas.*') / config('mail.*').
 */
class Settings
{
    private const CACHE = 'platform.settings';

    /** Clés dont la valeur est chiffrée en base. */
    private const SECRET = ['mail_password'];

    public static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return DB::table('settings')->pluck('value', 'key')
                    ->map(fn ($v, $k) => self::decode($k, $v))->all();
            });
        } catch (Throwable) {
            return []; // base indisponible (installation, migration) : valeurs par défaut
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function put(array $values): void
    {
        $now = now();
        foreach ($values as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], [
                'value' => in_array($key, self::SECRET, true) && $value !== null ? Crypt::encryptString($value) : json_encode($value),
                'updated_at' => $now,
                'created_at' => $now,
            ]);
        }
        Cache::forget(self::CACHE);
        self::apply();
    }

    private static function decode(string $key, ?string $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (in_array($key, self::SECRET, true)) {
            try {
                return Crypt::decryptString($value);
            } catch (Throwable) {
                return null;
            }
        }

        return json_decode($value, true);
    }

    /** Applique les réglages enregistrés sur la configuration en cours. */
    public static function apply(): void
    {
        $s = self::all();
        if (! $s) {
            return;
        }

        foreach (['vendor_name', 'vendor_url', 'vendor_whatsapp', 'trial_days', 'trial_plan', 'expiring_days', 'reminder_days', 'grace_days'] as $k) {
            if (array_key_exists($k, $s)) {
                config(["dolisaas.$k" => $s[$k]]);
            }
        }

        foreach ($s['plans'] ?? [] as $plan => $values) {
            if (config()->has("dolisaas.plans.$plan")) {
                config(["dolisaas.plans.$plan" => array_merge(config("dolisaas.plans.$plan"), $values)]);
            }
        }

        if (($s['mail_mailer'] ?? null) === 'smtp') {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $s['mail_host'] ?? null,
                'mail.mailers.smtp.port' => (int) ($s['mail_port'] ?? 587),
                'mail.mailers.smtp.scheme' => $s['mail_scheme'] ?? null,
                'mail.mailers.smtp.username' => $s['mail_username'] ?? null,
                'mail.mailers.smtp.password' => $s['mail_password'] ?? null,
            ]);
        } elseif (($s['mail_mailer'] ?? null) === 'log') {
            config(['mail.default' => 'log']);
        }
        if (! empty($s['mail_from_address'])) {
            config(['mail.from.address' => $s['mail_from_address'], 'mail.from.name' => $s['mail_from_name'] ?: config('dolisaas.vendor_name')]);
        }
    }
}
