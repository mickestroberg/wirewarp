<?php
/* WireWarp daily high-score list.
 *
 *   GET  scores.php?day=YYYY-MM-DD[&board=day|week|all]
 *                                    -> {"day":..,"board":..,"top":[{"i":"ABC","s":12345,"l":3,"d":"YYYY-MM-DD"}, ...]}
 *        week = the ISO week (UTC) that day falls in, all = all time; every Daily run score counts for all three
 *   POST scores.php  JSON {"day","initials","score","level","holes","warps"}
 *        -> {"day":..,"top":[...],"rank":N,"topW":[...],"rankW":N,"topA":[...],"rankA":N}   (rank 0 = not in that top list)
 *        an optional "ghost" (recorded flight) is kept when the post takes first place
 *   GET  scores.php?ghost=1&day=YYYY-MM-DD -> today's leader's ghost, 404 if none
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
    foreach (array_slice($list, 0, TOP) as $e) $top[] = ['i' => $e['i'], 's' => $e['s'], 'l' => $e['l'], 'd' => $e['d'] ?? ''];
    return $top;
}

// day list: scores-2026-11-29.json, week list (ISO week, UTC): scores-week-2026-W48.json, all time: scores-all.json
function board_file($board, $day) {
    if ($board === 'week') return 'scores-week-' . gmdate('o-\WW', strtotime($day . ' 00:00:00 UTC')) . '.json';
    if ($board === 'all') return 'scores-all.json';
    return "scores-$day.json";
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

// A ghost is the leader's recorded flight path: {"v":1,"hz":10,"lv":[{"l":level,"d":[x,y,z,yaw,pitch,roll,score, ...]}]}
// (7 integers per sample, positions x10, angles x1000). Returns a cleaned copy, or null if it does not look right.
function clean_ghost($g) {
    if (!is_array($g) || ($g['v'] ?? 0) !== 1) return null;
    $hz = $g['hz'] ?? 0;
    if (!is_int($hz) || $hz < 1 || $hz > 30) return null;
    $lv = $g['lv'] ?? null;
    if (!is_array($lv) || count($lv) < 1 || count($lv) > 200) return null;
    $out = []; $total = 0;
    foreach ($lv as $e) {
        if (!is_array($e) || !is_int($e['l'] ?? null) || !is_array($e['d'] ?? null)) return null;
        $d = array_values($e['d']); $n = count($d);
        if ($n % 7) return null;
        $total += $n;
        if ($total > 7 * $hz * 60 * 40) return null;   // at most 40 minutes of flight
        foreach ($d as $v) if (!is_int($v)) return null;
        $out[] = ['l' => $e['l'], 'd' => $d];
    }
    return ['v' => 1, 'hz' => $hz, 'lv' => $out];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// GET scores.php?ghost=1&day=YYYY-MM-DD  -> {"i","s","l","g":{ghost}} for today's leader, 404 if none
if ($method === 'GET' && isset($_GET['ghost'])) {
    $day = $_GET['day'] ?? gmdate('Y-m-d');
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) fail('bad day');
    $path = "$DIR/ghost-$day.json";
    if (!is_file($path)) fail('no ghost', 404);
    readfile($path);
    exit;
}

if ($method === 'GET') {
    $day = $_GET['day'] ?? gmdate('Y-m-d');
    if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) fail('bad day');
    $board = $_GET['board'] ?? 'day';
    if (!in_array($board, ['day', 'week', 'all'], true)) fail('bad board');
    $path = "$DIR/" . board_file($board, $day);
    $list = is_file($path) ? (json_decode((string)file_get_contents($path), true) ?: []) : [];
    out(['day' => $day, 'board' => $board, 'top' => public_top($list)]);
}

if ($method !== 'POST') fail('method not allowed', 405);

$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 4000000) fail('too large', 413);
$in = json_decode($raw, true);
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

// add one entry to a list file; returns [public top, rank (0 = not in the top list)]
function add_entry($path, $entry) {
    return with_file($path, function ($list) use ($entry) {
        $list[] = $entry;
        // highest score first; on a tie the earlier entry keeps the higher place
        usort($list, function ($a, $b) { return $b['s'] <=> $a['s'] ?: $a['t'] <=> $b['t']; });
        $list = array_slice($list, 0, KEEP);
        $rank = 0;
        foreach ($list as $k => $e) { if ($e === $entry) { $rank = $k + 1; break; } }
        return [$list, [public_top($list), $rank <= TOP ? $rank : 0]];
    });
}

$entry = ['i' => $ini, 's' => $score, 'l' => $level, 'h' => $holes, 'w' => $warps, 't' => time(), 'd' => $day];
[$top, $rank] = add_entry("$DIR/scores-$day.json", $entry);
[$topW, $rankW] = add_entry("$DIR/" . board_file('week', $day), $entry);
[$topA, $rankA] = add_entry("$DIR/" . board_file('all', $day), $entry);
$result = ['top' => $top, 'rank' => $rank, 'topW' => $topW, 'rankW' => $rankW, 'topA' => $topA, 'rankA' => $rankA];

// the new leader's flight becomes today's ghost (written to a temp file first, then swapped in)
if ($result['rank'] === 1 && isset($in['ghost'])) {
    $ghost = clean_ghost($in['ghost']);
    if ($ghost) {
        $tmp = "$DIR/ghost-$day.json." . getmypid() . '.tmp';
        if (file_put_contents($tmp, json_encode(['i' => $ini, 's' => $score, 'l' => $level, 'g' => $ghost])) !== false) {
            rename($tmp, "$DIR/ghost-$day.json");
        }
    }
}

// tidy up files older than 60 days (cheap, runs on every post)
foreach (glob("$DIR/*-*.json") ?: [] as $f) {
    if (preg_match('/(\d{4}-\d{2}-\d{2})\.json$/', $f, $m) && $m[1] < gmdate('Y-m-d', time() - 60 * 86400)) @unlink($f);
}

out(['day' => $day] + $result);
