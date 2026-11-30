# Prüfprotokoll 28.11.2026 – tool_adeleautogroup 0.1.0-dev (2026112800)

Prüfstand: Moodle 4.5.16+ (Build 20261117), PHP 8.3.6, PostgreSQL 16.15, MariaDB 10.11;
ADELE development 2026112800 (local `0370692`, mod `191ed7a`, enrol `bb72744`).
Alle Läufe lokal; GitHub-CI steht aus (Push durch den Nutzer).

| Prüfung | Ergebnis | Nachweis (`adeleautogroup-0.1.0-nachweise.zip`) |
|---|---|---|
| Preflight (`tools/ci_preflight.py` P1–P9, Branches development und main) | grün; Gegenproben: Template-Commit P2 rot, erste Lieferung P5 rot, main 8593e22 P8/P9 rot | `lokal/preflight-gegenprobe.txt`, `lokal/preflight-P8-P9-gegenprobe.txt` |
| Gate: moodle-plugin-ci 4.5.13 frisch, phplint, codechecker `--max-warnings 0`, phpdoc `--max-warnings 0`, validate, savepoints | grün (phpmd 39 Hinweise, in der CI nicht blockierend; phpcpd 0) | `gate/ci_gate_tool-2026112800.log` |
| PHPUnit Tool, PostgreSQL | 43 Tests, 257 Assertions, grün | `phpunit/tool-pgsql.log` |
| PHPUnit Tool, MariaDB | 43 Tests, 257 Assertions, grün | `phpunit/tool-mariadb.log` |
| T18 mit 2.000 Personen (PostgreSQL) | grün; no-op 34–50 Lesen, 1 Schreiben | `phpunit/T18-performance-pgsql-mit-2000.log` |
| T20: ADELE-Suiten mit installiertem Tool, beide DBs | local 516, mod 149, enrol 75, Release-Gruppe 70 – alle grün | `phpunit/T20-*` |
| Behat ohne JavaScript | 3 Szenarien, 30 Schritte, grün | `behat/behat-ohne-js-2026112800.log` |
| Playwright mit CI-Eingabe (Variablen nur über die Übertragungszeile des Workflows, `env -i`) | 8/8 grün, 14/14 Variablen, Videos aller Tests; Gegenprobe mit Workflow 8593e22: 10/14, Test 6 rot wie in Lauf 124859891677 | `e2e/`, `lokal/e2e-gegenprobe-workflow-8593e22.txt` |
| Gegenproben M1–M4 | jede Variante macht die Suite rot | `lokal/gegenproben-M1-M4.txt` |
| Sperrkonkurrenz zwei Prozesse | zweiter Lauf: `locktimeout`, keine Änderung; danach normal | `lokal/lock_check.txt` |
| Deinstallation/Neuinstallation | eigene Tabellen weg, Gruppen und markierte Mitgliedschaften bleiben und sind von Hand entfernbar; nach Neuinstallation kein Kurs aktiv | `lokal/uninstall_check.txt` |
| Vorschau, 10 parallele Prozesse, 500 Personen | p95 0,41 s (n = 30), serverseitig, nicht über HTTP | `lokal/vorschau-parallel.txt` |
| Sprachdateien | 171 Schlüssel EN = DE, alle verwendeten vorhanden, sortiert | `lokal/sprachdateien-pruefung.txt` |
| Paket gegen Repository `origin/main` (`2ce5ee5`) | 11 Dateien im Repository zu löschen (Template), Liste | `repository/` |

Während der Tests gefunden und behoben: Sprachdateiname, fehlendes `group/lib.php` im Task,
Laufprotokoll-Bereinigung löschte alles, no-op schrieb Routen neu, `preview.php` ohne
`user/lib.php` (nur im CLI-Messskript sichtbar geworden).
