<?php

namespace App\Models;

use App\Support\Gamme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Une instance Dolibarr d'un client (sa gamme, sa base, ses documents, son sous-domaine). */
class Instance extends Model
{
    protected $fillable = [
        'gamme', 'name', 'slug', 'owner_name', 'email', 'whatsapp', 'wilaya', 'admin_login',
        'db_name', 'db_user', 'db_password', 'plan', 'expires_at', 'is_active', 'last_reminder', 'provisioned_at',
    ];

    protected $hidden = ['db_password'];

    protected function casts(): array
    {
        return [
            'db_password' => 'encrypted',
            'expires_at' => 'date',
            'is_active' => 'boolean',
            'provisioned_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    /** API d'administration : une gamme ne voit que ses propres instances. */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where('id', $value)->where('gamme', Gamme::current())->first();
    }

    /** Instances de la gamme active (ou de celle indiquée). */
    public function scopeOfGamme(Builder $query, ?string $gamme = null): void
    {
        $query->where('gamme', $gamme ?? Gamme::current());
    }

    public function gammeName(): string
    {
        return config('dolisaas.gammes.'.$this->gamme.'.name', 'Dolibarr');
    }

    /* ---------- Adresse ---------- */

    public static function hostFor(string $slug): string
    {
        return $slug.'.'.config('dolisaas.base_domain');
    }

    public function host(): string
    {
        return self::hostFor($this->slug);
    }

    public function url(string $path = ''): string
    {
        $port = config('dolisaas.port');

        return config('dolisaas.scheme').'://'.$this->host().($port ? ':'.$port : '').'/'.ltrim($path, '/');
    }

    /** Sous-domaine libre et valide à partir du nom du client. */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::of(Str::ascii($name))->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->limit(30, '')->trim('-')->value() ?: 'client';
        if (in_array($base, config('dolisaas.reserved'), true)) {
            $base .= '-1';
        }
        $slug = $base;
        $i = 2;
        while (self::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 26, '').'-'.$i++;
        }

        return $slug;
    }

    /* ---------- Fichiers ---------- */

    public function dir(): string
    {
        return rtrim(config('dolisaas.instances_dir'), '/').'/'.$this->slug;
    }

    /* ---------- Formule et échéance ---------- */

    public function planConfig(): array
    {
        return config('dolisaas.plans.'.$this->plan) ?? config('dolisaas.plans.essentiel');
    }

    public function planName(): string
    {
        return $this->planConfig()['name'] ?? $this->plan;
    }

    public function daysLeft(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay(), false) : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(now()->startOfDay());
    }

    public function expiresSoon(): bool
    {
        $d = $this->daysLeft();

        return $d !== null && $d >= 0 && $d <= (int) config('dolisaas.expiring_days', 7);
    }

    /** Fin de la période de grâce : l'instance est bloquée après cette date. */
    public function blockedFrom(): ?Carbon
    {
        return $this->expires_at?->copy()->addDays((int) config('dolisaas.grace_days', 0) + 1);
    }
}
