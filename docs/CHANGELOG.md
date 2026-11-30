# Changelog – tool_adeleautogroup

## 0.1.0-dev (2026112800) – 28.11.2026, zweite Nachlieferung CI (Version unverändert)

- Playwright-Workflow (Lauf 124859891677): Seed-Variablen mit Ziffern (`ADELEAUTOGROUP_G1_ID` …)
  gingen bei der Übertragung nach `$GITHUB_ENV` verloren (Muster `[A-Z_]`); jetzt `[A-Z0-9_]` und
  Abbruch, wenn nicht alle ausgegebenen Variablen ankommen.
- Fehlerbündel: Laufausgabe, Seed (ohne Passwort), Serverlog, Report und Videos der fehlgeschlagenen
  Tests (`tests/playwright/support/keep-failed-videos.mjs`, JSON-Reporter `results.json`); ein
  Artefakt in jedem Fall. Vorher suchte es nach `error-context.md`, das Playwright 1.49 nicht schreibt.
- Preflight P8 (Seed-Variablen erreichen den Job) und P9 (Fehlerbündel).


- Begleit-Plugins in allen Workflows über `.github/scripts/adele-companions.sh`: je Plugin der erste
  Branch aus gleichnamig, `development`, `main`, der die Version aus `version.php` erreicht. Vorher
  hätte `main` die ADELE-`main`-Stände (2026100728) installiert – Moodle hätte die Installation mit
  „Dependencies check failed“ abgelehnt (von `tools/ci_preflight.py` gefunden, nicht aus einem
  CI-Lauf).
- `tools/ci_preflight.py` und `make preflight`: was die CI vor dem ersten Test ablehnt (YAML,
  Template-Platzhalter, Dienst-Container, Matrix, Begleit-Versionen je Branch, entfernte Dateien,
  Release-Artefakt). Teil von `make check`.
- CI-Lauf 124819020909 (main) lief auf dem uninitialisierten Template-Commit `2ce5ee5`
  (`add-plugin {{GITHUBUSER}}/…`); er wird mit dem Push dieser Fassung gegenstandslos.

## 0.1.0-dev (2026112800) – 28.11.2026

Erste Fassung nach Lastenheft/Pflichtenheft v1.1, aus `moodle-plugintemplate` angelegt.

- Kurs-Opt-in mit Vorschau und Bestätigung (D10, D07); Rollen Zielkurs/Host-Kurs getrennt (D01).
- Regeln: vorhandene Gruppe (Lernpfad, Host-Kurs, Paar), je Lernpfad, je Host-Kurs, je Paar; Filter,
  Gruppierung (vorhanden/neu), Remove-Policy (Standard aus, D05).
- Abgleich mit Besitzmarker (`component`/`itemid`), Phasen über Einschreibungs-IDs (D03, D04),
  manuelle Ausnahmen, Reset; Namenskonflikt und gelöschte Gruppe blockieren bis zur Reparatur (D06).
- Ereignisse → Ad-hoc-Task je aktivem Kurs; Sweep alle 15 Minuten mit Zeitbudget; Kurs-Lock,
  Konfigurationsrevision; CLI `cli/reconcile.php`.
- Kursseite, Vorschau, Regelformular, Reparatur, Website-Übersicht; Capabilities `view`, `manage`
  (+ `moodle/course:managegroups`), `overview`; Events für Aktivierung, Regeln, Reset.
- Privacy Provider (Metadaten, Export, Löschung, Userlist); Aufräumen bei Kurs-/Nutzerlöschung.
- Tests: 43 PHPUnit-Tests (beide DBs), 3 Behat-Szenarien, 8 Playwright-Tests (inkl. axe).
- CI aus dem Template auf die ADELE-Familie umgestellt: Moodle 4.5, PHP 8.2/8.3, MariaDB und
  PostgreSQL, Begleit-Plugins local/mod/enrol nach gleichnamigem Branch, sonst main.
- Aus dem Template entfernt: `.github/workflows/load-jmeter.yml`, `.github/workflows/load-k6.yml`,
  `tests/load/*`, `tests/behat/adeleautogroup.feature`.
