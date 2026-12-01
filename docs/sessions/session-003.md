# Session 003 – 01.12.2026: Nacharbeit zum Re-Audit 2026120100 und CI-Fix

**Auftrag:** `ADELE_AutoGroup_Reaudit_2026120100_Nacharbeitsauftrag.md` (P0-01 … P1-06, Abschnitt 6)
und „… und das hier fixen!“ zu `logs_126032255416.zip` (Behat in allen vier Matrix-Jobs rot:
`Button matching locator "Continue" not found`; Release gate und CI complete nur als Folge, phpcpd
nur Hinweis). Fachliche Entscheidungen E1–E4 vom 01.12.2026 (Rückfrage): E1 erhalten und
kennzeichnen, E2 freigeben, E3 wie bisher (immer Name), E4 manuelle Aktion.

**Ausgangsstand:** Tool `main` 204b1d4 (= Installationsarchiv 2026120100 über e3a3ff0, nachgeprüft),
ADELE `development` local 6fc7c28e, mod 2aa7dab1, enrol 4876cbdc (2026120100). Version jetzt 2026120101 für alle vier.

## Gemacht

- P0-02 Behat: Negativ- und Positivszenario, Schritte für Lernpfad/Teilnahme, gemeinsame Fixture.
- P0-03: `g:`-Reparatur mit Regelbezug und Gruppierungsprüfung; Browserfall `repair.spec.js`.
- P0-04: Eigentum über `gmid`, `still_as_planned()`, geprüftes Entfernen, Altquellen (E1) mit
  Prüfaktion, Migration.
- P0-05: Privacy-Löschung unter Lock, Hold mit Einschreibungs-ids, Ende, `holdmaxdays`, Batch.
- P1-06: local_adele Knotenindex, API-Vertrag, Szenario X01 (Abfrageplan), T18 mit 2.000 lokal auf
  beiden Datenbanken.
- P0-01: Release-Gate Job für Job, Versions- und Story-Gate, Browser-Matrix, `set-pins.sh`;
  Lieferung nur noch als Repository-Überlagerung, Liste der in `main` zu löschenden Dateien.

## Gefundene Fehler und Befunde

- Upgrade-Szenarien: `tests/integration/lib.php` lädt jetzt die gemeinsame Fixture; der Vorbuild hat
  kein `tests/fixtures` und kein `node_index` → U01A/U02A ohne Ergebnis. Behoben: Fixture prüft, ob
  `node_index` existiert; Skript und CI kopieren `tests/fixtures` mit.
- PostgreSQL deklariert für `EXPLAIN` keinen Cursor (`get_recordset_sql` scheitert) → X01 liest den
  Plan als Feldmenge. Der Planer wählt bei kleinen Mengen einen Bitmap-Scan; X01 erkennt beide Formen.
- M07 (a) nach `still_as_planned()`: die Phase endet einen Lauf später (der Lauf erkennt die
  zwischenzeitliche manuelle Änderung). Szenario angepasst, Verhalten dokumentiert (Kommentar #3).
- Gegenprobe O3 (Entfernen ungeprüft) war zunächst nicht erkannt → neuer Test
  `race_test::test_removal_that_does_not_take_is_an_error` mit Testnaht-Punkt `removed`.
- Codechecker (moodle-cs 3.9.2) meldete Formatfehler in neuem Code → phpcbf, zwei Hinweise von Hand.
- Privacy-Export nannte die Einschreibungen des Holds nicht → ergänzt und getestet.

## Ergebnisse (lokal, Moodle 4.5.16+, PHP 8.3, PostgreSQL 16 / MariaDB 10.11)

PHPUnit Tool 84 (85 mit T18 2.000), local 521, mod 149, enrol 75, `adele_release` 70 – beide
Datenbanken grün; Behat 4/4; Playwright 19/19 (p95 1,54 s); Integration M01–M08, L01, P01, G01, X01
je 116 Prüfungen grün, U01/U02 grün; Gegenproben 28/28; statische Schritte alle `ok`, Preflight P5 rot
bis zum Push; Jest-Workflow grün.

## Offen

- GitHub-Läufe und Release-Gate erst nach dem Push; Pins danach mit `set-pins.sh`.
- Browser auf MariaDB und Behat mit JavaScript nur in der CI.
