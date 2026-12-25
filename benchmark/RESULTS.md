# Nexus for Laravel backtest

Nexus 0.1.0-dev on PHP 8.4.28 (Darwin, with the JIT), up to 100 commits per project, newest first.

## Placement: Nexus against the oracle

| Project | Head | Commits | Failed | Methods | Precision | Recall | Bodies | Precision | Recall |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| bookstack | a2228ecc0f | 100 | 0 | 417 | 1.000 | 1.000 | 158 | 1.000 | 1.000 |
| firefly-iii | 18542db456 | 100 | 0 | 1183 | 1.000 | 1.000 | 976 | 1.000 | 1.000 |
| pixelfed | 665d9f9cc4 | 100 | 0 | 644 | 1.000 | 1.000 | 65 | 1.000 | 1.000 |
| snipe-it | b9dd911281 | 100 | 0 | 300 | 1.000 | 1.000 | 30 | 1.000 | 1.000 |
| coolify | d79e91c97e | 100 | 0 | 470 | 1.000 | 1.000 | 73 | 1.000 | 1.000 |

## Impact per commit

| Project | PHP files | Cosmetic | Not traced: tests / views / translations / routes, config / other | Actions hit (p50 / p90) | Of | Time (p50 / p95) | Memory |
| --- | --- | --- | --- | --- | --- | --- | --- |
| bookstack | 862 | 3.2% | 113 / 0 / 333 / 3 / 11 | 7 / 90 | 335 | 0.83 / 1.05 s | 64 MB |
| firefly-iii | 2077 | 28.6% | 0 / 0 / 4 / 1 / 34 | 8 / 19 | 616 | 2.93 / 3.92 s | 91 MB |
| pixelfed | 307 | 0.0% | 55 / 0 / 10 / 4 / 3 | 1 / 34 | 775 | 2.02 / 2.82 s | 106 MB |
| snipe-it | 421 | 5.9% | 118 / 0 / 9 / 2 / 16 | 2 / 233 | 724 | 3.29 / 4.37 s | 85 MB |
| coolify | 777 | 0.0% | 437 / 0 / 0 / 0 / 25 | 1 / 139 | 366 | 5.77 / 7.03 s | 147 MB |

Nexus placed every commit as the oracle did.
