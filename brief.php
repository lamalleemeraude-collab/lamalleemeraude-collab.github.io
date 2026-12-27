<?php
/**
 * Réception du brief projet + fichiers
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

function balise_fail(string $message, int $code = 400): never
{
    http_response_code($code);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Erreur</title></head><body style="font-family:system-ui;padding:2rem;max-width:40rem;margin:auto;">';
    echo '<h1>Impossible d\'envoyer le brief</h1>';
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><a href="javascript:history.back()">Retour</a></p>';
    echo '</body></html>';
    exit;
}

function balise_safe_name(string $name): string
{
    $name = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $name) ?? 'fichier';
    $name = trim($name, '.-');
    return $name === '' ? 'fichier' : substr($name, 0, 80);
}

function balise_mime_ok(string $tmp, string $originalName): ?string
{
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    $map = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'image/svg+xml' => ['svg'],
        'application/pdf' => ['pdf'],
    ];
    if (!isset($map[$mime])) {
        return null;
    }
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $map[$mime], true)) {
        // Corriger l'extension selon le MIME réel
        $ext = $map[$mime][0];
    }
    return $ext;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    glao_redirect('/brief/');
}

if (!empty($_POST['website'] ?? '')) {
    glao_redirect('/brief-envoye/');
}

$nom = trim((string) ($_POST['nom'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$telephone = trim((string) ($_POST['telephone'] ?? ''));

if ($nom === '' || $email === '' || $telephone === '') {
    balise_fail('Merci de renseigner au minimum votre nom, e-mail et téléphone.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    balise_fail('L\'adresse e-mail semble incorrecte.');
}

$uploadRoot = __DIR__ . '/uploads';
if (!is_dir($uploadRoot) && !mkdir($uploadRoot, 0750, true) && !is_dir($uploadRoot)) {
    balise_fail('Impossible de créer le dossier uploads. Vérifiez les droits serveur.', 500);
}

$id = bin2hex(random_bytes(4));
$folderName = 'brief-' . date('Ymd-His') . '-' . $id;
$folder = $uploadRoot . '/' . $folderName;

if (!mkdir($folder, 0750, true) && !is_dir($folder)) {
    balise_fail('Impossible de créer le dossier du brief.', 500);
}

// Protéger ce dossier
file_put_contents($folder . '/.htaccess', "Require all denied\nDeny from all\n");

$fields = [
    'nom', 'activite', 'telephone', 'email', 'ville', 'offre',
    'description', 'clients', 'distinction', 'horaires', 'adresse',
    'liens', 'textes', 'references', 'couleurs', 'ambiances',
    'logo_existant', 'nom_logement', 'capacite', 'heure_arrivee',
    'heure_depart', 'mode_arrivee', 'wifi', 'bonnes_adresses',
    'langues_guide', 'creneau', 'acceptation_json',
];

$briefLines = ['Brief Glao', 'Dossier : ' . $folderName, str_repeat('-', 40)];
foreach ($fields as $field) {
    $val = trim((string) ($_POST[$field] ?? ''));
    if ($val !== '') {
        $briefLines[] = strtoupper($field) . ' :';
        $briefLines[] = $val;
        $briefLines[] = '';
    }
}
file_put_contents($folder . '/brief.txt', implode("\n", $briefLines));

$savedFiles = [];
$totalSize = 0;

if (!empty($_FILES['fichiers'])) {
    $names = $_FILES['fichiers']['name'] ?? [];
    $tmps = $_FILES['fichiers']['tmp_name'] ?? [];
    $errors = $_FILES['fichiers']['error'] ?? [];
    $sizes = $_FILES['fichiers']['size'] ?? [];

    if (!is_array($names)) {
        $names = [$names];
        $tmps = [$tmps];
        $errors = [$errors];
        $sizes = [$sizes];
    }

    if (count($names) > (int) $config['max_files']) {
        balise_fail('Maximum ' . $config['max_files'] . ' fichiers.');
    }

    foreach ($names as $i => $originalName) {
        if ((int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ((int) ($errors[$i] ?? 0) !== UPLOAD_ERR_OK) {
            balise_fail('Erreur lors du téléversement de « ' . $originalName . ' ».');
        }
        $size = (int) ($sizes[$i] ?? 0);
        if ($size > (int) $config['max_file_bytes']) {
            balise_fail('Le fichier « ' . $originalName . ' » dépasse 10 Mo.');
        }
        $totalSize += $size;
        if ($totalSize > (int) $config['max_total_bytes']) {
            balise_fail('La taille totale des fichiers dépasse la limite autorisée.');
        }
        $tmp = (string) ($tmps[$i] ?? '');
        if (!is_uploaded_file($tmp)) {
            balise_fail('Fichier invalide.');
        }
        $ext = balise_mime_ok($tmp, (string) $originalName);
        if ($ext === null) {
            balise_fail('Type de fichier non autorisé : « ' . $originalName . ' ». Formats acceptés : jpg, png, webp, svg, pdf.');
        }
        $base = balise_safe_name(pathinfo((string) $originalName, PATHINFO_FILENAME));
        $destName = sprintf('%02d-%s.%s', $i + 1, $base, $ext);
        $dest = $folder . '/' . $destName;
        if (!move_uploaded_file($tmp, $dest)) {
            balise_fail('Impossible d\'enregistrer « ' . $originalName . ' ».', 500);
        }
        $savedFiles[] = $destName . ' (' . round($size / 1024) . ' Ko)';
    }
}

$mailBody = implode("\n", $briefLines) . "\n\nFichiers :\n";
$mailBody .= $savedFiles === [] ? "(aucun)\n" : implode("\n", $savedFiles) . "\n";
$mailBody .= "\nDossier serveur : uploads/" . $folderName . "\n";

$to = $config['email'];
$subject = '=?UTF-8?B?' . base64_encode('Brief projet : ' . $nom) . '?=';
$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $config['from_name'] . ' <' . $config['from_email'] . '>',
    'Reply-To: ' . $email,
    'X-Mailer: Coef119-Brief',
];

$ok = @mail($to, $subject, $mailBody, implode("\r\n", $headers));

$ackSubject = '=?UTF-8?B?' . base64_encode('Brief bien reçu · Glao') . '?=';
$ackBody = "Bonjour $nom,\n\nVotre brief est bien arrivé. Je vous appelle sous 48 h.\n\n— François, Glao";
$ackHeaders = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $config['from_name'] . ' <' . $config['from_email'] . '>',
    'X-Mailer: Coef119-Brief',
];
@mail($email, $ackSubject, $ackBody, implode("\r\n", $ackHeaders));

if (!$ok) {
    balise_fail('L\'e-mail n\'a pas pu être envoyé, mais vos fichiers ont été enregistrés. Contactez ' . $to, 500);
}

glao_redirect('/brief-envoye/');
