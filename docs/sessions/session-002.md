# Session 002 – 01.12.2026: Nacharbeit zum Audit vom 01.12.2026

**Auftrag:** „Bitte in Zukunft Adele Nachweise und Kommentare sowohl für alle Adele-Plugins als auch
das Adeleautogroup-Plugin liefern, nicht getrennt. Bitte nacharbeiten, bitte zu erbringende
(manuelle) Tests als CI anlegen.“ Grundlage: `ADELE_AutoGroup_0.1.0_Nacharbeitsauftrag_20261201.md`
und `ADELE_AutoGroup_0.1.0_Audit_Nachweise_20261201.zip` (AG_snapshot.sh/.sql, AG_release_compare.sh).

**Ausgangsstand:** Tool `main` e3a3ff0 (= Lieferung 28.11.), ADELE development local dc794333,
mod f3fa2584, enrol efd8b8f4 (2026112800). Version jetzt 2026120100 für alle vier.

## Gemacht

- AG-03: Quellenmodell (nur wirksame Quellen), Plan/Ausführung mit Transaktion je Person,
  gesperrte frische Prüfung, Eigentum über `timeadded`, Fehler/Rollback/Retry, Portionierung.
- AG-05: Namen verborgener Hosts, POST-only und Bestätigungen, Privacy-Hold, Retention, Inventar-CLI.
- AG-02/04: Aktivierung an Revision und gültige Regel gebunden, Gruppierung atomar und Löschung
  blockierend, Reparatur nur bei Bedarf, Revision für jede Änderung, Routing neuer Pfade,
  local_adele #20 und Batch-Lesen.
- AG-01/06: Pins, Verifikation, Umgebungsprotokoll, `integration.yml` (M01–M08, L01, U01, T20,
  T18 voll), `release.yml` (Gate + M09), Story-Abdeckung als CI.
- Tests: PHPUnit 47 → 77; Playwright 8 → 16; Integration 11 Szenarien; 16 Mutations-Gegenproben.

## Gefundene Fehler und Befunde

- Rollback-Tests waren in PHPUnit zuerst grün-falsch: Moodle setzt Tests per Rollback einer äußeren
  Transaktion zurück, die eigene Transaktion war damit verschachtelt und rollte nicht zurück.
  `preventResetByRollback()` im Race-Test; im Produktivbetrieb gibt es keine äußere Transaktion.
- `AG_snapshot.sql` des Auditors liest `groups.enablemessaging`, das es in Moodle 4.5 nicht gibt –
  Issue-Entwurf `audit-tool-ag-snapshot-enablemessaging.md`; der Lauf nutzt eine dokumentierte
  Kopie mit genau dieser Ersetzung.
- L01 hat die Gegenprobe R3 (Eigentum ohne Zeitprüfung) zuerst nicht erkannt: die id-Wiederverwendung
  greift erst bei einem Phasen-Neustart auf dem wiederverwendeten Datensatz. L01 um diesen Schritt
  erweitert, jetzt rot unter R3.
- Ein neuer Host-Kurs-Teilnehmer startet in local_adele den Pfad neu (Knoten wieder nicht
  zugänglich); die Fixtures geben danach erneut frei – ADELEs Verhalten, kein Tool-Fehler.

## Entscheidungen (bitte bestätigen)

- Privacy-Hold speichert Kurs, Person, Zeitpunkt.
- Lernpfadnamen bleiben in Gruppennamen zulässig.
- Neue Gruppierung über das Regelformular gilt nicht als automatische Anlage.
- Abgelaufene *ended*-Datensätze werden gelöscht (Standard 365 Tage); ein verbliebener Marker gilt
  danach als fremd.
- Der Observer schreibt *excluded* ohne Kurs-Lock (Konsistenz über Zeilensperre und Reihenfolge).

## Offen

- GitHub-Läufe (CI, Playwright, Integration, Release) entstehen erst mit dem Push; Preflight P5 ist
  bis dahin rot, weil `development` der ADELE-Plugins noch 2026112800 ist.
- Pins in `.github/adele-pins.env` nach dem Push eintragen.
- Quellen, die vor dem Upgrade gespeichert wurden, bleiben tragend (siehe architektur.md 8).
- Keine neuen Behat-Szenarien; die Browserfälle stehen in Playwright.
