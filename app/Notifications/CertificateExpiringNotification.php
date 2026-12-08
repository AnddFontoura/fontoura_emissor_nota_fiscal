<?php

namespace App\Notifications;

use App\Models\Certificate;
use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CertificateExpiringNotification extends Notification
{
    use Queueable;

    public function __construct(public Company $company, public Certificate $certificate) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->certificate->daysToExpire();

        return (new MailMessage)
            ->subject("Certificado digital de {$this->company->displayName()} vence em {$days} dias")
            ->line("O certificado A1 \"{$this->certificate->subject_name}\" vence em {$this->certificate->valid_to->format('d/m/Y')}.")
            ->line('Sem um certificado válido, nenhuma NFS-e poderá ser emitida para esta empresa.')
            ->action('Enviar novo certificado', url('/certificates'));
    }
}
