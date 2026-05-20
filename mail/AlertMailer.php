<?php
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

class AlertMailer
{
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        // SOLUTION ANTI-DOUBLON : colonne alert_sent dans events
        // On vérifie alert_sent = 0 avant d'envoyer
        // Après envoi on met alert_sent = 1
        if ($event['alert_sent'] == 1) {
            return false;
        }

        try {
            // Générer le rapport PDF en fichier temporaire
            require_once __DIR__ . '/../pdf/report.php';
            $tempPdf = sys_get_temp_dir() . '/report_event_' . $event['id'] . '.pdf';
            generateReportPDF($pdo, $event['id'], 'F', $tempPdf);

            // Construire le corps de l'email
            $newCount = $event['registered_count'] ?? 0;
            $pct      = round(($newCount / $event['capacity']) * 100);

            $html = "
            <h2>⚠️ Alerte capacité — {$event['title']}</h2>
            <p>Votre événement a atteint <strong>{$pct}%</strong> de sa capacité.</p>
            <ul>
                <li>Inscrits : <strong>{$newCount}</strong> / {$event['capacity']}</li>
                <li>Places restantes : <strong>" . ($event['capacity'] - $newCount) . "</strong></li>
            </ul>
            <p>Le rapport complet est joint à cet email.</p>
            ";

            $mail = createMailer();
            $mail->addAddress($event['organizer_email']);
            $mail->Subject = '⚠️ Alerte capacité 80% — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html);

            if (file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_' . $event['id'] . '.pdf');
            }

            $mail->send();

            // Marquer alert_sent = 1
            $pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = ?')
                ->execute([$event['id']]);

            // Logger
            $pdo->prepare('INSERT INTO mail_logs (type, recipient, event_id) VALUES (?, ?, ?)')
                ->execute(['capacity_alert', $event['organizer_email'], $event['id']]);

            @unlink($tempPdf);
            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage());
            return false;
        }
    }
}