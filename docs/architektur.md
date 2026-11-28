# Architektur – tool_adeleautogroup

Stand 28.11.2026, Version 2026112800 (0.1.0-dev, ALPHA). Grundlage: Lastenheft und Pflichtenheft
v1.1 (in diesem Ordner), Entscheidungen D01–D10.

## 1. Grenzen

- Optionales Admin-Tool. Keine ADELE-Komponente hängt davon ab (T20); das Tool hängt von
  `local_adele`, `mod_adele`, `enrol_adele` ≥ 2026112800 ab.
- **Schreibt nur in eigene Tabellen.** Gruppen, Gruppierungen und Mitgliedschaften ändert es
  ausschließlich über die Groups API von Moodle (`groups_create_group`, `groups_create_grouping`,
  `groups_assign_grouping`, `groups_add_member`, `groups_remove_member`). Keine Einschreibungen,
  Rollen, Kursrestriktionen; keine Core-Tabelle direkt.
- Liest ADELE nur über die öffentlichen Klassen der Familie, gekapselt in einer Lesefassade
  (`local\adele_adapter`). Einzige Ausnahme: Für die inverse Strukturfrage „In welchen Lernpfaden
  ist Kurs Z ein Knoten?“ gibt es in `local_adele` keine öffentliche API. Der Adapter liest dafür
  `local_adele_learning_paths` lesend und wertet jeden Pfad mit `mod_adele`s
  `host_policy::get_node_courseids($lp, '3')` aus – also mit ADELEs eigener Knotenlogik, nicht mit
  einer zweiten. Issue-Entwurf: `issues/local_adele-issue-inverse-node-course-api.md`.

## 2. Bausteine

| Klasse | Aufgabe |
|---|---|
| `local\adele_adapter` | Lesefassade: Verfügbarkeit/Version (`assert_available`), Struktur Z→LP→H, ADELE-Einschreibungen je Art (KIND_TARGET/KIND_HOST, nie KIND_TEACHER), unabhängige Host-Einschreibungen mit `enrol_state::effective_enrolment_sql()`, Teilnehmende nach `enrol_state::participant_roleids()` ohne enrol_adele-Rollen, Existenz von Einschreibungen. Alles gebatcht (Blöcke à 1000). |
| `local\course_config` | Kurs-Opt-in (D10): Rollen Ziel/Host, `enabled`, `revision`. An/Aus unter Kurs-Lock, Revision +1, Events. |
| `local\structure` | Entdeckte Struktur eines Kurses für die eingeschalteten Rollen; schreibt Routen (`_struct`) für die Event-Zuordnung, nur bei Änderung. |
| `local\rules` | Regeln: Validierung gegen Struktur und Kurs (Gruppe/Gruppierung des Kurses, Pfad/Host/Paar vorhanden, Rolle eingeschaltet, eine Remove-Policy je Gruppe), Speichern, An/Aus, Löschen (Gruppen bleiben). |
| `local\resolver` | Regeln → Ziele (mapkey) mit Quellpaaren `[Rolle, LP, Host]`. Mehrere Regeln je Gruppe = ODER; LP und Host innerhalb einer Regel = dasselbe Paar (kein Kreuzprodukt). |
| `local\targets` | Zielgruppen: stabile Zuordnung mapkey → Gruppe; Anlage einmalig; Namenskonflikt = blockiert; gelöschte Gruppe = „fehlt“; Reparatur nur durch Verknüpfen oder Neuanlage auf Anweisung. |
| `local\reconciler` | Abgleich bzw. Vorschau (derselbe Code, `apply=false` schreibt nichts). Zustandsmaschine je Person und Ziel. |
| `local\actions` | Zustandsändernde Aktionen der Kursseite mit erneuter Capability-Prüfung. |
| `observer`, `task\reconcile_course`, `task\sweep` | Ereignisse → Ad-hoc-Task je aktivem Kurs; Sweep als Sicherheitsnetz. |
| `local\cleanup`, `privacy\provider` | Aufräumen eigener Daten (Kurs/Person gelöscht), Datenschutz. |

## 3. Datenmodell (eigene Tabellen)

| Tabelle | Inhalt |
|---|---|
| `tool_adeleautogroup_course` | Opt-in je Kurs: `enabled`, `targetrole`, `hostrole`, `revision` |
| `tool_adeleautogroup_rule` / `_filter` | Regeln und ihre Filter (Pfade, Hosts) |
| `tool_adeleautogroup_target` | mapkey → Gruppe; `status` ok/missing/conflict; `origin` created/linked |
| `tool_adeleautogroup_member` | Person × Ziel: `status` managed/foreign/excluded/ended, `phase` |
| `tool_adeleautogroup_source` | Die Einschreibungs-IDs (ADELE-ue, ggf. Host-ue), die die Phase tragen |
| `tool_adeleautogroup_struct` | Routen Kurs ↔ LP ↔ Host für Events |
| `tool_adeleautogroup_run` | Laufprotokoll (nur Zahlen), die letzten N je Kurs |

## 4. Zustandsmaschine (D03, D04, D05)

Quelle = Paar (ADELE-Einschreibung im Kurs, ggf. unabhängige Host-Einschreibung). *Wirksam* =
Methode aktiv, Einschreibung aktiv, im Zeitfenster; beim Host zusätzlich Teilnehmerrolle aus eigenem
Recht. Eine **Phase** läuft, solange mindestens eine gespeicherte Quelle noch **existiert** –
Sperre und Ablauf beenden sie nicht, nur die endgültige Ausschreibung (Löschung der
`user_enrolments`-Zeile).

| Lage | Wirkung |
|---|---|
| Keine Phase, wirksame Quelle, nicht in der Gruppe | `groups_add_member(..., 'tool_adeleautogroup', memberid)`, Status *managed* |
| Keine Phase, wirksame Quelle, schon in der Gruppe (fremd) | Status *foreign*, keine Übernahme |
| Phase läuft, eigene Mitgliedschaft fehlt | *excluded* (manuelle Ausnahme) – kein Wiederhinzufügen |
| Phase läuft, Mitgliedschaft von Hand wieder da | *foreign* |
| Alle Quellen endgültig weg | *ended*; nur bei Remove an **und** eigener Mitgliedschaft `groups_remove_member` |
| Danach neue wirksame Quelle | neue Phase (`phase`+1) |
| Ausnahme zurückgesetzt (Kursseite) | *ended*, Quellen vergessen, Event `exception_reset` |

Der Observer `group_member_removed` (intern registriert) setzt eine eigene oder bekannte fremde
Mitgliedschaft sofort auf *excluded*, wenn die Person noch eingeschrieben ist; entfernt Moodle die
Mitgliedschaften mit der letzten Einschreibung, ist das keine Ausnahme. Das Tool setzt *ended*
**vor** dem eigenen Entfernen, damit es sich nicht selbst als manuelle Änderung liest.

## 5. Ablauf eines Laufs

1. Revision und `enabled` prüfen (veraltete Aufträge verwerfen, T21/T22).
2. `assert_available()`; sonst Status *blocked*, kein Schreiben, erneuter Versuch über Task/Sweep (T15).
3. Kurs-Lock (Timeout 60 s, Einstellung `locktimeout`), Konfiguration unter dem Lock erneut lesen.
4. Struktur entdecken, Routen nur bei Änderung schreiben, Regeln auflösen, Ziele bereitstellen.
5. Alles Nötige gebatcht laden, je Person entscheiden, Laufprotokoll schreiben.

Ein Lauf ohne Änderungen schreibt genau einen Datensatz (das Protokoll); die Zahl der Lesezugriffe
wächst nur mit der Zahl der 1000er-Blöcke, nicht mit jeder Person (gemessen: 28–36 bei 25–500, 50 bei 2.000 Personen, siehe
`abnahme/nachweise-20261128.md`).

## 6. Entscheidungen D01–D10 → Umsetzung

| D | Umsetzung |
|---|---|
| D01 Rollen Z/H getrennt | `course_config.targetrole/hostrole`; Struktur nur für eingeschaltete Rollen; Validierung lehnt Regeln einer ausgeschalteten Rolle ab |
| D02 Host-Prädikat | aktuelle unabhängige, wirksame Host-Einschreibung **und** Teilnehmerrolle aus eigenem Recht, zusammen mit wirksamer LP-Zieleinschreibung; keine künstliche Herkunft |
| D03 Entfernen nur bei endgültiger Ausschreibung | Phase hängt an Existenz der gespeicherten Einschreibungs-IDs |
| D04 Phasen und Ausnahmen | `member.status/phase`, Observer, Reset-Aktion |
| D05 Remove standardmäßig aus, eine Policy je Gruppe | Feld `removepolicy`, Validierung + Blockade bei Widerspruch |
| D06 Gruppen nie automatisch löschen | keine Löschfunktion; gelöschte Gruppe → *missing*, Reparatur von Hand |
| D07 Vorschau | `reconciler->run(apply=false)`; Aktivierung nur über die Bestätigung darunter |
| D08 nur Moodle 4.5 | `supported = [405, 405]`, CI nur 4.5 |
| D09 Nachrichten aus | `enablemessaging = 0` bei Anlage; Gruppenmodus/Sichtbarkeit unverändert |
| D10 Opt-in je Kurs | `enabled`; Observer/Sweep/CLI nur für aktivierte Kurse; Restore/Kopie inaktiv |

## 7. Bekannte Grenzen (offen ausgewiesen)

- Inverse Struktur-API Z→LP fehlt in `local_adele` (s. o.); der Adapter liest dafür alle Pfade
  einmal je Lauf. Bei sehr vielen Lernpfaden linear in deren Zahl.
- Sperrkonkurrenz zweier Prozesse ist in PHPUnit nicht prüfbar (Locks eines Prozesses sind
  wiedereintrittsfähig); nachgewiesen mit zwei echten CLI-Prozessen (Nachweis).
- Backup/Restore der Konfiguration ist in v1 bewusst nicht enthalten (Pflichtenheft 8).
- Die Leistungszahl „Vorschau p95 < 3 s bei 10 parallelen Anfragen“ ist serverseitig mit 10
  parallelen CLI-Prozessen gemessen, nicht über HTTP.
