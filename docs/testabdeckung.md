# Testabdeckung T01–T25

Stand 28.11.2026, Version 2026112800. „PHPUnit“ läuft auf PostgreSQL 16 und MariaDB 10.11
(Moodle 4.5.16+, PHP 8.3), „Behat“ ohne JavaScript, „Playwright“ mit Chromium gegen eine laufende
Seite. Die Fixtures bauen die ADELE-Welt mit ADELEs eigenem Code: Lernpfad, mod_adele-Einbettung,
eigene Host-Einschreibung, Userpfad, `enrol_adele\local\reconciler::reconcile_user()` erzeugt die
Zieleinschreibung.

| T | Inhalt (kurz) | Nachweis | Stand |
|---|---|---|---|
| T01 | Strukturerkennung ohne Einschreibungen, Duplikate | `structure_test::test_discovery` | grün |
| T02 | LP / H / LP∧H, mehrere Regeln, kein Kreuzprodukt | `structure_test::test_rule_logic`, `test_validation`, `reconciler_test::test_predicates_and_qualification`, Playwright „rule through the form“ | grün |
| T03 | Nur ADELE-Host-Grant / nur Lehrend / nur manuell | `reconciler_test::test_predicates_and_qualification`, `test_adele_host_grant_is_no_host_source`, `lifecycle_test::test_adapter_agrees_with_local_adele` (2 Einstellungen) | grün |
| T04 | Host-Einschreibung ändert sich, Zieleinschreibung nicht | `reconciler_test::test_host_unenrolment_ends_the_pair_only` | grün |
| T05 | Auto-Modi, Filter, Vorschau, Namenskonflikt, keine Duplikate | `automodes_test::test_preview_then_create_per_path`, `test_per_host_and_pair_with_filters`, `test_name_conflict_and_repair` | grün |
| T06 | Umbenennen in der Standard-UI | `automodes_test::test_rename_and_grouping_are_kept`, Playwright „a rename … is kept“ | grün |
| T07 | Gruppierung neu/vorhanden, danach geändert | `automodes_test::test_rename_and_grouping_are_kept` | grün |
| T08 | Zwei Quellen, eine fällt weg | `reconciler_test::test_two_sources_last_one_decides` | grün |
| T09 | Sperre, Ablauf, Deaktivierung, endgültige Ausschreibung, Remove an/aus | `reconciler_test::test_lifecycle_of_target_enrolment` (an/aus), `observer_test::test_group_events` | grün |
| T10 | Entfernen und Verschieben in der Standard-UI | `reconciler_test::test_manual_move_is_respected`, Playwright „a removal and move …“ | grün |
| T11 | Vorhandene/wieder hinzugefügte fremde Mitgliedschaft | `reconciler_test::test_foreign_membership_is_left_alone` | grün |
| T12 | Ausnahme über Phasen, neue Quelle, Neueinschreibung, Reset | `reconciler_test::test_manual_move_is_respected`, `test_new_phase_after_final_unenrolment`, `actions_test::test_reset_exception` | grün |
| T13 | Doppelte Events/Tasks, Wiederholung, Sperre | `safety_test::test_missed_event_and_duplicates`, `test_own_events_are_not_manual`; Sperrkonkurrenz mit zwei Prozessen: Nachweis `lokal/lock_check.txt` | grün (Sperre außerhalb PHPUnit) |
| T14 | Gruppe/Regel gelöscht/deaktiviert | `automodes_test::test_deleted_group_and_rule`, `observer_test::test_group_events` | grün |
| T15 | ADELE aus, verpasstes Event | `safety_test::test_adele_disabled_blocks_without_mutation`, `test_missed_event_and_duplicates` | grün |
| T16 | Fremde IDs, fehlende Capability/sesskey | `actions_test::test_capabilities`, `test_foreign_ids_are_refused`, `structure_test::test_rule_belongs_to_its_course`, Behat (Navigation nur mit Recht); sesskey: `require_sesskey()` in `action.php`, `single_button`/`confirm` senden ihn | grün |
| T17 | Installation/Deinstallation, Privacy, Kurs-/Nutzerlöschung, Restore | `privacy/provider_test`, `lifecycle_test::test_user_and_course_deletion`, `test_restore_is_inactive`; Deinstallation: Nachweis `lokal/uninstall_check.txt` | grün |
| T18 | 25–2.000 Personen, no-op | `performance_test` (25/100/500 immer; 2.000 mit `ADELEAUTOGROUP_PERF_FULL=1`), Zahlen im Nachweis | grün |
| T19 | DE/EN, Tastatur, Labels, axe | Playwright `accessibility.spec.js` (4 Seiten axe, Labels/Fokus), Sprachdateien vollständig (Prüfskript im Nachweis) | grün |
| T20 | ADELE-Familie mit installiertem Tool unverändert | PHPUnit der drei ADELE-Plugins auf beiden DBs mit installiertem Tool (Nachweis `phpunit/`) | siehe Nachweis |
| T21 | Nur der aktivierte Kurs ändert sich | `safety_test::test_only_activated_course_changes`, `observer_test::test_routing`, Behat „activated from the preview“, Playwright | grün |
| T22 | Deaktivierung bei wartendem Auftrag, veraltete Revision | `safety_test::test_stale_revision_and_deactivation` | grün |
| T23 | Host-Rolle | `hostrole_test` (2 Tests) | grün |
| T24 | Mehrere Quellen, Delete/Re-add, parallele manuelle Einschreibung | `reconciler_test::test_two_sources_last_one_decides`, `test_new_phase_after_final_unenrolment`, `test_lifecycle_of_target_enrolment` | grün |
| T25 | Standardwerte, Nachrichten aus, Restore inaktiv, keine 5.x-Freigabe | `automodes_test::test_preview_then_create_per_path`, `lifecycle_test::test_restore_is_inactive`; `version.php` `supported = [405, 405]` | grün |

## Gegenproben

Vier absichtlich falsche Varianten des Abgleichs wurden gegen die Suite laufen gelassen
(`nachweise/werkzeug/mutate.py`); jede macht die Suite rot:

| Variante | rot in |
|---|---|
| M1 naive Wiederbefüllung entfernter Personen | `test_manual_move_is_respected`, `test_stale_revision_and_deactivation` |
| M2 Entfernen auch fremder Mitgliedschaften | `test_foreign_membership_is_left_alone` |
| M3 Entfernen schon bei Sperre | `test_lifecycle_of_target_enrolment` (Remove an), `test_host_unenrolment_ends_the_pair_only`, `test_manual_move_is_respected` |
| M4 Opt-in ignoriert | `test_routing`, `test_only_activated_course_changes`, `test_stale_revision_and_deactivation` |

## Nicht automatisiert

- Behat mit JavaScript: lokal kein Selenium/Chromedriver; die Features laufen ohne JavaScript,
  die CI führt sie mit dem Chrome-Profil aus.
- Vorschau „p95 < 3 s bei 10 parallelen Anfragen“: serverseitig mit 10 parallelen CLI-Prozessen
  gemessen, nicht über HTTP.
