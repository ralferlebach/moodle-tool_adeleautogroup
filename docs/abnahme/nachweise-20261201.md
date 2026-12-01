# Nachweise 2026120100 – Nacharbeit Audit vom 01.12.2026

Gemeinsame Lieferung ADELE 0.8.0 (local, mod, enrol 2026120100) und tool_adeleautogroup 0.1.0-dev
(2026120100). Nachweise: `adele-0.8.0-2026120100-nachweise.zip`, Kommentare:
`adele-0.8.0-2026120100-kommentare.zip` (tool #1–#6, local_adele #20).

| Prüfung | Ergebnis (lokal, Moodle 4.5.16+, PHP 8.3) |
|---|---|
| PHPUnit tool | 77 Tests, PostgreSQL 16 und MariaDB 10.11 grün |
| PHPUnit local/mod/enrol mit installiertem Tool (T20) | siehe `phpunit/summary.txt` im Nachweis |
| Integration M01–M08, L01 | 86 Prüfungen je Datenbank, alle grün |
| Upgrade U01 vom Paket 2026112800 | je Datenbank 10 Prüfungen + M08, grün |
| Playwright | 16/16 (Chromium), p95 der Vorschau bei 10 parallelen Anfragen 1,28 s |
| Gegenproben | 16 Mutationen, alle rot; 3 davon zusätzlich in der Integration rot |
| Story-Abdeckung | 25/25 Stories, 104 Verweise, 0 Probleme; 2 Gegenproben rot |
| Paket M09 | Installationsarchiv aus Git (`adeleautogroup/`), AG_release_compare PASS |

Nicht gezeigt: GitHub-Läufe auf dem neuen Commit (entstehen mit dem Push; Preflight P5 bis dahin
rot), Behat mit JavaScript, eigener Firefox-Lauf des Tools.
