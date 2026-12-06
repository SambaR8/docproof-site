<?php
// Mise a jour du site depuis GitHub (l'hebergement n'autorise qu'un site relie a Git).
// Telecharge la branche main du depot public SambaR8/docproof-site et remplace les fichiers du site,
// sans jamais toucher a config.php ni au dossier data/ (base, resultats).
// Une fois le site installe, seul l'administrateur connecte peut lancer la mise a jour.
declare(strict_types=1);
const SOURCE = 'https://codeload.github.com/SambaR8/docproof-site/zip/refs/heads/main';
const KEEP = '#^(config\.php|data/(?!\.htaccess$).*)$#';

$installed = is_file(__DIR__ . '/config.php') && is_file(__DIR__ . '/lib.php');
if ($installed) {
    require __DIR__ . '/lib.php';
    if (!me()) { header('Location: ./?p=login'); exit; }
} else {
    session_name('dp');
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $installed ? csrf() : $_SESSION['csrf'];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$msg = []; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Jeton invalide : rechargez la page.'); }
    $tmp = tempnam(sys_get_temp_dir(), 'dp');
    $ch = curl_init(getenv('DOCPROOF_MAJ_SOURCE') ?: SOURCE);  // variable : essais locaux uniquement
    $fh = fopen($tmp, 'wb');
    curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 120,
                            CURLOPT_FAILONERROR => true, CURLOPT_USERAGENT => 'docproof-maj']);
    $ok = curl_exec($ch);
    $cerr = curl_error($ch);
    curl_close($ch);
    fclose($fh);
    $z = new ZipArchive();
    if (!$ok) $err = "Téléchargement impossible : $cerr";
    elseif ($z->open($tmp) !== true) $err = 'Archive illisible.';
    else {
        for ($i = 0; $i < $z->numFiles; $i++) {
            $name = (string)$z->getNameIndex($i);
            $rel = preg_replace('#^[^/]+/#', '', $name);  // retire le dossier « docproof-site-main/ »
            if ($rel === '' || str_ends_with($rel, '/') || str_contains($rel, '..') || preg_match(KEEP, $rel)) continue;
            $dst = __DIR__ . '/' . $rel;
            if (!is_dir(dirname($dst))) mkdir(dirname($dst), 0755, true);
            $part = $dst . '.part' . bin2hex(random_bytes(3));
            if (file_put_contents($part, $z->getFromIndex($i)) === false || !rename($part, $dst)) { $err = "Écriture impossible : $rel"; break; }
            $msg[] = $rel;
        }
        $z->close();
    }
    @unlink($tmp);
}
?><!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mise à jour du site</title>
<style>body{font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:0 auto;padding:16px;color:#1b1f24}
button{padding:12px 18px;font-size:16px;background:#0b5cad;color:#fff;border:0;border-radius:8px}.e{color:#b00020}.ok{color:#1a7f37}</style>
<h1>Mise à jour du site</h1>
<?php if ($err): ?><p class="e"><?= $e($err) ?></p><?php endif; ?>
<?php if ($msg && !$err): ?><p class="ok"><?= count($msg) ?> fichier(s) mis à jour.</p>
  <p><a href="<?= $installed ? './' : 'install.php' ?>"><?= $installed ? 'Retour au site' : "Continuer vers l'installation" ?></a></p>
<?php endif; ?>
<p>Récupère la dernière version publiée sur GitHub. <code>config.php</code> et le dossier <code>data/</code> ne sont jamais touchés.</p>
<form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button>Mettre à jour</button></form>
</html>
