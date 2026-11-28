<?php
/* WireWarp daily high-score list.
 *
 *   GET  scores.php?day=YYYY-MM-DD   -> {"day":..,"top":[{"i":"ABC","s":12345,"l":3}, ...]}
 *   POST scores.php  JSON {"day","initials","score","level","holes","warps"}
 *                                    -> {"day":..,"top":[...],"rank":N}   (rank 0 = not in top list)
 *
 * One small JSON file per day in ./data (blocked from the web by data/.htaccess).
 * Works on plain PHP 7.4+ shared hosting (one.com), no database needed.
 */

const TOP = 10;            // entries shown
const KEEP = 50;           // entries stored per day
const MAX_SCORE = 50000000;
const POSTS_PER_DAY = 60;  // per visitor (hashed IP), stops casual spamming
const MIN_GAP = 5;         // seconds between posts from the same visitor

// If the game is served from another domain than this script, list that origin here.
const ALLOWED_ORIGINS = ['https://wirewarp.strobergs.se', 'http://wirewarp.strobergs.se'];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

$DIR = __DIR__ . '/data';
if (!is_dir($DIR)) @mkdir($DIR, 0755, true);

function out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit; }
function fail($msg, $code = 400) { out(['error' => $msg], $code); }

// The game uses the UTC date for the daily run. A run that started just before
// midnight UTC may be posted just after, so yesterday is accepted too.
function valid_day($day) {
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) return false;
    $today = gmdate('Y-m-d');
    $yesterday = gmdate('Y-m-d', time() - 86400);
    return $day === $today || $day === $yesterday;
}

function public_top($list) {
    $top = [];
    foreach (array_slice($list, 0, TOP) as $e) $top[] = ['i' => $e['i'], 's' => $e['s'], 'l' => $e['l']];
    return $top;
}

// open + lock a JSON file, hand its decoded content to $fn, write back what $fn returns
function with_file($path, $fn) {
    $fp = fopen($path, 'c+');
    if (!$fp) fail('storage unavailable', 500);
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = $raw ? json_decode($raw, true) : null;
    [$newData, $result] = $fn(is_array($data) ? $data : []);
    if ($newData !== null) {
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($newData));
        fflush($fp);
    }
    flock($fp, LOCK_UN); fclose($fp);
    return $result;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $day = $_GET['day'] ?? gmdate('Y-m-d');
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) fail('bad day');
    $path = "$DIR/scores-$day.json";
    $list = is_file($path) ? (json_decode((string)file_get_contents($path), true) ?: []) : [];
    out(['day' => $day, 'top' => public_top($list)]);
}

if ($method !== 'POST') fail('method not allowed', 405);

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) fail('bad json');

$day = $in['day'] ?? '';
if (!valid_day($day)) fail('bad day');
$ini = strtoupper(trim((string)($in['initials'] ?? '')));
if (!preg_match('/^[A-Z0-9]{1,3}$/', $ini)) fail('initials must be 1-3 letters or digits');
$score = $in['score'] ?? null;
$level = $in['level'] ?? null;
if (!is_int($score) || $score < 1 || $score > MAX_SCORE) fail('bad score');
if (!is_int($level) || $level < 1 || $level > 999) fail('bad level');
$holes = max(0, min(100000, (int)($in['holes'] ?? 0)));
$warps = max(0, min(1000, (int)($in['warps'] ?? 0)));

// light rate limit per visitor; the IP is only stored as a salted hash
$who = hash('sha256', 'wirewarp|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $day);
$allowed = with_file("$DIR/rate-$day.json", function ($rate) use ($who) {
    $now = time();
    $r = $rate[$who] ?? ['n' => 0, 't' => 0];
    if ($r['n'] >= POSTS_PER_DAY || $now - $r['t'] < MIN_GAP) return [null, false];
    $rate[$who] = ['n' => $r['n'] + 1, 't' => $now];
    return [$rate, true];
});
if (!$allowed) fail('too many submissions, try again in a moment', 429);

$result = with_file("$DIR/scores-$day.json", function ($list) use ($ini, $score, $level, $holes, $warps) {
    $entry = ['i' => $ini, 's' => $score, 'l' => $level, 'h' => $holes, 'w' => $warps, 't' => time()];
    $list[] = $entry;
    // highest score first; on a tie the earlier entry keeps the higher place
    usort($list, function ($a, $b) { return $b['s'] <=> $a['s'] ?: $a['t'] <=> $b['t']; });
    $list = array_slice($list, 0, KEEP);
    $rank = 0;
    foreach ($list as $k => $e) { if ($e === $entry) { $rank = $k + 1; break; } }
    return [$list, ['top' => public_top($list), 'rank' => $rank <= TOP ? $rank : 0]];
});

// tidy up files older than 60 days (cheap, runs on every post)
foreach (glob("$DIR/*-*.json") ?: [] as $f) {
    if (preg_match('/(\d{4}-\d{2}-\d{2})\.json$/', $f, $m) && $m[1] < gmdate('Y-m-d', time() - 60 * 86400)) @unlink($f);
}

out(['day' => $day] + $result);
