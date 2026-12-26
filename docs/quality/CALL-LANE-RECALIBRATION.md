# Reviewed call-lane reference recalibration

The maintainer authorized a reference-build recalibration on 2026-12-26 under
[Specification 4.10.0 §13.4](https://github.com/KaririCode-PHP/specification/tree/2e04f0f1a913da6c5cb54253953eaa80fae3eb3e).
The earlier receipt remains historical evidence in ADR-012 and the quality
record. This refresh uses only the earlier signed public reference, never the
streaming candidate as its own baseline. Workload, modes, dependency locks,
configuration and the 1% tolerance are unchanged.

The historical receipt names PHP 8.4.28. The exact original binary build was
not available, and the recovered official historical 8.4.28 build itself
measured the earlier source above that receipt in OPcache (+1.4095%). The
paired diagnostic of the streaming candidate against that source on the
recovered build was +0.831156% OPcache and +0.786877% JIT. These diagnostics
were not substitutes for the formal gate. A run on PHP 8.4.29 could not
compare the earlier absolute receipt at all. Recalibrating the earlier signed
source on the available verified current build restores a comparable control.

## Reference and method

- Signed Service Client v5.1.1 tag object `8ca378a24dc3efd3a24c7e073c6393d51a36cfe6`,
  source `e08fdf7fb9e5ee293a27ed136a0e0a5e50654de9`, tree `91ca074394dcf6551dc422d2c9ed65abecac8dc0`.
- Admitted DevKit 1.13.0 PHAR SHA-256 `5594bcd8dcb01f74155a41282680096c3c578caeeb72477f6441706279d9bbed`.
- PHP 8.4.29 CLI NTS, built 2026-12-24 21:45:08, binary SHA-256
  `77f1a7ca3173a7547219b72dfd92570addacf4f37daf693559ce126dc29b61a9`;
  Valgrind 3.24.0, verified Debian package SHA-256
  `0359e30820ccee7ee5c8d4c951ca276e3978b18f157d71bd77981de05b344907`.
- `tools/quality/lane-call.php` SHA-256 `4149b42a9217847334c3e1714da74747bf0f959ab2c6aa62f63dca70462e9469`;
  `devkit.php` SHA-256 `565b487ca727d6288daf3bac4f3f2cc5891789e510a9edcb0d927f3aa5a26e2b`;
  `composer.lock` SHA-256 `e18f8d8fbc0ff7ae9b9afc734440526a6f3193fe9e5d32395c538cc9ae00eb37`;
  `devkit.lock` SHA-256 `1f3c4e57ca4c31e42adcb34bf38496018aaeead969986c89db60abc7cd22f4a5`.
- `kcode --no-docker perf:cachegrind --update-baseline` was executed in the
  isolated signed reference checkout. The first generated receipt is the
  committed reference. A second independent run restored the original receipt
  first, then generated the same two counts and identical digest; no selection
  based on the streaming candidate. The signed checkout was restored unchanged.

| Lane | Original PHP 8.4.28 receipt | Reference run 1, PHP 8.4.29 | Reference run 2, PHP 8.4.29 |
| --- | ---: | ---: | ---: |
| `service-client-call/opcache` | 90,922,756 | 85,861,083 | 85,861,083 |
| `service-client-call/jit` | 76,737,441 | 72,878,431 | 72,878,431 |

Both generation commands exited zero. Original baseline SHA-256
`a9df073e5bc2f7c3a4c8e65c7d95600071259ba9f495b5baccc8a1de6a18de60`;
recalibrated baseline SHA-256
`27e869657851db3230ddd5f1795394de204db9f13a7fff08d4a12d72e5345aaa`.
The two raw generation logs are identical, SHA-256
`701e2304c38866e5627a73c07a7436effe0972303100af3bb76743b4614acd1b`.

These are instruction counts of the same steady pass, not latency claims.
The exact streaming candidate must independently pass `kcode perf:cachegrind`
on the recorded build with the unchanged tolerance. The new baseline is not
an admission verdict for the streaming component or a waiver of any other gate.
