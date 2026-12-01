<?php
// SnapDown API — talks to a Cobalt instance and returns a download link.
// POST JSON: {"url": "...", "mode": "video"|"audio", "quality": "720"|"1080"|"480"|"360"|"max"}
// Response JSON: {"ok":true,"url":"...","filename":"...","status":"tunnel"}
//                or {"ok":true,"picker":[{...}, ...]} for multi-item posts
//                or {"ok":false,"error":"..."}
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST;

$url = isset($data['url']) ? trim((string)$data['url']) : '';
$mode = isset($data['mode']) ? (string)$data['mode'] : 'video';
$quality = isset($data['quality']) ? (string)$data['quality'] : '720';

if ($url === '') fail('Please paste a video link first.');
if (!filter_var($url, FILTER_VALIDATE_URL)) fail('That does not look like a valid link.');
if (!preg_match('#^https?://#i', $url)) fail('Only http(s) links are supported.');

$host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');
$host = preg_replace('/^www\./', '', $host);

// Only public social/video hosts — blocks localhost / private IPs (SSRF guard).
$allowed = [
    'youtube.com', 'youtu.be', 'music.youtube.com',
    'instagram.com', 'facebook.com', 'fb.watch',
    'tiktok.com', 'vm.tiktok.com',
    'twitter.com', 'x.com', 'twitch.tv', 'vimeo.com',
    'soundcloud.com', 'pinterest.com', 'reddit.com',
    'snapchat.com', 'streamable.com', 'dailymotion.com',
    'tumblr.com', 'vk.com', 'ok.ru',
];
$okHost = false;
foreach ($allowed as $a) {
    if ($host === $a || substr($host, -strlen('.' . $a)) === '.' . $a) { $okHost = true; break; }
}
if (!$okHost) fail('This site works with YouTube, Instagram, Facebook, TikTok and other social video links.');

if ($mode !== 'video' && $mode !== 'audio') $mode = 'video';
$allowedQ = ['144','240','360','480','720','1080','1440','2160','max'];
if (!in_array($quality, $allowedQ, true)) $quality = '720';

$body = [
    'url' => $url,
    'downloadMode' => ($mode === 'audio') ? 'audio' : 'auto',
    'videoQuality' => $quality,
    'youtubeVideoCodec' => 'h264',
    'audioFormat' => 'mp3',
    'audioBitrate' => '128',
];

// Cobalt instances, tried in order. Add more here as needed.
// NOTE: api.cobalt.tools now needs a JWT key, so community instances are used.
$instances = [
    'https://api.cobalt.liubquanti.click',
];

$lastError = 'The download service did not respond. Please try again in a minute.';
// Codes that are worth retrying — the shared instance fails these sometimes
// (YouTube rate-limits its IP) and the same request often works a moment later.
$transientCodes = ['relay.all_instances_failed', 'error.api.rate_limit'];
foreach ($instances as $base) {
  $done = false;
  for ($attempt = 1; $attempt <= 3 && !$done; $attempt++) {
    $ch = curl_init(rtrim($base, '/') . '/');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT => 'SnapDown/1.0',
    ]);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $resp === '') {
        $lastError = 'The download service did not respond. Please try again in a minute.';
        if ($attempt < 3) { sleep(2); continue; }
        break;
    }

    $j = json_decode($resp, true);
    if (!is_array($j) || !isset($j['status'])) {
        $lastError = 'Unexpected reply from the download service.';
        if ($attempt < 3) { sleep(2); continue; }
        break;
    }

    if ($j['status'] === 'error') {
        $code = isset($j['error']['code']) ? (string)$j['error']['code'] : '';
        $map = [
            'error.api.link.invalid' => 'That link is not supported or could not be read. Check the link and try again.',
            'error.api.link.unsupported' => 'This kind of link is not supported yet.',
            'error.api.content.video.unavailable' => 'This video is unavailable, private, or age-restricted.',
            'error.api.content.video.live' => 'Live streams cannot be downloaded.',
            'error.api.content.too_long' => 'This video is too long to process.',
            'error.api.rate_limit' => 'Too many requests right now — please wait a minute and try again.',
        ];
        $lastError = $map[$code] ?? 'The video could not be fetched (' . ($code ?: 'unknown error') . ').';
        // Transient failures get a retry; final errors do not.
        if (in_array($code, $transientCodes, true) && $attempt < 3) { sleep(2); continue; }
        break;
    }

    if ($j['status'] === 'tunnel' || $j['status'] === 'redirect') {
        echo json_encode([
            'ok' => true,
            'status' => $j['status'],
            'url' => $j['url'],
            'filename' => $j['filename'] ?? 'download',
        ]);
        exit;
    }

    if ($j['status'] === 'picker') {
        $items = [];
        foreach ((array)($j['picker'] ?? []) as $p) {
            $items[] = [
                'type' => $p['type'] ?? 'video',
                'url' => $p['url'] ?? '',
                'thumb' => $p['thumb'] ?? '',
            ];
        }
        echo json_encode(['ok' => true, 'status' => 'picker', 'picker' => $items, 'audio' => $j['audio'] ?? null]);
        exit;
    }

    $lastError = 'Unexpected reply from the download service.';
    if ($attempt < 3) { sleep(2); continue; }
  }
}

fail($lastError, 502);
