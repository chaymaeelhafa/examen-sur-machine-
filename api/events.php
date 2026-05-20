<?php
/**
 * api/events.php - API de recherche d'événements
 */

require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Récupérer les paramètres (GET ou POST JSON)
$filters = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if ($input) {
        $filters = $input;
    } else {
        $filters = $_POST;
    }
} else {
    $filters = $_GET;
}

// Extraire les filtres
$keyword = $filters['keyword'] ?? '';
$category = $filters['category'] ?? '';
$hasPlaces = isset($filters['has_places']) ? (bool)$filters['has_places'] : false;
$tab = $filters['tab'] ?? 'all';

// Construction de la requête
$sql = "SELECT e.*, 
               (SELECT COUNT(*) FROM registrations WHERE event_id = e.id AND status = 'active') as registered_count
        FROM events e
        WHERE 1=1";

$params = [];

// Filtre mot-clé
if (!empty($keyword)) {
    $sql .= " AND (e.title LIKE ? OR e.description LIKE ?)";
    $params[] = "%$keyword%";
    $params[] = "%$keyword%";
}

// Filtre catégorie
if (!empty($category)) {
    $sql .= " AND e.category = ?";
    $params[] = $category;
}

// Filtre places disponibles
if ($hasPlaces) {
    $sql .= " AND (SELECT COUNT(*) FROM registrations WHERE event_id = e.id AND status = 'active') < e.capacity";
}

// Filtre par onglet (À venir / Complets)
if ($tab === 'upcoming') {
    $sql .= " AND e.event_date > NOW()";
} elseif ($tab === 'full') {
    $sql .= " AND (SELECT COUNT(*) FROM registrations WHERE event_id = e.id AND status = 'active') >= e.capacity";
}

$sql .= " ORDER BY e.event_date ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();

// Calcul des métriques supplémentaires
foreach ($events as &$e) {
    $e['fill_percentage'] = $e['capacity'] > 0 ? round(($e['registered_count'] / $e['capacity']) * 100) : 0;
    $e['available_places'] = $e['capacity'] - $e['registered_count'];
    $e['is_full'] = $e['available_places'] <= 0;
}

echo json_encode(['success' => true, 'data' => $events]);
?>
