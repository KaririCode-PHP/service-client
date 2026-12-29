<?php

declare(strict_types=1);

/*
 * Router for PHP's built-in web server, started by
 * tests/Integration/LocalServer.php: the endpoints the integration tests
 * call over real HTTP.
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY), $query);

$send = static function (int $status, string $body, string $type = 'text/plain'): void {
    http_response_code($status);
    header('Content-Type: ' . $type);
    echo $body;
};

$event = static function (string $text): void {
    echo $text;
    flush();
};

switch (true) {
    case $path === '/echo':
        $send(200, json_encode([
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'path' => $path,
            'query' => $query,
            'headers' => array_change_key_case(getallheaders(), CASE_LOWER),
            'body' => (string) file_get_contents('php://input'),
        ], JSON_THROW_ON_ERROR), 'application/json');
        break;

    case preg_match('#\A/status/(\d{3})\z#', $path, $match) === 1:
        $send((int) $match[1], 'status ' . $match[1]);
        break;

    case $path === '/redirect':
        http_response_code(302);
        header('Location: /echo');
        break;

    case $path === '/headers':
        header('X-Multi: a', false);
        header('X-Adjacent: retained');
        header('X-Multi: b', false);
        $send(200, '');
        break;

    case preg_match('#\A/large/(\d+)\z#', $path, $match) === 1:
        $send(200, str_repeat('x', (int) $match[1]));
        break;

    case preg_match('#\A/slow/(\d+)\z#', $path, $match) === 1:
        usleep((int) $match[1] * 1000);
        $send(200, 'late');
        break;

    case $path === '/flaky':
        $file = sys_get_temp_dir() . '/kariricode-sc-flaky-' . preg_replace('/\W/', '', (string) ($query['key'] ?? 'x'));
        $count = (int) @file_get_contents($file) + 1;
        file_put_contents($file, (string) $count);
        $send($count <= (int) ($query['fail'] ?? 0) ? 503 : 200, (string) $count);
        break;

    case $path === '/sse-policy':
        $classification = ($_SERVER['HTTP_X_STREAM_PROBE'] ?? '') === 'present'
            && str_starts_with($_SERVER['HTTP_TRACEPARENT'] ?? '', '00-') ? 'accepted' : 'missing';
        $send(200, "data: {$classification}\n\n", 'text/event-stream');
        break;

    case $path === '/sse-inspect':
        header('Content-Type: text/event-stream; charset=utf-8');
        $event('data: ' . json_encode([
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'body' => (string) file_get_contents('php://input'),
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
        ], JSON_THROW_ON_ERROR) . "\n\n");
        break;

    case $path === '/sse-quoted-media':
        $send(200, "data: valid\n\n", 'text/event-stream; example="a,b"');
        break;

    case $path === '/sse-escaped-media':
        $send(200, "data: valid\n\n", 'text/event-stream; example="a\",b"');
        break;

    case $path === '/sse-malformed-media':
        $send(200, "data: invalid\n\n", 'text/event-stream; example="unclosed');
        break;

    case $path === '/sse-ambiguous-media':
        header('Content-Type: text/event-stream; charset=utf-8', false);
        header('Content-Type: text/html', false);
        $event("data: invalid\n\n");
        break;

    case $path === '/sse-split-quoted-media':
        header('Content-Type: text/event-stream; example="one', false);
        header('Content-type: two"', false);
        $event("data: invalid\n\n");
        break;

    case $path === '/sse-split-quoted-media-case':
        header('Content-Type: text/event-stream; example="one', false);
        header('content-type: two"', false);
        $event("data: invalid\n\n");
        break;

    case $path === '/sse-byte-boundary':
        $send(200, ": ignored\n\ndata: x\n\n", 'text/event-stream');
        break;

    case $path === '/sse-post-once':
        $file = sys_get_temp_dir() . '/kariricode-sc-stream-' . preg_replace('/\W/', '', (string) ($query['key'] ?? 'x'));
        $count = (int) @file_get_contents($file) + 1;
        file_put_contents($file, (string) $count);
        $send((int) ($query['status'] ?? 200), "data: whole\n\ndata: cut", 'text/event-stream');
        break;

    case $path === '/sse-pseudo-media':
        $send(200, "data: not-sse\n\n", 'text/event-stream-invalid');
        break;

    case $path === '/sse-many-bytes':
        $send(200, 'data: ' . str_repeat('x', 1_048_576) . "\n\n", 'text/event-stream');
        break;

    case $path === '/sse':
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache');
        $event("event: price\ndata: 1\n\n");
        $event("id: 2\ndata: line one\ndata: line two\n\n");
        $event(": heartbeat\n\n");
        $event("data: last\n\n");
        break;

    case $path === '/sse-slow':
        header('Content-Type: text/event-stream');
        $event("data: first\n\n");
        usleep(2_000_000);
        $event("data: second\n\n");
        break;

    case $path === '/stall':
        header('Content-Type: text/plain');
        header('Content-Length: 100');
        $event('partial');
        usleep(3_000_000);
        echo str_repeat('x', 93);
        break;

    case $path === '/sse-untyped':
        ini_set('default_mimetype', '');
        $event("data: x\n\n");
        break;

    case $path === '/sse-html':
        $send(200, '<html></html>', 'text/html');
        break;

    default:
        $send(404, 'not found');
}
