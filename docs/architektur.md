# Architektur – tool_adeleautogroup

Stand 01.12.2026, Version 2026120101 (0.1.0-dev, ALPHA). Grundlage: Lastenheft und Pflichtenheft
v1.1 (in diesem Ordner), Entscheidungen D01–D10, Audit vom 01.12.2026 (AG-01 … AG-06), Re-Audit
2026120100 (P0-01 … P1-06) mit den fachlichen Entscheidungen E1–E4 vom 01.12.2026 (Abschnitt 9).

## 1. Grenzen

- Optionales Admin-Tool. Keine ADELE-Komponente hängt davon ab (T20); das Tool hängt von
  `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026120101 ab.
- **Schreibt nur in eigene Tabellen.** Gruppen, Gruppierungen und Mitgliedschaften ändert es
  ausschließlich über die Groups API von Moodle (`groups_create_group`, `groups_create_grouping`,
  `groups_assign_grouping`, `groups_add_member`, `groups_remove_member`). Keine Einschreibungen,
  Rollen, Kursrestriktionen; keine Core-Tabelle direkt.
- Liest ADELE nur über die öffentlichen Klassen der Familie, gekapselt in einer Lesefassade
  (`local\adele_adapter`). Die inverse Strukturfrage „In welchen Lernpfaden ist Kurs Z ein Knoten?“
  beantwortet seit 2026120100 `local_adele` selbst (#20: `enrol_state::get_learningpaths_with_node_course()`,
  `get_host_embeddings_for_paths()`, `get_node_courseids_of_learningpath()`, `get_learningpath_names()`);
  der frühere Lesezugriff des Adapters auf `local_adele_learning_paths` ist entfallen. Seit
  2026120101 stützt sich die inverse Frage auf einen Index in `local_adele` (`local_adele_lp_nodes`,
  Kurs × Pfad, eindeutig; gepflegt an jeder Schreibstelle des Pfad-JSON, täglich neu aufgebaut,
  jeder Treffer gegen das JSON geprüft) – die Arbeit wächst mit der Zahl der Pfade, die den Kurs
  nennen, nicht mit der Zahl aller Pfade (Abschnitt 5, Szenario X01).

## 2. Bausteine

| Klasse | Aufgabe |
|---|---|
| `local\adele_adapter` | Lesefassade: Verfügbarkeit/Version (`assert_available`), Struktur Z→LP→H, ADELE-Einschreibungen je Art (KIND_TARGET/KIND_HOST, nie KIND_TEACHER), unabhängige Host-Einschreibungen mit `enrol_state::effective_enrolment_sql()`, Teilnehmende nach `enrol_state::participant_roleids()` ohne enrol_adele-Rollen, Existenz von Einschreibungen. Alles gebatcht (Blöcke à 1000). |
| `local\course_config` | Kurs-Opt-in (D10): Rollen Ziel/Host, `enabled`, `revision`. An/Aus unter Kurs-Lock, Revision +1, Events. |
| `local\structure` | Entdeckte Struktur eines Kurses für die eingeschalteten Rollen; schreibt Routen (`_struct`) für die Event-Zuordnung, nur bei Änderung. |
| `local\rules` | Regeln: Validierung gegen Struktur und Kurs (Gruppe/Gruppierung des Kurses, Pfad/Host/Paar vorhanden, Rolle eingeschaltet, eine Remove-Policy je Gruppe), Speichern, An/Aus, Löschen (Gruppen bleiben). |
| `local\resolver` | Regeln → Ziele (mapkey) mit Quellpaaren `[Rolle, LP, Host]`. Mehrere Regeln je Gruppe = ODER; LP und Host innerhalb einer Regel = dasselbe Paar (kein Kreuzprodukt). |
| `local\targets` | Zielgruppen: stabile Zuordnung mapkey → Gruppe; Anlage einmalig; Namenskonflikt = blockiert; gelöschte Gruppe = „fehlt“; Reparatur nur durch Verknüpfen oder Neuanlage auf Anweisung. Bei Regeln „bestehende Gruppe“ (`g:<id>`) zieht die Reparatur die Regeln mit (`rules.groupid` → neue Gruppe, Ziel `g:<neu>`); Neuanlage nur in der Gruppierung, die die Regel jetzt nennt – fehlt sie, wird die Reparatur abgelehnt (`repair_groupingmissing`). |
| `local\reconciler` | Abgleich bzw. Vorschau (derselbe Code, `apply=false` schreibt nichts). Plan (`decide`) und Ausführung (`execute`, je Person eine Transaktion mit gesperrter Zeile) getrennt; Testnaht `set_test_hook()` (Punkte `snapshot`, `person`). |
| `local\actions` | Zustandsändernde Aktionen der Kursseite mit erneuter Capability-Prüfung, Bestätigung, Revision der Vorschau. |
| `local\names`, `local\labels` | Gruppennamen ohne Namen verborgener Hosts; Beschriftungen nach dem Recht der betrachtenden Person. |
| `observer`, `task\reconcile_course`, `task\sweep` | Ereignisse → Ad-hoc-Task je aktivem Kurs; Sweep als Sicherheitsnetz. |
| `local\cleanup`, `privacy\provider` | Aufräumen eigener Daten (Kurs/Person gelöscht, Retention, abgelaufene Holds gebatcht), Datenschutz mit Hold unter dem Kurs-Lock. |
| `local\migration` | Upgrade auf 2026120101: Altquellen kennzeichnen (E1), Eigentum der Bestandsmitgliedschaften über die Core-Zeile festhalten, Holds an ihre Einschreibungen binden. |

## 3. Datenmodell (eigene Tabellen)

| Tabelle | Inhalt |
|---|---|
| `tool_adeleautogroup_course` | Opt-in je Kurs: `enabled`, `targetrole`, `hostrole`, `revision` |
| `tool_adeleautogroup_rule` / `_filter` | Regeln und ihre Filter (Pfade, Hosts) |
| `tool_adeleautogroup_target` | mapkey → Gruppe; `status` ok/missing/conflict; `origin` created/linked |
| `tool_adeleautogroup_member` | Person × Ziel: `status` managed/foreign/excluded/ended, `phase`, `gmid` (id der vom Tool selbst angelegten `groups_members`-Zeile, sonst 0; seit 2026120101) |
| `tool_adeleautogroup_source` | Die Einschreibungs-IDs (ADELE-ue, ggf. Host-ue), die die Phase tragen; `legacy` = 1 für Quellen aus der Zeit vor 2026120101 (E1) |
| `tool_adeleautogroup_struct` | Routen Kurs ↔ LP ↔ Host für Events |
| `tool_adeleautogroup_run` | Laufprotokoll (nur Zahlen, auch `errors`), die letzten N je Kurs |
| `tool_adeleautogroup_hold` | Nach einer Privacy-Löschung: Kurs, Person, Zeitpunkt und `ueids` – die ADELE-Einschreibungen, für die der Hold gilt. Er endet, sobald keine davon mehr existiert, spätestens nach `holdmaxdays` (Standard 365); eine danach neu entstandene Einschreibung ist eine neue Lage (E2, seit 2026120101) |

## 4. Zustandsmaschine (D03, D04, D05)

Quelle = Paar (ADELE-Einschreibung im Kurs, ggf. unabhängige Host-Einschreibung). *Wirksam* =
Methode aktiv, Einschreibung aktiv, im Zeitfenster; beim Host zusätzlich Teilnehmerrolle aus eigenem
Recht. **Gespeichert werden nur Quellen, die beim Speichern wirksam sind** (Audit 01.12.2026, AG-03):
eine Phase beginnt nur mit wirksamen Quellen, und während sie läuft, kommen nur neu wirksame dazu. Eine
Phase läuft, solange mindestens eine gespeicherte Quelle noch **existiert** – eine Quelle, die erst
wirksam war und dann gesperrt wird oder abläuft, trägt weiter; nur die endgültige Ausschreibung
(Löschung der `user_enrolments`-Zeile) beendet sie. Eine Quelle, die nie wirksam war, trägt nie.

| Lage | Wirkung |
|---|---|
| Keine Phase, wirksame Quelle, nicht in der Gruppe | `groups_add_member(..., 'tool_adeleautogroup', memberid)`, Status *managed* |
| Keine Phase, wirksame Quelle, schon in der Gruppe (fremd) | Status *foreign*, keine Übernahme |
| Keine Phase, nur nie wirksame Quellen | nichts, kein Datensatz |
| Phase läuft, eigene Mitgliedschaft fehlt | *excluded* (manuelle Ausnahme) – kein Wiederhinzufügen |
| Phase läuft, Mitgliedschaft von Hand wieder da | *foreign* |
| Alle gespeicherten Quellen endgültig weg | *ended*; nur bei Remove an **und** eigener Mitgliedschaft `groups_remove_member` |
| Danach neue wirksame Quelle | neue Phase (`phase`+1) |
| Ausnahme zurückgesetzt (Kursseite, bestätigt) | *ended*, Quellen vergessen, Event `exception_reset` |
| Privacy-Löschung bei bestehender ADELE-Einschreibung | Datensätze weg, Eintrag in `hold`: keine Aufnahme, keine Übernahme, kein Entfernen |

**Eigentum** (`reconciler::owns()`, seit 2026120101 über die Identität der Core-Zeile, Re-Audit
P0-04): Die Mitgliedschaft ist die eigene nur, wenn ihre `groups_members.id` die beim Hinzufügen
gespeicherte `member.gmid` ist **und** Marker `component = tool_adeleautogroup`, `itemid` = id des
Datensatzes stimmen. Keine Zeitstempel mehr: gleiche Sekunde, wiederverwendete ids nach
Neuinstallation, Retention oder Privacy-Löschung ändern nichts, weil eine fremde oder neue Zeile eine
andere id hat. Nach dem Entfernen wird `gmid` 0. Das Upgrade übernimmt nur Bestandsmarker mit
Herkunftsnachweis (Marker passt **und** Zeile nicht älter als der Datensatz); alle anderen gelten als
fremd und werden nie entfernt (`legacy_test`, L01, U02).

Der Observer `group_member_removed` (intern registriert) setzt eine eigene oder bekannte fremde
Mitgliedschaft sofort auf *excluded*, wenn die Person noch eingeschrieben ist; entfernt Moodle die
Mitgliedschaften mit der letzten Einschreibung, ist das keine Ausnahme. Das Tool setzt *ended*
**vor** dem eigenen Entfernen, damit es sich nicht selbst als manuelle Änderung liest.

## 5. Ablauf eines Laufs

1. Revision und `enabled` prüfen (veraltete Aufträge verwerfen, T21/T22).
2. `assert_available()`; sonst Status *blocked*, kein Schreiben, erneuter Versuch über Task/Sweep (T15).
3. Kurs-Lock (Timeout 60 s, Einstellung `locktimeout`), Konfiguration unter dem Lock erneut lesen.
4. Struktur entdecken (inverse API `local_adele` #20: Pfade mit Knotenkurs Z, Host-Einbettungen aller
   Pfade in einer Abfrage), Routen nur bei Änderung schreiben, Regeln auflösen, Ziele gebatcht
   bereitstellen (Gruppen, Gruppierungen, Host-Namen je eine Abfrage).
5. Alles Nötige gebatcht laden (Snapshot), je Person **planen** (`decide()`, schreibt nichts).
6. Je Person mit Änderung **ausführen** (`execute()`), in einer eigenen Transaktion: Datensatz,
   Quellen und Gruppenänderung zusammen. Zuerst wird geprüft, ob der Plan noch gilt
   (`still_as_planned()`: kein Hold der Person, Datensatz mit `FOR UPDATE` unverändert); sonst
   geschieht für diese Person nichts, der nächste Lauf entscheidet neu. Unmittelbar vor dem Entfernen und vor dem Hinzufügen wird die
   `groups_members`-Zeile neu gelesen und gesperrt (`SELECT … FOR UPDATE`); ist sie nicht mehr die
   eigene bzw. inzwischen von Hand angelegt, unterbleibt der zerstörende Teil. Nach dem Hinzufügen
   wird geprüft, dass die Zeile mit eigenem Marker da ist (ihre id wird `gmid`), nach dem Entfernen,
   dass Moodle `true` meldet und die Zeile weg ist (sonst `removefailed`); Rückgabe `false` oder
   Ausnahme der Groups API → Rollback dieser Person, Zähler `errors`, Status *partial*, Folgeauftrag nach 60 s.
7. Höchstens `maxchanges` (Standard 1000) Gruppenänderungen je Lauf; der Rest folgt sofort als
   Folgeauftrag derselben Revision (`more`).
8. Laufprotokoll schreiben; Lesezugriffe der Groups API getrennt gezählt (`stats`).

Jede Konfigurationsänderung (Aktivierung, Deaktivierung, Rollen, Regeln, Reparatur, Reset) läuft
über `course_config::change()` bzw. `switch()`: Kurs-Lock und Revision+1. Ein laufender Abgleich
endet vor der Änderung; ein danach startender Auftrag der alten Revision wird verworfen; eine
Vorschau der alten Revision kann nicht mehr aktivieren (M07, `actions_test`).

Vor jedem Lauf (auch ohne lebende Ziele) und im Sweep enden abgelaufene Holds gebatcht
(`cleanup::expired_holds()`: eine Abfrage der Holds, eine Existenzprüfung aller ihrer Einschreibungen).

Ein Lauf ohne Änderungen schreibt genau einen Datensatz (das Protokoll) und ruft die Groups API
nicht auf; die Zahl der Lesezugriffe wächst nicht je Person, nur in Stufen der gebatchten Blöcke à
1000 (gemessen 2026120101, PostgreSQL/MariaDB: 36–39 bzw. 30–33 bei 25–500 Personen, 63 bzw. 57 bei
2.000, jeweils 3 überlappende Pfade/Hosts/Regeln; bei 1/10/100 Pfaden, Hosts und Regeln 29/56/326
bzw. 23/50/320 – linear in den Zielen, die Strukturerkennung konstant 7 bzw. 5; Zahlen im Nachweis).

## 6. Entscheidungen D01–D10 → Umsetzung

| D | Umsetzung |
|---|---|
| D01 Rollen Z/H getrennt | `course_config.targetrole/hostrole`; Struktur nur für eingeschaltete Rollen; Validierung lehnt Regeln einer ausgeschalteten Rolle ab |
| D02 Host-Prädikat | aktuelle unabhängige, wirksame Host-Einschreibung **und** Teilnehmerrolle aus eigenem Recht, zusammen mit wirksamer LP-Zieleinschreibung; keine künstliche Herkunft |
| D03 Entfernen nur bei endgültiger Ausschreibung | Phase hängt an Existenz der gespeicherten Einschreibungs-IDs |
| D04 Phasen und Ausnahmen | `member.status/phase`, Observer, Reset-Aktion |
| D05 Remove standardmäßig aus, eine Policy je Gruppe | Feld `removepolicy`, Validierung + Blockade bei Widerspruch |
| D06 Gruppen nie automatisch löschen | keine Löschfunktion; gelöschte Gruppe → *missing*, gelöschte Gruppierung → Ziel *grouping* (blockiert, sichtbar), Reparatur nur von Hand und nur bei *missing*/*conflict* |
| D07 Vorschau | `reconciler->run(apply=false)`; Aktivierung nur über die Bestätigung darunter, gebunden an die Revision der Vorschau und an mindestens eine aktivierte, gültige Regel |
| D08 nur Moodle 4.5 | `supported = [405, 405]`, CI nur 4.5 |
| D09 Nachrichten aus | `enablemessaging = 0` bei Anlage; Gruppenmodus/Sichtbarkeit unverändert |
| D10 Opt-in je Kurs | `enabled`; Observer/Sweep/CLI nur für aktivierte Kurse; Restore/Kopie inaktiv |

## 7. Sicherheit (AG-05)

- Alle Zustandsänderungen nur per POST (`data_submitted()`), mit sesskey und beiden Capabilities;
  Aktivierung, Deaktivierung, Regel löschen, Ausnahme zurücksetzen und Reparatur nur mit
  ausdrücklicher Bestätigung. Negativtests über HTTP: `tests/playwright/audit.spec.js`.
- Gruppennamen und Vorschau nennen einen Host-Kurs nur, wenn Kurs **und** Kategorie sichtbar sind;
  sonst `#<id>`. Seitenbeschriftungen richten sich nach dem Recht der betrachtenden Person.
  Bestandsinventar bereits vergebener Namen: `cli/audit_names.php` (nur lesend).
- Privacy: Löschen ohne Wiederbefüllung (Hold), Retention für beendete Phasen
  (`ledgerretention`, Standard 365 Tage). Die Löschung läuft unter dem Kurs-Lock und in einer
  Transaktion; ein Lauf, der schon geplant hat, prüft den Hold in der Transaktion der Person erneut
  (Szenario P01 mit zwei Prozessen, `race_test::test_privacy_deletion_during_run`).

## 8. Bekannte Grenzen (offen ausgewiesen)

- **Altphasen (E1):** Quellen, die vor 2026120101 gespeichert wurden, sind als Altquellen gekennzeichnet
  (`source.legacy`) und tragen ihre Phase weiter, auch wenn sie damals nie wirksam waren – die
  Wirksamkeit von damals ist nicht gespeichert und wird nicht erraten. Die Kursseite zeigt einen
  Hinweis mit der Aktion „Altquellen prüfen“ (bestätigt, unter Lock): Altquellen, die jetzt wirksam
  sind, werden gewöhnliche Quellen, die übrigen entfallen; Phasen ohne tragende Quelle enden mit dem
  nächsten Lauf nach der Remove-Policy. Keine automatische Bereinigung. Gilt nur für das Upgrade
  von Ständen vor 2026120101 (U02).
- Der Hold nach einer Privacy-Löschung ist selbst ein personenbezogener Datensatz (Kurs, Person,
  Zeitpunkt, Einschreibungs-IDs); er wird exportiert und endet wie in Abschnitt 3 beschrieben (E2).
  Die datenschutzrechtliche Freigabe des Zwecks liegt bei den Verantwortlichen der Einrichtung;
  dieses Dokument behauptet keine DSGVO-Konformität.
- Nach Ablauf der Retention gelöschte *ended*-Datensätze: ein noch vorhandener Marker gilt danach als
  fremd (nie mehr vom Tool entfernt).
- Der Observer schreibt *excluded* ohne Kurs-Lock; die Reihenfolge (erst *ended*, dann eigenes
  Entfernen) und die Zeilensperre im Lauf verhindern, dass er eine eigene Entfernung als Ausnahme liest.
- Backup/Restore der Konfiguration ist in v1 bewusst nicht enthalten (Pflichtenheft 8); Restore und
  Kurskopie sind inaktiv und tragen keinen Marker (L01).
- **Lernpfadnamen in Gruppennamen (E3, entschieden 01.12.2026: „wie bisher, immer Name“):**
  Automatisch angelegte Gruppen tragen den Namen des Lernpfads, unabhängig von dessen Sichtbarkeit
  im Zielkurs. Das ist eine bewusste fachliche Entscheidung entgegen der konservativen Empfehlung
  des Re-Audits; nur Host-Kurse (verborgener Kurs oder verborgene Kategorie) werden maskiert.
  Wer Lernpfadnamen als vertraulich behandelt, darf keine automatischen Gruppen pro Lernpfad
  verwenden oder benennt sie nach der Anlage um (Umbenennungen bleiben erhalten, D04).

## 9. Fachliche Entscheidungen zum Re-Audit 2026120100

| ID | Entscheidung (01.12.2026) | Umsetzung |
|---|---|---|
| E1 | Altphasen erhalten und kennzeichnen; ausdrückliche, berechtigte Prüfung; keine automatische Löschung | `source.legacy`, Hinweis und Aktion `reviewlegacy` auf der Kursseite, `reconciler::review_legacy()`; Tests `legacy_test`, U02A/U02B |
| E2 | Privacy-Hold freigegeben: zweckgebunden, begrenzt, endet mit dem Phasenende bzw. der Userlöschung | `hold.ueids`, `holdmaxdays`, `cleanup::expired_holds()`, Löschung unter Kurs-Lock; Tests `provider_test::test_hold_identity_and_end`, `race_test::test_privacy_deletion_during_run`, P01 |
| E3 | Lernpfadnamen bleiben in Gruppennamen (wie bisher) | unverändert; dokumentiert in Abschnitt 8 und im README |
| E4 | Eine im Regelformular ausdrücklich benannte neue Gruppierung ist eine manuelle Aktion, keine Aktivierung | unverändert (Gruppierung entsteht mit der Regel, Gruppen erst nach dem Opt-in, D10); Behat „With a learning path and a valid rule…“ |
