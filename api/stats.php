<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

try {
    $pdo = getDB();

    // Summary — total inscrits, nouveaux 24h, taux moyen, alertes
    $summary = $pdo->query("
        SELECT 
            COUNT(DISTINCT e.id)                          AS total_events,
            COALESCE(SUM(reg_counts.cnt), 0)              AS total_registered,
            COALESCE(SUM(reg_counts.new_24h), 0)          AS new_last_24h,
            COALESCE(ROUND(AVG(reg_counts.cnt / e.capacity * 100)), 0) AS avg_fill_pct,
            SUM(CASE WHEN reg_counts.cnt / e.capacity >= 0.8 THEN 1 ELSE 0 END) AS alert_count
        FROM events e
        LEFT JOIN (
            SELECT event_id,
                   COUNT(*) AS cnt,
                   SUM(CASE WHEN registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) AS new_24h
            FROM registrations
            GROUP BY event_id
        ) reg_counts ON reg_counts.event_id = e.id
    ")->fetch();

    // Top 3
    $top3 = $pdo->query("
        SELECT e.id, e.title, e.capacity,
               COUNT(r.id) AS registered,
               ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct
        FROM events e
        LEFT JOIN registrations r ON r.event_id = e.id
        GROUP BY e.id
        ORDER BY fill_pct DESC
        LIMIT 3
    ")->fetchAll();

    // Per event
    $perEvent = $pdo->query("
        SELECT e.id, e.title, e.capacity,
               COUNT(r.id) AS registered,
               ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct,
               (COUNT(r.id) >= e.capacity) AS is_full
        FROM events e
        LEFT JOIN registrations r ON r.event_id = e.id
        GROUP BY e.id
        ORDER BY e.event_date ASC
    ")->fetchAll();

    // Inscriptions par jour (7 derniers jours)
    $byDay = $pdo->query("
        SELECT DATE(registered_at) AS day, COUNT(*) AS count
        FROM registrations
        WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(registered_at)
        ORDER BY day ASC
    ")->fetchAll();

    echo json_encode([
        'success'               => true,
        'generated_at'          => date('Y-m-d H:i:s'),
        'summary'               => $summary,
        'top3'                  => $top3,
        'per_event'             => $perEvent,
        'registrations_by_day'  => $byDay,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
