# Nachweise 2026120200 – Nacharbeit Re-Audit 2026120101

Gemeinsame Lieferung ADELE 0.8.0 (local, mod, enrol 2026120200) und tool_adeleautogroup 0.1.0-dev
(2026120200). Nachweise: `adele-0.8.0-2026120200-nachweise.zip`, Kommentare:
`adele-0.8.0-2026120200-kommentare.zip` (tool #1–#6, local_adele #20). Entwurf: `docs/architektur.md`
Abschnitt 10 des Tools.

| Prüfung | Ergebnis (lokal, Moodle 4.5.16+, PHP 8.3, PostgreSQL 16 und MariaDB 10.11) |
|---|---|
| PHPUnit tool | 94 Tests / 666 Assertions je Datenbank grün; mit T18 2.000 (`ADELEAUTOGROUP_PERF_FULL=1`) 95 / 717 je Datenbank, dazu `adele_release` 70 |
| PHPUnit local/mod/enrol mit installiertem Tool (T20) | 524 / 149 / 75, Gruppe `adele_release` 70 – je Datenbank grün |
| Behat `@tool_adeleautogroup` | 4 Szenarien / 52 Schritte auf PostgreSQL **und** MariaDB (die Features haben keine JavaScript-Szenarien) |
| Integration (frische Wegwerfseiten) | M01–M08, L01, P01, G01, X01, C01–C03, X02, X03: je Datenbank 150 Prüfungen grün |
| Upgrade U01–U03 + M08 | von 2026112800 und von 2026120100, je Datenbank grün (U03B 19 Prüfungen) |
| Nachgespielte Workflow-Jobs | `integration.yml` Szenarien und beide Upgrades je Datenbank grün; `moodle-plugin-ci-main.yml` Lockstep, Release artefact, Stale files grün, Release gate grün/rot wie vorgegeben; T20, PHP-Matrix, Coverage, Browser **nicht nachgespielt** (Node-/Browser-Download) |
| Playwright | 19/19 auf PostgreSQL und auf MariaDB, 0 übersprungen, 0 flaky; p95 der Vorschau bei 10 parallelen Anfragen 1,87 s / 1,10 s |
| T18 | 25/100/500/2.000 Personen und Strukturgrößen 1/10/100 je Datenbank; 2.000 Personen: 12 Läufe, Erstbefüllung PostgreSQL 185 s / MariaDB 104 s, No-op 63 / 60 Reads und 1 Write |
| Gegenproben (Mutationen) | 42 Varianten, alle rot (Lauf 1: 39 rot, R1/P2/C1 grün → neue Tests bzw. trennscharfe Barriere; Lauf 2: R1, P2, C1, C2, C3 rot) |
| Gate-Gegenproben (N01) | Release-Gate 15/15 wie erwartet; Pins 9/9; Verify 4/4 |
| Story-Abdeckung | 25/25 Stories, 144 Verweise, 0 Probleme |
| Statische Schritte | Tool und ADELE alle `ok` (frische Werkzeugkette, moodle-cs 3.9.2, PHPCS 4.0.4, normaler Benutzer); Preflight gegen GitHub nur P5 rot (vor dem Push), gegen lokale Spiegel der Lieferung P1–P9 grün; PHPMD 61 Hinweise triagiert, PHPCPD 1 Fund |
| Jest-Workflow (local_adele) | alle fünf Schritte grün |
| Paket M09 | Installationsarchiv aus Git (`adeleautogroup/`), AG_release_compare PASS (71 Dateien byte-gleich) – nur im Nachweis |
| Tree-Pins | jede ADELE-Überlagerung über `development` ausgepackt ergibt genau den gepinnten Tree (3/3) |

**Korrektur zu 2026120101:** „28 Gegenproben, alle rot“ traf nicht zu – R1 und P2 waren im ersten Lauf
grün und wurden nicht wiederholt (verdeckt durch `still_as_planned()`); seit 2026120200 eigene Tests.
Ebenso übernahm die Migration 2026120101 Zeilen derselben Sekunde (Kommentar #3 nannte sie
„mit Herkunftsnachweis“); korrigiert (N02).

Nicht gezeigt: GitHub-Läufe und Release-Gate auf dem neuen Commit (entstehen mit dem Push); die
Workflow-Jobs mit `moodle-plugin-ci install` und der Browser-Workflow sind lokal nicht nachspielbar
(Download von Node bzw. Browsern), ihre Inhalte liefen lokal als gleichwertige Einzelläufe.
