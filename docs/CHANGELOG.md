# Changelog – tool_adeleautogroup

## 0.1.0-dev (2026120401) – 04.12.2026, #7 Admin-Navigation

Nur das Tool; ADELE unverändert (local, mod, enrol 2026120400, Pins unverändert – Trees, local löst
weiterhin auf `9c18ee63` auf). Kein Upgrade-Schritt.

- `settings.php`: Die Kategorie unter `tools` und die Einstellungen nur, wenn `tools` im Admin-Baum
  existiert (`$ADMIN->locate()`); Moodle legt `tools` nur für `moodle/site:config` an, lädt die
  `settings.php` der Tools aber für alle, deren Admin-Baum gebaut wird. Vorher meldete Moodle zweimal
  „parent does not exist!“ – beobachtet für einen Manager ohne Website-Konfiguration (die „Lehrkraft“
  im local_adele-Szenario `adele_crossstack_flows.feature:112` hat dort die Systemrolle Manager).
- Die Übersicht (`tool/adeleautogroup:overview`, Manager) hing an dieser Kategorie und fehlte damit
  für Manager ohne Website-Konfiguration ganz im Admin-Baum – `overview.php` verweigerte sie
  („accessdenied“). Jetzt unter „Berichte“, wenn die Kategorie fehlt; dieselbe Seite, dieselbe
  Capability.
- Tests: `admin_navigation_test` (4), Behat `admin_navigation.feature` (3, `@javascript`); Story-Abdeckung
  T16/T19 ergänzt (25 Stories, 151 Verweise).

## 0.1.0-dev (2026120400), Nachtrag 04.12.2026 – T20 in der Umgebung der ADELE-CI

Ohne Versionssprung (nur CI). Lauf `128014188141` (Integration, Tool `940de33`, ADELE 2026120400 über
die Tree-Pins aufgelöst): Szenarien und alle Upgrade-Jobs grün; **T20** auf beiden Datenbanken rot.
local_adele: „OK, but incomplete, skipped, or risky tests! Tests: 529, … Skipped: 12“, mod und enrol
„OK“. Die zwölf übersprungenen Tests brauchen `local_catquiz` (`catquiz_test` 1,
`course_completion/conditions/catquiz_test` 3, `uc09_catquiz_completion_test` 8 – `markTestSkipped`,
wenn die Klasse fehlt). Die CI von local_adele installiert dafür `local_wunderbyte_table` und die
catquiz-Familie; T20 tat das nicht, und der Schritt verlangt zu Recht ein reines „OK (“.

- Neu `.github/scripts/catquiz-family.sh`: dieselben Repositories und Branches wie
  `local_adele/.github/workflows/moodle-plugin-ci.yml` (inkl. Submodul-Rückfall), `add-plugin` vor
  `moodle-plugin-ci install` im T20-Job; die installierten Commits stehen in
  `extra-plugins.txt` im Nachweis-Artefakt.
- T20 nennt bei Rot die Zusammenfassung der betroffenen Suite (`::error::`).
- Lokal war T20 grün, weil die Testseite die catquiz-Familie installiert hat – die Abweichung zur
  CI-Umgebung habe ich nicht bemerkt.

## 0.1.0-dev (2026120400) – 04.12.2026, Lockstep mit ADELE 0.8.1 (local_adele #21)

Benötigt `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026120400 (`version.php`,
`adele_adapter::MIN_VERSION`). ADELE 0.8.1 ist das Sicherheitsrelease zu local_adele #21
(`mod/adele:readinstance` ohne RISK_XSS; HTML der Lernansicht gereinigt); am Tool ändert sich dafür
kein Code. Kein Upgrade-Schritt.

- Pins (`.github/adele-pins.env`): die Trees der Überlagerungen 2026120400, ohne Commit (vor dem Push
  unbekannt). Die CI nimmt den neuesten Commit von `development`/`main` mit genau diesem Tree.
- Enthält die Nachträge vom 02.12.2026 (CI-Fix und CI-01 bis CI-03, unten), die noch nicht auf
  GitHub stehen: die Läufe vom 04.12.2026 (`logs_126713094731`, `logs_1267130946391`) sind von
  `0285cee` (erster CI-Fix) und zeigen die dort behobenen Fehler (`ci-environment.sh` ohne
  Hauptseite, PHPCPD) – und einen weiteren:
- `legacy_test::test_migration_needs_proof_of_origin` war im Job PHP 8.2 / PostgreSQL rot („A: proven,
  taken over“, -1 statt der Zeilen-ID), in den drei anderen grün. Ursache im Test (mit einer Probe
  belegt): `migration::proof()` nimmt die jüngste Zeile „Starting plugin installation“; die Testseite
  hat ihre eigene aus der PHPUnit-Initialisierung. Lief der Test weniger als 50 s nach der Installation
  des Tools dort, galt deren Zeit statt der im Test gesetzten. Der Test legt die Installationszeit
  jetzt allein fest (`installation_started()`, auch in
  `test_identities_of_the_first_migration_are_checked_again`). Code unverändert.

## 0.1.0-dev (2026120200) – 02.12.2026, Nacharbeit zum Re-Audit 2026120101

Benötigt `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026120200 (local_adele #20: Pfad und Index als
eine Änderung). Upgrade-Schritt 2026120200: `local\migration::to_2026120200()`. Entwurf:
`docs/architektur.md` Abschnitt 10.

**Nachtrag 02.12.2026 (CI-Fix, ohne Versionssprung)**: Die CI auf `5313f6c` scheiterte in jedem Job,
der die Begleiter installiert: der Tree-Pin von enrol_adele (`c2784a60`) war mit den Dateimodi des
lokalen Arbeitsstands berechnet (9 Skripte in `docs/pruefkette` ausführbar); der Push legte sie wie im
Repository mit 100644 ab (Tree `bd6eba10`, Inhalt sonst gleich). Gepinnt sind jetzt die gepushten
Commits (SHA und Tree) von local, mod und enrol. Außerdem scheiterten die MariaDB-Jobs, die `site.sh`
erreichten, an `apt-get install` ohne vorheriges `apt-get update` (404 des Runner-Spiegels); `site.sh`
aktualisiert den Paketindex jetzt zuerst.

**Nachtrag 2, 02.12.2026 (Re-Audit 2026120200, CI-01 bis CI-03; ohne Versionssprung)**:
- CI-01: Liefer-Tree gegen GitHub nach Pfad, Blob und Modus verglichen: enrol_adele unterscheidet sich
  nur in den Modi von neun Skripten (Inhalt gleich), local und mod gleich. Die gepushten Commits sind
  gepinnt (SHA und Tree, `set-pins.sh` gegen GitHub schreibt dieselben Werte). Neuer Schritt
  „Preflight - the pinned companions resolve“ direkt nach dem Checkout in jedem Job, der die
  Begleiter installiert: ein falscher Pin bricht in Sekunden mit seiner eigenen Ursache ab.
- CI-02: `site.sh` stellt den Datenbank-Client vor der Installation bereit (Paketindex aktualisieren,
  bis zu drei Versuche, Ausgabe nicht unterdrückt, Client-Version im Log), sonst klarer Abbruch.
- CI-03: Testschritte laufen nur nach erfolgreicher Einrichtung (`steps.install.outcome`); ein
  Einrichtungsfehler wird von einem eigenen Schritt „Setup failed - no test step ran“ gemeldet, die
  Testschritte erscheinen als übersprungen (das Release-Gate wertet sie rot). T18 nur nach
  erfolgreicher Installation (T20 darf unabhängig fehlschlagen); T18-Zeiten in der Job-Zusammenfassung.
  `ci-environment.sh` braucht keine Hauptseite mehr (moodle-plugin-ci richtet nur Testseiten ein;
  `get_config()` ohne Tabellen beendete den Job vor jedem Test). `ci-record.sh` hält fest, was lief
  (`<key>.counts`: PHPUnit, Behat, jedes Szenario beider Upgrade-Phasen, T20, T18); das Release-Gate
  verlangt jeden Pflichtfall. PostgreSQL-Healthchecks mit dem konfigurierten Benutzer.
- PHPCPD meldete die doppelte Testwelt in `lifecycle_test`/`race_test`: gemeinsamer Helfer
  `autogroup_testcase::one_course_world()`.

**N01 CI und Release-Gate**: Tree-Pins (`*_ADELE_TREE`) neben Commit-Pins; ist beides gesetzt, muss der
Commit den Tree haben; `set-pins.sh` schreibt Commit und Tree. Jeder Pflichtjob lädt seinen
SHA-Satz hoch (`ci-record.sh`, Artefakt `adele-shas-<key>-<sha>`, beim Upgrade mit Vorgängerstand).
`release-gate.sh` prüft Baum (`tools/tree_check.py`), Pins, Versionen, Stories, alle Pflichtjobs
beider Datenbanken (PHP-Matrix, Coverage, Browser, Szenarien, Upgrade von 2026112800 und 2026120100,
T20/T18) samt Pflichtschritten, jeden Satz gegen den gepinnten Stand, den Vorgängerstand gegen
`integration.yml` und je Datenbank ≥ 19 bestandene Browser-Tests ohne Fehler, Skip und flaky.
`integration.yml`: Jobs „Scenarios“, „Upgrade from … “ (Matrix), „T20, T18 full“; Szenarien aus dem
installierten Plugin. Verify ignoriert nur die von Moodle generierten `phpunit.xml`.

**N02 Eigentum beim Upgrade**: Übernahme nur mit Herkunftsbeweis (streng jünger als der Datensatz
oder als der Installationsbeginn); Zeilen derselben Sekunde werden *unklar* (`gmid = -1`), ihr
*managed*-Datensatz sofort *foreign*, die Kursseite nennt sie. `to_2026120200()` prüft die
Identitäten des ersten 2026120101-Schritts erneut. Szenarien U03A/U03B.

**N03 Aufräumen unter dem Kurs-Lock**: Retention, Holds und die Privacy-Löschung aller Nutzer lesen
unter dem Kurs-Lock und löschen in einer Transaktion (Rollback bei Fehler); belegte Kurse bleiben
für den nächsten Sweep. Kurs- und Nutzerlöschung je Kurs unter dem Lock; der Sweep entfernt
Datensätze gelöschter Kurse und Personen (`cleanup::orphans()`). Szenarien C01–C03, `cleanup_test`.

**N04 (local_adele #20)**: Schreiben, Refresh und Rebuild unter dem Pfad-Lock, Rebuild auf dem jetzt
gespeicherten JSON, Lese-API ohne Schreiben. Szenarien X02, X03.

**N05 Reparatur**: Verknüpfen mit der Gruppe einer noch nicht angelegten Regel nur bei verträglicher
Policy (`targets::link_refusal()`, sonst `error_policyconflict`).

## 0.1.0-dev (2026120102) – 01.12.2026, CI: Integrationsskripte im Repository, Pins gesetzt

Keine Codeänderung am Plugin (nur Version).

- `.gitignore`: `ci/` und `moodle/` nur noch an der Repository-Wurzel (`/ci/`, `/moodle/`). Das
  ungebundene `ci/` verbarg `tests/integration/ci/moodle.sh` und `site.sh`; sie fehlen deshalb in
  `main` 7404c8a, und jeder Job von `integration.yml` bricht beim Aufbau der Seite ab.
- `.github/adele-pins.env`: die drei Begleit-Commits 2026120101 (`development`) mit
  `.github/scripts/set-pins.sh` eingetragen – local 3efaff8, mod 4426107, enrol 13831d4; jeweils
  byte-gleich mit der Lieferung 2026120101.
- Die angehängten roten Läufe (Behat „Continue“ in allen vier Jobs) liefen auf 204b1d4
  (2026120100); die Behat-Änderung steht seit 7404c8a in `main`.

## 0.1.0-dev (2026120101) – 01.12.2026, Nacharbeit zum Re-Audit 2026120100

Benötigt `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026120101 (local_adele #20 mit Knotenindex).
Upgrade-Schritt: Felder `member.gmid`, `source.legacy`, `hold.ueids`; Migration
`local\migration::to_2026120101()` (Altquellen kennzeichnen, Eigentum der Bestandsmitgliedschaften
mit Herkunftsnachweis festhalten, Holds an ihre Einschreibungen binden). Fachliche Entscheidungen
E1–E4 vom 01.12.2026: `docs/architektur.md` Abschnitt 9.

**P0-02 Behat**: `course_page.feature` mit Negativszenario (keine Regel → kein „Continue“, inaktiv)
und Positivszenario (echter Lernpfad, Regel über das Formular, Vorschau, Aktivierung, Adhoc-Task,
Laufprotokoll, Gruppe). Neue Behat-Schritte für Lernpfad und Teilnahme; gemeinsame Fixture
`tests/fixtures/adele_world.php` für PHPUnit, Behat, Integration und Playwright.

**P0-03 Reparatur**: `g:`-Ziele (Regel „bestehende Gruppe“) reparierbar; Verknüpfen und Neuanlage
ziehen `rules.groupid` mit, neues Ziel `g:<neu>`; Neuanlage nur in der aktuellen Gruppierung der Regel,
sonst `repair_groupingmissing`; Formular lehnt Gruppen mit eigenem `g:`-Ziel ab.

**P0-04 Eigentum, Altphasen, Ausführung**: Eigentum über die id der selbst angelegten
`groups_members`-Zeile (`gmid`) statt über Zeitstempel; `still_as_planned()` prüft Hold und Datensatz
in der Transaktion der Person; Entfernen geprüft (`removefailed`); Altquellen (E1) mit Hinweis und
bestätigter Aktion „Altquellen prüfen“ (`reviewlegacy`). Testnaht-Punkt `removed`.

**P0-05 Privacy**: Löschung unter Kurs-Lock und in einer Transaktion; Hold mit Einschreibungs-ids,
endet mit ihnen bzw. nach `holdmaxdays` (neu, Standard 365); `cleanup::expired_holds()` gebatcht vor
jedem Lauf und im Sweep (ersetzt den N+1-Aufruf je Person); Export nennt die Einschreibungen. E3:
Lernpfadnamen bleiben in Gruppennamen (dokumentiert).

**P1-06 Skalierung**: inverse API über den Knotenindex von local_adele (Abfrageplan beider
Datenbanken: Szenario X01).

**P0-01 Release-Evidenz**: `release.yml` prüft Job für Job (PHP×DB-Matrix mit PHPUnit-, Behat- und
Story-Schritt, Browser auf beiden Datenbanken mit mindestens 19 Tests ohne Skip, M01–M08/L01/P01/G01/X01,
U01/U02, T20 je Datenbank), Versions-Gate (Pins = verlangte Versionen, Tag = Release), Story-Gate,
dann Archiv, SHA-256, `AG_release_compare.sh`. `playwright.yml` mit Datenbankmatrix.
`integration.yml`: U02, P01, G01, X01; Fixture-Kopie für den Vorbuild. Neues
`.github/scripts/set-pins.sh` trägt nach dem Push die drei Begleit-Commits ein.

**Tests**: PHPUnit 84 (vorher 77); Behat 4 Szenarien; Playwright 19 (neu `repair.spec.js`);
Integration zusätzlich U02A/U02B, P01, G01, X01; Gegenproben 28 (vorher 16), alle erkannt.

## 0.1.0-dev (2026120100) – 01.12.2026, Nacharbeit zum Audit vom 01.12.2026

Benötigt `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026120100 (local_adele #20). Upgrade-Schritt:
Feld `errors` in `tool_adeleautogroup_run`, Tabelle `tool_adeleautogroup_hold`.

**AG-03 Quellen und Phasen (P0)**
- Gespeichert werden nur Quellen, die beim Speichern wirksam sind; eine nie wirksame Ziel- oder
  Host-Einschreibung (oder eine ohne Teilnehmerrolle) startet und trägt keine Phase. Eine Quelle,
  die wirksam war und dann gesperrt wird, trägt weiter (Tests `sources_test`, Szenario M02).

**AG-03 Eigentum, Race, Retry (P0)**
- Plan und Ausführung getrennt; je Person eine Transaktion (Datensatz, Quellen, Gruppenänderung).
  Vor dem Entfernen und vor dem Hinzufügen wird die `groups_members`-Zeile neu gelesen und gesperrt;
  nach dem Hinzufügen geprüft. Rückgabe `false` oder Ausnahme der Groups API → Rollback der Person,
  Zähler `errors`, Status *partial*, Folgeauftrag (Tests `race_test`, Szenario M07 mit zwei Prozessen).
- Eigentum zusätzlich über die Zeit: ein Marker gilt nur, wenn er nicht vor dem Datensatz angelegt
  wurde (wiederverwendete ids nach Deinstallation; Szenario L01 erzwingt die Wiederverwendung).
- Höchstens `maxchanges` Änderungen je Lauf, der Rest als Folgeauftrag (Einstellung, Standard 1000).

**AG-05 Sicherheit und Privacy (P0)**
- Kein Name eines verborgenen Hosts (Kurs oder Kategorie verborgen) in Gruppennamen oder Vorschau;
  `cli/audit_names.php` listet bereits vergebene Namen (nur lesend).
- Alle Zustandsänderungen nur per POST mit sesskey und Capabilities; Bestätigung für Aktivierung,
  Deaktivierung, Regel löschen, Ausnahme zurücksetzen, Reparatur.
- Privacy-Löschung ohne Wiederbefüllung und ohne Übernahme (Hold); Retention beendeter Phasen
  (`ledgerretention`, Standard 365 Tage).

**AG-02 Aktivierung, Gruppierung, Reparatur (P1)**
- Aktivierung nur unter der Vorschau der aktuellen Revision und mit mindestens einer aktivierten,
  gültigen Regel. Neue Gruppierung in derselben Transaktion wie die Regel. Gelöschte Gruppierung:
  Ziel blockiert (*grouping*), Hinweis an der Regel, keine Neuanlage. Reparatur nur bei *missing*
  oder *conflict*, unter Lock und Revision, mit Bestätigung.

**AG-04 Events, Revision, Leistung (P1)**
- Jede Konfigurationsänderung unter Kurs-Lock mit Revision+1. Routing neuer Lernpfade über die
  inverse API (#20) auch ohne gespeicherte Route; Observer für gelöschte Gruppierungen.
- Strukturerkennung und Zielbereitstellung gebatcht (Host-Einbettungen aller Pfade, Gruppen,
  Gruppierungen, Host-Namen je eine Abfrage). T18 erweitert: 3 überlappende Pfade/Hosts/Regeln,
  kalt/warm, Groups API getrennt gezählt, 1/10/100 Pfade/Hosts/Regeln, HTTP-Vorschau mit 10
  parallelen Anfragen.

**AG-01/06 Release-Evidenz (P0)**
- Begleit-Plugins in allen Workflows auf exakte Commits gepinnt (`.github/adele-pins.env`), aufgelöst,
  protokolliert und nach der Installation byte-genau geprüft (`adele-companions.sh verify`);
  Umgebung (PHP, Datenbank, Moodle-Commit, vier Plugin-Commits) je Job protokolliert.
- Neuer Workflow `integration.yml`: M01–M08, L01 auf beiden Datenbanken mit den Snapshot-Werkzeugen
  des Auditors, Upgrade vom Vorbuild e3a3ff0 (U01), T20 (ADELE-Suiten mit installiertem Tool),
  T18 in voller Größe. Neuer `release.yml`: Pins Pflicht, grüne CI-, Playwright- und
  Integrationsläufe genau dieses Commits, Archiv aus Git (`adeleautogroup/`), SHA-256,
  `AG_release_compare.sh`. Playwright läuft auch auf Push nach `main`/`development`.
- Story-Abdeckung T01–T25 maschinenprüfbar (`tests/stories.json`, `tools/story_coverage.py`, CI).

**Tests**: PHPUnit 77 (vorher 47) auf beiden Datenbanken; Playwright 16 (neu `audit.spec.js`:
Tastatur, Fehlerfokus, DE/EN, HTTP-Negativtests, verborgener Host, Gruppierung, veraltete Vorschau,
p95); Integration M01–M08, L01, U01 auf beiden Datenbanken; 16 Mutations-Gegenproben, alle erkannt.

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
