<?php
// Premiere installation : ecrit config.php, cree les tables et le compte administrateur. Inutilisable ensuite.
declare(strict_types=1);
if (is_file(__DIR__ . '/config.php')) { header('Location: ./'); exit; }
require __DIR__ . '/lib.php';
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'");
$err = '';
$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = (string)($_POST['pass'] ?? '');
    $dsn = trim((string)($_POST['dsn'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail invalide.';
    elseif (strlen($pass) < 12) $err = 'Mot de passe : 12 caractères au moins.';
    else {
        $conf = ['base_url' => rtrim(trim((string)($_POST['base_url'] ?? '')), '/'),
                 'db_dsn' => $dsn ?: 'sqlite:' . __DIR__ . '/data/site.sqlite',
                 'db_user' => $dsn ? (string)$_POST['db_user'] : null, 'db_pass' => $dsn ? (string)$_POST['db_pass'] : null,
                 'data_dir' => __DIR__ . '/data', 'lease_seconds' => 600, 'max_attempts' => 6, 'timezone' => 'Europe/Paris'];
        $token = bin2hex(random_bytes(24));
        $conf['worker_token_hash'] = hash('sha256', $token);
        try {
            $GLOBALS['CFG'] = $conf;
            if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0750, true);
            ensure_schema();
            q('INSERT INTO users (email, name, pass_hash, is_admin, created_at) VALUES (?, ?, ?, 1, ?)',
              [$email, 'Admin', password_hash($pass, PASSWORD_DEFAULT), now()]);
            $php = "<?php\n// Ecrit par install.php le " . now() . ". Ne jamais versionner ce fichier.\nreturn " . var_export($conf, true) . ";\n";
            $php = str_replace("'" . __DIR__ . "/data'", "__DIR__ . '/data'", $php);
            $php = str_replace("'sqlite:" . __DIR__ . "/data/site.sqlite'", "'sqlite:' . __DIR__ . '/data/site.sqlite'", $php);
            atomic_put(__DIR__ . '/config.php', $php);
            $done = $token;
        } catch (Throwable $e) {
            $err = 'Installation impossible : ' . $e->getMessage();
        }
    }
}
?><!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation</title>
<style>body{font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:0 auto;padding:16px;color:#1b1f24}input{width:100%;padding:10px;font-size:16px;box-sizing:border-box;margin:4px 0 12px}
button{padding:12px 18px;font-size:16px;background:#0b5cad;color:#fff;border:0;border-radius:8px}.e{color:#b00020}code{word-break:break-all;background:#f1f3f5;padding:8px;display:block;border-radius:6px}</style>
<h1>Installation</h1>
<?php if ($done): ?>
  <p>Installation terminée.</p>
  <p><b>Jeton du moteur</b>, affiché <b>une seule fois</b> : copiez-le dans le fichier <code>/notebooks/docproof/docproof.env</code>
  de la machine de calcul, sur la ligne <code>PPR_TOKEN=…</code>. Ne le collez nulle part ailleurs.</p>
  <code><?= h($done) ?></code>
  <p><a href="./?p=login">Se connecter</a></p>
<?php else: ?>
  <?php if ($err): ?><p class="e"><?= h($err) ?></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Adresse du site (https://…)</label><input name="base_url" value="<?= h('https://' . ($_SERVER['HTTP_HOST'] ?? '')) ?>">
    <label>Votre e-mail (connexion)</label><input name="email" type="email" required>
    <label>Mot de passe (12 caractères au moins)</label><input name="pass" type="password" required minlength="12">
    <details><summary>Base MySQL (OVH) — laisser vide pour SQLite</summary>
      <label>DSN (mysql:host=…;dbname=…;charset=utf8mb4)</label><input name="dsn">
      <label>Utilisateur</label><input name="db_user"><label>Mot de passe de la base</label><input name="db_pass" type="password">
    </details>
    <p><button>Installer</button></p>
  </form>
<?php endif; ?>
</html>
