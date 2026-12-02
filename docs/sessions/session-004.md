# Session 004 – 01./02.12.2026: Nacharbeit zum Re-Audit 2026120101 und CI-Fix

**Auftrag:** `ADELE_AutoGroup_Reaudit_2026120101_Nacharbeitsauftrag.md` (N01–N05, Abschnitte 5 und 6),
„vollumfänglich abarbeiten … alle offenen AKs und DoDs abhaken, alle Issues schließen“, dazu
„Direkt mitfixen!“ (`logs_126412307476.zip`) und „Und das auch! (Scheint immer wieder dieselbe
Ursache zu sein…)“ (die vier Hauptjobs und Coverage).

**Ausgangsstand:** Lieferung 2026120102 (Tool), 2026120101 (ADELE). Version jetzt **2026120200** für
alle vier.

## Gemacht

- **N01**: Tree-Pins (`*_ADELE_TREE`), `set-pins.sh` für Commit und Tree, SHA-Sätze je Pflichtjob
  (`ci-record.sh`), `release-gate.sh` (Baum, Pins, Versionen, Stories, alle Pflichtjobs beider
  Datenbanken samt Pflichtschritten, Sätze gegen Pins, Vorgängerstand, Browser ≥ 19 ohne Fehler,
  Skip, flaky), `tools/tree_check.py`; `integration.yml` mit Upgrade-Matrix von 2026112800 und
  2026120100. Gate-Gegenproben mit `gh`-Stellvertreter, Pin-Gegenproben, Verify-Gegenproben.
- **CI-Fix** (Ursache belegt, siehe `docs/pruefkette/README.md` in enrol_adele): Verify übersprang die
  von Moodle generierten `phpunit.xml` nicht; `run.sh` startete `scenario.php` aus dem Checkout.
  Gegen die gemeinsame Ursache (Workflow-Schritte, die lokal nie liefen): Baumprüfung und
  Nachspielen der Jobs mit `ci_replay.py`.
- **N02**: Herkunftsbeweis (streng jünger als Datensatz oder Installationsbeginn), *unklar* +
  sofort *foreign*, Hinweis auf der Kursseite, `to_2026120200()`; U03A/U03B.
- **N03**: Retention, Holds, Massen-Privacy unter dem Kurs-Lock mit Neu-Lesen und Rollback;
  Waisen-Bereinigung im Sweep; C01–C03, `cleanup_test`.
- **N04** (local_adele #20): `node_index::write()/insert()` unter Pfad-Lock und Transaktion, Rebuild
  auf dem gespeicherten JSON, Lese-API ohne Schreiben; X02, X03.
- **N05**: `targets::link_refusal()`.

## Gefundene Fehler und Befunde

- Upgrade U03B: der Ledger zeigte unklare Zeilen nach dem Upgrade als *managed* (kein Lauf im
  Szenario). Geändert: die Migration setzt sie sofort auf *foreign*; das Szenario prüft direkt nach
  dem Upgrade und nach einem Lauf.
- Die SHA/Tree-Prüfung brach den Vorgängerstand im Upgrade-Job (Tree-Pins galten auch für die
  Commits des Vorbuilds) – gefunden beim Nachspielen, behoben (Vorbuild nur über Commits).
- Gegenproben: R1 und P2 waren – wie schon in 2026120101, dort aber als „alle rot“ berichtet –
  nicht rot (verdeckt durch `still_as_planned()`); neue Tests. C01 war nicht trennscharf (Barriere
  am falschen Kurs); `race_runner.php` hält nur am Kurs des Szenarios.
- `legacy_test` hing für A von der Sekundengrenze ab; jetzt deterministisch.
- Codechecker meldete Formatfehler in neuem Code → phpcbf und Handkorrekturen.

## Ergebnisse

Siehe `docs/abnahme/nachweise-20261202-reaudit.md`.

## Offen

- GitHub-Läufe und Release-Gate entstehen erst mit dem Push der vier Stände.
- Behat mit JavaScript nur in der CI (lokal kein Chromedriver).
