<?php
/**
 * Formulaire de contact Glao
 * Envoi par mail + honeypot anti-spam
 */

declare(strict_types=1);

$config = require __DIR__ . '/form-config.php';

function glao_redirect(string $path): never
{
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    if ($base === '/' || $base === '\\') {
        $base = '';
    }
    header('Location: ' . $base . $path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    glao_redirect('/');
}

// Honeypot
if (!empty($_POST['website'] ?? '')) {
    glao_redirect('/merci/');
}

$nom = trim((string) ($_POST['nom'] ?? ''));
$association = trim((string) ($_POST['association'] ?? ''));
$activite = trim((string) ($_POST['activite'] ?? ''));
$besoin = trim((string) ($_POST['besoin'] ?? ''));
$contact = trim((string) ($_POST['contact'] ?? ''));
$consentement = isset($_POST['consentement']);
$subject = trim((string) ($_POST['subject'] ?? 'Contact site Glao'));
$redirect = trim((string) ($_POST['redirect'] ?? '/merci'));
$message = trim((string) ($_POST['message'] ?? ''));
$rappel = trim((string) ($_POST['rappel'] ?? ''));
$offre = trim((string) ($_POST['offre'] ?? ''));
$dateCommande = trim((string) ($_POST['date_commande'] ?? ''));

if ($nom === '' || $contact === '' || !$consentement) {
    http_response_code(400);
    echo 'Merci de remplir les champs obligatoires et d\'accepter d\'être recontacté.';
    exit;
}

if (mb_strlen($nom) > 200 || mb_strlen($contact) > 200) {
    http_response_code(400);
    echo 'Données invalides.';
    exit;
}

$isRetractation = stripos($subject, 'étract') !== false || stripos($subject, 'Retract') !== false;

$lines = [
    'Nouveau message depuis le site Glao',
    '------------------------------------',
    'Nom : ' . $nom,
    'Contact : ' . $contact,
];

if ($association !== '') {
    $lines[] = 'Association : ' . $association;
}
if ($activite !== '') {
    $lines[] = 'Activité : ' . $activite;
}
if ($besoin !== '') {
    $lines[] = 'Besoin : ' . $besoin;
}
if ($offre !== '') {
    $lines[] = 'Offre : ' . $offre;
}
if ($dateCommande !== '') {
    $lines[] = 'Date de commande : ' . $dateCommande;
}
if ($rappel !== '') {
    $lines[] = 'Rappel : ' . $rappel;
}
if ($message !== '') {
    $lines[] = '';
    $lines[] = 'Message :';
    $lines[] = $message;
}

$lines[] = '';
$lines[] = 'IP : ' . ($_SERVER['REMOTE_ADDR'] ?? '');
$lines[] = 'Date : ' . date('Y-m-d H:i:s');

$body = implode("\n", $lines);

$to = $config['email'];
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $config['from_name'] . ' <' . $config['from_email'] . '>',
    'Reply-To: ' . $contact,
    'X-Mailer: Glao-Contact',
];

$ok = @mail($to, $encodedSubject, $body, implode("\r\n", $headers));

// Accusé de réception si l'expéditeur a fourni un e-mail
if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
    $ackSubject = $isRetractation
        ? '=?UTF-8?B?' . base64_encode('Confirmation de votre demande de rétractation') . '?='
        : '=?UTF-8?B?' . base64_encode('Bien reçu · Glao') . '?=';
    $ackBody = $isRetractation
        ? "Bonjour $nom,\n\nJ'ai bien reçu votre demande de rétractation. Je vous confirme la prise en compte sous 48 h.\n\n— François, Glao"
        : "Bonjour $nom,\n\nMerci pour votre message. Je vous réponds sous 24 h, souvent dans la journée.\n\n— François, Glao";
    $ackHeaders = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $config['from_name'] . ' <' . $config['from_email'] . '>',
        'X-Mailer: Glao-Contact',
    ];
    @mail($contact, $ackSubject, $ackBody, implode("\r\n", $ackHeaders));
}

if (!$ok) {
    http_response_code(500);
    echo 'L\'envoi a échoué. Écrivez-moi directement à ' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8');
    exit;
}

if ($redirect === '' || $redirect[0] !== '/') {
    $redirect = '/merci';
}

glao_redirect(rtrim($redirect, '/') . '/');
