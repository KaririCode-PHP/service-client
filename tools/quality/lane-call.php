<?php

declare(strict_types=1);

/*
 * The workload of the lane service-client-call, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application calls other services on
 * the requests it serves. Devkit passes the number of passes in $argv[1] and
 * counts the instructions of one steady pass. A pass makes the README's
 * payments call 1,000 times through tracing, a timeout, a bearer token and
 * retries, to a transport that answers at once, so the lane counts the
 * client's own work and no network. It reads every result (E-094), and a run
 * whose count of decoded answers differs from the expected one fails
 * (ADR-012).
 */

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\Interceptor\AuthInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\RetryInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TimeoutInterceptor;
use KaririCode\ServiceClient\Core\Interceptor\TracingInterceptor;
use KaririCode\ServiceClient\Core\ServiceClientFactory;
use KaririCode\ServiceClient\Core\ServiceConfiguration;
use KaririCode\ServiceClient\Core\TransportRegistry;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// client, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_CALLS = 1_000;

$transports = new TransportRegistry();
$transports->registerTransport(new readonly class implements Transport {
    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        return new ServiceResponse(statusCode: 201, body: '{"id":"ch_1","status":"paid"}', headers: ['Content-Type' => 'application/json']);
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return $protocol === Protocol::Http;
    }
});

$client = ServiceClientFactory::create()
    ->withTransports($transports)
    ->addGlobalInterceptor(new TracingInterceptor())
    ->addGlobalInterceptor(new TimeoutInterceptor(5.0))
    ->configureService('payments', new ServiceConfiguration(
        endpoint: new ServiceEndpoint(host: 'payments.internal', port: 8443, protocol: Protocol::Http),
        interceptors: [AuthInterceptor::bearer('lane-token'), RetryInterceptor::conservative()],
        defaultTimeoutSeconds: 2.0,
    ))
    ->build();

$request = ServiceRequest::http('payments', 'POST', '/v1/charges', ['amount' => 1999, 'currency' => 'BRL'])
    ->withHeaders(['Idempotency-Key' => 'order-1001']);

$passes = (int) ($argv[1] ?? 1);
$paid = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_CALLS; ++$i) {
        $result = $client->call($request);
        $answer = $result->response->json();
        $paid += $result->attemptCount === 1 && $result->traceId !== null && ($answer['status'] ?? null) === 'paid' ? 1 : 0;
    }
}

if ($paid !== $passes * LANE_CALLS) {
    fwrite(STDERR, sprintf("The lane read %d of %d answers.\n", $paid, $passes * LANE_CALLS));
    exit(1);
}
