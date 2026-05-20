<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/create.php                           ║
 * ║  Création d'un événement — CORRIGÉ Partie 1.2               ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données JSON invalides.']);
    exit;
}

// Validation des champs obligatoires
$required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
foreach ($required as $field) {
    if (empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Champ manquant : $field"]);
        exit;
    }
}

// Validation supplémentaire
if (!filter_var($data['organizer_email'], FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'Email organisateur invalide.']);
    exit;
}

if (!is_numeric($data['capacity']) || $data['capacity'] <= 0) {
    echo json_encode(['success' => false, 'error' => 'Capacité invalide.']);
    exit;
}

try {
    $pdo = getDB();
    
    // Convertir la date du format JS (2026-12-25T10:00) vers MySQL (2026-12-25 10:00:00)
    $dateMySQL = date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $data['date'])));
    
    // ✅ SUPPRIMÉ created_at car il n'existe pas dans votre table
    $sql = "INSERT INTO events 
                (title, description, event_date, location, capacity, category, organizer_email)
            VALUES 
                (:title, :description, :event_date, :location, :capacity, :category, :organizer_email)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':title'           => htmlspecialchars(trim($data['title'])),
        ':description'     => htmlspecialchars(trim($data['description'])),
        ':event_date'      => $dateMySQL,
        ':location'        => htmlspecialchars(trim($data['location'])),
        ':capacity'        => (int) $data['capacity'],
        ':category'        => $data['category'],
        ':organizer_email' => $data['organizer_email'],
    ]);

    $eventId = $pdo->lastInsertId();

    echo json_encode([
        'success'  => true,
        'event_id' => $eventId,
        'message'  => 'Événement créé avec succès.'
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur SQL: ' . $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>