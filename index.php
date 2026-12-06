<?php
// Site docproof : espace prive (un seul administrateur) + page publique de liste d'attente.
declare(strict_types=1);
require __DIR__ . '/lib.php';
ensure_schema();
expire_leases();
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:");

$p = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? '')) ?: (me() ? 'home' : 'waitlist');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) check_csrf();
function go(string $url): void { header('Location: ' . $url); exit; }
function flash(string $msg): void { start_session(); $_SESSION['flash'] = $msg; }
function idp(): int { return (int)($_GET['id'] ?? $_POST['id'] ?? 0); }
function badge(string $s, string $cls = ''): string { return '<span class="b ' . h($cls) . '">' . h($s) . '</span>'; }
function pct_bar(int $pct): string { return '<div class="bar"><i style="width:' . max(0, min(100, $pct)) . '%"></i></div>'; }
function ago(?string $d): string {
    if (!$d) return '-';
    $s = time() - strtotime($d);
    if ($s < 90) return t("à l'instant", 'just now');
    if ($s < 5400) return sprintf(t('il y a %d min', '%d min ago'), (int)round($s / 60));
    if ($s < 129600) return sprintf(t('il y a %d h', '%d h ago'), (int)round($s / 3600));
    return date('d/m/Y', strtotime($d));
}
function pre(string $s, int $max = 6000): string { return '<pre>' . h(mb_substr($s, -$max)) . '</pre>'; }
function link_out(?string $url, ?string $label = null): string {
    if (!$url) return '-';
    return preg_match('#^https?://#', $url) ? '<a href="' . h($url) . '" rel="noopener noreferrer" target="_blank">' . h($label ?? $url) . '</a>' : h($label ?? $url);
}

function layout(string $title, string $body, bool $private = true): void {
    $u = me();
    start_session();
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    $todo = $u ? (int)one("SELECT COUNT(*) AS n FROM constats WHERE state = 'a_revoir'")['n'] : 0;
    $cur = $_GET['p'] ?? 'home';
    $nav = [['home', t('Accueil', 'Home')], ['review', t('Revue', 'Review') . ($todo ? " ($todo)" : '')], ['constats', t('Constats', 'Findings')],
            ['lots', t('Lots', 'Batches')], ['reports', t('Signalements', 'Reports')], ['publish', t('Publication', 'Publishing')],
            ['metrics', t('Mesures', 'Metrics')], ['projects', t('Projets', 'Projects')], ['admin', t('Administration', 'Admin')]];
    $other = lang() === 'fr' ? 'en' : 'fr';
    echo '<!doctype html><html lang="' . lang() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . ' · ' . h(site_name()) . '</title><style>' . CSS . '</style></head><body>';
    echo '<header><a class="logo" href="./">' . h(site_name()) . '</a><span class="sp"></span>';
    echo '<a class="lg" href="?p=lang&l=' . $other . '&back=' . urlencode($_SERVER['REQUEST_URI'] ?? '') . '">' . strtoupper($other) . '</a>';
    if ($u) echo '<form method="post" action="?p=logout" class="inl">' . csrf_field() . '<button class="lnk">' . t('Sortir', 'Log out') . '</button></form>';
    echo '</header>';
    if ($u && $private) {
        echo '<nav>';
        foreach ($nav as [$k, $l]) echo '<a href="?p=' . $k . '"' . ($cur === $k ? ' class="on"' : '') . '>' . h($l) . '</a>';
        echo '</nav>';
    }
    echo '<main>' . ($flash ? '<div class="flash">' . h($flash) . '</div>' : '') . $body . '</main>';
    echo '<footer>' . h(site_name()) . ' · <a href="?p=privacy">' . t('Confidentialité', 'Privacy') . '</a></footer></body></html>';
    exit;
}

const CSS = <<<'CSS'
*{box-sizing:border-box}body{margin:0;font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;color:#1b1f24;background:#f6f7f9}
header{display:flex;align-items:center;gap:12px;padding:10px 14px;background:#fff;border-bottom:1px solid #e3e6ea}.logo{font-weight:700;color:#1b1f24;text-decoration:none}
.sp{flex:1}.lg{font-size:13px;border:1px solid #ccd2d8;border-radius:6px;padding:2px 8px;text-decoration:none;color:#1b1f24}
nav{display:flex;gap:4px;overflow-x:auto;padding:6px 10px;background:#fff;border-bottom:1px solid #e3e6ea;white-space:nowrap;-webkit-overflow-scrolling:touch}
nav a{padding:6px 10px;border-radius:6px;text-decoration:none;color:#3d4650;font-size:14px}nav a.on{background:#e8f0fb;color:#0b5cad;font-weight:600}
main{padding:14px;max-width:1100px;margin:0 auto}footer{padding:20px 14px;color:#6b737c;font-size:13px;text-align:center}
h1{font-size:21px;margin:6px 0 12px}h2{font-size:17px;margin:22px 0 8px}h3{font-size:15px;margin:14px 0 6px}
a{color:#0b5cad}.card{background:#fff;border:1px solid #e3e6ea;border-radius:10px;padding:14px;margin:10px 0}
.k{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px}.k a,.k div{display:block;background:#fff;border:1px solid #e3e6ea;border-radius:10px;padding:12px;text-decoration:none;color:#1b1f24}
.k b{display:block;font-size:24px}.muted{color:#6b737c;font-size:14px}.flash{background:#e7f6ec;border:1px solid #b5e0c3;border-radius:8px;padding:10px;margin-bottom:10px}
.warn{background:#fff6e5;border:1px solid #f1d39a;border-radius:8px;padding:10px;margin:10px 0}.err{background:#fdecee;border:1px solid #f3b8c0;border-radius:8px;padding:10px;margin:10px 0}
table{width:100%;border-collapse:collapse;background:#fff;font-size:14px}td,th{padding:8px;border-bottom:1px solid #eceff2;text-align:left;vertical-align:top}th{background:#f1f3f5;font-weight:600}
.wrap{overflow-x:auto;-webkit-overflow-scrolling:touch}pre{background:#0f1720;color:#e6edf3;padding:10px;border-radius:8px;overflow:auto;font-size:12.5px;max-height:340px;white-space:pre-wrap;word-break:break-word}
blockquote{margin:6px 0;padding:8px 12px;border-left:3px solid #0b5cad;background:#f3f7fc;white-space:pre-wrap;word-break:break-word}
input[type=text],input[type=email],input[type=password],input[type=url],input[type=number],select,textarea{width:100%;padding:10px;font-size:16px;border:1px solid #ccd2d8;border-radius:8px;background:#fff}
textarea{min-height:110px;font:14px/1.45 ui-monospace,Menlo,monospace}label{display:block;font-weight:600;margin:10px 0 4px;font-size:14px}
button,.btn{display:inline-block;padding:10px 16px;font-size:15px;border-radius:8px;border:1px solid #0b5cad;background:#0b5cad;color:#fff;text-decoration:none;cursor:pointer;margin:4px 4px 4px 0}
.btn2{background:#fff;color:#0b5cad}.btnr{background:#b00020;border-color:#b00020}.btng{background:#1a7f37;border-color:#1a7f37}.lnk{background:none;border:0;color:#0b5cad;padding:0;margin:0;font-size:14px}
.inl{display:inline}.b{display:inline-block;font-size:12px;padding:2px 8px;border-radius:99px;background:#eef1f4;color:#3d4650;margin:1px 2px}
.b.ok{background:#e7f6ec;color:#1a7f37}.b.ko{background:#fdecee;color:#b00020}.b.run{background:#e8f0fb;color:#0b5cad}.b.wait{background:#fff6e5;color:#8a5a00}
.bar{height:8px;background:#e3e6ea;border-radius:99px;overflow:hidden}.bar i{display:block;height:100%;background:#0b5cad}
details{background:#fff;border:1px solid #e3e6ea;border-radius:10px;margin:10px 0;padding:0 14px}details>summary{padding:12px 0;font-weight:600;cursor:pointer}
details[open]>summary{border-bottom:1px solid #eceff2;margin-bottom:8px}.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.keys{position:sticky;bottom:0;background:#fff;border-top:1px solid #e3e6ea;padding:10px;margin:0 -14px;display:flex;flex-wrap:wrap;gap:6px}
.keys button{flex:1 1 30%;margin:0}kbd{font:12px ui-monospace,monospace;border:1px solid #ccd2d8;border-radius:4px;padding:0 4px;background:#f6f7f9;color:#3d4650}
.steps li{margin:6px 0}@media(min-width:800px){main{padding:20px}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}}
CSS;

// ============================================================================ pages publiques
if ($p === 'lang') {
    $l = ($_GET['l'] ?? '') === 'en' ? 'en' : 'fr';
    setcookie('lang', $l, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
    $back = (string)($_GET['back'] ?? './');
    go(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : './');
}
if ($p === 'privacy') {
    layout(t('Confidentialité', 'Privacy'), '<h1>' . t('Confidentialité', 'Privacy') . '</h1><div class="card"><p>'
        . t("La liste d'attente ne conserve que votre adresse e-mail et la date de votre accord, pour vous prévenir de la publication des résultats. Aucune autre donnée n'est collectée, aucun traceur. Chaque message contient un lien de désinscription ; la désinscription efface l'adresse.",
            'The waiting list only stores your email address and the date of your consent, to tell you when results are published. No other data is collected, no trackers. Every message has an unsubscribe link; unsubscribing deletes the address.')
        . '</p></div>', false);
}
if ($p === 'waitlist') {
    $msg = '';
    if ($post) {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!empty($_POST['website'])) $msg = 'ok';  // piege a robots
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || empty($_POST['consent'])) $msg = t("Indiquez une adresse valide et cochez la case d'accord.", 'Enter a valid address and tick the consent box.');
        else {
            if (!one('SELECT 1 FROM waitlist WHERE email = ?', [$email]))
                q('INSERT INTO waitlist (email, token, lang, consent_at) VALUES (?, ?, ?, ?)', [$email, bin2hex(random_bytes(16)), lang(), now()]);
            else q('UPDATE waitlist SET unsubscribed_at = NULL, consent_at = ? WHERE email = ?', [now(), $email]);
            $msg = 'ok';
        }
    }
    $b = '<h1>' . t('La documentation des frameworks d\'IA dit-elle vrai ?', 'Does AI framework documentation tell the truth?') . '</h1>'
       . '<div class="card"><p>' . t("Nous comparons ce que la documentation de dix frameworks d'IA en Python affirme à ce que leur code fait, version par version. Chaque écart est prouvé par une exécution, relu par un humain et signalé aux mainteneurs avant toute publication.",
                                    'We compare what the documentation of ten Python AI frameworks says with what their code does, release by release. Every discrepancy is proven by running the code, reviewed by a human, and reported to the maintainers before anything is published.') . '</p>'
       . '<p class="muted">' . t('Projet personnel, gratuit, sans publicité ni revenu.', 'Personal project, free, no ads, no revenue.') . '</p></div>';
    if ($msg === 'ok') $b .= '<div class="flash">' . t('Merci, vous serez prévenu à la publication.', 'Thank you, you will be told when results are published.') . '</div>';
    else {
        if ($msg) $b .= '<div class="err">' . h($msg) . '</div>';
        $b .= '<form method="post" class="card">' . csrf_field() . '<label>' . t('Être prévenu de la publication', 'Get notified when results are published') . '</label>'
            . '<input type="email" name="email" required placeholder="you@example.org" autocomplete="email">'
            . '<input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">'
            . '<label style="font-weight:400"><input type="checkbox" name="consent" value="1" required> '
            . t("J'accepte que mon adresse soit conservée pour ce seul usage (désinscription en un clic).", 'I agree that my address is kept for this purpose only (one-click unsubscribe).')
            . '</label><button>' . t("M'inscrire", 'Sign up') . '</button></form>';
    }
    $b .= '<p class="muted"><a href="?p=login">' . t('Accès réservé', 'Private access') . '</a></p>';
    layout(t("Liste d'attente", 'Waiting list'), $b, false);
}
if ($p === 'unsub') {
    $r = one('SELECT id FROM waitlist WHERE token = ?', [preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''))]);
    if ($r) q('DELETE FROM waitlist WHERE id = ?', [$r['id']]);
    layout(t('Désinscription', 'Unsubscribe'), '<div class="card">' . t('Votre adresse a été effacée.', 'Your address has been deleted.') . '</div>', false);
}
if ($p === 'login') {
    $err = '';
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
    if ($post) {
        q('DELETE FROM login_fails WHERE at < ?', [date('Y-m-d H:i:s', time() - 900)]);
        if ((int)one('SELECT COUNT(*) AS n FROM login_fails WHERE ip = ?', [$ip])['n'] >= 10) $err = t('Trop d\'essais : attendez 15 minutes.', 'Too many attempts: wait 15 minutes.');
        else {
            $u = one('SELECT * FROM users WHERE email = ?', [strtolower(trim((string)($_POST['email'] ?? '')))]);
            if ($u && password_verify((string)($_POST['pass'] ?? ''), $u['pass_hash'])) {
                start_session();
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$u['id'];
                go('./?p=home');
            }
            q('INSERT INTO login_fails (ip, at) VALUES (?, ?)', [$ip, now()]);
            $err = t('E-mail ou mot de passe incorrect.', 'Wrong email or password.');
        }
    }
    layout(t('Connexion', 'Log in'), '<h1>' . t('Connexion', 'Log in') . '</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
        . '<form method="post" class="card">' . csrf_field() . '<label>E-mail</label><input type="email" name="email" required autocomplete="username">'
        . '<label>' . t('Mot de passe', 'Password') . '</label><input type="password" name="pass" required autocomplete="current-password"><button>' . t('Entrer', 'Log in') . '</button></form>', false);
}
if ($p === 'logout') {
    start_session();
    $_SESSION = [];
    session_destroy();
    go('./');
}

// ============================================================================ espace prive
$u = require_login();

function engine_box(): string {
    $on = engines_online();
    if (!$on) return '<div class="warn">' . t("Moteur de traitement à l'arrêt : les lots en attente démarreront à sa prochaine mise en route.", 'Processing engine stopped: queued batches will start when it is next switched on.') . '</div>';
    $s = '';
    foreach ($on as $w) {
        $i = jd($w['info']);
        $s .= '<div class="card"><b>' . t('Moteur de traitement en marche', 'Processing engine running') . '</b> · ' . h(ago($w['last_seen']))
            . (!empty($i['session_end']) ? ' · ' . t("jusqu'à", 'until') . ' ' . h(substr($i['session_end'], 11)) : '')
            . (!empty($i['lot']) ? ' · <a href="?p=lot&id=' . (int)$i['lot'] . '">' . t('lot', 'batch') . ' ' . (int)$i['lot'] . '</a>' : ' · ' . t('disponible', 'idle')) . '</div>';
        if (($i['isolation'] ?? 'ok') !== 'ok') $s .= '<div class="err">' . t("Isolation d'exécution indisponible sur le moteur : aucun lot n'est pris. Lancez « docproof isolation » sur la machine.", 'Execution isolation unavailable on the engine: no batch is taken. Run "docproof isolation" on the machine.') . '</div>';
    }
    return $s;
}
function lot_row(array $l): string {
    $pg = jd($l['progress']);
    $cls = ['done' => 'ok', 'failed' => 'ko', 'running' => 'run', 'queued' => 'wait'][$l['status']] ?? '';
    return '<tr><td><a href="?p=lot&id=' . (int)$l['id'] . '">' . h($l['name']) . '</a><div class="muted">#' . (int)$l['id'] . ' · ' . h(ago($l['created_at']))
        . ($l['version'] ? ' · v' . h($l['version']) : '') . '</div></td><td>' . badge(status_label($l['status']), $cls)
        . ($l['status'] === 'running' ? pct_bar((int)($pg['pct'] ?? 0)) . '<div class="muted">' . h($pg['phase'] ?? '') . '</div>' : '') . '</td></tr>';
}

// ---------------------------------------------------------------------------- accueil
if ($p === 'home') {
    $todo = (int)one("SELECT COUNT(*) AS n FROM constats WHERE state = 'a_revoir'")['n'];
    $waiting = (int)one("SELECT COUNT(*) AS n FROM reports WHERE state = 'envoye'")['n'];
    $drafts = (int)one("SELECT COUNT(*) AS n FROM constats c LEFT JOIN reports r ON r.constat_id = c.id WHERE c.review = 'valide' AND (r.id IS NULL OR r.sent_at IS NULL)")['n'];
    $pubn = 0;
    foreach (all("SELECT c.* FROM constats c JOIN reports r ON r.constat_id = c.id LEFT JOIN publications pb ON pb.constat_id = c.id WHERE c.review = 'valide' AND pb.published_at IS NULL") as $c)
        if (publishable($c, report_for((int)$c['id']))[0]) $pubn++;
    $b = '<h1>' . t('Tableau de bord', 'Dashboard') . '</h1>' . engine_box();
    $b .= '<div class="k"><a href="?p=review"><b>' . $todo . '</b>' . t('cartes à revoir', 'cards to review') . '</a>'
        . '<a href="?p=reports"><b>' . $drafts . '</b>' . t('validés à signaler', 'validated, to report') . '</a>'
        . '<a href="?p=reports"><b>' . $waiting . '</b>' . t('signalements sans réponse', 'reports awaiting answer') . '</a>'
        . '<a href="?p=publish"><b>' . $pubn . '</b>' . t('publiables', 'publishable') . '</a></div>';
    $lots = all("SELECT * FROM lots WHERE status IN ('queued','running') OR finished_at >= ? ORDER BY id DESC LIMIT 12", [date('Y-m-d H:i:s', time() - 3 * 86400)]);
    $b .= '<h2>' . t('Lots récents', 'Recent batches') . '</h2><p><a class="btn" href="?p=campaign">' . t('Nouvelle campagne', 'New campaign') . '</a></p>';
    $b .= $lots ? '<div class="wrap"><table>' . implode('', array_map('lot_row', $lots)) . '</table></div>' : '';
    if (!one('SELECT 1 FROM lots LIMIT 1')) {
        $b .= '<h2>' . t('Pour démarrer', 'Getting started') . '</h2><ol class="card steps">'
            . '<li>' . t('Vérifiez les 10 projets (dépôt, motif des tags, pages de doc) dans <a href="?p=projects">Projets</a>, et notez leurs règles sur les contributions assistées par IA.', 'Check the 10 projects (repository, tag pattern, doc pages) in <a href="?p=projects">Projects</a>, and note their rules on AI-assisted contributions.') . '</li>'
            . '<li>' . t('Démarrez le moteur de traitement sur la machine de calcul (voir le README).', 'Start the processing engine on the compute machine (see the README).') . '</li>'
            . '<li>' . t('Créez une <a href="?p=campaign">campagne</a> sur 1 à 3 projets.', 'Create a <a href="?p=campaign">campaign</a> on 1 to 3 projects.') . '</li>'
            . '<li>' . t('Revoyez les cartes (V valider, R rejeter, M mettre de côté).', 'Review the cards (V validate, R reject, M set aside).') . '</li>'
            . '<li>' . t('Signalez les constats validés, à la main, puis publiez ceux qui respectent les règles.', 'Report validated findings by hand, then publish those that meet the rules.') . '</li></ol>';
    }
    layout(t('Accueil', 'Home'), $b);
}

// ---------------------------------------------------------------------------- campagne : creation des lots
if ($p === 'campaign') {
    $projects = all('SELECT * FROM projects WHERE enabled = 1 ORDER BY position, name');
    if ($post) {
        $kind = in_array($_POST['kind'] ?? '', ['analyse', 'agent', 'both'], true) ? $_POST['kind'] : 'analyse';
        $ids = array_map('intval', (array)($_POST['projects'] ?? []));
        $ver = preg_replace('/[^\w.+-]/', '', (string)($_POST['version'] ?? '')) ?: '';
        if (!$ids) { flash(t('Choisissez au moins un projet.', 'Pick at least one project.')); go('?p=campaign'); }
        $name = trim((string)($_POST['name'] ?? '')) ?: t('Campagne du ', 'Campaign of ') . date('d/m/Y');
        q('INSERT INTO campaigns (name, kind, notes, created_at) VALUES (?, ?, ?, ?)', [$name, $kind, (string)($_POST['notes'] ?? ''), now()]);
        $cid = (int)db()->lastInsertId();
        $made = 0; $skipped = [];
        foreach ($projects as $pr) {
            if (!in_array((int)$pr['id'], $ids, true)) continue;
            $opts = ['lang' => lang(), 'trials' => (int)($_POST['trials'] ?? 5)] + ($ver && count($ids) === 1 ? ['version' => $ver] : []);
            foreach ($kind === 'both' ? ['analyse', 'agent'] : [$kind] as $k) {
                try { create_lot($pr, $k, $cid, $opts); $made++; } catch (RuntimeException $e) { $skipped[] = $e->getMessage(); }
            }
        }
        flash(sprintf(t('%d lot(s) en file.', '%d batch(es) queued.'), $made) . ($skipped ? ' ' . implode(' · ', $skipped) : ''));
        go('?p=lots&campaign=' . $cid);
    }
    $b = '<h1>' . t('Nouvelle campagne', 'New campaign') . '</h1><form method="post" class="card">' . csrf_field()
       . '<label>' . t('Nom', 'Name') . '</label><input type="text" name="name" placeholder="' . h(t('Campagne du ', 'Campaign of ') . date('d/m/Y')) . '">'
       . '<label>' . t('Type', 'Type') . '</label><select name="kind"><option value="analyse">' . t('Écarts doc/code', 'Doc/code discrepancies') . '</option>'
       . '<option value="agent">' . t('Test par agent', 'Agent test') . '</option><option value="both">' . t('Les deux', 'Both') . '</option></select>'
       . '<label>' . t('Projets', 'Projects') . '</label>';
    foreach ($projects as $i => $pr) {
        $nt = (int)one('SELECT COUNT(*) AS n FROM agent_tasks WHERE project_id = ? AND active = 1', [$pr['id']])['n'];
        $b .= '<label style="font-weight:400"><input type="checkbox" name="projects[]" value="' . (int)$pr['id'] . '"' . ($i < 3 ? ' checked' : '') . '> '
            . h($pr['name']) . ' <span class="muted">(' . h($pr['version'] ?: 'latest') . ', ' . $nt . ' ' . t("tâche(s) d'agent", 'agent task(s)') . ')</span></label>';
    }
    $b .= '<label>' . t('Version (un seul projet ; vide = dernière version publiée)', 'Version (single project; empty = latest release)') . '</label><input type="text" name="version" placeholder="latest">'
        . '<label>' . t("Essais par tâche d'agent", 'Trials per agent task') . '</label><input type="number" name="trials" value="5" min="1" max="10">'
        . '<label>' . t('Notes', 'Notes') . '</label><textarea name="notes"></textarea><button>' . t('Mettre en file', 'Queue') . '</button></form>';
    layout(t('Nouvelle campagne', 'New campaign'), $b);
}

// ---------------------------------------------------------------------------- lots
if ($p === 'lots') {
    $camp = (int)($_GET['campaign'] ?? 0);
    $lots = $camp ? all('SELECT * FROM lots WHERE campaign_id = ? ORDER BY id DESC', [$camp]) : all('SELECT * FROM lots ORDER BY id DESC LIMIT 150');
    $b = '<h1>' . t('Lots', 'Batches') . '</h1>' . engine_box() . '<p><a class="btn" href="?p=campaign">' . t('Nouvelle campagne', 'New campaign') . '</a></p>';
    $b .= $lots ? '<div class="wrap"><table>' . implode('', array_map('lot_row', $lots)) . '</table></div>' : '<p class="muted">' . t('Aucun lot.', 'No batch.') . '</p>';
    $camps = all('SELECT c.*, (SELECT COUNT(*) FROM lots l WHERE l.campaign_id = c.id) AS n FROM campaigns c ORDER BY id DESC LIMIT 20');
    if ($camps) {
        $b .= '<h2>' . t('Campagnes', 'Campaigns') . '</h2><div class="wrap"><table>';
        foreach ($camps as $c) $b .= '<tr><td><a href="?p=lots&campaign=' . (int)$c['id'] . '">' . h($c['name']) . '</a></td><td>' . (int)$c['n'] . ' ' . t('lot(s)', 'batch(es)') . '</td><td>' . h(substr($c['created_at'], 0, 10)) . '</td></tr>';
        $b .= '</table></div>';
    }
    layout(t('Lots', 'Batches'), $b);
}
if ($p === 'lot') {
    $l = one('SELECT * FROM lots WHERE id = ?', [idp()]);
    if (!$l) { http_response_code(404); layout('404', t('Lot introuvable', 'Batch not found')); }
    $id = (int)$l['id'];
    if ($post) {
        $act = (string)($_POST['act'] ?? '');
        if ($act === 'cancel' && in_array($l['status'], ['queued', 'running'], true)) {
            q("UPDATE lots SET status = 'cancelled', worker = NULL, lease_until = NULL, finished_at = ? WHERE id = ?", [now(), $id]);
            event($id, 'cancelled', 'Annulé par l\'administrateur');
        } elseif ($act === 'retry' && in_array($l['status'], ['failed', 'cancelled'], true)) {
            q("UPDATE lots SET status = 'queued', attempts = 0, error = NULL, finished_at = NULL, progress = NULL WHERE id = ?", [$id]);
            event($id, 'queued', 'Relancé (reprise sur la dernière sauvegarde si elle existe)');
        } elseif ($act === 'again') {
            $pr = one('SELECT * FROM projects WHERE id = ?', [$l['project_id']]);
            try { $nid = create_lot($pr, $l['kind'], $l['campaign_id'] ? (int)$l['campaign_id'] : null, ['lang' => lang()] + array_intersect_key(jd($l['options']), ['trials' => 1]));
                  flash(t('Nouvelle version en file.', 'New version queued.')); go("?p=lot&id=$nid"); }
            catch (RuntimeException $e) { flash($e->getMessage()); }
        }
        go("?p=lot&id=$id");
    }
    $pg = jd($l['progress']);
    $b = '<h1>' . h($l['name']) . '</h1><div class="card">' . badge(status_label($l['status']), ['done' => 'ok', 'failed' => 'ko', 'running' => 'run', 'queued' => 'wait'][$l['status']] ?? '')
       . ' · ' . t('tentative', 'attempt') . ' ' . (int)$l['attempts'] . '/' . max_attempts() . ($l['version'] ? ' · v' . h($l['version']) . ' · <code>' . h(substr((string)$l['commit_id'], 0, 12)) . '</code>' : '');
    if ($l['status'] === 'running') $b .= '<p>' . h($pg['phase'] ?? '') . ' · ' . (int)($pg['pct'] ?? 0) . ' %' . (!empty($pg['total']) ? ' · ' . (int)$pg['done'] . '/' . (int)$pg['total'] : '') . '</p>' . pct_bar((int)($pg['pct'] ?? 0));
    if ($l['status'] === 'queued')
        $b .= '<p>' . (engines_online() ? sprintf(t('Position dans la file : %d', 'Position in queue: %d'), queue_position($id)) : t('Démarrera à la prochaine mise en route du moteur.', 'Will start when the engine is next switched on.')) . '</p>';
    $b .= '</div>';
    if ($l['status'] === 'failed') $b .= '<div class="err">' . h($l['error']) . '</div>';
    elseif ($l['error'] && $l['status'] === 'queued') $b .= '<div class="warn">' . h($l['error']) . '</div>';
    $b .= '<div class="row"><form method="post" class="inl">' . csrf_field();
    if (in_array($l['status'], ['queued', 'running'], true)) $b .= '<button name="act" value="cancel" class="btn2">' . t('Annuler', 'Cancel') . '</button>';
    if (in_array($l['status'], ['failed', 'cancelled'], true)) $b .= '<button name="act" value="retry">' . t('Relancer', 'Retry') . '</button>';
    $b .= '<button name="act" value="again" class="btn2">' . t('Faire une nouvelle version', 'Make a new version') . '</button></form></div>';
    if ($l['status'] === 'done') {
        $counts = all('SELECT state, COUNT(*) AS n FROM constats WHERE lot_id = ? GROUP BY state', [$id]);
        $b .= '<h2>' . t('Résultats', 'Results') . '</h2><div class="card"><p><a class="btn" href="?p=dl&id=' . $id . '&f=rapport.html&view=1">' . t('Voir le rapport', 'View report') . '</a></p><p>';
        foreach ($counts as $c) $b .= '<a href="?p=constats&lot=' . $id . '&state=' . h($c['state']) . '">' . badge(state_label($c['state']) . ' : ' . $c['n']) . '</a> ';
        $b .= '</p><p class="muted">';
        foreach (glob(lot_dir($id) . '/results/*') ?: [] as $f) $b .= '<a href="?p=dl&id=' . $id . '&f=' . urlencode(basename($f)) . '">' . h(basename($f)) . '</a> · ';
        $b .= '</p>';
        $ag = all('SELECT * FROM agent_results WHERE lot_id = ? ORDER BY ref', [$id]);
        if ($ag) {
            $b .= '<table><tr><th>' . t('Tâche', 'Task') . '</th><th>' . t('Réussite', 'Success') . '</th></tr>';
            foreach ($ag as $a) $b .= '<tr><td>' . h($a['ref']) . '</td><td>' . (int)$a['success'] . '/' . (int)$a['total'] . '</td></tr>';
            $b .= '</table>';
        }
        $b .= '</div>';
    }
    if ($l['diag_at']) $b .= '<p class="muted"><a href="?p=dl&id=' . $id . '&f=diag.zip">' . t('Diagnostic', 'Diagnostics') . '</a> (' . h(ago($l['diag_at'])) . ')</p>';
    $b .= '<h2>' . t('Historique', 'History') . '</h2><div class="wrap"><table>';
    foreach (all('SELECT * FROM events WHERE lot_id = ? ORDER BY id DESC LIMIT 60', [$id]) as $e)
        $b .= '<tr><td class="muted" style="white-space:nowrap">' . h(date('d/m H:i', strtotime($e['at']))) . '</td><td>' . h($e['message']) . '</td></tr>';
    $b .= '</table></div>';
    if ($l['summary']) $b .= '<details><summary>' . t('Fin du journal', 'Log tail') . '</summary>' . pre((string)$l['summary'], 8000) . '</details>';
    if ($l['status'] === 'running') $b .= '<script>setTimeout(()=>location.reload(),30000)</script>';
    layout($l['name'], $b);
}
if ($p === 'dl') {
    $id = idp();
    $f = basename((string)($_GET['f'] ?? ''));
    if ($f === 'diag.zip') send_file(lot_dir($id) . '/diag.zip', "diagnostic_lot_$id.zip", 'application/zip');
    if (!preg_match('/^[\w.-]+\.(json|html)$/', $f)) { http_response_code(404); exit; }
    $view = !empty($_GET['view']) && str_ends_with($f, '.html');
    send_file(lot_dir($id) . "/results/$f", $f, str_ends_with($f, '.html') ? 'text/html; charset=utf-8' : 'application/json', $view);
}

// ---------------------------------------------------------------------------- revue par cartes (F5)
function card_html(array $c, bool $full = false): string {
    $d = constat_data($c);
    $pr = one('SELECT name FROM projects WHERE id = ?', [$c['project_id']]);
    $j = $d['juge'] ?? [];
    $col = jd((one('SELECT collecte FROM lots WHERE id = ?', [$c['lot_id']]) ?? [])['collecte'] ?? '');
    $s = '<div class="card"><div>' . badge(type_label($c['type'])) . badge($d['origin'] ?? '') . badge(state_label($c['state']))
       . ((int)$c['security'] ? badge(t('sécurité', 'security'), 'ko') : '') . '</div>'
       . '<h3>' . h($pr['name'] ?? '') . ' ' . h($c['version']) . '</h3><p>' . h($d['claim'] ?? '') . '</p>';
    if (empty($col['docs_versioned']) && $col) $s .= '<div class="warn">' . sprintf(t('Documentation non versionnée, collectée le %s.', 'Documentation not versioned, collected on %s.'), h($col['date'] ?? '')) . '</div>';
    $seen = seen_before($c);
    if ($seen) $s .= '<div class="warn">' . sprintf(t('Déjà vu en version %s : %s.', 'Already seen in version %s: %s.'), h($seen['version']), h(state_label((string)$seen['state']))) . '</div>';
    $s .= '<h3>' . t('Documentation', 'Documentation') . '</h3><p class="muted">' . link_out($d['doc']['url'] ?? '', ($d['doc']['page'] ?? '') . (!empty($d['doc']['line']) ? ':' . $d['doc']['line'] : '')) . '</p>';
    $s .= ($d['origin'] ?? '') === 'exemple' ? pre((string)($d['doc']['quote'] ?? ''), 3000) : '<blockquote>' . h($d['doc']['context'] ?? $d['doc']['quote'] ?? '') . '</blockquote>';
    $s .= '<h3>' . t('Code', 'Code') . '</h3><p class="muted">' . link_out($d['code']['url'] ?? '', ($d['code']['path'] ?? '-') . (!empty($d['code']['line']) ? ':' . $d['code']['line'] : '')) . '</p>';
    if (!empty($d['code']['signature'])) $s .= '<p><code>' . h(($d['code']['symbol'] ?? '') . $d['code']['signature']) . '</code></p>';
    if (!empty($d['code']['excerpt'])) $s .= pre((string)$d['code']['excerpt'], 3000);
    $pv = $d['preuve'] ?? [];
    $s .= '<h3>' . t('Preuve', 'Proof') . ' <span class="muted">(' . sprintf(t('%d exécution(s)', '%d run(s)'), (int)($pv['executions'] ?? 0)) . ')</span></h3>';
    if (!empty($pv['attendu']) || !empty($pv['observe'])) $s .= '<p>' . t('Attendu', 'Expected') . ' : <code>' . h($pv['attendu'] ?? '') . '</code><br>' . t('Observé', 'Observed') . ' : <code>' . h($pv['observe'] ?? '') . '</code></p>';
    $s .= ($full ? pre((string)($pv['script'] ?? ''), 6000) : '<details><summary>' . t('Script exécuté', 'Script run') . '</summary>' . pre((string)($pv['script'] ?? ''), 6000) . '</details>');
    $s .= pre((string)($pv['sortie'] ?? ''), 3000);
    $s .= '<h3>' . t('Juge', 'Judge') . '</h3><p>' . badge((string)($j['decision'] ?? '-')) . ' ' . h($j['justification'] ?? '') . '</p>';
    if (!empty($j['correction'])) $s .= '<p class="muted">' . t('Correction proposée', 'Suggested fix') . ' : ' . h($j['correction']) . '</p>';
    return $s . '</div>';
}
function save_review(array $c, string $verdict, string $motif, string $note, ?int $secs, bool $sec): void {
    $state = ['valide' => 'valide', 'rejete' => 'rejete', 'de_cote' => 'de_cote'][$verdict] ?? null;
    if (!$state) return;
    if ($verdict === 'rejete' && !isset(REJECT_MOTIFS[$motif])) $motif = 'autre';
    q('UPDATE constats SET review = ?, review_motif = ?, state = ?, security = ?, updated_at = ? WHERE id = ?',
      [$verdict, $verdict === 'rejete' ? $motif : null, $state, $sec ? 1 : 0, now(), $c['id']]);
    q("INSERT INTO decisions (constat_id, author, verdict, motif, note, seconds, at) VALUES (?, 'humain', ?, ?, ?, ?, ?)",
      [$c['id'], $verdict, $verdict === 'rejete' ? $motif : '', $note, $secs, now()]);
}
if ($p === 'review') {
    $proj = (int)($_GET['project'] ?? 0);
    if ($post) {
        $c = one('SELECT * FROM constats WHERE id = ?', [idp()]);
        if ($c) {
            $secs = isset($_POST['shown']) ? max(0, time() - (int)$_POST['shown']) : null;
            save_review($c, (string)($_POST['verdict'] ?? ''), (string)($_POST['motif'] ?? ''), trim((string)($_POST['note'] ?? '')), $secs, !empty($_POST['security']));
        }
        go('?p=review' . ($proj ? "&project=$proj" : ''));
    }
    $w = "state = 'a_revoir'" . ($proj ? ' AND project_id = ' . $proj : '');
    $n = (int)one("SELECT COUNT(*) AS n FROM constats WHERE $w")['n'];
    $c = one("SELECT * FROM constats WHERE $w ORDER BY project_id, type, id LIMIT 1");
    $b = '<h1>' . t('Revue', 'Review') . ' <span class="muted">(' . $n . ' ' . t('restante(s)', 'left') . ')</span></h1>';
    $b .= '<form class="row" method="get"><input type="hidden" name="p" value="review"><select name="project" onchange="this.form.submit()"><option value="0">' . t('Tous les projets', 'All projects') . '</option>';
    foreach (all("SELECT p.id, p.name, COUNT(c.id) AS n FROM projects p JOIN constats c ON c.project_id = p.id AND c.state = 'a_revoir' GROUP BY p.id, p.name ORDER BY p.name") as $pr)
        $b .= '<option value="' . (int)$pr['id'] . '"' . ($proj === (int)$pr['id'] ? ' selected' : '') . '>' . h($pr['name']) . ' (' . (int)$pr['n'] . ')</option>';
    $b .= '</select></form>';
    if (!$c) layout(t('Revue', 'Review'), $b . '<div class="card">' . t('Aucune carte à revoir.', 'No card to review.') . '</div>');
    $b .= card_html($c);
    $b .= '<form method="post" id="rv">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="shown" value="' . time() . '">'
        . '<input type="hidden" name="verdict" id="verdict"><label>' . t('Motif de rejet', 'Rejection reason') . '</label><select name="motif" id="motif">';
    $i = 1;
    foreach (REJECT_MOTIFS as $k => $l) $b .= '<option value="' . $k . '">' . $i++ . ' · ' . h(t(...$l)) . '</option>';
    $b .= '</select><label>' . t('Note (facultatif)', 'Note (optional)') . '</label><input type="text" name="note" id="note">'
        . '<label style="font-weight:400"><input type="checkbox" name="security" value="1" id="sec"> ' . t('Touche à la sécurité (canal privé, jamais publié)', 'Security-related (private channel, never published)') . ' <kbd>S</kbd></label>'
        . '<div class="keys"><button type="button" class="btng" data-v="valide">' . t('Valider', 'Validate') . ' <kbd>V</kbd></button>'
        . '<button type="button" class="btnr" data-v="rejete">' . t('Rejeter', 'Reject') . ' <kbd>R</kbd></button>'
        . '<button type="button" class="btn2" data-v="de_cote">' . t('De côté', 'Set aside') . ' <kbd>M</kbd></button></div></form>'
        . '<script>(function(){var f=document.getElementById("rv"),v=document.getElementById("verdict"),m=document.getElementById("motif");'
        . 'function go(x){v.value=x;f.submit()}f.querySelectorAll("[data-v]").forEach(function(b){b.onclick=function(){go(b.dataset.v)}});'
        . 'document.addEventListener("keydown",function(e){if(/INPUT|SELECT|TEXTAREA/.test(e.target.tagName)&&e.target.type!=="checkbox")return;var k=e.key.toLowerCase();'
        . 'if(k==="v")go("valide");else if(k==="r")go("rejete");else if(k==="m")go("de_cote");else if(k==="s"){var s=document.getElementById("sec");s.checked=!s.checked}'
        . 'else if(k>="1"&&k<="6"){m.selectedIndex=+k-1}})})()</script>';
    layout(t('Revue', 'Review'), $b);
}

// ---------------------------------------------------------------------------- constats
if ($p === 'constats') {
    $w = ['1=1']; $a = [];
    foreach (['state' => 'state', 'type' => 'type', 'project' => 'project_id', 'lot' => 'lot_id'] as $k => $col)
        if (($_GET[$k] ?? '') !== '') { $w[] = "$col = ?"; $a[] = $_GET[$k]; }
    $rows = all('SELECT c.*, p.name AS pname FROM constats c JOIN projects p ON p.id = c.project_id WHERE ' . implode(' AND ', $w) . ' ORDER BY c.id DESC LIMIT 300', $a);
    $b = '<h1>' . t('Constats', 'Findings') . '</h1><form class="row card" method="get"><input type="hidden" name="p" value="constats"><select name="state"><option value="">' . t('Tous les états', 'All states') . '</option>';
    foreach (all('SELECT state, COUNT(*) AS n FROM constats GROUP BY state ORDER BY state') as $s)
        $b .= '<option value="' . h($s['state']) . '"' . (($_GET['state'] ?? '') === $s['state'] ? ' selected' : '') . '>' . h(state_label($s['state'])) . ' (' . (int)$s['n'] . ')</option>';
    $b .= '</select><select name="type"><option value="">' . t('Tous les types', 'All types') . '</option>';
    foreach (TYPE_LABELS as $k => $l) $b .= '<option value="' . $k . '"' . (($_GET['type'] ?? '') === $k ? ' selected' : '') . '>' . h(type_label($k)) . '</option>';
    $b .= '</select><select name="project"><option value="">' . t('Tous les projets', 'All projects') . '</option>';
    foreach (all('SELECT id, name FROM projects ORDER BY name') as $pr) $b .= '<option value="' . (int)$pr['id'] . '"' . ((string)($_GET['project'] ?? '') === (string)$pr['id'] ? ' selected' : '') . '>' . h($pr['name']) . '</option>';
    $b .= '</select><button>' . t('Filtrer', 'Filter') . '</button></form><div class="wrap"><table><tr><th>' . t('Constat', 'Finding') . '</th><th>' . t('État', 'State') . '</th></tr>';
    foreach ($rows as $c) {
        $d = constat_data($c);
        $b .= '<tr><td><a href="?p=constat&id=' . (int)$c['id'] . '">' . h(mb_substr((string)($d['claim'] ?? $c['uid']), 0, 140)) . '</a><div class="muted">'
            . h($c['pname'] . ' ' . $c['version']) . ' · ' . h($c['type']) . ' · ' . h($d['doc']['page'] ?? '') . '</div></td><td>' . badge(state_label($c['state'])) . '</td></tr>';
    }
    $b .= '</table></div>' . (count($rows) === 300 ? '<p class="muted">' . t('300 premiers seulement.', 'First 300 only.') . '</p>' : '');
    layout(t('Constats', 'Findings'), $b);
}
if ($p === 'constat') {
    $c = one('SELECT * FROM constats WHERE id = ?', [idp()]);
    if (!$c) { http_response_code(404); layout('404', t('Constat introuvable', 'Finding not found')); }
    $id = (int)$c['id'];
    $pr = one('SELECT * FROM projects WHERE id = ?', [$c['project_id']]);
    if ($post) {
        $act = (string)($_POST['act'] ?? '');
        if ($act === 'review') save_review($c, (string)$_POST['verdict'], (string)($_POST['motif'] ?? ''), trim((string)($_POST['note'] ?? '')), null, !empty($_POST['security']));
        if ($act === 'report' && $c['review'] === 'valide') {
            $r = report_for($id);
            $state = array_key_exists($_POST['state'] ?? '', REPORT_STATES) ? $_POST['state'] : 'brouillon';
            $url = trim((string)($_POST['ticket_url'] ?? ''));
            if ($url !== '' && !preg_match('#^https://#', $url)) $url = '';
            $rules = !empty($_POST['rules_checked']) ? 1 : 0; $dup = !empty($_POST['dup_checked']) ? 1 : 0;
            if ($state !== 'brouillon' && (!$rules || !$dup || $url === '')) {
                flash(t("Avant l'envoi : cochez les règles IA du projet et l'absence de doublon, et indiquez le lien du ticket.", 'Before sending: tick the project AI rules and the duplicate check, and give the ticket link.'));
                $state = 'brouillon';
            }
            $sent = $r['sent_at'] ?? null; $ans = $r['answered_at'] ?? null;
            if ($state !== 'brouillon' && !$sent) $sent = now();
            if (in_array($state, ['confirme', 'rejete', 'corrige'], true) && !$ans) $ans = now();
            $vals = [$state, $url, (int)$c['security'], $rules, $dup, (string)($_POST['draft'] ?? ''), $sent, $ans, now(), (string)($_POST['note'] ?? '')];
            if ($r) q('UPDATE reports SET state = ?, ticket_url = ?, private = ?, rules_checked = ?, dup_checked = ?, draft = ?, sent_at = ?, answered_at = ?, updated_at = ?, note = ? WHERE constat_id = ?', array_merge($vals, [$id]));
            else q('INSERT INTO reports (state, ticket_url, private, rules_checked, dup_checked, draft, sent_at, answered_at, updated_at, note, constat_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [$id]));
            if (!$r || $r['state'] !== $state) q("INSERT INTO decisions (constat_id, author, verdict, note, at) VALUES (?, ?, ?, ?, ?)",
                                                [$id, in_array($state, ['confirme', 'rejete', 'corrige', 'sans_reponse'], true) ? 'mainteneur' : 'humain', 'signalement_' . $state, $url, now()]);
        }
        if ($act === 'publish') {
            [$ok] = publishable($c, report_for($id));
            if ($ok) {
                $url = trim((string)($_POST['url'] ?? ''));
                if (one('SELECT 1 FROM publications WHERE constat_id = ?', [$id])) q('UPDATE publications SET published_at = ?, url = ?, withdrawn_at = NULL WHERE constat_id = ?', [now(), $url, $id]);
                else q('INSERT INTO publications (constat_id, published_at, url) VALUES (?, ?, ?)', [$id, now(), $url]);
            }
        }
        if ($act === 'withdraw') q('UPDATE publications SET withdrawn_at = ?, note = ? WHERE constat_id = ?', [now(), (string)($_POST['note'] ?? ''), $id]);
        go("?p=constat&id=$id");
    }
    $b = '<h1>' . t('Constat', 'Finding') . ' <span class="muted">' . h($c['uid']) . '</span></h1>' . card_html($c, true);
    // revue
    $b .= '<details' . ($c['review'] ? '' : ' open') . '><summary>' . t('Décision humaine', 'Human decision') . ' : ' . h($c['review'] ? state_label($c['review']) : t('aucune', 'none')) . '</summary>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="review"><select name="verdict"><option value="valide">' . t('Valider', 'Validate') . '</option>'
        . '<option value="rejete">' . t('Rejeter', 'Reject') . '</option><option value="de_cote">' . t('Mettre de côté', 'Set aside') . '</option></select><label>' . t('Motif', 'Reason') . '</label><select name="motif">';
    foreach (REJECT_MOTIFS as $k => $l) $b .= '<option value="' . $k . '"' . ($c['review_motif'] === $k ? ' selected' : '') . '>' . h(t(...$l)) . '</option>';
    $b .= '</select><label>' . t('Note', 'Note') . '</label><input type="text" name="note"><label style="font-weight:400"><input type="checkbox" name="security" value="1"' . ((int)$c['security'] ? ' checked' : '') . '> '
        . t('Touche à la sécurité', 'Security-related') . '</label><button>' . t('Enregistrer', 'Save') . '</button></form></details>';
    // signalement (F6)
    if ($c['review'] === 'valide') {
        $r = report_for($id);
        $week = reports_this_week((int)$c['project_id']);
        $quota = (int)setting('reports_per_week', '2');
        $d = constat_data($c);
        $q = urlencode(trim(preg_replace('/\s+/', ' ', (string)($d['code']['symbol'] ?? '') ?: (string)($d['doc']['page'] ?? ''))));
        $b .= '<details open><summary>' . t('Signalement au mainteneur', 'Report to maintainer') . ($r ? ' : ' . h(t(...REPORT_STATES[$r['state']])) : '') . '</summary>';
        if ((int)$c['security']) $b .= '<div class="err">' . t('Sujet de sécurité : passer par le canal privé du projet, jamais par un ticket public.', 'Security topic: use the project\'s private channel, never a public issue.') . ' ' . link_out($pr['security_url']) . '</div>';
        if ($week >= $quota && (!$r || !$r['sent_at'])) $b .= '<div class="warn">' . sprintf(t('Déjà %d signalement(s) envoyé(s) à ce projet cette semaine (limite conseillée : %d).', 'Already %d report(s) sent to this project this week (advised limit: %d).'), $week, $quota) . '</div>';
        $b .= '<p><b>' . t('Règles du projet sur les contributions assistées par IA', 'Project rules on AI-assisted contributions') . '</b><br>' . ($pr['ai_rules'] ? nl2br(h($pr['ai_rules'])) : '<span class="warn">' . t('À renseigner dans la fiche du projet.', 'To fill in on the project page.') . '</span>')
            . '</p><p>' . link_out($pr['issues_url'] ? $pr['issues_url'] . '?q=' . $q : '', t('Chercher un ticket existant', 'Search existing issues')) . '</p>';
        $b .= '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="report"><label>' . t('Brouillon (à relire, envoi manuel)', 'Draft (proofread, send by hand)') . '</label>'
            . '<textarea name="draft" style="min-height:260px">' . h($r['draft'] ?? report_draft($c)) . '</textarea>'
            . '<label style="font-weight:400"><input type="checkbox" name="rules_checked" value="1"' . (!empty($r['rules_checked']) ? ' checked' : '') . '> ' . t('Règles IA du projet lues et respectées', 'Project AI rules read and followed') . '</label>'
            . '<label style="font-weight:400"><input type="checkbox" name="dup_checked" value="1"' . (!empty($r['dup_checked']) ? ' checked' : '') . '> ' . t('Aucun ticket identique', 'No identical issue') . '</label>'
            . '<label>' . t('Lien du ticket', 'Issue link') . '</label><input type="url" name="ticket_url" value="' . h($r['ticket_url'] ?? '') . '" placeholder="https://github.com/…">'
            . '<label>' . t('État', 'State') . '</label><select name="state">';
        foreach (REPORT_STATES as $k => $l) $b .= '<option value="' . $k . '"' . (($r['state'] ?? 'brouillon') === $k ? ' selected' : '') . '>' . h(t(...$l)) . '</option>';
        $b .= '</select><label>' . t('Note', 'Note') . '</label><input type="text" name="note" value="' . h($r['note'] ?? '') . '"><button>' . t('Enregistrer', 'Save') . '</button></form></details>';
        // publication (F7)
        [$ok, $why] = publishable($c, $r);
        $pub = one('SELECT * FROM publications WHERE constat_id = ?', [$id]);
        $b .= '<details' . ($ok ? ' open' : '') . '><summary>' . t('Publication', 'Publishing') . ' : ' . ($pub && $pub['published_at'] && !$pub['withdrawn_at'] ? t('publié', 'published') : ($ok ? t('publiable', 'publishable') : t('pas encore', 'not yet'))) . '</summary>';
        if (!$ok) $b .= '<p class="muted">' . h($why) . '</p>';
        $b .= '<label>' . t('Brouillon de post (rédaction finale à la main)', 'Post draft (final wording by hand)') . '</label><textarea>' . h(post_draft($c)) . '</textarea>';
        if ($ok && (!$pub || !$pub['published_at'] || $pub['withdrawn_at']))
            $b .= '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="publish"><label>' . t('Lien de la publication', 'Publication link') . '</label><input type="url" name="url"><button>' . t('Marquer publié', 'Mark published') . '</button></form>';
        if ($pub && $pub['published_at'] && !$pub['withdrawn_at'])
            $b .= '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="withdraw"><label>' . t('Retirer ou corriger (motif)', 'Withdraw or correct (reason)') . '</label><input type="text" name="note"><button class="btnr">' . t('Retirer', 'Withdraw') . '</button></form>';
        $b .= '</details>';
    }
    $b .= '<h2>' . t('Décisions', 'Decisions') . '</h2><div class="wrap"><table>';
    foreach (all('SELECT * FROM decisions WHERE constat_id = ? ORDER BY id', [$id]) as $dd)
        $b .= '<tr><td class="muted" style="white-space:nowrap">' . h(date('d/m/Y H:i', strtotime($dd['at']))) . '</td><td>' . h($dd['author']) . '</td><td>' . h($dd['verdict']) . ($dd['motif'] ? ' · ' . h($dd['motif']) : '') . '<div class="muted">' . h($dd['note']) . '</div></td></tr>';
    $b .= '</table></div><p class="muted"><a href="?p=lot&id=' . (int)$c['lot_id'] . '">' . t('Lot', 'Batch') . ' #' . (int)$c['lot_id'] . '</a></p>';
    layout(t('Constat', 'Finding'), $b);
}

// ---------------------------------------------------------------------------- signalements, publication
if ($p === 'reports') {
    $rows = all("SELECT c.*, p.name AS pname, r.state AS rstate, r.ticket_url, r.sent_at FROM constats c JOIN projects p ON p.id = c.project_id
                 LEFT JOIN reports r ON r.constat_id = c.id WHERE c.review = 'valide' ORDER BY (r.sent_at IS NULL) DESC, r.sent_at DESC, c.id DESC");
    $b = '<h1>' . t('Signalements', 'Reports') . '</h1><p class="muted">' . t("L'envoi est toujours manuel. Au plus quelques signalements par projet et par semaine.", 'Sending is always manual. At most a few reports per project per week.') . '</p><div class="wrap"><table>';
    foreach ($rows as $c) {
        $d = constat_data($c);
        $late = $c['rstate'] === 'envoye' && $c['sent_at'] && strtotime($c['sent_at']) < time() - 14 * 86400;
        $b .= '<tr><td><a href="?p=constat&id=' . (int)$c['id'] . '">' . h(mb_substr((string)($d['claim'] ?? ''), 0, 120)) . '</a><div class="muted">' . h($c['pname'] . ' ' . $c['version'] . ' · ' . $c['type'])
            . ($c['ticket_url'] ? ' · ' . link_out($c['ticket_url'], t('ticket', 'issue')) : '') . '</div></td><td>' . badge($c['rstate'] ? t(...REPORT_STATES[$c['rstate']]) : t('à signaler', 'to report'), $c['rstate'] ? '' : 'wait')
            . ($late ? badge(t('> 14 j sans réponse', '> 14 days, no answer'), 'ko') : '') . '</td></tr>';
    }
    layout(t('Signalements', 'Reports'), $b . '</table></div>' . (!$rows ? '<p class="muted">' . t('Aucun constat validé pour le moment.', 'No validated finding yet.') . '</p>' : ''));
}
if ($p === 'publish') {
    $b = '<h1>' . t('Publication', 'Publishing') . '</h1><p class="muted">' . sprintf(t('Publiable : validé, signalé, et %d jours écoulés ou réponse du mainteneur. Jamais un sujet de sécurité.', 'Publishable: validated, reported, and %d days passed or maintainer answered. Never a security topic.'), (int)setting('publish_delay_days', '7')) . '</p><div class="wrap"><table>';
    foreach (all("SELECT c.*, p.name AS pname, pb.published_at, pb.withdrawn_at FROM constats c JOIN projects p ON p.id = c.project_id LEFT JOIN publications pb ON pb.constat_id = c.id WHERE c.review = 'valide' ORDER BY c.id DESC") as $c) {
        [$ok, $why] = publishable($c, report_for((int)$c['id']));
        $d = constat_data($c);
        $st = $c['published_at'] && !$c['withdrawn_at'] ? badge(t('publié', 'published'), 'ok') : ($c['withdrawn_at'] ? badge(t('retiré', 'withdrawn'), 'ko') : ($ok ? badge(t('publiable', 'publishable'), 'run') : '<span class="muted">' . h($why) . '</span>'));
        $b .= '<tr><td><a href="?p=constat&id=' . (int)$c['id'] . '">' . h(mb_substr((string)($d['claim'] ?? ''), 0, 120)) . '</a><div class="muted">' . h($c['pname'] . ' ' . $c['version']) . '</div></td><td>' . $st . '</td></tr>';
    }
    layout(t('Publication', 'Publishing'), $b . '</table></div><p><a class="btn btn2" href="?p=export&f=json">' . t('Jeu de données (JSON)', 'Dataset (JSON)') . '</a><a class="btn btn2" href="?p=export&f=csv">CSV</a></p>');
}
if ($p === 'export') {
    $rows = all("SELECT c.*, p.name AS pname, r.state AS report_state, r.ticket_url, pb.published_at FROM constats c JOIN projects p ON p.id = c.project_id
                 LEFT JOIN reports r ON r.constat_id = c.id LEFT JOIN publications pb ON pb.constat_id = c.id WHERE c.review IN ('valide','rejete') ORDER BY c.id");
    $out = [];
    foreach ($rows as $c) {
        $d = constat_data($c);
        $out[] = ['id' => $c['uid'], 'project' => $c['pname'], 'version' => $c['version'], 'type' => $c['type'], 'origin' => $c['origin'],
                  'execution' => $c['status_exec'], 'judge' => $c['judge'], 'human' => $c['review'], 'reject_reason' => $c['review_motif'],
                  'security' => (int)$c['security'], 'maintainer' => (int)$c['security'] ? null : $c['report_state'], 'issue' => (int)$c['security'] ? null : $c['ticket_url'],
                  'published' => $c['published_at'], 'claim' => $d['claim'] ?? '', 'doc_url' => $d['doc']['url'] ?? '', 'code_url' => $d['code']['url'] ?? '',
                  'found_at' => substr($c['created_at'], 0, 10)];
    }
    if (($_GET['f'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="docproof_constats.csv"');
        $fh = fopen('php://output', 'w');
        if ($out) fputcsv($fh, array_keys($out[0]));
        foreach ($out as $r) fputcsv($fh, $r);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="docproof_constats.json"');
    exit(json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// ---------------------------------------------------------------------------- mesures (section 11)
if ($p === 'metrics') {
    $fmt = fn($x) => $x === null ? '<span class="muted">-</span>' : $x . ' %';
    $row = function (string $label, array $m) use ($fmt): string {
        return '<tr><td>' . $label . '</td><td>' . $m['presented'] . '</td><td>' . $fmt($m['review_precision']) . '</td><td>' . $fmt($m['published_precision'])
            . ' <span class="muted">(' . $m['answered'] . ')</span></td><td>' . $fmt($m['judge_exec']) . '</td><td>' . $fmt($m['judge_human']) . '</td><td>'
            . ($m['review_seconds'] === null ? '-' : $m['review_seconds'] . ' s') . '</td><td>' . $m['fixed'] . '</td></tr>';
    };
    $head = '<div class="wrap"><table><tr><th></th><th>' . t('Revus', 'Reviewed') . '</th><th>' . t('Précision revue', 'Review precision') . '</th><th>' . t('Précision publiée (≥ 80 %)', 'Published precision (≥ 80%)')
          . '</th><th>' . t('Juge/exécution', 'Judge/execution') . '</th><th>' . t('Juge/humain', 'Judge/human') . '</th><th>' . t('Temps/carte (< 2 min)', 'Time/card (< 2 min)') . '</th><th>' . t('Corrigés (≥ 5)', 'Fixed (≥ 5)') . '</th></tr>';
    $b = '<h1>' . t('Mesures', 'Metrics') . '</h1>' . $head . $row('<b>' . t('Total', 'Total') . '</b>', metrics());
    foreach (array_keys(TYPE_LABELS) as $ty) $b .= $row(h(type_label($ty)), metrics(null, $ty));
    $b .= '</table></div><h2>' . t('Par projet', 'Per project') . '</h2>' . $head;
    foreach (all('SELECT id, name FROM projects ORDER BY position, name') as $pr) $b .= $row(h($pr['name']), metrics((int)$pr['id']));
    $b .= '</table></div>';
    // alertes de la section 16
    $all = metrics();
    $alerts = [];
    if ($all['presented'] >= 30 && $all['review_precision'] !== null && $all['review_precision'] < 50) $alerts[] = t('Moins de la moitié des constats validés à la revue : arrêt et remise à plat de l\'extraction (§16).', 'Less than half of findings validated at review: stop and rework extraction (§16).');
    foreach (array_keys(TYPE_LABELS) as $ty) { $m = metrics(null, $ty); if ($m['answered'] >= 3 && $m['published_precision'] < 80) $alerts[] = sprintf(t('%s sous 80 %% de précision publiée : retirer ce type des publications (§16).', '%s below 80%% published precision: remove this type from publications (§16).'), $ty); }
    if ($all['review_seconds'] !== null && $all['review_seconds'] > 300) $alerts[] = t('Plus de 5 min par carte : réduire le périmètre (§16).', 'More than 5 min per card: reduce the scope (§16).');
    foreach ($alerts as $al) $b .= '<div class="warn">' . h($al) . '</div>';
    $b .= '<h2>' . t('Test par agent', 'Agent test') . '</h2><div class="wrap"><table><tr><th>' . t('Projet', 'Project') . '</th><th>Version</th><th>' . t('Réussite', 'Success') . '</th><th>' . t('Protocole', 'Protocol') . '</th></tr>';
    foreach (all("SELECT ar.project_id, ar.version, ar.lot_id, SUM(ar.success) AS s, SUM(ar.total) AS n, MAX(ar.data) AS data, p.name FROM agent_results ar JOIN projects p ON p.id = ar.project_id
                  GROUP BY ar.project_id, ar.version, ar.lot_id, p.name ORDER BY p.name, ar.lot_id DESC") as $r) {
        $pt = jd($r['data'])['protocol'] ?? [];
        $b .= '<tr><td>' . h($r['name']) . '</td><td>' . h($r['version']) . '</td><td>' . (int)$r['s'] . '/' . (int)$r['n'] . ' (' . ((int)$r['n'] ? round(100 * $r['s'] / $r['n']) : 0) . ' %)</td><td class="muted">'
            . h(($pt['model'] ?? '') . ' · ' . ($pt['trials'] ?? '') . ' ' . t('essais', 'trials') . ' · T=' . ($pt['temperature'] ?? '')) . ' · <a href="?p=lot&id=' . (int)$r['lot_id'] . '">#' . (int)$r['lot_id'] . '</a></td></tr>';
    }
    layout(t('Mesures', 'Metrics'), $b . '</table></div>');
}

// ---------------------------------------------------------------------------- projets et taches d'agent
if ($p === 'projects') {
    $b = '<h1>' . t('Projets', 'Projects') . '</h1><p class="muted">' . t('Uniquement des projets open source. Aucun produit de votre employeur, de ses clients ou concurrents.', 'Open-source projects only. No product of your employer, its clients or competitors.') . '</p><div class="wrap"><table>';
    foreach (all('SELECT * FROM projects ORDER BY position, name') as $pr) {
        $last = one('SELECT version FROM lots WHERE project_id = ? AND version IS NOT NULL ORDER BY id DESC LIMIT 1', [$pr['id']]);
        $b .= '<tr><td><a href="?p=project&id=' . (int)$pr['id'] . '">' . h($pr['name']) . '</a><div class="muted">' . h(preg_replace('#^https://github.com/#', '', $pr['repo'])) . '</div></td><td>'
            . ((int)$pr['enabled'] ? badge(t('actif', 'active'), 'ok') : badge(t('inactif', 'inactive'))) . ($pr['ai_rules'] ? '' : badge(t('règles IA à lire', 'AI rules to read'), 'wait'))
            . ($last ? '<div class="muted">v' . h($last['version']) . '</div>' : '') . '</td></tr>';
    }
    layout(t('Projets', 'Projects'), $b . '</table></div><p><a class="btn btn2" href="?p=project&id=0">' . t('Ajouter un projet', 'Add a project') . '</a></p>');
}
if ($p === 'project') {
    $id = idp();
    $pr = $id ? one('SELECT * FROM projects WHERE id = ?', [$id]) : null;
    if ($id && !$pr) { http_response_code(404); layout('404', 'Projet introuvable'); }
    $fields = ['name', 'slug', 'repo', 'pip', 'tag_pattern', 'version', 'docs_repo', 'docs_ref', 'docs_root', 'docs_url', 'install', 'subdir', 'issues_url', 'security_url', 'ai_rules', 'notes'];
    $lists = ['pip_extra', 'import_names', 'docs_paths'];
    if ($post) {
        $act = (string)($_POST['act'] ?? 'save');
        if ($act === 'save') {
            $v = [];
            foreach ($fields as $f) $v[$f] = trim((string)($_POST[$f] ?? ''));
            $v['slug'] = preg_replace('/[^a-z0-9-]/', '', strtolower($v['slug'] ?: $v['name']));
            $v['install'] = $v['install'] === 'source' ? 'source' : 'pypi';
            if (@preg_match('/' . str_replace('/', '\/', $v['tag_pattern']) . '/', '') === false) { flash(t('Motif de tag invalide.', 'Invalid tag pattern.')); go("?p=project&id=$id"); }
            foreach ($lists as $f) $v[$f] = je(array_values(array_filter(array_map('trim', preg_split('/\R|,/', (string)($_POST[$f] ?? ''))))));
            $v['enabled'] = !empty($_POST['enabled']) ? 1 : 0;
            if (!$v['name'] || !preg_match('#^https://#', $v['repo'])) { flash(t('Nom et dépôt https:// obligatoires.', 'Name and https:// repository required.')); go("?p=project&id=$id"); }
            $cols = array_keys($v);
            if ($pr) q('UPDATE projects SET ' . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . ' WHERE id = ?', array_merge(array_values($v), [$id]));
            else { q('INSERT INTO projects (' . implode(', ', $cols) . ', created_at, position) VALUES (' . str_repeat('?, ', count($cols)) . '?, 99)', array_merge(array_values($v), [now()])); $id = (int)db()->lastInsertId(); }
            flash(t('Enregistré.', 'Saved.'));
        } elseif ($act === 'task' && $pr) {
            $ref = preg_replace('/[^\w-]/', '', (string)($_POST['ref'] ?? '')) ?: 't' . ((int)one('SELECT COUNT(*) AS n FROM agent_tasks WHERE project_id = ?', [$id])['n'] + 1);
            $file = preg_match('/^[\w.-]+\.py$/', (string)($_POST['check_file'] ?? '')) ? $_POST['check_file'] : 'main.py';
            q('INSERT INTO agent_tasks (project_id, ref, statement, check_file, expect_rc, expect_regex, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
              [$id, $ref, trim((string)$_POST['statement']), $file, (int)($_POST['expect_rc'] ?? 0), (string)($_POST['expect_regex'] ?? ''), now()]);
        } elseif ($act === 'task_off' && $pr) {
            q('UPDATE agent_tasks SET active = 1 - active WHERE id = ? AND project_id = ?', [(int)$_POST['task'], $id]);
        } elseif ($act === 'task_edit' && $pr) {  // modifiable tant qu'aucun essai ne l'a utilisee (A1.3)
            q('UPDATE agent_tasks SET statement = ?, expect_regex = ? WHERE id = ? AND project_id = ? AND locked_at IS NULL',
              [trim((string)$_POST['statement']), (string)($_POST['expect_regex'] ?? ''), (int)$_POST['task'], $id]);
        }
        go("?p=project&id=$id");
    }
    $val = fn($f) => h($pr[$f] ?? ($f === 'install' ? 'pypi' : ($f === 'version' ? 'latest' : '')));
    $lv = fn($f) => h(implode("\n", jd($pr[$f] ?? '')));
    $lab = ['name' => t('Nom', 'Name'), 'slug' => t('Identifiant', 'Slug'), 'repo' => t('Dépôt du code (https)', 'Code repository (https)'), 'pip' => t('Paquet PyPI', 'PyPI package'),
            'tag_pattern' => t('Motif des tags de version (regex, groupe 1 = version)', 'Release tag pattern (regex, group 1 = version)'), 'version' => t('Version (latest = dernière publiée)', 'Version (latest = last release)'),
            'docs_repo' => t('Dépôt de la doc (vide = même dépôt, doc versionnée)', 'Docs repository (empty = same repo, versioned docs)'), 'docs_ref' => t('Branche de la doc ({tag}, {version} acceptés)', 'Docs branch ({tag}, {version} allowed)'),
            'docs_root' => t('Dossier racine de la doc', 'Docs root folder'), 'docs_url' => t('Site public de la doc', 'Public docs site'), 'install' => t('Installation : pypi ou source', 'Install: pypi or source'),
            'subdir' => t('Sous-dossier du paquet (install source)', 'Package subfolder (source install)'), 'issues_url' => t('Tickets', 'Issues'), 'security_url' => t('Canal sécurité privé', 'Private security channel'),
            'ai_rules' => t('Règles sur les contributions assistées par IA (lues le …)', 'Rules on AI-assisted contributions (read on …)'), 'notes' => 'Notes'];
    $b = '<h1>' . h($pr['name'] ?? t('Nouveau projet', 'New project')) . '</h1><form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="save">';
    foreach ($fields as $f) $b .= '<label>' . h($lab[$f]) . '</label>' . (in_array($f, ['ai_rules', 'notes'], true) ? '<textarea name="' . $f . '">' . $val($f) . '</textarea>' : '<input type="text" name="' . $f . '" value="' . $val($f) . '">');
    $b .= '<label>' . t('Pages de doc analysées (une par ligne, * accepté, {version})', 'Analysed doc pages (one per line, * allowed, {version})') . '</label><textarea name="docs_paths">' . $lv('docs_paths') . '</textarea>'
        . '<label>' . t('Modules du projet (import)', 'Project modules (import)') . '</label><textarea name="import_names" style="min-height:60px">' . $lv('import_names') . '</textarea>'
        . '<label>' . t('Paquets en plus', 'Extra packages') . '</label><textarea name="pip_extra" style="min-height:60px">' . $lv('pip_extra') . '</textarea>'
        . '<label style="font-weight:400"><input type="checkbox" name="enabled" value="1"' . (!$pr || (int)$pr['enabled'] ? ' checked' : '') . '> ' . t('Actif', 'Active') . '</label><button>' . t('Enregistrer', 'Save') . '</button></form>';
    if ($pr) {
        $b .= '<h2>' . t("Tâches du test par agent", 'Agent test tasks') . '</h2><p class="muted">' . t('Fixées avant les essais : une tâche utilisée par un lot n\'est plus modifiable (on la désactive et on en crée une autre).', 'Fixed before trials: a task used by a batch can no longer be edited (deactivate it and create another).') . '</p>';
        foreach (all('SELECT * FROM agent_tasks WHERE project_id = ? ORDER BY id', [$id]) as $tk) {
            $b .= '<div class="card"><b>' . h($tk['ref']) . '</b> ' . ((int)$tk['active'] ? '' : badge(t('inactive', 'inactive'))) . ($tk['locked_at'] ? badge(t('figée', 'locked')) : '');
            if ($tk['locked_at']) $b .= '<p>' . h($tk['statement']) . '</p><p class="muted">' . h($tk['check_file']) . ' · rc=' . (int)$tk['expect_rc'] . ' · /' . h($tk['expect_regex']) . '/</p>';
            else $b .= '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="task_edit"><input type="hidden" name="task" value="' . (int)$tk['id'] . '"><textarea name="statement">' . h($tk['statement']) . '</textarea><label>' . t('Sortie attendue (regex)', 'Expected output (regex)') . '</label><input type="text" name="expect_regex" value="' . h($tk['expect_regex']) . '"><button class="btn2">' . t('Modifier', 'Edit') . '</button></form>';
            $b .= '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="task_off"><input type="hidden" name="task" value="' . (int)$tk['id'] . '"><button class="lnk">' . ((int)$tk['active'] ? t('Désactiver', 'Deactivate') : t('Réactiver', 'Reactivate')) . '</button></form></div>';
        }
        $b .= '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="act" value="task"><h3>' . t('Nouvelle tâche', 'New task') . '</h3>'
            . '<label>' . t('Identifiant', 'Ref') . '</label><input type="text" name="ref" placeholder="t1"><label>' . t('Énoncé (tiré du tutoriel de démarrage)', 'Statement (from the getting-started tutorial)') . '</label><textarea name="statement" required></textarea>'
            . '<label>' . t('Fichier exécuté par le contrôle', 'File run by the check') . '</label><input type="text" name="check_file" value="main.py"><label>' . t('Code de retour attendu', 'Expected exit code') . '</label><input type="number" name="expect_rc" value="0">'
            . '<label>' . t('Sortie attendue (regex, vide = seul le code de retour compte)', 'Expected output (regex, empty = exit code only)') . '</label><input type="text" name="expect_regex"><button>' . t('Ajouter', 'Add') . '</button></form>';
    }
    layout($pr['name'] ?? t('Nouveau projet', 'New project'), $b);
}

// ---------------------------------------------------------------------------- administration
if ($p === 'admin') {
    if ($post) {
        $act = (string)($_POST['act'] ?? '');
        if ($act === 'settings') {
            foreach (['site_name' => 'docproof', 'reports_per_week' => '2', 'publish_delay_days' => '7', 'max_attempts' => '6', 'mail_from' => '', 'notify' => '0'] as $k => $def) {
                $v = trim((string)($_POST[$k] ?? $def));
                if (in_array($k, ['reports_per_week', 'publish_delay_days', 'max_attempts'], true)) $v = (string)max(1, (int)$v);
                if ($k === 'mail_from' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) continue;
                set_setting($k, $k === 'notify' ? (!empty($_POST['notify']) ? '1' : '0') : $v);
            }
            flash(t('Réglages enregistrés.', 'Settings saved.'));
        } elseif ($act === 'mailtest') {
            flash(send_mail($u['email'], site_name() . ' : test', t("Ceci est un mail de test.", 'This is a test email.')) ? t('Mail de test envoyé.', 'Test email sent.') : t("Envoi impossible : vérifiez l'expéditeur.", 'Sending failed: check the sender.'));
        } elseif ($act === 'password') {
            if (!password_verify((string)$_POST['old'], $u['pass_hash']) || strlen((string)$_POST['new']) < 12) flash(t('Ancien mot de passe faux, ou nouveau trop court (12).', 'Wrong old password, or new one too short (12).'));
            else { q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $u['id']]); flash(t('Mot de passe changé.', 'Password changed.')); }
        }
        go('?p=admin');
    }
    $b = '<h1>' . t('Administration', 'Admin') . '</h1>';
    $b .= '<details open><summary>' . t('Moteurs vus depuis 7 jours', 'Engines seen in the last 7 days') . '</summary><div class="wrap"><table>';
    foreach (all('SELECT * FROM workers WHERE last_seen >= ? ORDER BY last_seen DESC', [date('Y-m-d H:i:s', time() - 7 * 86400)]) as $w) {
        $i = jd($w['info']);
        $b .= '<tr><td>' . t('Moteur', 'Engine') . ' ' . h(substr(md5($w['name']), 0, 4)) . '<div class="muted">' . h(ago($w['last_seen'])) . '</div></td><td>'
            . (strtotime($w['last_seen']) > time() - 300 ? badge(t('en marche', 'running'), 'ok') : badge(t('arrêté', 'stopped'))) . (($i['isolation'] ?? 'ok') === 'ok' ? '' : badge(t('isolation indisponible', 'isolation unavailable'), 'ko'))
            . '<div class="muted">' . h(t('code', 'code') . ' ' . substr((string)($i['version'] ?? ''), 0, 40)) . (!empty($i['session_end']) ? ' · ' . t('fin de session', 'session end') . ' ' . h($i['session_end']) : '') . '</div></td></tr>';
    }
    $b .= '</table></div></details>';
    $b .= '<details><summary>' . t("File d'attente", 'Queue') . '</summary><div class="wrap"><table>' . implode('', array_map('lot_row', all("SELECT * FROM lots WHERE status IN ('queued','running') ORDER BY attempts DESC, created_at"))) . '</table></div></details>';
    $b .= '<details><summary>' . t('Réglages', 'Settings') . '</summary><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="settings">'
        . '<label>' . t('Nom du site', 'Site name') . '</label><input type="text" name="site_name" value="' . h(site_name()) . '">'
        . '<label>' . t('Signalements conseillés par projet et par semaine', 'Advised reports per project per week') . '</label><input type="number" name="reports_per_week" value="' . h(setting('reports_per_week', '2')) . '">'
        . '<label>' . t('Délai avant publication (jours)', 'Delay before publishing (days)') . '</label><input type="number" name="publish_delay_days" value="' . h(setting('publish_delay_days', '7')) . '">'
        . '<label>' . t('Tentatives par lot', 'Attempts per batch') . '</label><input type="number" name="max_attempts" value="' . max_attempts() . '">'
        . '<label>' . t('Expéditeur des mails', 'Email sender') . '</label><input type="email" name="mail_from" value="' . h(mail_from()) . '">'
        . '<label style="font-weight:400"><input type="checkbox" name="notify" value="1"' . (setting('notify', '1') === '1' ? ' checked' : '') . '> ' . t('Me prévenir par mail quand un lot se termine', 'Email me when a batch ends') . '</label>'
        . '<button>' . t('Enregistrer', 'Save') . '</button></form><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="mailtest"><button class="btn2">' . t('Mail de test', 'Test email') . '</button></form></details>';
    $wl = (int)one('SELECT COUNT(*) AS n FROM waitlist WHERE unsubscribed_at IS NULL')['n'];
    $b .= '<details><summary>' . t("Liste d'attente", 'Waiting list') . ' (' . $wl . ')</summary><p><a class="btn btn2" href="?p=waitlist_csv">' . t('Exporter (CSV)', 'Export (CSV)') . '</a></p><p class="muted">' . t('Chaque message envoyé doit contenir le lien de désinscription de la personne (colonne unsubscribe).', 'Every message sent must contain the person\'s unsubscribe link (unsubscribe column).') . '</p></details>';
    $b .= '<details><summary>' . t('Diagnostics par lot', 'Diagnostics per batch') . '</summary><div class="wrap"><table>';
    foreach (all('SELECT id, name, diag_at, status FROM lots WHERE diag_at IS NOT NULL ORDER BY diag_at DESC LIMIT 40') as $l)
        $b .= '<tr><td><a href="?p=lot&id=' . (int)$l['id'] . '">' . h($l['name']) . '</a></td><td><a href="?p=dl&id=' . (int)$l['id'] . '&f=diag.zip">diag.zip</a> · ' . h(ago($l['diag_at'])) . '</td></tr>';
    $b .= '</table></div></details>';
    $b .= '<details><summary>' . t('Export du jeu de données', 'Dataset export') . '</summary><p class="muted">' . t('Constats validés et rejetés, sans les sujets de sécurité détaillés.', 'Validated and rejected findings, without security details.') . '</p><p><a class="btn btn2" href="?p=export&f=json">JSON</a><a class="btn btn2" href="?p=export&f=csv">CSV</a></p></details>';
    $b .= '<details><summary>' . t('Mot de passe', 'Password') . '</summary><form method="post">' . csrf_field() . '<input type="hidden" name="act" value="password"><label>' . t('Actuel', 'Current') . '</label><input type="password" name="old" autocomplete="current-password"><label>' . t('Nouveau (12 caractères au moins)', 'New (12 characters minimum)') . '</label><input type="password" name="new" autocomplete="new-password"><button>' . t('Changer', 'Change') . '</button></form></details>';
    layout(t('Administration', 'Admin'), $b);
}
if ($p === 'waitlist_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="liste_attente.csv"');
    $fh = fopen('php://output', 'w');
    fputcsv($fh, ['email', 'lang', 'consent_at', 'unsubscribe']);
    foreach (all('SELECT * FROM waitlist WHERE unsubscribed_at IS NULL ORDER BY id') as $r)
        fputcsv($fh, [$r['email'], $r['lang'], $r['consent_at'], rtrim((string)cfg('base_url', ''), '/') . '/?p=unsub&t=' . $r['token']]);
    exit;
}

http_response_code(404);
layout('404', '<div class="card">' . t('Page introuvable.', 'Page not found.') . '</div>');
