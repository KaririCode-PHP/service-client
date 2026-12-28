<?php

declare(strict_types=1);

/*
 * A loopback server that writes the exact bytes each request asks for,
 * started by tests/Integration/RawServer.php. The X-Answer header of the
 * request holds base64 of a JSON object: `parts`, the parts of the answer,
 * each in base64; `pauseMs`, the milliseconds between two parts; `keepOpen`,
 * whether the connection stays after the last part until the client leaves;
 * `abrupt`, whether a TLS connection ends without its close_notify.
 *
 * With a file name as its argument the server speaks TLS, with a
 * certificate for localhost that it writes to that file, key included.
 */

$file = $argv[1] ?? null;

if ($file !== null) {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $csr = $key === false ? false : openssl_csr_new(['commonName' => 'localhost'], $key);
    $certificate = $csr === false ? false : openssl_csr_sign($csr, null, $key, 1);

    if ($certificate === false || !openssl_x509_export($certificate, $public) || !openssl_pkey_export($key, $private) || file_put_contents($file, $public . $private) === false) {
        exit(2);
    }
}

$server = stream_socket_server(address: 'tcp://127.0.0.1:0', context: stream_context_create($file === null ? [] : ['ssl' => ['local_cert' => $file]]));
if ($server === false) {
    exit(2);
}

echo stream_socket_get_name($server, false), "\n";
flush();

// Nobody asks for this long only when the test run is gone.
while (($client = @stream_socket_accept($server, 60.0)) !== false) {
    $answer = ['parts' => [], 'pauseMs' => 0, 'keepOpen' => false, 'abrupt' => false];

    if ($file !== null && @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
        fclose($client);
        continue;
    }

    while (($line = fgets($client)) !== false && trim($line) !== '') {
        if (str_starts_with($line, 'X-Answer: ')) {
            $answer = json_decode(json: (string) base64_decode(trim(substr($line, 10)), true), associative: true, depth: 8, flags: JSON_THROW_ON_ERROR);
        }
    }

    foreach ($answer['parts'] as $index => $part) {
        if ($index > 0) {
            // A client that left wakes the server up, so the next request does not wait.
            [$left, $write, $except] = [[$client], null, null];
            if (@stream_select($left, $write, $except, 0, $answer['pauseMs'] * 1000) > 0) {
                break;
            }
        }

        @fwrite($client, (string) base64_decode($part, true));
    }

    if ($answer['keepOpen']) {
        stream_set_timeout($client, 5);
        fread($client, 1);
    }

    if ($answer['abrupt']) {
        stream_socket_shutdown($client, STREAM_SHUT_RDWR);
    }

    fclose($client);
}
