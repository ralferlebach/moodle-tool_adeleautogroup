# Changelog – tool_adeleautogroup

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
