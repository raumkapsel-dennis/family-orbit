<?php
declare(strict_types=1);
// Deploy only on PHP hosting over HTTPS. Keep orbit-config.php OUTSIDE the web root.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS']) === 'off') respond(403, ['error'=>'HTTPS required']);
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['https://familyorbit.de','https://www.familyorbit.de','https://raumkapsel-dennis.github.io'];
if ($origin !== '' && !in_array($origin, $allowed, true)) respond(403, ['error'=>'Origin not allowed']);
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405,['error'=>'POST required']);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 400000) respond(413,['error'=>'Request too large']);
$raw = file_get_contents('php://input', false, null, 0, 400001);
if ($raw === false || strlen($raw)>400000) respond(413,['error'=>'Request too large']);
$in = json_decode($raw, true, 32);
if (!is_array($in)) respond(400,['error'=>'Invalid request']);
$configFile = dirname(rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/')) . '/orbit-config.php';
if (!is_file($configFile)) respond(503,['error'=>'Server not configured']);
$config = require $configFile;
function emptyState(): array {
    return ['tasks'=>[], 'completed'=>[[],[],[]], 'redemptions'=>[[],[],[]], 'planetPositions'=>[null,null,null], 'names'=>['LYNN','MAMA','PAPA'], 'personIds'=>['person-0','person-1','person-2']];
}
function validState(mixed $s): bool {
    if (!is_array($s) || !isset($s['tasks'],$s['completed'],$s['redemptions'],$s['planetPositions'],$s['names'])) return false;
    if (!is_array($s['tasks']) || count($s['tasks'])>500 || !array_is_list($s['tasks'])) return false;
    $n = is_array($s['names']) ? count($s['names']) : 0; if ($n<1 || $n>16) return false;
    foreach (['completed','redemptions','planetPositions','names','personIds'] as $k) if (!isset($s[$k]) || !is_array($s[$k]) || count($s[$k])!==$n || !array_is_list($s[$k])) return false;
    $personIds=[]; foreach($s['personIds'] as $pid) { if(!is_string($pid)||strlen($pid)<1||strlen($pid)>120||isset($personIds[$pid])) return false; $personIds[$pid]=true; }
    foreach ($s['names'] as $name) if (!is_string($name) || strlen($name)<1 || strlen($name)>80) return false;
    $ids=[];
    foreach ($s['tasks'] as $t) {
        if (!is_array($t) || !is_string($t['id']??null) || strlen($t['id'])>120 || isset($ids[$t['id']]) || !is_string($t['title']??null) || strlen($t['title'])>500 || !array_key_exists('owner',$t) || ($t['owner']!==null&&(!is_int($t['owner'])||$t['owner']<0||$t['owner']>=$n))) return false;
        $ids[$t['id']]=true;
        foreach (['x','y'] as $k) if (!isset($t[$k]) || !is_numeric($t[$k]) || $t[$k]<0 || $t[$k]>1) return false;
    }
    $catalog = ['1 Süßigkeit'=>5,'1 Folge gucken'=>5,'2 € Taschengeld'=>10,'3 Süßigkeiten'=>10,'1 Film gucken'=>20,'5 € Taschengeld'=>20];
    for($i=0;$i<$n;$i++) {
        $p=$s['planetPositions'][$i];
        if ($p!==null && (!is_array($p) || !is_numeric($p['x']??null) || !is_numeric($p['y']??null) || $p['x']<0 || $p['x']>1 || $p['y']<0 || $p['y']>1)) return false;
        foreach (['completed','redemptions'] as $key) {
            $entries=$s[$key][$i];
            if (!is_array($entries) || !array_is_list($entries) || count($entries)>4000) return false;
            $seen=[];
            foreach($entries as $entry) {
                if (!is_array($entry) || !is_string($entry['id']??null) || strlen($entry['id'])>160 || isset($seen[$entry['id']]) || !is_string($entry['title']??null) || strlen($entry['title'])>500 || !is_numeric($entry['date']??null)) return false;
                $seen[$entry['id']]=true;
                if($key==='redemptions' && (!isset($catalog[$entry['title']]) || ($entry['cost']??null)!==$catalog[$entry['title']])) return false;
            }
        }
        if (array_sum(array_column($s['redemptions'][$i],'cost'))>count($s['completed'][$i])) return false;
    }
    return true;
}
try {
    $db = new PDO($config['dsn'], $config['user'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("CREATE TABLE IF NOT EXISTS orbit_families (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, state MEDIUMTEXT NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS orbit_sessions (token_hash CHAR(64) PRIMARY KEY, family_id BIGINT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, INDEX (family_id), INDEX (expires_at), FOREIGN KEY (family_id) REFERENCES orbit_families(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS orbit_auth_limits (bucket CHAR(64) PRIMARY KEY, attempts INT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, INDEX(expires_at)) ENGINE=InnoDB");
    $action = $in['action'] ?? '';
    if ($action==='register'||$action==='login') {
        $ip = (string)($_SERVER['REMOTE_ADDR']??'unknown');
        $email = strtolower(trim((string)($in['email']??'')));
        $password = $in['password']??null;
        $db->exec("DELETE FROM orbit_auth_limits WHERE expires_at < NOW()");
        $db->exec("DELETE FROM orbit_sessions WHERE expires_at < NOW()");
        foreach (['ip:'.$ip,'email:'.$email] as $lim) {
            $key=hash('sha256',$lim);
            $q=$db->prepare("INSERT INTO orbit_auth_limits(bucket,attempts,expires_at) VALUES (?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=attempts+1");
            $q->execute([$key]);
            $q=$db->prepare("SELECT attempts FROM orbit_auth_limits WHERE bucket=?");$q->execute([$key]);
            if ((int)$q->fetchColumn()>12) respond(429,['error'=>'Bitte warte 15 Minuten und versuche es erneut.']);
        }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||!is_string($password)||strlen($password)<12||strlen($password)>72) respond(400,['error'=>'Gültige E-Mail-Adresse und 12–72 Passwort-Bytes erforderlich.']);
        if ($action==='register') {
            if (empty($config['invite']) || !is_string($in['invite']??null) || !hash_equals($config['invite'],$in['invite'])) respond(403,['error'=>'Einladung erforderlich.']);
            $q=$db->prepare("INSERT INTO orbit_families(email,password_hash,state) VALUES (?,?,?)");
            try {$q->execute([$email,password_hash($password,PASSWORD_DEFAULT),json_encode(emptyState(),JSON_UNESCAPED_UNICODE)]);}
            catch(PDOException $e){if($e->getCode()==='23000')respond(409,['error'=>'Registrierung nicht möglich. Bitte anmelden.']);throw $e;}
            $familyId=(int)$db->lastInsertId();
        } else {
            $q=$db->prepare("SELECT id,password_hash FROM orbit_families WHERE email=?");$q->execute([$email]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row || !password_verify($password,$row['password_hash'])) respond(401,['error'=>'E-Mail oder Passwort stimmt nicht.']);
            $familyId=(int)$row['id'];
        }
        $token=bin2hex(random_bytes(32));
        $q=$db->prepare("INSERT INTO orbit_sessions(token_hash,family_id,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))");$q->execute([hash('sha256',$token),$familyId]);
        $q=$db->prepare("SELECT state,revision FROM orbit_families WHERE id=?");$q->execute([$familyId]);$row=$q->fetch(PDO::FETCH_ASSOC);
        respond(200,['token'=>$token,'state'=>json_decode($row['state'],true),'revision'=>(int)$row['revision']]);
    }
    $token=$in['token']??'';
    if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) respond(401,['error'=>'Bitte anmelden.']);
    $hash=hash('sha256',$token);
    $q=$db->prepare("SELECT f.id,f.state,f.revision FROM orbit_families f JOIN orbit_sessions s ON s.family_id=f.id WHERE s.token_hash=? AND s.expires_at>NOW()");$q->execute([$hash]);$family=$q->fetch(PDO::FETCH_ASSOC);
    if (!$family) respond(401,['error'=>'Bitte erneut anmelden.']);
    if ($action==='logout') {$q=$db->prepare("DELETE FROM orbit_sessions WHERE token_hash=?");$q->execute([$hash]);respond(200,['ok'=>true]);}
    if ($action==='get') respond(200,['state'=>json_decode($family['state'],true),'revision'=>(int)$family['revision']]);
    if ($action!=='save') respond(400,['error'=>'Unknown action']);
    $state=$in['state']??null;$revision=$in['revision']??null;
    if (!is_int($revision)||$revision<0||!validState($state)) respond(400,['error'=>'Ungültiger Familienstand.']);
    $q=$db->prepare("UPDATE orbit_families SET state=?,revision=revision+1 WHERE id=? AND revision=?");
    $q->execute([json_encode($state,JSON_UNESCAPED_UNICODE),$family['id'],$revision]);
    if($q->rowCount()!==1) {
        $q=$db->prepare("SELECT state,revision FROM orbit_families WHERE id=?");$q->execute([$family['id']]);$row=$q->fetch(PDO::FETCH_ASSOC);
        respond(409,['error'=>'Eine andere Anmeldung hat Änderungen gespeichert.','state'=>json_decode($row['state'],true),'revision'=>(int)$row['revision']]);
    }
    respond(200,['state'=>$state,'revision'=>$revision+1]);
} catch(Throwable $e) { error_log('Family Orbit API error: '.get_class($e)); respond(503,['error'=>'Server vorübergehend nicht verfügbar.']); }
