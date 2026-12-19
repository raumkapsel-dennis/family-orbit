<?php
declare(strict_types=1);
// Deploy only over HTTPS. The private config directory must reject HTTP access.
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

/* One-time STRATO setup. Only the hash of the installation key is committed.
   Never commit the DB password, invitation code, or installation key. */
$privateDir = __DIR__ . '/private';
$configFile = $privateDir . '/orbit-config.php';
$denyRule = "Require all denied\n";
if (isset($_GET['setup'])) {
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('Referrer-Policy: same-origin');
    if (strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== 'weltenzimmer.de' || is_file($configFile)) {
        http_response_code(404); exit('Einrichtung nicht verfügbar.');
    }
    $message = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://weltenzimmer.de' ||
            (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000) { http_response_code(403); exit('Nicht erlaubt.'); }
        $key = $_POST['setup_key'] ?? '';
        if (!is_string($key) || !hash_equals('c1bfa5a17333221349037004936b438fd35c0e3aa247e48c748efcc168220864', hash('sha256', $key))) {
            http_response_code(403); exit('Ungültiger Einrichtungsschlüssel.');
        }
        try {
            umask(0077);
            if (is_link($privateDir) || (!is_dir($privateDir) && !mkdir($privateDir, 0700))) throw new RuntimeException();
            $denyPath = $privateDir . '/.htaccess';
            if (is_link($denyPath)) throw new RuntimeException();
            if (!is_file($denyPath)) {
                $f = fopen($denyPath, 'x');
                if (!$f || fwrite($f, $denyRule) !== strlen($denyRule)) throw new RuntimeException();
                fclose($f);
            }
            if (file_get_contents($denyPath) !== $denyRule) throw new RuntimeException();
            $probePath = $privateDir . '/probe.txt';
            if (!is_file($probePath)) {
                $f = fopen($probePath, 'x'); if (!$f) throw new RuntimeException();
                fwrite($f, "Family Orbit private directory test\n"); fclose($f);
            }
            if (($_POST['action'] ?? '') === 'prepare') {
                $message = 'Schutzordner erstellt. Zugriff jetzt von außen prüfen.';
            } else {
                $host = $_POST['db_host'] ?? '';
                $dbName = $_POST['db_name'] ?? '';
                $dbUser = $_POST['db_user'] ?? '';
                $password = $_POST['db_password'] ?? '';
                $invite = $_POST['invite'] ?? '';
                if (!is_string($host) || !is_string($dbName) || !is_string($dbUser) ||
                    !hash_equals('5bb4e364353a348f934bf4fa049f3f4008e0a39220de529c30fc814c8e691887', hash('sha256', $host . "\n" . $dbName . "\n" . $dbUser)) ||
                    !is_string($password) || strlen($password) < 1 || strlen($password) > 512 ||
                    !is_string($invite) || strlen($invite) < 16 || strlen($invite) > 128) {
                    throw new InvalidArgumentException();
                }
                $dsn = 'mysql:host=' . $host . ';dbname=' . $dbName . ';charset=utf8mb4';
                $db = new PDO($dsn, $dbUser, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
                $db->query('SELECT 1');
                $newConfig = ['dsn'=>$dsn, 'user'=>$dbUser, 'password'=>$password, 'invite'=>$invite];
                $source = "<?php\nif (!defined('FAMILY_ORBIT_SERVER')) { http_response_code(404); exit; }\nreturn " . var_export($newConfig, true) . ";\n";
                $f = fopen($configFile, 'x');
                if (!$f) throw new RuntimeException();
                $written = fwrite($f, $source);
                fclose($f);
                if ($written !== strlen($source) || !chmod($configFile, 0600)) {
                    @unlink($configFile); throw new RuntimeException();
                }
                exit('<!doctype html><meta charset="utf-8"><h1>Family Orbit: Datenbank verbunden.</h1><p>Die Einrichtung ist geschlossen. Der Login wird nach dem Funktionstest aktiviert.</p>');
            }
        } catch (Throwable $e) {
            http_response_code(400);
            $message = 'Einrichtung fehlgeschlagen. Prüfe Datenbank, Passwort und Schreibrechte. Es wurden keine Zugangsdaten ausgegeben.';
        }
    }
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Family Orbit Einrichtung</title></head><body><h1>Family Orbit – einmalige Einrichtung</h1><p>'.htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</p><form method="post" action="?setup=1"><p><label>Einrichtungsschlüssel <input name="setup_key" type="password" required autocomplete="off"></label></p><button name="action" value="prepare" type="submit" formnovalidate>Schutzordner vorbereiten</button><hr><p><label>Datenbankserver <input name="db_host" required autocomplete="off"></label></p><p><label>Datenbankname <input name="db_name" required autocomplete="off"></label></p><p><label>Datenbankbenutzer <input name="db_user" required autocomplete="off"></label></p><p><label>Datenbankpasswort <input name="db_password" required type="password" autocomplete="off"></label></p><p><label>Dein Familien-Einladungscode (mindestens 16 Zeichen) <input name="invite" type="password" minlength="16" maxlength="128" required autocomplete="off"></label></p><p>Passwort und Einladungscode werden ausschließlich auf diesem Server hinterlegt.</p><button name="action" value="install" type="submit">Datenbank verbinden</button></form></body></html>';
    exit;
}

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
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 800000) respond(413,['error'=>'Request too large']);
$raw = file_get_contents('php://input', false, null, 0, 800001);
if ($raw === false || strlen($raw)>800000) respond(413,['error'=>'Request too large']);
$in = json_decode($raw, true, 32);
if (!is_array($in)) respond(400,['error'=>'Invalid request']);
if (!is_file($configFile) || !is_file($privateDir . '/.htaccess') || file_get_contents($privateDir . '/.htaccess') !== $denyRule) respond(503,['error'=>'Server not configured']);
define('FAMILY_ORBIT_SERVER', true);
$config = require $configFile;
function emptyState(): array {
    return ['tasks'=>[], 'completed'=>[], 'redemptions'=>[], 'planetPositions'=>[], 'names'=>[], 'personIds'=>[], 'appearances'=>[]];
}
function validState(mixed $s): bool {
    if (!is_array($s) || !isset($s['tasks'],$s['completed'],$s['redemptions'],$s['planetPositions'],$s['names'])) return false;
    if (!is_array($s['tasks']) || count($s['tasks'])>500 || !array_is_list($s['tasks'])) return false;
    $n = is_array($s['names']) ? count($s['names']) : 0; if (!is_array($s['names']) || $n>16) return false;
    foreach (['completed','redemptions','planetPositions','names','personIds'] as $k) if (!isset($s[$k]) || !is_array($s[$k]) || count($s[$k])!==$n || !array_is_list($s[$k])) return false;
    if (isset($s['appearances'])) {
        if (!is_array($s['appearances']) || !array_is_list($s['appearances']) || count($s['appearances'])!==$n) return false;
        foreach ($s['appearances'] as $a) {
            if ($a===null) continue;
            if (!is_array($a) || !is_string($a['color']??null) || !preg_match('/^#[0-9a-f]{6}$/iD',$a['color'])) return false;
            $photo=$a['photo']??null;
            if ($photo!==null) {
                if (!is_string($photo) || strlen($photo)>24000 || !preg_match('~^data:image/jpeg;base64,[A-Za-z0-9+/=]+$~D',$photo)) return false;
                $bin=base64_decode(substr($photo,23),true); if ($bin===false) return false;
                $img=@getimagesizefromstring($bin); if (!$img || $img[2]!==IMAGETYPE_JPEG || $img[0]!==160 || $img[1]!==160) return false;
            }
        }
    }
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
