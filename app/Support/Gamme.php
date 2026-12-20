<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Gamme active (01Resto, 01Superette…). Activer une gamme remplace dans config('dolisaas.*')
 * le modèle, les formules et les réglages enregistrés par ceux de la gamme : le reste du code lit
 * toujours config('dolisaas.template_db'), config('dolisaas.plans'), etc.
 */
class Gamme
{
    /** Configuration d'origine (avant toute gamme), pour pouvoir passer d'une gamme à l'autre. */
    private static ?array $base = null;

    private static ?array $mail = null;

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(config('dolisaas.gammes', []));
    }

    public static function exists(?string $key): bool
    {
        return $key !== null && in_array($key, self::keys(), true);
    }

    public static function current(): string
    {
        return (string) config('dolisaas.gamme');
    }

    public static function name(): string
    {
        return (string) config('dolisaas.gamme_name');
    }

    /** Bases modèles de toutes les gammes (jamais supprimées ni attribuées). */
    public static function templateDbs(): array
    {
        return array_values(array_map(fn ($g) => $g['template_db'], config('dolisaas.gammes', [])));
    }

    public static function use(string $key): void
    {
        self::$base ??= config('dolisaas');
        self::$mail ??= config('mail');
        $g = self::$base['gammes'][$key] ?? throw new InvalidArgumentException("Gamme inconnue : {$key}");

        config([
            'mail' => self::$mail,
            'dolisaas' => array_replace(self::$base, [
                'gamme' => $key,
                'gamme_name' => $g['name'],
                'gamme_desc' => $g['desc'] ?? '',
                'template_db' => $g['template_db'],
                'template_documents' => rtrim($g['template_dir'], '/').'/documents',
                'spare_dir' => rtrim($g['template_dir'], '/').'/spares',
                'source_dir' => $g['source_dir'] ?? null,
                'plans' => $g['plans'] ?? self::$base['plans'],
            ]),
        ]);

        Settings::apply($key);
    }
}
