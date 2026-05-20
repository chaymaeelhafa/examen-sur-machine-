<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/report.php                              ║
 * ║  Rapport de gestion multi-pages pour l'organisateur         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 3.2
 *
 * Mon choix : TCPDF (même bibliothèque que ticket.php)
 * Justification : TCPDF permet de dessiner des graphiques en barres
 * avec des primitives vectorielles (Rect, Line) ce qui est parfait
 * pour le défi technique demandé.
 */

require_once __DIR__ . '/../config/db.php';

// Chargement automatique avec Composer
require_once __DIR__ . '/../vendor/autoload.php';

use TCPDF;

/**
 * Génère le rapport PDF complet pour un événement.
 */
function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    // Récupérer l'événement
    $stmt = $pdo->prepare(
        'SELECT e.*,
                COUNT(r.id)                            AS registered_count,
                (e.capacity - COUNT(r.id))             AS available_places,
                ROUND(COUNT(r.id)/e.capacity * 100)    AS fill_pct
         FROM   events e
         LEFT JOIN registrations r ON r.event_id = e.id AND r.status = "active"
         WHERE  e.id = :id
         GROUP  BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        die('Événement introuvable.');
    }

    // Récupérer la liste des inscrits
    $stmt = $pdo->prepare(
        'SELECT id, participant_name as name, participant_email as email, registered_at
         FROM   registrations
         WHERE  event_id = :id AND status = "active"
         ORDER  BY name ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    // Récupérer les stats par jour — 7 derniers jours
    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day,
                COUNT(*)            AS count
         FROM   registrations
         WHERE  event_id    = :id
           AND  status = "active"
           AND  registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP  BY DATE(registered_at)
         ORDER  BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $statsByDay = $stmt->fetchAll();

    // Remplir les jours manquants avec 0
    $last7Days = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $last7Days[$date] = 0;
    }
    foreach ($statsByDay as $stat) {
        $last7Days[$stat['day']] = $stat['count'];
    }
    
    // Convertir en tableau ordonné
    $chartData = [];
    foreach ($last7Days as $day => $count) {
        $chartData[] = ['day' => $day, 'count' => $count];
    }

    // Création du PDF en portrait (A4)
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Rapport - ' . $event['title']);
    $pdf->SetMargins(15, 20, 15);
    $pdf->SetAutoPageBreak(true, 25);
    
    // En-tête personnalisé
    $pdf->setHeaderCallback(function($pdf) use ($event) {
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->SetTextColor(37, 99, 235);
        $pdf->Cell(0, 8, 'EventHub Pro', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 8, 'Rapport organisateur', 0, 0, 'R');
        $pdf->Ln(6);
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(15, 31, 61);
        $pdf->Cell(0, 8, $event['title'], 0, 1, 'L');
        $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
        $pdf->Ln(4);
    });
    
    // Pied de page personnalisé
    $pdf->setFooterCallback(function($pdf) {
        $pdf->SetY(-15);
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(0, 6, 'Généré le ' . date('d/m/Y à H:i'), 0, 0, 'L');
        $pdf->Cell(0, 6, 'Page ' . $pdf->getAliasNumPage() . ' / ' . $pdf->getAliasNbPages(), 0, 0, 'R');
    });

    // ============================================
    // PAGE 1 : Résumé exécutif
    // ============================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Résumé exécutif', 0, 1, 'L');
    $pdf->Ln(4);
    
    // Carte d'informations
    $pdf->SetFillColor(248, 250, 252);
    $pdf->Rect(15, $pdf->GetY(), 180, 70, 'F');
    
    $startY = $pdf->GetY() + 8;
    $pdf->SetY($startY);
    
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(45, 8, '📅 Date :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 8, date('d/m/Y à H:i', strtotime($event['event_date'])), 0, 1, 'L');
    
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(45, 8, '📍 Lieu :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 8, $event['location'], 0, 1, 'L');
    
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(45, 8, '📧 Organisateur :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 8, $event['organizer_email'], 0, 1, 'L');
    
    $pdf->Ln(5);
    
    // Statistiques en 3 colonnes
    $colWidth = 56;
    $colors = [
        ['bg' => [219, 234, 254], 'text' => [37, 99, 235]],
        ['bg' => [254, 243, 199], 'text' => [234, 88, 12]],
        ['bg' => [220, 252, 231], 'text' => [22, 163, 74]]
    ];
    
    $stats = [
        ['label' => '📊 Capacité', 'value' => $event['capacity']],
        ['label' => '✅ Inscrits', 'value' => $event['registered_count']],
        ['label' => '📉 Places dispo', 'value' => $event['available_places']]
    ];
    
    for ($i = 0; $i < 3; $i++) {
        $pdf->SetFillColor($colors[$i]['bg'][0], $colors[$i]['bg'][1], $colors[$i]['bg'][2]);
        $pdf->Rect(15 + ($i * $colWidth) + ($i * 6), $pdf->GetY(), $colWidth, 35, 'F');
        
        $pdf->SetY($pdf->GetY() + 8);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor($colors[$i]['text'][0], $colors[$i]['text'][1], $colors[$i]['text'][2]);
        $pdf->SetXY(15 + ($i * $colWidth) + ($i * 6) + 10, $pdf->GetY());
        $pdf->Cell(0, 6, $stats[$i]['label'], 0, 0, 'C');
        
        $pdf->SetFont('helvetica', 'B', 20);
        $pdf->SetXY(15 + ($i * $colWidth) + ($i * 6) + 10, $pdf->GetY() + 6);
        $pdf->Cell(0, 10, $stats[$i]['value'], 0, 0, 'C');
        
        $pdf->SetY($startY + 48);
    }
    
    $pdf->SetY($startY + 58);
    
    // Taux de remplissage avec barre de progression
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(0, 8, '📈 Taux de remplissage : ' . $event['fill_pct'] . '%', 0, 1, 'L');
    
    $barWidth = 140;
    $fillWidth = ($event['fill_pct'] / 100) * $barWidth;
    $pdf->SetFillColor(226, 232, 240);
    $pdf->Rect(15, $pdf->GetY(), $barWidth, 8, 'F');
    
    $barColor = $event['fill_pct'] >= 80 ? [245, 158, 11] : ($event['fill_pct'] >= 100 ? [220, 38, 38] : [37, 99, 235]);
    $pdf->SetFillColor($barColor[0], $barColor[1], $barColor[2]);
    $pdf->Rect(15, $pdf->GetY(), $fillWidth, 8, 'F');
    
    $pdf->SetY($pdf->GetY() + 15);
    
    // ============================================
    // PAGE 2 : Liste des inscrits
    // ============================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Liste des inscrits', 0, 1, 'L');
    $pdf->Ln(5);
    
    // En-tête du tableau
    $pdf->SetFillColor(37, 99, 235);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell(15, 10, 'N°', 1, 0, 'C', true);
    $pdf->Cell(70, 10, 'Nom', 1, 0, 'C', true);
    $pdf->Cell(60, 10, 'Email', 1, 0, 'C', true);
    $pdf->Cell(35, 10, 'Date inscription', 1, 1, 'C', true);
    
    // Contenu du tableau
    $pdf->SetFillColor(248, 250, 252);
    $pdf->SetTextColor(30, 41, 59);
    $pdf->SetFont('helvetica', '', 9);
    $fill = false;
    
    $rowCount = 0;
    foreach ($registrations as $reg) {
        $rowCount++;
        // Vérifier si besoin de nouvelle page (max 25 lignes par page)
        if ($rowCount > 1 && ($rowCount - 1) % 25 == 0) {
            $pdf->AddPage();
            // Réafficher l'en-tête
            $pdf->SetFillColor(37, 99, 235);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->Cell(15, 10, 'N°', 1, 0, 'C', true);
            $pdf->Cell(70, 10, 'Nom', 1, 0, 'C', true);
            $pdf->Cell(60, 10, 'Email', 1, 0, 'C', true);
            $pdf->Cell(35, 10, 'Date inscription', 1, 1, 'C', true);
            $pdf->SetFillColor(248, 250, 252);
            $pdf->SetTextColor(30, 41, 59);
            $pdf->SetFont('helvetica', '', 9);
            $fill = false;
        }
        
        $pdf->Cell(15, 8, $rowCount, 1, 0, 'C', $fill);
        $pdf->Cell(70, 8, substr($reg['name'], 0, 30), 1, 0, 'L', $fill);
        $pdf->Cell(60, 8, substr($reg['email'], 0, 25), 1, 0, 'L', $fill);
        $pdf->Cell(35, 8, date('d/m/Y', strtotime($reg['registered_at'])), 1, 1, 'C', $fill);
        $fill = !$fill;
    }
    
    if (count($registrations) == 0) {
        $pdf->Cell(180, 10, 'Aucun inscrit pour le moment', 1, 1, 'C');
    }
    
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'I', 9);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Total : ' . count($registrations) . ' participant(s)', 0, 1, 'R');
    
    // ============================================
    // PAGE 3 : Graphique en barres (DÉFI TECHNIQUE)
    // ============================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Évolution des inscriptions', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Inscriptions par jour (7 derniers jours)', 0, 1, 'L');
    $pdf->Ln(10);
    
    if (count($chartData) > 0 && max(array_column($chartData, 'count')) > 0) {
        $maxCount = max(array_column($chartData, 'count'));
        $barWidth = 20;      // mm
        $chartH = 70;        // mm
        $originX = 25;       // marge gauche
        $originY = $pdf->GetY() + $chartH + 20; // Y du bas du graphique
        
        // Axes
        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetLineWidth(0.3);
        // Axe X
        $pdf->Line($originX - 5, $originY, $originX + (count($chartData) * ($barWidth + 5)), $originY);
        // Axe Y
        $pdf->Line($originX - 5, $originY - $chartH, $originX - 5, $originY + 5);
        
        // Graduations axe Y
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(100, 116, 139);
        for ($i = 0; $i <= 4; $i++) {
            $yValue = round($maxCount * $i / 4);
            $yPos = $originY - ($i / 4) * $chartH;
            $pdf->Line($originX - 8, $yPos, $originX - 2, $yPos);
            $pdf->SetXY($originX - 22, $yPos - 2);
            $pdf->Cell(15, 4, $yValue, 0, 0, 'R');
        }
        
        // Barres
        foreach ($chartData as $i => $data) {
            $barHeight = ($data['count'] / $maxCount) * $chartH;
            $x = $originX + $i * ($barWidth + 5);
            $y = $originY - $barHeight;
            
            if ($barHeight > 0) {
                $pdf->SetFillColor(37, 99, 235);
                $pdf->Rect($x, $y, $barWidth, $barHeight, 'F');
            }
            
            // Valeur au-dessus de la barre
            if ($data['count'] > 0) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetTextColor(37, 99, 235);
                $pdf->SetXY($x, $y - 5);
                $pdf->Cell($barWidth, 4, $data['count'], 0, 0, 'C');
            }
            
            // Label du jour
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->SetXY($x, $originY + 3);
            $pdf->Cell($barWidth, 4, date('d/m', strtotime($data['day'])), 0, 0, 'C');
        }
        
        $pdf->SetY($originY + 20);
    } else {
        $pdf->SetFont('helvetica', 'I', 11);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(0, 20, '📊 Aucune inscription enregistrée sur les 7 derniers jours', 0, 1, 'C');
    }
    
    // ============================================
    // PAGE 4 : Recommandations
    // ============================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Recommandations', 0, 1, 'L');
    $pdf->Ln(5);
    
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(71, 85, 105);
    
    if ($event['fill_pct'] >= 80) {
        $pdf->MultiCell(0, 8, '⚠️ Votre événement a atteint ou dépassé 80% de sa capacité. Nous vous recommandons de :', 0, 1);
        $pdf->Cell(0, 6, '• Envisager d\'augmenter la capacité si possible', 0, 1);
        $pdf->Cell(0, 6, '• Préparer l\'accueil d\'un grand nombre de participants', 0, 1);
        $pdf->Cell(0, 6, '• Communiquer avec les inscrits pour confirmer leur présence', 0, 1);
    } elseif ($event['fill_pct'] >= 50) {
        $pdf->MultiCell(0, 8, '✅ Bonne dynamique d\'inscription. Continuez votre communication.', 0, 1);
    } else {
        $pdf->MultiCell(0, 8, '📢 Le taux de remplissage est encore faible. Pensez à :', 0, 1);
        $pdf->Cell(0, 6, '• Relancer votre base de contacts', 0, 1);
        $pdf->Cell(0, 6, '• Utiliser les réseaux sociaux pour promouvoir l\'événement', 0, 1);
        $pdf->Cell(0, 6, '• Proposer des offres de dernière minute', 0, 1);
    }
    
    $pdf->Ln(10);
    $pdf->SetFont('helvetica', 'I', 9);
    $pdf->SetTextColor(148, 163, 184);
    $pdf->MultiCell(0,
