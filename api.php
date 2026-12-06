<?php
// API du moteur de traitement. C'est le moteur qui appelle le site (HTTPS sortant) : aucun port ouvert chez lui.
// Bail : un lot pris reste au moteur tant qu'il donne signe de vie ; sinon il repart en file et reprend a la
// derniere sauvegarde (checkpoint). Lot annule ou repris ailleurs : 409, le moteur arrete tout de suite.
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$token = preg_match('/^Bearer\s+(\S+)$/', $auth, $m) ? $m[1] : '';
if (!cfg('worker_token_hash') || $token === '' || !hash_equals((string)cfg('worker_token_hash'), hash('sha256', $token))) {
    http_response_code(401); exit('{"error":"jeton machine invalide"}');
}
$worker = substr(preg_replace('/[^\w.-]/', '', (string)($_GET['worker'] ?? 'moteur')), 0, 100) ?: 'moteur';
$lease = lease_seconds();
$a = (string)($_GET['a'] ?? '');
$in = json_decode(file_get_contents('php://input') ?: 'null', true) ?: $_POST;

function out($x): void { echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; }
function fail(int $code, string $msg): void { http_response_code($code); out(['error' => $msg]); }
function my_lot(string $worker): array {
    $l = one('SELECT * FROM lots WHERE id = ?', [(int)($_GET['lot'] ?? 0)]);
    if (!$l) fail(404, 'lot inconnu');
    if ($l['status'] !== 'running' || $l['worker'] !== $worker) fail(409, 'lot plus attribue a ce moteur (annule, ou repris ailleurs)');
    return $l;
}
function touch_worker(string $worker, array $info = []): void {
    $old = one('SELECT info FROM workers WHERE name = ?', [$worker]);
    $i = je(array_merge($old ? jd($old['info']) : [], $info));
    if ($old) q('UPDATE workers SET last_seen = ?, info = ? WHERE name = ?', [now(), $i, $worker]);
    else q('INSERT INTO workers (name, last_seen, info) VALUES (?, ?, ?)', [$worker, now(), $i]);
}
function store_upload(string $dst): void {
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail(400, 'fichier manquant ou trop gros (upload_max_filesize)');
    $tmp = "$dst.part" . bin2hex(random_bytes(3));
    if (!move_uploaded_file($f['tmp_name'], $tmp)) fail(500, 'stockage impossible');
    rename($tmp, $dst);  // remplacement atomique : une sauvegarde a moitie ecrite n'est jamais servie
}
function lease_until(int $s): string { return date('Y-m-d H:i:s', time() + $s); }

ensure_schema();
expire_leases();
$keep = ['version', 'model', 'session_end', 'isolation', 'detail', 'lot'];

switch ($a) {
case 'claim':  // le plus ancien lot en attente, verrou optimiste : une seule machine gagne
    touch_worker($worker, array_intersect_key($in ?: [], array_flip($keep)) + ['lot' => null]);
    for ($try = 0; $try < 10; $try++) {
        $l = one("SELECT * FROM lots WHERE status = 'queued' ORDER BY attempts DESC, created_at, id LIMIT 1");
        if (!$l) out(['lot' => null]);
        if ((int)$l['attempts'] >= max_attempts()) {
            if (q("UPDATE lots SET status = 'running' WHERE id = ? AND status = 'queued'", [$l['id']])->rowCount() === 1)
                give_up((int)$l['id'], 'trop de tentatives');
            continue;
        }
        if (!is_file(lot_dir((int)$l['id']) . '/spec.json')) {
            q("UPDATE lots SET status = 'failed', error = 'Spécification du lot absente du serveur', finished_at = ? WHERE id = ?", [now(), $l['id']]);
            continue;
        }
        $n = q("UPDATE lots SET status = 'running', worker = ?, lease_until = ?, attempts = attempts + 1,
                started_at = COALESCE(started_at, ?) WHERE id = ? AND status = 'queued'",
               [$worker, lease_until($lease), now(), $l['id']])->rowCount();
        if ($n === 1) {
            $ck = is_file(lot_dir((int)$l['id']) . '/checkpoint.tar.gz');
            event((int)$l['id'], 'running', $ck ? 'Traitement repris là où il s\'était arrêté' : 'Traitement démarré');
            touch_worker($worker, ['lot' => (int)$l['id']]);
            out(['lot' => (int)$l['id'], 'name' => $l['name'], 'kind' => $l['kind'], 'options' => jd($l['options']),
                 'checkpoint' => $ck, 'lease_seconds' => $lease, 'attempt' => (int)$l['attempts'] + 1]);
        }
    }
    out(['lot' => null]);

case 'download':  // ?kind=src (specification du lot) | checkpoint
    $l = my_lot($worker);
    header_remove('Content-Type');
    if (($_GET['kind'] ?? 'src') === 'checkpoint') send_file(lot_dir((int)$l['id']) . '/checkpoint.tar.gz', 'checkpoint.tar.gz');
    send_file(lot_dir((int)$l['id']) . '/spec.json', 'lot.json', 'application/json');

case 'heartbeat':  // prolonge le bail, enregistre l'avancement
    $l = my_lot($worker);
    touch_worker($worker, ['lot' => (int)$l['id']]);
    $pg = array_intersect_key($in ?: [], array_flip(['phase', 'pct', 'done', 'total']));
    q('UPDATE lots SET lease_until = ?, progress = ? WHERE id = ?', [lease_until($lease), je($pg), $l['id']]);
    out(['ok' => true, 'lease_seconds' => $lease]);

case 'checkpoint':
    $l = my_lot($worker);
    store_upload(lot_dir((int)$l['id']) . '/checkpoint.tar.gz');
    q('UPDATE lots SET checkpoint_at = ?, lease_until = ? WHERE id = ?', [now(), lease_until($lease), $l['id']]);
    out(['ok' => true]);

case 'release':  // fin de session ou erreur passagere : retour en file, reprise sur la sauvegarde
    $l = my_lot($worker);
    $why = substr((string)($in['reason'] ?? 'fin de session'), 0, 500);
    q("UPDATE lots SET status = 'queued', worker = NULL, lease_until = NULL, error = ? WHERE id = ?", [$why, $l['id']]);
    touch_worker($worker, ['lot' => null]);
    if ((int)$l['attempts'] >= max_attempts()) {
        give_up((int)$l['id'], $why);
        out(['ok' => true, 'abandoned' => true]);
    }
    event((int)$l['id'], 'released', "En pause ($why) : le lot reprendra automatiquement là où il s'est arrêté");
    out(['ok' => true]);

case 'complete':  // resultats (results.zip) + fin du journal
    $l = my_lot($worker);
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail(400, 'resultats manquants');
    $rd = lot_dir((int)$l['id']) . '/results';
    $tmp = $rd . '.part';
    rrmdir($tmp);
    mkdir($tmp, 0750, true);
    $z = new ZipArchive();
    if ($z->open($f['tmp_name']) !== true) fail(400, 'ZIP de resultats illisible');
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = basename((string)$z->getNameIndex($i));
        if (preg_match('/^[\w.-]+\.(json|html)$/', $name) && $z->statIndex($i)['size'] < 100_000_000) file_put_contents("$tmp/$name", $z->getFromIndex($i));
    }
    $z->close();
    rrmdir($rd);
    rename($tmp, $rd);
    try { $n = import_results($l, $rd); } catch (Throwable $e) { fail(500, 'import impossible : ' . $e->getMessage()); }
    @unlink(lot_dir((int)$l['id']) . '/checkpoint.tar.gz');
    q("UPDATE lots SET status = 'done', worker = NULL, lease_until = NULL, finished_at = ?, summary = ?, error = NULL, progress = ? WHERE id = ?",
      [now(), substr((string)($_POST['summary'] ?? ''), -20000), je(['phase' => 'Terminé', 'pct' => 100]), $l['id']]);
    touch_worker($worker, ['lot' => null]);
    event((int)$l['id'], 'done', "Traitement terminé : $n constat(s) candidat(s)");
    notify_lot((int)$l['id']);
    out(['ok' => true, 'constats' => $n]);

case 'diag':
    $l = my_lot($worker);
    store_upload(lot_dir((int)$l['id']) . '/diag.zip');
    q('UPDATE lots SET diag_at = ? WHERE id = ?', [now(), $l['id']]);
    out(['ok' => true]);

case 'fail':  // entree inutilisable : pas de nouvel essai
    $l = my_lot($worker);
    $err = substr((string)($in['error'] ?? 'erreur'), 0, 2000);
    q("UPDATE lots SET status = 'failed', worker = NULL, lease_until = NULL, finished_at = ?, error = ? WHERE id = ?",
      [now(), "Entrée inutilisable : $err", $l['id']]);
    touch_worker($worker, ['lot' => null]);
    event((int)$l['id'], 'failed', "Entrée inutilisable, pas de nouvel essai : $err");
    refund_lot((int)$l['id']);
    notify_lot((int)$l['id']);
    out(['ok' => true]);

case 'ping':
    touch_worker($worker, array_intersect_key($in ?: [], array_flip($keep)));
    out(['ok' => true, 'queued' => (int)one("SELECT COUNT(*) AS n FROM lots WHERE status = 'queued'")['n']]);

default:
    fail(404, 'action inconnue');
}
