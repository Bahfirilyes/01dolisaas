<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Instance;
use App\Services\InstanceManager;
use App\Support\Gamme;
use App\Support\Settings;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * API d'administration : réglages de la gamme active (identité, essai, formules, e-mails, rappels).
 * PUT accepte une mise à jour partielle : seules les clés envoyées sont modifiées.
 */
class SettingsController extends Controller
{
    private const PREFIX = 'dolisaas';
    private const COMMAND = 'dolisaas:remind-expiring';

    public function show()
    {
        $c = fn ($k) => config(self::PREFIX.'.'.$k);

        return [
            'values' => [
                'vendor_name' => $c('vendor_name'),
                'vendor_url' => $c('vendor_url'),
                'vendor_whatsapp' => $c('vendor_whatsapp'),
                'trial_days' => (int) $c('trial_days'),
                'trial_plan' => $c('trial_plan'),
                'expiring_days' => (int) $c('expiring_days'),
                'reminder_days' => $c('reminder_days'),
                'grace_days' => (int) $c('grace_days'),
                'plans' => $c('plans'),
            ],
            'mail' => [
                'mailer' => config('mail.default') === 'smtp' ? 'smtp' : 'log',
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'scheme' => config('mail.mailers.smtp.scheme'),
                'username' => config('mail.mailers.smtp.username'),
                'has_password' => filled(config('mail.mailers.smtp.password')),
                'from_address' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
            ],
            'last_run' => Cache::get(self::PREFIX.'.reminders.last_run.'.Gamme::current()),
        ];
    }

    public function update(Request $request, InstanceManager $manager)
    {
        $plans = array_keys(config(self::PREFIX.'.plans'));

        $data = $request->validate([
            'vendor_name' => ['sometimes', 'required', 'string', 'max:60'],
            'vendor_url' => ['sometimes', 'nullable', 'url', 'max:190'],
            'vendor_whatsapp' => ['sometimes', 'nullable', 'string', 'max:20'],
            'trial_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:365'],
            'trial_plan' => ['sometimes', 'required', Rule::in($plans)],
            'expiring_days' => ['sometimes', 'required', 'integer', 'min:1', 'max:60'],
            'reminder_days' => ['sometimes', 'nullable', 'array'],
            'reminder_days.*' => ['integer', 'min:0', 'max:60'],
            'grace_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:30'],
            'plans' => ['sometimes', 'array'],
            'plans.*.name' => ['required', 'string', 'max:40'],
            'plans.*.tagline' => ['nullable', 'string', 'max:120'],
            'plans.*.max_users' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'mail_mailer' => ['sometimes', 'required', Rule::in(['log', 'smtp'])],
            'mail_host' => ['nullable', 'required_if:mail_mailer,smtp', 'string', 'max:190'],
            'mail_port' => ['nullable', 'required_if:mail_mailer,smtp', 'integer', 'min:1', 'max:65535'],
            'mail_scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:190'],
            'mail_password_clear' => ['sometimes', 'boolean'],
            'mail_from_address' => ['nullable', 'required_if:mail_mailer,smtp', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:80'],
        ], [
            'mail_host.required_if' => 'Indiquez le serveur SMTP.',
            'mail_port.required_if' => 'Indiquez le port SMTP.',
            'mail_from_address.required_if' => "Indiquez l'adresse d'expédition.",
        ], ['vendor_name' => 'nom', 'trial_days' => "durée d'essai", 'expiring_days' => 'délai « à renouveler »', 'grace_days' => 'jours après l\'échéance']);

        $values = [];
        foreach (['vendor_name', 'vendor_url', 'trial_plan'] as $k) {
            if (array_key_exists($k, $data)) {
                $values[$k] = $data[$k];
            }
        }
        foreach (['trial_days', 'expiring_days', 'grace_days'] as $k) {
            if (array_key_exists($k, $data)) {
                $values[$k] = (int) $data[$k];
            }
        }
        if (array_key_exists('vendor_whatsapp', $data)) {
            $values['vendor_whatsapp'] = WhatsApp::normalize($data['vendor_whatsapp']);
        }
        if (array_key_exists('reminder_days', $data)) {
            $values['reminder_days'] = collect($data['reminder_days'] ?? [])->map(fn ($d) => (int) $d)->unique()->sortDesc()->values()->all();
        }

        if (array_key_exists('plans', $data)) {
            foreach ($plans as $p) {
                if (! isset($data['plans'][$p])) {
                    continue;
                }
                $in = $data['plans'][$p];
                $values['plans'][$p] = [
                    'name' => $in['name'],
                    'tagline' => $in['tagline'] ?? '',
                    'max_users' => isset($in['max_users']) ? (int) $in['max_users'] : null,
                    'modules_admin' => (bool) ($request->input("plans.$p.modules_admin") ?? false),
                ];
            }
            // les formules non envoyées gardent leurs valeurs enregistrées
            $values['plans'] = array_merge(Settings::get('plans', []), $values['plans'] ?? []);
        }

        if (array_key_exists('mail_mailer', $data)) {
            foreach (['mail_mailer', 'mail_host', 'mail_port', 'mail_scheme', 'mail_username', 'mail_from_address', 'mail_from_name'] as $k) {
                $values[$k] = $data[$k] ?? null;
            }
            // mot de passe SMTP : vide = inchangé
            if (filled($data['mail_password'] ?? null)) {
                $values['mail_password'] = $data['mail_password'];
            }
            if (! empty($data['mail_password_clear'])) {
                $values['mail_password'] = null;
            }
        }

        if ($values) {
            Settings::put($values);
        }

        // formules, délai de grâce ou contact modifiés : on met à jour l'abonnement lu par chaque instance
        if (array_intersect(array_keys($values), ['plans', 'grace_days', 'vendor_name', 'vendor_whatsapp'])) {
            Instance::ofGamme()->whereNotNull('provisioned_at')->each(fn (Instance $i) => $manager->writeStatus($i));
        }

        return ['message' => 'Réglages enregistrés.', 'settings' => $this->show()];
    }

    public function testMail(Request $request)
    {
        $to = $request->validate(['to' => ['required', 'email']])['to'];
        $name = config(self::PREFIX.'.vendor_name');
        $product = Gamme::name();

        try {
            Mail::raw("Ceci est un e-mail de test envoyé par le service {$product} de {$name}.\n\nSi vous le recevez, les rappels d'échéance fonctionneront.", function ($m) use ($to, $name) {
                $m->to($to)->subject("{$product} {$name} : e-mail de test");
            });
        } catch (Throwable $e) {
            return response()->json(['message' => "Échec de l'envoi : ".$e->getMessage()], 422);
        }

        return ['message' => config('mail.default') === 'smtp'
            ? "E-mail de test envoyé à {$to}. Vérifiez la boîte de réception (et les spams)."
            : "Mode « Journal » : l'e-mail n'est pas envoyé, il est écrit dans le journal. Choisissez SMTP pour un envoi réel."];
    }

    public function runReminders()
    {
        $gamme = Gamme::current();
        Artisan::call(self::COMMAND, ['--via' => 'admin', '--gamme' => $gamme]);
        Gamme::use($gamme);
        $run = Cache::get(self::PREFIX.'.reminders.last_run.'.$gamme);

        return [
            'message' => ($run['sent'] ?? 0) ? "{$run['sent']} rappel(s) envoyé(s)." : 'Aucun rappel à envoyer aujourd\'hui (déjà envoyés ou aucune échéance concernée).',
            'last_run' => $run,
        ];
    }
}
