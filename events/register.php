<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/register.php — COMPLÉTÉ              ║
 * ║  Parties 2.1 + 2.2                                          ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$data    = json_decode(file_get_contents('php://input'), true);
$eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
$name    = isset($data['name'])     ? trim($data['name'])     : '';
$email   = isset($data['email'])    ? trim($data['email'])    : '';

if (!$eventId || !$name || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données manquantes ou invalides.']);
    exit;
}

try {
    $pdo = getDB();

    // Récupérer l'événement
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Événement introuvable.']);
        exit;
    }

    // Vérifier capacité
    if ($event['registered_count'] >= $event['capacity']) {
        echo json_encode(['success' => false, 'error' => 'Événement complet.', 'full' => true]);
        exit;
    }

    // Vérifier doublon
    $stmt = $pdo->prepare(
        'SELECT id FROM registrations WHERE event_id = :eid AND email = :email'
    );
    $stmt->execute([':eid' => $eventId, ':email' => $email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Vous êtes déjà inscrit(e) à cet événement.']);
        exit;
    }

    // ✅ TODO 2.1 — Insérer l'inscription avec token unique
    $token = bin2hex(random_bytes(32));

    $stmt = $pdo->prepare(
        'INSERT INTO registrations (event_id, name, email, token, registered_at)
         VALUES (:event_id, :name, :email, :token, NOW())'
    );
    $stmt->execute([
        ':event_id' => $eventId,
        ':name'     => $name,
        ':email'    => $email,
        ':token'    => $token,
    ]);
    $registrationId = (int) $pdo->lastInsertId();

    // ✅ TODO 2.1 — Envoyer email de confirmation
    $alertSent = false;
    try {
        SendConfirmation::send($pdo, $event, $name, $email, $token);
    } catch (Exception $e) {
        logMailError($pdo, 'confirmation', $email, $e->getMessage());
    }

    // ✅ TODO 2.2 — Détecter seuil 80% et envoyer alerte organisateur
    // SOLUTION ANTI-DOUBLON : colonne alert_sent dans events
    // → On vérifie alert_sent = 0 avant d'envoyer
    // → On met alert_sent = 1 après envoi
    // → Ainsi l'email n'est envoyé qu'une seule fois par événement
    $newCount = $event['registered_count'] + 1;
    $pct      = ($newCount / $event['capacity']) * 100;

    if ($pct >= 80 && $event['alert_sent'] == 0) {
        try {
            // Générer le PDF rapport
            $pdfPath = __DIR__ . '/../pdf/samples/report_' . $eventId . '.pdf';
            AlertMailer::sendCapacityAlert($pdo, $event, $pdfPath);

            // Marquer alert_sent = 1 pour éviter les doublons
            $pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id')
                ->execute([':id' => $eventId]);

            $alertSent = true;
        } catch (Exception $e) {
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage());
        }
    }

    // Calculer si complet après cette inscription
    $isFull = ($newCount >= $event['capacity']);

    // ✅ Réponse JSON complète
    echo json_encode([
        'success'         => true,
        'registration_id' => $registrationId,
        'token'           => $token,
        'capacity_pct'    => round($pct),
        'is_full'         => $isFull,
        'alert_sent'      => $alertSent,
        'new_count'       => $newCount,
    ]);

} catch (PDOException $e) {
    error_log('[EventHub] register.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}