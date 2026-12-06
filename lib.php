<?php
// Socle du site docproof : configuration, base, sessions, file de lots, import des resultats, mesures.
declare(strict_types=1);

if (is_file(__DIR__ . '/config.php')) {
    $CFG = require __DIR__ . '/config.php';
} elseif (in_array(basename($_SERVER['SCRIPT_FILENAME'] ?? ''), ['install.php'], true) || PHP_SAPI === 'cli') {
    $CFG = ['db_dsn' => 'sqlite:' . __DIR__ . '/data/site.sqlite', 'db_user' => null, 'db_pass' => null, 'data_dir' => __DIR__ . '/data'];
} else {
    header('Location: install.php');
    exit;
}
date_default_timezone_set($CFG['timezone'] ?? 'Europe/Paris');

function cfg(string $k, $default = null) { global $CFG; return $CFG[$k] ?? $default; }

// ------------------------------------------------------------------ langue : t('francais', 'English')
function lang(): string {
    static $l = null;
    if ($l !== null) return $l;
    $c = $_COOKIE['lang'] ?? '';
    if (!in_array($c, ['fr', 'en'], true)) $c = me() ? 'fr' : 'en';  // espace prive en francais, page publique en anglais
    return $l = $c;
}
function t(string $fr, string $en): string { return lang() === 'en' ? $en : $fr; }
function h($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

// ------------------------------------------------------------------ base
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO(cfg('db_dsn'), cfg('db_user'), cfg('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if (is_sqlite()) { $pdo->exec('PRAGMA foreign_keys = ON'); $pdo->exec('PRAGMA busy_timeout = 5000'); }
    return $pdo;
}
function is_sqlite(): bool { return str_starts_with((string)cfg('db_dsn'), 'sqlite'); }
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch() ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function now(): string { return date('Y-m-d H:i:s'); }
function jd($s): array { return json_decode((string)$s, true) ?: []; }
function je($x): string { return json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

function schema(): array {
    $pk = is_sqlite() ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $tx = is_sqlite() ? 'TEXT' : 'MEDIUMTEXT';
    $e = is_sqlite() ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    return [
        "CREATE TABLE IF NOT EXISTS users (id $pk, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL,
            pass_hash VARCHAR(255) NOT NULL, is_admin INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS login_fails (ip VARCHAR(64) NOT NULL, at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) PRIMARY KEY, v $tx)$e",
        "CREATE TABLE IF NOT EXISTS workers (name VARCHAR(120) PRIMARY KEY, last_seen DATETIME NOT NULL, info $tx)$e",
        "CREATE TABLE IF NOT EXISTS projects (id $pk, slug VARCHAR(60) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
            repo VARCHAR(255) NOT NULL, pip VARCHAR(120) NOT NULL DEFAULT '', pip_extra $tx, import_names $tx,
            tag_pattern VARCHAR(255) NOT NULL DEFAULT '', version VARCHAR(60) NOT NULL DEFAULT 'latest',
            docs_repo VARCHAR(255) NOT NULL DEFAULT '', docs_ref VARCHAR(120) NOT NULL DEFAULT '', docs_root VARCHAR(255) NOT NULL DEFAULT '',
            docs_paths $tx, docs_url VARCHAR(255) NOT NULL DEFAULT '', install VARCHAR(20) NOT NULL DEFAULT 'pypi',
            subdir VARCHAR(255) NOT NULL DEFAULT '', ai_rules $tx, issues_url VARCHAR(255) NOT NULL DEFAULT '',
            security_url VARCHAR(255) NOT NULL DEFAULT '', enabled INT NOT NULL DEFAULT 1, position INT NOT NULL DEFAULT 0,
            notes $tx, created_at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS campaigns (id $pk, name VARCHAR(190) NOT NULL, kind VARCHAR(20) NOT NULL, notes $tx,
            created_at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS lots (id $pk, campaign_id INT NULL, project_id INT NOT NULL, kind VARCHAR(20) NOT NULL,
            name VARCHAR(190) NOT NULL, status VARCHAR(20) NOT NULL, options $tx, worker VARCHAR(120) NULL, lease_until DATETIME NULL,
            attempts INT NOT NULL DEFAULT 0, progress $tx, created_at DATETIME NOT NULL, started_at DATETIME NULL,
            finished_at DATETIME NULL, error $tx, checkpoint_at DATETIME NULL, diag_at DATETIME NULL, summary $tx,
            version VARCHAR(60) NULL, commit_id VARCHAR(64) NULL, collecte $tx, cost INT NOT NULL DEFAULT 0, refunded INT NOT NULL DEFAULT 0)$e",
        "CREATE TABLE IF NOT EXISTS events (id $pk, lot_id INT NOT NULL, at DATETIME NOT NULL, kind VARCHAR(30) NOT NULL, message $tx)$e",
        "CREATE TABLE IF NOT EXISTS constats (id $pk, uid VARCHAR(20) NOT NULL, lot_id INT NOT NULL, project_id INT NOT NULL,
            version VARCHAR(60) NOT NULL DEFAULT '', origin VARCHAR(20) NOT NULL, type VARCHAR(4) NOT NULL DEFAULT '',
            status_exec VARCHAR(20) NOT NULL, judge VARCHAR(20) NOT NULL DEFAULT '', state VARCHAR(24) NOT NULL,
            review VARCHAR(12) NULL, review_motif VARCHAR(40) NULL, security INT NOT NULL DEFAULT 0, data $tx,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS decisions (id $pk, constat_id INT NOT NULL, author VARCHAR(12) NOT NULL, verdict VARCHAR(30) NOT NULL,
            motif VARCHAR(40) NOT NULL DEFAULT '', note $tx, seconds INT NULL, at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS reports (id $pk, constat_id INT NOT NULL UNIQUE, state VARCHAR(16) NOT NULL, ticket_url VARCHAR(400) NOT NULL DEFAULT '',
            private INT NOT NULL DEFAULT 0, rules_checked INT NOT NULL DEFAULT 0, dup_checked INT NOT NULL DEFAULT 0, draft $tx,
            sent_at DATETIME NULL, answered_at DATETIME NULL, updated_at DATETIME NOT NULL, note $tx)$e",
        "CREATE TABLE IF NOT EXISTS publications (constat_id INT PRIMARY KEY, published_at DATETIME NULL, url VARCHAR(400) NOT NULL DEFAULT '',
            withdrawn_at DATETIME NULL, note $tx)$e",
        "CREATE TABLE IF NOT EXISTS agent_tasks (id $pk, project_id INT NOT NULL, ref VARCHAR(40) NOT NULL, statement $tx,
            check_file VARCHAR(60) NOT NULL DEFAULT 'main.py', expect_rc INT NOT NULL DEFAULT 0, expect_regex VARCHAR(400) NOT NULL DEFAULT '',
            locked_at DATETIME NULL, active INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS agent_results (id $pk, lot_id INT NOT NULL, project_id INT NOT NULL, task_id INT NULL, ref VARCHAR(40) NOT NULL,
            version VARCHAR(60) NOT NULL DEFAULT '', success INT NOT NULL, total INT NOT NULL, data $tx, at DATETIME NOT NULL)$e",
        "CREATE TABLE IF NOT EXISTS waitlist (id $pk, email VARCHAR(190) NOT NULL UNIQUE, token CHAR(32) NOT NULL, lang VARCHAR(5) NOT NULL DEFAULT 'en',
            consent_at DATETIME NOT NULL, unsubscribed_at DATETIME NULL)$e",
    ];
}

const SCHEMA_VERSION = 1;
function ensure_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try { $v = (int)(one("SELECT v FROM settings WHERE k = 'schema_version'")['v'] ?? 0); } catch (Throwable $e) { $v = 0; }
    if ($v >= SCHEMA_VERSION) return;
    foreach (schema() as $sql) db()->exec($sql);
    // colonnes ajoutees par les versions suivantes : ALTER TABLE ... ADD COLUMN dans un try (deja presente = ignore)
    foreach ([] as $sql) { try { db()->exec($sql); } catch (Throwable $e) {} }
    foreach (['CREATE INDEX idx_constats_lot ON constats (lot_id)', 'CREATE INDEX idx_constats_state ON constats (state)',
              'CREATE INDEX idx_events_lot ON events (lot_id)'] as $sql) { try { db()->exec($sql); } catch (Throwable $e) {} }
    if (!one('SELECT 1 FROM projects LIMIT 1')) seed_projects();
    set_setting('schema_version', (string)SCHEMA_VERSION);
}
function setting(string $k, $default = null) {
    try { $r = one('SELECT v FROM settings WHERE k = ?', [$k]); } catch (Throwable $e) { return $default; }
    return $r ? $r['v'] : $default;
}
function set_setting(string $k, string $v): void {
    if (one('SELECT 1 FROM settings WHERE k = ?', [$k])) q('UPDATE settings SET v = ? WHERE k = ?', [$v, $k]);
    else q('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
}
function site_name(): string { return (string)setting('site_name', 'docproof'); }

// ------------------------------------------------------------------ projets de depart (a verifier dans « Projets »)
function seed_projects(): void {
    require __DIR__ . '/seed.php';
    $i = 0;
    foreach (SEED_PROJECTS as $p) {
        q('INSERT INTO projects (slug, name, repo, pip, pip_extra, import_names, tag_pattern, docs_repo, docs_ref, docs_root, docs_paths,
           docs_url, install, subdir, ai_rules, issues_url, security_url, enabled, position, notes, created_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)',
          [$p['slug'], $p['name'], $p['repo'], $p['pip'], je($p['pip_extra'] ?? []), je($p['import_names']), $p['tag_pattern'] ?? '',
           $p['docs_repo'] ?? '', $p['docs_ref'] ?? '', $p['docs_root'] ?? '', je($p['docs_paths']), $p['docs_url'] ?? '',
           $p['install'] ?? 'pypi', $p['subdir'] ?? '', $p['ai_rules'] ?? '', $p['issues_url'] ?? '', $p['security_url'] ?? '',
           $i++, $p['notes'] ?? '', now()]);
    }
}

// ------------------------------------------------------------------ fichiers (hors d'atteinte du web : data/.htaccess)
function data_dir(): string { return rtrim((string)cfg('data_dir', __DIR__ . '/data'), '/'); }
function lot_dir(int $id): string {
    $d = data_dir() . "/lots/$id";
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}
function atomic_put(string $path, string $data): void {
    $tmp = $path . '.part' . bin2hex(random_bytes(3));
    file_put_contents($tmp, $data);
    rename($tmp, $path);
}
function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (array_diff(scandir($d), ['.', '..']) as $f) {
        $p = "$d/$f";
        is_dir($p) && !is_link($p) ? rrmdir($p) : @unlink($p);
    }
    @rmdir($d);
}
function send_file(string $path, string $name, string $type = 'application/octet-stream', bool $inline = false): void {
    if (!is_file($path)) { http_response_code(404); exit('Fichier introuvable'); }
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($name) . '"');
    header('X-Content-Type-Options: nosniff');
    if ($inline) header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");
    readfile($path);
    exit;
}

// ------------------------------------------------------------------ sessions, droits, CSRF
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('dp');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    session_start();
}
function me(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    if (!isset($_COOKIE['dp'])) return $u = null;
    start_session();
    return $u = isset($_SESSION['uid']) ? one('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]) : null;
}
function require_login(): array {
    $u = me();
    if (!$u) { header('Location: ?p=login'); exit; }
    return $u;
}
function csrf(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function check_csrf(): void {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit(t('Jeton de formulaire invalide : rechargez la page.', 'Invalid form token: reload the page.'));
    }
}
function event(int $lot, string $kind, string $msg): void {
    q('INSERT INTO events (lot_id, at, kind, message) VALUES (?, ?, ?, ?)', [$lot, now(), $kind, $msg]);
}

// ------------------------------------------------------------------ file d'attente : baux, tentatives
const LOT_STATUS = ['queued' => ['En attente', 'Queued'], 'running' => ['En cours', 'Running'], 'done' => ['Terminé', 'Done'],
                    'failed' => ['Échec', 'Failed'], 'cancelled' => ['Annulé', 'Cancelled']];
function status_label(string $s): string { return isset(LOT_STATUS[$s]) ? t(...LOT_STATUS[$s]) : $s; }
function max_attempts(): int { return (int)setting('max_attempts', (string)cfg('max_attempts', 6)); }
function lease_seconds(): int { return (int)cfg('lease_seconds', 600); }

function give_up(int $id, string $why): void {
    $n = max_attempts();
    q("UPDATE lots SET status = 'failed', worker = NULL, lease_until = NULL, finished_at = ?, error = ? WHERE id = ?",
      [now(), "Le traitement n'a pas pu aboutir après $n tentatives ($why). Vous pouvez relancer le lot.", $id]);
    event($id, 'failed', "Abandon après $n tentatives : $why");
    refund_lot($id);
    notify_lot($id);
}
// remboursement : docproof est gratuit (aucun credit) ; la fonction existe pour garder la meme mecanique de file
function refund_lot(int $id): void {
    $l = one('SELECT cost, refunded FROM lots WHERE id = ?', [$id]);
    if ($l && (int)$l['cost'] > 0 && !(int)$l['refunded']) {
        q('UPDATE lots SET refunded = 1 WHERE id = ?', [$id]);
        event($id, 'refund', 'Crédits remboursés');
    }
}
function expire_leases(): void {
    foreach (all("SELECT id, attempts FROM lots WHERE status = 'running' AND lease_until < ?", [now()]) as $l) {
        $n = q("UPDATE lots SET status = 'queued', worker = NULL, lease_until = NULL WHERE id = ? AND status = 'running' AND lease_until < ?",
               [$l['id'], now()])->rowCount();
        if ($n !== 1) continue;
        if ((int)$l['attempts'] >= max_attempts()) give_up((int)$l['id'], 'moteur arrêté sans prévenir');
        else event((int)$l['id'], 'requeued', "Moteur arrêté sans prévenir : le lot reprendra là où il s'était arrêté");
    }
}
function engines_online(): array {
    return all('SELECT * FROM workers WHERE last_seen >= ? ORDER BY last_seen DESC', [date('Y-m-d H:i:s', time() - 300)]);
}
function queue_position(int $id): int {
    $l = one('SELECT created_at, attempts FROM lots WHERE id = ?', [$id]);
    if (!$l) return 0;
    return 1 + (int)one("SELECT COUNT(*) AS n FROM lots WHERE status = 'queued' AND (attempts > ? OR (attempts = ? AND (created_at < ? OR (created_at = ? AND id < ?))))",
                        [$l['attempts'], $l['attempts'], $l['created_at'], $l['created_at'], $id])['n'];
}

// ------------------------------------------------------------------ creation d'un lot : specification figee (A1.3)
function project_spec(array $p): array {
    return ['slug' => $p['slug'], 'name' => $p['name'], 'repo' => $p['repo'], 'pip' => $p['pip'], 'pip_extra' => jd($p['pip_extra']),
            'import_names' => jd($p['import_names']), 'tag_pattern' => $p['tag_pattern'], 'version' => $p['version'] ?: 'latest',
            'docs_repo' => $p['docs_repo'], 'docs_ref' => $p['docs_ref'], 'docs_root' => $p['docs_root'], 'docs_paths' => jd($p['docs_paths']),
            'docs_url' => $p['docs_url'], 'install' => $p['install'], 'subdir' => $p['subdir']];
}
function create_lot(array $p, string $kind, ?int $campaign, array $opts = []): int {
    $tasks = [];
    if ($kind === 'agent') {
        foreach (all('SELECT * FROM agent_tasks WHERE project_id = ? AND active = 1 ORDER BY id', [$p['id']]) as $t) {
            $tasks[] = ['id' => (int)$t['id'], 'ref' => $t['ref'], 'statement' => $t['statement'],
                        'check' => ['file' => $t['check_file'], 'expect_rc' => (int)$t['expect_rc'], 'expect_regex' => $t['expect_regex']]];
            if (!$t['locked_at']) q('UPDATE agent_tasks SET locked_at = ? WHERE id = ?', [now(), $t['id']]);
        }
        if (!$tasks) throw new RuntimeException(t("Aucune tâche d'agent définie pour ", 'No agent task defined for ') . $p['name']);
    }
    $name = $p['name'] . ' · ' . ($kind === 'agent' ? t('test par agent', 'agent test') : t('analyse', 'analysis'))
          . ' · ' . ($opts['version'] ?? ($p['version'] ?: 'latest'));
    q("INSERT INTO lots (campaign_id, project_id, kind, name, status, options, created_at) VALUES (?, ?, ?, ?, 'queued', ?, ?)",
      [$campaign, $p['id'], $kind, $name, je($opts), now()]);
    $id = (int)db()->lastInsertId();
    $spec = ['lot' => $id, 'kind' => $kind, 'lang' => $opts['lang'] ?? 'fr', 'project' => project_spec($p), 'options' => $opts];
    if (!empty($opts['version'])) $spec['project']['version'] = $opts['version'];
    if ($kind === 'agent') { $spec['tasks'] = $tasks; $spec['trials'] = max(1, min(10, (int)($opts['trials'] ?? 5))); }
    atomic_put(lot_dir($id) . '/spec.json', je($spec));
    event($id, 'queued', 'Lot créé');
    return $id;
}

// ------------------------------------------------------------------ import des resultats d'un lot
const REVIEW_STATES = ['a_revoir'];
function import_results(array $l, string $rd): int {
    $lot = (int)$l['id'];
    $col = json_decode((string)@file_get_contents("$rd/collecte.json"), true) ?: [];
    q('UPDATE lots SET version = ?, commit_id = ?, collecte = ? WHERE id = ?', [$col['version'] ?? null, $col['commit'] ?? null, je($col), $lot]);
    $cands = json_decode((string)@file_get_contents("$rd/constats.json"), true) ?: [];
    db()->beginTransaction();
    try {
        // un lot relance remplace ses constats, sans perdre les decisions deja prises (cle : uid)
        $prev = [];
        foreach (all('SELECT id, uid FROM constats WHERE lot_id = ?', [$lot]) as $r) $prev[$r['uid']] = (int)$r['id'];
        $n = 0;
        foreach ($cands as $k) {
            $uid = substr(preg_replace('/[^\w]/', '', (string)($k['id'] ?? '')), 0, 20);
            if ($uid === '') continue;
            $judge = (string)($k['juge']['decision'] ?? '');
            $ex = (string)($k['status_exec'] ?? '');
            if ($k['origin'] === 'agent') $state = 'candidat_agent';
            elseif ($ex === 'confirme' && $judge === 'accepte') $state = 'a_revoir';
            elseif ($ex === 'confirme') $state = 'confirme_rejete_juge';
            elseif ($judge === 'rejete') $state = 'rejete_juge';
            else $state = $ex ?: 'indetermine';
            $data = je($k);
            if (isset($prev[$uid])) {
                q('UPDATE constats SET type = ?, status_exec = ?, judge = ?, data = ?, updated_at = ?,
                   state = CASE WHEN review IS NULL THEN ? ELSE state END WHERE id = ?',
                  [$k['type'] ?? '', $ex, $judge, $data, now(), $state, $prev[$uid]]);
                unset($prev[$uid]);
            } else {
                q('INSERT INTO constats (uid, lot_id, project_id, version, origin, type, status_exec, judge, state, data, created_at, updated_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                  [$uid, $lot, $l['project_id'], $col['version'] ?? '', $k['origin'] ?? '', $k['type'] ?? '', $ex, $judge, $state, $data, now(), now()]);
                $cid = (int)db()->lastInsertId();
                if ($judge && $judge !== 'non_juge')
                    q("INSERT INTO decisions (constat_id, author, verdict, motif, note, at) VALUES (?, 'juge', ?, ?, ?, ?)",
                      [$cid, $judge, (string)($k['juge']['motif'] ?? ''), (string)($k['juge']['justification'] ?? ''), now()]);
            }
            $n++;
        }
        foreach ($prev as $id) q("DELETE FROM constats WHERE id = ? AND review IS NULL", [$id]);
        q('DELETE FROM agent_results WHERE lot_id = ?', [$lot]);
        $ag = json_decode((string)@file_get_contents("$rd/agent.json"), true);
        if ($ag) {
            foreach ($ag['tasks'] ?? [] as $t) {
                q('INSERT INTO agent_results (lot_id, project_id, task_id, ref, version, success, total, data, at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                  [$lot, $l['project_id'], $t['id'] ?? null, (string)$t['task'], $col['version'] ?? '', (int)$t['success'], (int)$t['total'],
                   je(['trials' => $t['trials'], 'protocol' => $ag['protocol'] ?? []]), now()]);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return $n;
}
function seen_before(array $c): ?array {
    return one("SELECT c.id, c.version, c.review, c.state FROM constats c WHERE c.uid = ? AND c.id <> ? AND c.review IS NOT NULL ORDER BY c.id DESC LIMIT 1",
               [$c['uid'], $c['id']]);
}

// ------------------------------------------------------------------ cycle de vie, signalement, publication
const REJECT_MOTIFS = ['environnement' => ["Problème d'environnement", 'Environment problem'],
                       'general' => ['Documentation volontairement générale', 'Documentation deliberately general'],
                       'version' => ['Mauvaise version comparée', 'Wrong version compared'],
                       'juge' => ['Erreur du juge', 'Judge error'], 'doublon' => ['Doublon', 'Duplicate'], 'autre' => ['Autre', 'Other']];
const REPORT_STATES = ['brouillon' => ['Brouillon', 'Draft'], 'envoye' => ['Envoyé', 'Sent'], 'confirme' => ['Confirmé par le mainteneur', 'Confirmed by maintainer'],
                       'rejete' => ['Rejeté par le mainteneur', 'Rejected by maintainer'], 'corrige' => ['Corrigé', 'Fixed'],
                       'sans_reponse' => ['Sans réponse', 'No answer']];
const TYPE_LABELS = ['T1' => ["Exemple qui échoue", 'Failing example'], 'T2' => ['Signature différente', 'Signature differs'],
                     'T3' => ['Valeur par défaut différente', 'Default differs'], 'T4' => ['Comportement différent', 'Behaviour differs'],
                     'T5' => ['Nom ou import obsolète', 'Obsolete name or import']];
function type_label(string $t): string { return isset(TYPE_LABELS[$t]) ? $t . ' · ' . t(...TYPE_LABELS[$t]) : $t; }
function state_label(string $s): string {
    static $m = ['a_revoir' => ['À revoir', 'To review'], 'valide' => ['Validé', 'Validated'], 'rejete' => ["Rejeté à la revue", 'Rejected at review'],
                 'de_cote' => ['Mis de côté', 'Set aside'], 'rejete_juge' => ['Rejeté par le juge', 'Rejected by judge'],
                 'confirme_rejete_juge' => ['Confirmé, rejeté par le juge', 'Confirmed, rejected by judge'], 'infirme' => ["Infirmé par l'exécution", 'Disproved by execution'],
                 'environnement' => ["Échec d'environnement", 'Environment failure'], 'aleatoire' => ['Non reproductible', 'Not reproducible'],
                 'indetermine' => ['Indéterminé', 'Undetermined'], 'candidat_agent' => ["Candidat (test par agent)", 'Candidate (agent test)'],
                 'non_teste' => ['Non testé', 'Not tested']];
    return isset($m[$s]) ? t(...$m[$s]) : $s;
}
function report_for(int $cid): ?array { return one('SELECT * FROM reports WHERE constat_id = ?', [$cid]); }
function reports_this_week(int $pid): int {
    return (int)one("SELECT COUNT(*) AS n FROM reports r JOIN constats c ON c.id = r.constat_id WHERE c.project_id = ? AND r.sent_at >= ?",
                    [$pid, date('Y-m-d H:i:s', time() - 7 * 86400)])['n'];
}
// F7.1 : valide + signale + (7 jours ecoules ou reponse du mainteneur) ; jamais un sujet de securite ni un constat rejete
function publishable(array $c, ?array $r): array {
    if ((int)$c['security']) return [false, t('Sécurité : canal privé, jamais publié', 'Security: private channel, never published')];
    if ($c['review'] !== 'valide') return [false, t('Pas validé à la revue', 'Not validated at review')];
    if (!$r || !$r['sent_at']) return [false, t('Pas encore signalé', 'Not reported yet')];
    if ($r['state'] === 'rejete') return [false, t('Rejeté par le mainteneur', 'Rejected by maintainer')];
    $days = (int)setting('publish_delay_days', '7');
    $answered = in_array($r['state'], ['confirme', 'corrige'], true);
    if (!$answered && strtotime($r['sent_at']) > time() - $days * 86400)
        return [false, sprintf(t('Délai de %d jours non écoulé (publiable le %s)', '%d-day delay not over (publishable on %s)'), $days,
                               date('d/m/Y', strtotime($r['sent_at']) + $days * 86400))];
    return [true, ''];
}
function constat_data(array $c): array { return jd($c['data']); }
function repro_command(array $c, array $d): string {
    $l = one('SELECT collecte FROM lots WHERE id = ?', [$c['lot_id']]);
    $p = one('SELECT pip, install, repo FROM projects WHERE id = ?', [$c['project_id']]);
    $ver = $c['version'];
    $inst = ($p['install'] ?? '') === 'source' ? 'git+' . $p['repo'] . '@' . (jd($l['collecte'] ?? '')['tag'] ?? $ver) : ($p['pip'] . '==' . $ver);
    return "python -m venv venv && venv/bin/pip install \"$inst\" && venv/bin/python repro.py";
}
function report_draft(array $c): string {
    $d = constat_data($c);
    $p = one('SELECT * FROM projects WHERE id = ?', [$c['project_id']]);
    $out = $d['preuve']['sortie'] ?? '';
    $lines = array_slice(preg_split('/\R/', trim($out)), -15);
    $title = match ($c['type']) {
        'T1' => "Docs example fails on {$p['name']} {$c['version']}: " . ($d['doc']['page'] ?? ''),
        'T2' => "Docs/code mismatch (signature) in {$p['name']} {$c['version']}",
        'T3' => "Docs/code mismatch (default value) in {$p['name']} {$c['version']}",
        'T5' => "Docs use an obsolete import/name in {$p['name']} {$c['version']}",
        default => "Docs/code mismatch in {$p['name']} {$c['version']}",
    };
    $j = $d['juge'] ?? [];
    $s = "**$title**\n\n";
    $s .= "**Version:** {$p['name']} {$c['version']}" . (!empty($d['code']['url']) ? '' : '') . "\n";
    $s .= "**Documentation:** " . ($d['doc']['url'] ?? '') . "\n";
    if (!empty($d['code']['url'])) $s .= "**Code:** {$d['code']['url']}\n";
    $s .= "\n**What the docs say**\n\n> " . str_replace("\n", "\n> ", trim((string)($d['doc']['quote'] ?? $d['claim'] ?? ''))) . "\n";
    if (($d['origin'] ?? '') === 'affirmation') {
        $s .= "\n**What the code does**\n\n" . trim((string)($d['preuve']['observe'] ?? '')) . "\n";
    }
    $s .= "\n**Reproduce**\n\n```bash\n" . repro_command($c, $d) . "\n```\n\n`repro.py`:\n\n```python\n" . trim((string)($d['preuve']['script'] ?? '')) . "\n```\n";
    $s .= "\n**Observed output**\n\n```\n" . implode("\n", $lines) . "\n```\n";
    if (!empty($j['correction'])) $s .= "\n**Possible fix**\n\n" . trim($j['correction']) . "\n";
    $s .= "\n---\n_This discrepancy was found with an automated tool (docs compared with code of the same release), confirmed by running the code twice, and reviewed by a human before reporting._\n";
    return $s;
}
function post_draft(array $c): string {
    $d = constat_data($c);
    $p = one('SELECT name FROM projects WHERE id = ?', [$c['project_id']]);
    $r = report_for((int)$c['id']);
    $st = $r ? (REPORT_STATES[$r['state']][1] ?? $r['state']) : 'not reported';
    return "[{$p['name']} {$c['version']}] " . type_label($c['type']) . "\n\n"
         . "Docs: " . ($d['doc']['url'] ?? '') . "\nCode: " . ($d['code']['url'] ?? '-') . "\n"
         . "Proof: executed twice, output below.\nReport: " . ($r['ticket_url'] ?? '-') . " ($st)\n"
         . "Found on " . substr($c['created_at'], 0, 10) . ".\n\n"
         . "What happened: " . trim((string)($d['claim'] ?? '')) . "\n"
         . "Lesson: <to write by hand>\n";
}

// ------------------------------------------------------------------ mesures (section 11), par type et par projet
function metrics(?int $pid = null, ?string $type = null): array {
    $w = 'WHERE 1=1'; $a = [];
    if ($pid) { $w .= ' AND c.project_id = ?'; $a[] = $pid; }
    if ($type) { $w .= ' AND c.type = ?'; $a[] = $type; }
    $r = one("SELECT
        SUM(CASE WHEN c.review IN ('valide','rejete') THEN 1 ELSE 0 END) AS presented,
        SUM(CASE WHEN c.review = 'valide' THEN 1 ELSE 0 END) AS validated,
        SUM(CASE WHEN c.judge = 'accepte' AND c.status_exec IN ('confirme','infirme','aleatoire','indetermine') THEN 1 ELSE 0 END) AS judge_acc_exec,
        SUM(CASE WHEN c.judge = 'accepte' AND c.status_exec = 'confirme' THEN 1 ELSE 0 END) AS judge_acc_conf,
        SUM(CASE WHEN c.judge = 'accepte' AND c.review IN ('valide','rejete') THEN 1 ELSE 0 END) AS judge_acc_rev,
        SUM(CASE WHEN c.judge = 'accepte' AND c.review = 'valide' THEN 1 ELSE 0 END) AS judge_acc_val,
        SUM(CASE WHEN r.state IN ('confirme','corrige','rejete') THEN 1 ELSE 0 END) AS answered,
        SUM(CASE WHEN r.state IN ('confirme','corrige') THEN 1 ELSE 0 END) AS maint_ok,
        SUM(CASE WHEN r.state = 'corrige' THEN 1 ELSE 0 END) AS fixed,
        SUM(CASE WHEN r.sent_at IS NOT NULL THEN 1 ELSE 0 END) AS sent
        FROM constats c LEFT JOIN reports r ON r.constat_id = c.id $w", $a) ?: [];
    $t = one("SELECT AVG(d.seconds) AS s, COUNT(*) AS n FROM decisions d JOIN constats c ON c.id = d.constat_id
              $w AND d.author = 'humain' AND d.seconds IS NOT NULL AND d.seconds < 3600", $a);
    $ratio = fn($x, $y) => ((int)$y > 0) ? round(100 * (int)$x / (int)$y) : null;
    return ['presented' => (int)($r['presented'] ?? 0), 'review_precision' => $ratio($r['validated'] ?? 0, $r['presented'] ?? 0),
            'published_precision' => $ratio($r['maint_ok'] ?? 0, $r['answered'] ?? 0), 'answered' => (int)($r['answered'] ?? 0),
            'judge_exec' => $ratio($r['judge_acc_conf'] ?? 0, $r['judge_acc_exec'] ?? 0), 'judge_human' => $ratio($r['judge_acc_val'] ?? 0, $r['judge_acc_rev'] ?? 0),
            'review_seconds' => $t && $t['n'] ? (int)round((float)$t['s']) : null, 'fixed' => (int)($r['fixed'] ?? 0), 'sent' => (int)($r['sent'] ?? 0)];
}

// ------------------------------------------------------------------ mails (facultatifs)
function mail_from(): string { return (string)setting('mail_from', (string)cfg('mail_from', '')); }
function send_mail(string $to, string $subject, string $body): bool {
    $from = mail_from();
    if (!$from || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $headers = "From: " . site_name() . " <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
function notify_lot(int $id): void {
    if (setting('notify', '1') !== '1') return;
    $l = one('SELECT * FROM lots WHERE id = ?', [$id]);
    $admin = one('SELECT email FROM users ORDER BY id LIMIT 1');
    if (!$l || !$admin) return;
    $url = rtrim((string)cfg('base_url', ''), '/') . "/?p=lot&id=$id";
    send_mail($admin['email'], site_name() . ' : ' . $l['name'] . ' · ' . status_label($l['status']),
              $l['name'] . "\n" . status_label($l['status']) . "\n" . ($l['error'] ? $l['error'] . "\n" : '') . "\n$url\n");
}
