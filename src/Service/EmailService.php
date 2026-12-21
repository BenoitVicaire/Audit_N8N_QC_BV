<?php


namespace App\Service;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use App\Entity\User;

class EmailService
{
    public function __construct(
        private readonly MailerInterface $mailer
    ) {}

    public function sendEmail(User $user): void
    {
        $email = new TemplatedEmail()
            ->from('webapp@adrar.local')
            ->to($user->getEmail())
            ->subject('Activation du compte')
            ->htmlTemplate('emails/activation.html.twig')
            ->context([
                'expediteur' => 'webapp@adrar.local',
                'destinataire' => $user,
            ]);
        try {

            $this->mailer->send($email);
        } catch (TransportExceptionInterface $t) {
            //traitement de l'exception
            echo $t->getMessage();
        }
    }
}