<?php

namespace App\Console\Commands;

use App\Models\Instance;
use App\Notifications\SubscriptionExpiring;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/** Rappels d'échéance aux clients (J-7, J-3, J-1, jour J par défaut), sans doublon (instances.last_reminder). */
#[Signature('dolisaas:remind-expiring {--dry-run : Afficher sans envoyer} {--via=cron : Origine du lancement (cron, admin)}')]
#[Description("Envoie les rappels d'échéance d'abonnement aux clients Dolibarr")]
class RemindExpiring extends Command
{
    public function handle(): int
    {
        $stages = config('dolisaas.reminder_days', [7, 3, 1, 0]);
        $sent = 0;

        Instance::where('is_active', true)
            ->whereBetween('expires_at', [now()->toDateString(), now()->addDays(max($stages ?: [0]))->toDateString()])
            ->each(function (Instance $i) use ($stages, &$sent) {
                $days = $i->daysLeft();
                $key = $i->expires_at->toDateString().'|'.$days;
                if (! in_array($days, $stages, true) || $i->last_reminder === $key || ! $i->email) {
                    return;
                }

                $this->line(sprintf('%s → %s (J-%d, échéance %s)', $i->name, $i->email, $days, $i->expires_at->format('d/m/Y')));
                if (! $this->option('dry-run')) {
                    try {
                        Notification::route('mail', [$i->email => $i->owner_name])->notify(new SubscriptionExpiring($i, $days));
                    } catch (\Throwable $e) {
                        report($e);
                        $this->error('  échec : '.$e->getMessage());

                        return;
                    }
                    $i->forceFill(['last_reminder' => $key])->saveQuietly();
                }
                $sent++;
            });

        if (! $this->option('dry-run')) {
            Cache::forever('dolisaas.reminders.last_run', [
                'date' => now()->toDateString(), 'at' => now()->toDateTimeString(), 'sent' => $sent, 'via' => $this->option('via'),
            ]);
        }

        $this->info($sent ? "{$sent} rappel(s) ".($this->option('dry-run') ? 'à envoyer' : 'envoyé(s)').'.' : 'Aucun rappel à envoyer.');

        return self::SUCCESS;
    }
}
