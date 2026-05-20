<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — config/mailer.php                           ║
 * ║  Configuration PHPMailer                                    ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

// ── Constantes SMTP Gmail ─────────────────────────────────────────────────
define('SMTP_HOST',       'smtp.gmail.com');
define('SMTP_PORT',       587);
define('SMTP_USER',       'chaymaeelhafa@gmail.com');
define('SMTP_PASS',       'dkzd gvjh wjjg nkvt'); 
define('SMTP_FROM_NAME',  'EventHub Pro — ENSA Marrakech');
define('SMTP_ENCRYPTION', 'tls');

// ── Chargement PHPMailer via Composer ─────────────────────────────────────
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Crée et retourne une instance PHPMailer préconfigurée.
 */
function createMailer(): PHPMailer
{
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_ENCRYPTION;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
    $mail->isHTML(true);

    return $mail;
}

/**
 * Enregistre une erreur d'email en base de données.
 */
function logMailError(PDO $pdo, string $type, string $to, string $error): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, error_message, created_at)
             VALUES (:type, :to, :error, NOW())'
        );
        $stmt->execute([
            ':type'  => $type,
            ':to'    => $to,
            ':error' => $error,
        ]);
    } catch (PDOException $e) {
        error_log('[EventHub] logMailError DB failed: ' . $e->getMessage());
    }
}