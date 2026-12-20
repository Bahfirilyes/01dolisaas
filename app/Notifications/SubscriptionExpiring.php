<?php

namespace App\Notifications;

use App\Models\Instance;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rappel au client : l'abonnement de son instance (01Resto…) arrive à échéance. */
class SubscriptionExpiring extends Notification
{
    public function __construct(public Instance $instance, public int $daysLeft) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->instance;
        $date = $i->expires_at->format('d/m/Y');
        $when = match (true) {
            $this->daysLeft === 0 => "se termine aujourd'hui ({$date})",
            $this->daysLeft === 1 => "se termine demain ({$date})",
            default => "se termine dans {$this->daysLeft} jours, le {$date}",
        };
        $vendor = config('dolisaas.vendor_name');
        $product = $i->gammeName();
        $grace = (int) config('dolisaas.grace_days');

        $mail = (new MailMessage)
            ->subject("{$product} : votre abonnement {$when}")
            ->greeting("Bonjour {$i->owner_name},")
            ->line("L'abonnement {$product} de **{$i->name}** (formule {$i->planName()}, {$i->url()}) {$when}.")
            ->line(($grace ? "Après cette date et {$grace} jour(s) de tolérance" : 'Après cette date').", l'accès sera bloqué jusqu'au renouvellement. Vos données (factures, produits, clients) sont conservées.")
            ->line("Pour renouveler, contactez {$vendor} :");

        if ($wa = config('dolisaas.vendor_whatsapp')) {
            $text = "Bonjour, je souhaite renouveler l'abonnement {$product} de {$i->name} ({$i->slug}, échéance {$date}).";
            $mail->action('Renouveler sur WhatsApp', 'https://wa.me/'.$wa.'?text='.rawurlencode($text));
        } else {
            $mail->action("Contacter {$vendor}", config('dolisaas.vendor_url'));
        }

        return $mail->salutation("L'équipe {$vendor}");
    }
}
