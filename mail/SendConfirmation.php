<?php
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

class SendConfirmation
{
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token): bool
    {
        try {
            // Charger et personnaliser le template HTML
            $html = file_get_contents(__DIR__ . '/templates/confirmation.html');

            $unsubscribeLink = 'http://localhost/EventHub/unsubscribe.php?token=' . $token;
            $ticketLink      = 'http://localhost/EventHub/pdf/ticket.php?token=' . $token;

            $html = str_replace('{{PARTICIPANT_NAME}}',  htmlspecialchars($name),            $html);
            $html = str_replace('{{EVENT_TITLE}}',       htmlspecialchars($event['title']),   $html);
            $html = str_replace('{{EVENT_DATE}}',        date('d/m/Y à H:i', strtotime($event['event_date'])), $html);
            $html = str_replace('{{EVENT_LOCATION}}',    htmlspecialchars($event['location']), $html);
            $html = str_replace('{{UNSUBSCRIBE_LINK}}',  $unsubscribeLink,                   $html);
            $html = str_replace('{{TICKET_LINK}}',       $ticketLink,                        $html);
            $html = str_replace('{{YEAR}}',              date('Y'),                          $html);

            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Votre inscription — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html);
            $mail->send();

            // Logger le succès
            $pdo->prepare('INSERT INTO mail_logs (type, recipient, event_id) VALUES (?, ?, ?)')
                ->execute(['confirmation', $email, $event['id']]);

            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            logMailError($pdo, 'confirmation', $email, $e->getMessage());
            return false;
        }
    }
}