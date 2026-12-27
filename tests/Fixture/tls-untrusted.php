<?php

declare(strict_types=1);

// Disposable loopback TLS peer. Its locally generated certificate is not
// installed into any trust store. A client that admits it receives HTTP 200.
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
if ($key === false) {
    exit(2);
}

$csr = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
$certificate = $csr === false ? false : openssl_csr_sign($csr, null, $key, 1);
if ($certificate === false || !openssl_x509_export($certificate, $public) || !openssl_pkey_export($key, $private)) {
    exit(2);
}

$file = tempnam(sys_get_temp_dir(), 'kariricode-tls-');
if ($file === false || file_put_contents($file, $public . $private) === false) {
    exit(2);
}

try {
    $context = stream_context_create(['ssl' => ['local_cert' => $file]]);
    $server = stream_socket_server(address: 'tcp://127.0.0.1:0', context: $context);
    if ($server === false) {
        exit(2);
    }

    try {
        echo stream_socket_get_name($server, false), "\n";
        flush();
        $client = stream_socket_accept($server, 5.0);
        if ($client === false) {
            exit(2);
        }

        try {
            stream_set_timeout($client, 3);
            if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true) {
                // A client that admits the untrusted peer can read a response.
                while (($line = fgets($client)) !== false && trim($line) !== '') {
                    // Consume the HTTP request headers before answering.
                }
                fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok");
            }
        } finally {
            fclose($client);
        }
    } finally {
        fclose($server);
    }
} finally {
    unlink($file);
}
