<?php

declare(strict_types=1);

/*
 * A loopback server that writes the exact bytes each request asks for,
 * started by tests/Integration/RawServer.php. The X-Answer header of the
 * request holds base64 of a JSON object: `parts`, the parts of the answer,
 * each in base64; `pauseMs`, the milliseconds between two parts; `keepOpen`,
 * whether the connection stays after the last part until the client leaves.
 */

$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) {
    exit(2);
}

echo stream_socket_get_name($server, false), "\n";
flush();

// Nobody asks for this long only when the test run is gone.
while (($client = @stream_socket_accept($server, 60.0)) !== false) {
    $answer = ['parts' => [], 'pauseMs' => 0, 'keepOpen' => false];

    while (($line = fgets($client)) !== false && trim($line) !== '') {
        if (str_starts_with($line, 'X-Answer: ')) {
            $answer = json_decode(json: (string) base64_decode(trim(substr($line, 10)), true), associative: true, depth: 8, flags: JSON_THROW_ON_ERROR);
        }
    }

    foreach ($answer['parts'] as $index => $part) {
        if ($index > 0) {
            usleep($answer['pauseMs'] * 1000);
        }

        @fwrite($client, (string) base64_decode($part, true));
    }

    if ($answer['keepOpen']) {
        stream_set_timeout($client, 5);
        fread($client, 1);
    }

    fclose($client);
}
