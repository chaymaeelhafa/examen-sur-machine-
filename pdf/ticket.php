<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/ticket.php                              ║
 * ║  Génération du ticket PDF d'inscription                     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ COMPLET — Partie 3.1
 *
 * Mon choix : TCPDF
 * Justification : TCPDF permet de dessiner des formes vectorielles
 * (bandeaux, rectangles, lignes) et gère nativement les QR Codes
 * sans bibliothèque externe. Idéal pour le défi créatif.
 */

require_once __DIR__ . '/../config/db.php';

// Chargement automatique avec Composer
require_once __DIR__ . '/../vendor/autoload.php';

use TCPDF;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Génère le ticket PDF pour une inscription donnée.
 */
function generateTicketPDF(
    PDO    $pdo,
    int    $registrationId,
    string $token,
    string $output   = 'D',
    string $filePath = ''
) {
    // Récupérer les données de l'inscription
    $stmt = $pdo->prepare(
        'SELECT r.id,
                r.participant_name as name,
                r.participant_email as email,
                r.registered_at,
                e.title,
                e.event_date,
                e.location,
                e.category,
                e.capacity,
                COUNT(reg2.id) AS registered_count
         FROM   registrations r
         JOIN   events e         ON e.id = r.event_id
         LEFT JOIN registrations reg2 ON reg2.event_id = e.id AND reg2.status = "active"
         WHERE  r.id    = :rid
           AND  r.unsub_token = :token
         GROUP BY r.id'
    );
    $stmt->execute([':rid' => $registrationId, ':token' => $token]);
    $data = $stmt->fetch();

    if (!$data) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    // Couleurs par catégorie
    $categoryColors = [
        'tech'     => ['primary' => '#2563EB', 'light' => '#DBEAFE'],
        'design'   => ['primary' => '#7C3AED', 'light' => '#EDE9FE'],
        'business' => ['primary' => '#EA580C', 'light' => '#FEF3C7'],
        'science'  => ['primary' => '#16A34A', 'light' => '#DCFCE7'],
    ];
    $colors = $categoryColors[$data['category']] ?? ['primary' => '#0F1F3D', 'light' => '#F8FAFC'];

    // Conversion couleur hexadécimale en RGB pour TCPDF
    $hex = ltrim($colors['primary'], '#');
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));

    // Données du QR Code : eventId|registrationId|token
    $qrData = $data['id'] . '|' . $registrationId . '|' . $token;
    
    // Génération du QR Code en PNG temporaire avec chillerlan/php-qrcode
    $qrTempFile = sys_get_temp_dir() . '/qr_' . $registrationId . '_' . time() . '.png';
    
    try {
        $options = new QROptions([
            'version'    => 5,
            'outputType' => 'png',
            'eccLevel'   => 'M',
            'scale'      => 6,
            'imageBase64' => false,
        ]);
        $qrCode = new QRCode($options);
        $qrCode->render($qrData, $qrTempFile);
    } catch (Exception $e) {
        // Fallback : créer un fichier texte si QR Code échoue
        file_put_contents($qrTempFile, "QR_DATA:" . $qrData);
    }

    // Calcul du taux de remplissage
    $fillRate = round(($data['registered_count'] / $data['capacity']) * 100, 1);
    
    // Numéro d'inscription unique
    $ticketNumber = str_pad($registrationId, 6, '0', STR_PAD_LEFT);

    // Création du PDF en paysage (A5)
    $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8');
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Ticket — ' . $data['title']);
    $pdf->SetMargins(8, 8, 8);
    $pdf->SetAutoPageBreak(true, 8);
    $pdf->AddPage();

    // ============================================
    // BANDEAU SUPÉRIEUR (couleur catégorie)
    // ============================================
    $pdf->SetFillColor($r, $g, $b);
    $pdf->Rect(0, 0, 210, 12, 'F');
    
    // ============================================
    // LOGO (texte stylisé)
    // ============================================
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetXY(10, 14);
    $pdf->Cell(0, 8, 'EventHub Pro', 0, 0, 'L');
    
    // Numéro de ticket
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(200, 200, 200);
    $pdf->SetXY(140, 15);
    $pdf->Cell(0, 6, 'TICKET N° ' . $ticketNumber, 0, 0, 'R');
    
    // ============================================
    // TITRE DE L'ÉVÉNEMENT
    // ============================================
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(30, 41, 59);
    $pdf->SetXY(10, 32);
    $pdf->MultiCell(120, 10, $data['title'], 0, 'L');
    
    // ============================================
    // INFORMATIONS ÉVÉNEMENT (côté gauche)
    // ============================================
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(100, 116, 139);
    
    // Date
    $pdf->SetXY(10, 50);
    $pdf->Cell(15, 6, '📅', 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 6, date('d/m/Y à H:i', strtotime($data['event_date'])), 0, 1, 'L');
    
    // Lieu
    $pdf->SetXY(10, 58);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(15, 6, '📍', 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 6, $data['location'], 0, 1, 'L');
    
    // Catégorie
    $pdf->SetXY(10, 66);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(15, 6, '🏷️', 0, 0, 'L');
    $pdf->SetTextColor($r, $g, $b);
    $pdf->Cell(0, 6, ucfirst($data['category']), 0, 1, 'L');
    
    // ============================================
    // QR CODE (côté droit)
    // ============================================
    if (file_exists($qrTempFile)) {
        $pdf->Image($qrTempFile, 140, 35, 35, 35, 'PNG');
    }
    
    // Texte sous QR Code
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(148, 163, 184);
    $pdf->SetXY(135, 72);
    $pdf->Cell(45, 5, 'Scannez pour validation', 0, 0, 'C');
    
    // ============================================
    // INFORMATIONS PARTICIPANT
    // ============================================
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(30, 41, 59);
    $pdf->SetXY(10, 85);
    $pdf->Cell(0, 6, 'Participant', 0, 1, 'L');
    
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetXY(10, 93);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(35, 6, 'Nom :', 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 6, $data['name'], 0, 1, 'L');
    
    $pdf->SetXY(10, 101);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(35, 6, 'Email :', 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 6, $data['email'], 0, 1, 'L');
    
    $pdf->SetXY(10, 109);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(35, 6, 'Inscrit le :', 0, 0, 'L');
    $pdf->SetTextColor(30, 41, 59);
    $pdf->Cell(0, 6, date('d/m/Y à H:i', strtotime($data['registered_at'])), 0, 1, 'L');
    
    // ============================================
    // BANDEAU DE REMPLISSAGE (DÉFI CRÉATIF)
    // Barre de progression du taux de remplissage
    // ============================================
    $fillWidth = min(130, ($fillRate / 100) * 130);
    $pdf->SetXY(10, 122);
    $pdf->SetFillColor(226, 232, 240);
    $pdf->Rect(10, 122, 130, 6, 'F');
    
    $pdf->SetFillColor($r, $g, $b);
    $pdf->Rect(10, 122, $fillWidth, 6, 'F');
    
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor($r, $g, $b);
    $pdf->SetXY(145, 120);
    $pdf->Cell(0, 8, $fillRate . '% rempli', 0, 0, 'L');
    
    // ============================================
    // LIEN DE DÉSINSCRIPTION
    // ============================================
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->SetXY(10, 138);
    $unsubUrl = "http://localhost/events/unsubscribe.php?token=" . $token;
    $pdf->Cell(0, 5, 'Se désinscrire : ' . $unsubUrl, 0, 1, 'L');
    
    // ============================================
    // PIED DE PAGE
    // ============================================
    $pdf->SetY(148);
    $pdf->SetFont('helvetica', 'I', 6);
    $pdf->SetTextColor(148, 163, 184);
    $pdf->Cell(0, 5, 'EventHub Pro · Plateforme intelligente de gestion d\'événements', 0, 0, 'C');
    $pdf->SetY(153);
    $pdf->Cell(0, 5, 'Ce ticket vous donne accès à l\'événement. Présentez-le à l\'entrée.', 0, 0, 'C');

    // Nettoyage fichier temporaire
    if (file_exists($qrTempFile)) {
        unlink($qrTempFile);
    }

    // Sortie du PDF
    if ($output === 'F') {
        $pdf->Output($filePath, 'F');
        return $filePath;
    } elseif ($output === 'S') {
        return $pdf->Output('', 'S');
    } else {
        $pdf->Output('ticket_' . $ticketNumber . '.pdf', 'D');
        exit;
    }
}

// Point d'entrée GET (téléchargement direct)
if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    global $pdo;
    generateTicketPDF(
        $pdo,
        (int)$_GET['registration_id'],
        htmlspecialchars($_GET['token']),
        'D'
    );
}
?>
