<?php
// ============================================================
// envoi.php : traite le formulaire de contact du kit
// Ce fichier tourne sur le SERVEUR (hébergeur), jamais dans le navigateur.
// Il reçoit les champs, les vérifie, puis envoie un e-mail.
// ============================================================

// ---------- 1. RÉGLAGES : les seules lignes à modifier ----------
$destinataire = 'contact@exemple.fr';   // où arrivent les messages
$expediteur   = 'contact@exemple.fr';   // adresse de VOTRE domaine (sinon le mail part en spam)
$nom_du_site  = 'Café du coin';
$page_retour  = 'index.html';
$max_envois   = 3;                      // envois permis par visiteur...
$fenetre      = 600;                    // ...sur 600 secondes (10 minutes)

// ---------- 2. Ne jamais montrer les erreurs PHP aux visiteurs ----------
ini_set('display_errors', '0');

// Petite fonction pour renvoyer le visiteur sur le site avec le bon message
function retour($ok) {
    global $page_retour;
    $ancre = $ok ? '#envoi-ok' : '#envoi-erreur';
    header('Location: ' . $page_retour . $ancre, true, 303);
    exit;
}

// ---------- 3. On n'accepte que l'envoi du formulaire (POST) ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . $page_retour, true, 303);
    exit;
}

// ---------- 4. Anti-robot : le champ piège ----------
// Ce champ est caché aux humains. Un robot remplit tout, donc s'il est rempli,
// on fait semblant que tout va bien... mais on n'envoie rien.
if (!empty($_POST['site_web'])) {
    retour(true);
}

// ---------- 5. Anti-abus : 3 envois max en 10 minutes par visiteur ----------
$ip      = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
$fichier = sys_get_temp_dir() . '/kit_envois_' . hash('sha256', $ip); // IP jamais stockée en clair
$maintenant = time();
$envois = [];
if (is_file($fichier)) {
    foreach (explode(',', (string) file_get_contents($fichier)) as $t) {
        if ((int) $t > $maintenant - $fenetre) {
            $envois[] = (int) $t;
        }
    }
}
if (count($envois) >= $max_envois) {
    retour(false);
}

// ---------- 6. Récupérer et nettoyer les champs ----------
function champ($nom) {
    $valeur = $_POST[$nom] ?? '';
    return is_string($valeur) ? trim($valeur) : '';
}
// Pour ce qui va dans l'EN-TÊTE du mail : on supprime les retours à la ligne.
// Sinon un pirate pourrait ajouter ses propres destinataires (« injection d'en-tête »).
function une_ligne($texte) {
    return str_replace(["\r", "\n"], ' ', $texte);
}

$nom     = une_ligne(champ('nom'));
$email   = une_ligne(champ('email'));
$message = champ('message');

// ---------- 7. Vérifications (on ne fait JAMAIS confiance au navigateur) ----------
if ($nom === '' || mb_strlen($nom) > 100
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
    retour(false);
}
// Les robots de spam collent plein de liens : plus de 3, on refuse
if (preg_match_all('#https?://#i', $message) > 3) {
    retour(false);
}

// ---------- 8. Préparer le mail (texte simple, aucun HTML) ----------
$sujet = 'Nouveau message depuis le site ' . $nom_du_site;

$corps  = "Nom : $nom\n";
$corps .= "E-mail : $email\n\n";
$corps .= "Message :\n$message\n\n";
$corps .= "--\nRépondez simplement à ce mail pour écrire à la personne.\n";

$entetes  = 'From: ' . $nom_du_site . ' <' . $expediteur . ">\r\n";
$entetes .= 'Reply-To: ' . $email . "\r\n";
$entetes .= "MIME-Version: 1.0\r\n";
$entetes .= "Content-Type: text/plain; charset=UTF-8\r\n";

// ---------- 9. Envoyer ----------
$envoye = mail($destinataire, mb_encode_mimeheader($sujet, 'UTF-8'), $corps, $entetes);

if ($envoye) {
    $envois[] = $maintenant;
    file_put_contents($fichier, implode(',', $envois), LOCK_EX);
    retour(true);
} else {
    retour(false);
}
