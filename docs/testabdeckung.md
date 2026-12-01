# Testabdeckung T01–T25

Stand 01.12.2026, Version 2026120101. Maschinenlesbar in `tests/stories.json`; `tools/story_coverage.py`
prüft in der CI, dass jede Story Nachweise hat und jeder genannte Test existiert.

Ebenen: **PHPUnit** (84 Tests, PostgreSQL 16 und MariaDB 10.11, Moodle 4.5.16+, PHP 8.3);
**Integration** (`tests/integration/`, echte Seite, Läufe über Moodles Task-CLI in eigenen Prozessen,
Snapshots mit den Werkzeugen des Auditors, beide Datenbanken; M01–M08, L01, P01, G01, X01, U01, U02);
**Playwright** (19 Tests, Chromium, gegen eine laufende Seite; in der CI auf beiden Datenbanken);
**Behat** (4 Szenarien). Die Fixtures bauen die
ADELE-Welt mit ADELEs eigenem Code (Lernpfad, mod_adele-Einbettung, eigene Host-Einschreibung,
Userpfad, `enrol_adele\local\reconciler::reconcile_user()`).

| T | Inhalt (kurz) | Nachweise |
|---|---|---|
| T01 | Strukturerkennung ohne Einschreibungen, Duplikate | `structure_test::test_discovery` |
| T02 | LP / H / LP∧H, mehrere Regeln, kein Kreuzprodukt | `structure_test::test_rule_logic`, `structure_test::test_validation`, `reconciler_test::test_predicates_and_qualification`, Playwright `autogroup.spec.js` „rule through the form…“ |
| T03 | Nur ADELE-Host-Grant / nur Lehrend / nur manuell | `reconciler_test::test_predicates_and_qualification`, `reconciler_test::test_adele_host_grant_is_no_host_source`, `sources_test::test_never_effective_host_enrolment_and_missing_role`, `lifecycle_test::test_adapter_agrees_with_local_adele` |
| T04 | Host-Einschreibung ändert sich, Zieleinschreibung nicht | `reconciler_test::test_host_unenrolment_ends_the_pair_only`, `sources_test::test_host_source_effective_then_suspended` |
| T05 | Auto-Modi, Filter, Vorschau, Namenskonflikt, keine Duplikate | `automodes_test::test_preview_then_create_per_path`, `automodes_test::test_per_host_and_pair_with_filters`, `automodes_test::test_name_conflict_and_repair`, Playwright `audit.spec.js` „activation from the current preview with the keyboard…“ |
| T06 | Umbenennen in der Standard-UI | `automodes_test::test_rename_and_grouping_are_kept`, Playwright `autogroup.spec.js` „a rename in Moodle…“, Integration M04 |
| T07 | Gruppierung neu/vorhanden, danach geändert | `automodes_test::test_rename_and_grouping_are_kept`, `config_test::test_grouping_new_renamed_deleted`, Playwright `audit.spec.js` „a deleted grouping is shown and blocks…“, Integration M04, `config_test::test_repair_refused_while_grouping_missing` |
| T08 | Zwei Quellen, eine fällt weg | `reconciler_test::test_two_sources_last_one_decides`, `sources_test::test_non_qualifying_second_source_is_not_stored`, Integration M02 |
| T09 | Sperre, Ablauf, Deaktivierung, endgültige Ausschreibung, Remove an/aus | `reconciler_test::test_lifecycle_of_target_enrolment`, `sources_test::test_effective_then_suspended_source`, `sources_test::test_never_effective_target_enrolment`, `observer_test::test_group_events`, Integration M02, Integration M03, `legacy_test::test_legacy_source_keeps_phase_until_review`, Integration U02A, Integration U02B |
| T10 | Entfernen und Verschieben in der Standard-UI | `reconciler_test::test_manual_move_is_respected`, Playwright `autogroup.spec.js` „a removal and move…“, Integration M03 |
| T11 | Vorhandene/wieder hinzugefügte fremde Mitgliedschaft | `reconciler_test::test_foreign_membership_is_left_alone`, `race_test::test_manual_add_between_snapshot_and_add`, Integration M03, `race_test::test_marker_of_earlier_installation`, `legacy_test::test_migration_of_ownership_and_review_keeps_qualifying` |
| T12 | Ausnahme über Phasen, neue Quelle, Neueinschreibung, Reset | `reconciler_test::test_new_phase_after_final_unenrolment`, `sources_test::test_effective_then_suspended_source`, `actions_test::test_reset_exception`, Integration M01 |
| T13 | Doppelte Events/Tasks, Wiederholung, Sperre | `race_test::test_readd_between_snapshot_and_removal`, `race_test::test_failure_rolls_back_and_is_retried`, `race_test::test_groups_api_false_is_an_error`, `race_test::test_groups_api_exception_is_an_error`, `race_test::test_duplicate_task`, `race_test::test_override_during_run`, `safety_test::test_missed_event_and_duplicates`, Integration M07, `race_test::test_privacy_deletion_during_run`, Integration P01, `race_test::test_removal_that_does_not_take_is_an_error` |
| T14 | Gruppe/Regel gelöscht/deaktiviert | `automodes_test::test_deleted_group_and_rule`, `config_test::test_grouping_new_renamed_deleted`, `config_test::test_repair_only_when_needed`, Integration M04, `config_test::test_repair_of_existing_group_rule`, `config_test::test_repair_refused_while_grouping_missing`, Playwright `repair.spec.js` „the group is deleted in Moodle, linked to a replacement…“, Integration G01 |
| T15 | ADELE aus, verpasstes Event | `safety_test::test_adele_disabled_blocks_without_mutation`, `safety_test::test_missed_event_and_duplicates`, `race_test::test_portioned_run` |
| T16 | Fremde IDs, fehlende Capability/sesskey | `actions_test::test_capabilities`, `actions_test::test_foreign_ids_are_refused`, `actions_test::test_activation_needs_confirmation`, `structure_test::test_rule_belongs_to_its_course`, Playwright `audit.spec.js` „HTTP: GET, missing or wrong sesskey…“, Playwright `audit.spec.js` „a preview made before a change cannot activate…“, Behat „Only who may manage the course…“ |
| T17 | Installation/Deinstallation, Privacy, Kurs-/Nutzerlöschung, Restore | `provider_test::test_deletion_holds_the_automation`, `provider_test::test_deletion_without_adele_enrolment`, `lifecycle_test::test_restore_is_inactive`, `race_test::test_reinstall_with_markers_left`, `race_test::test_marker_of_earlier_installation`, `security_test::test_ledger_retention`, Integration M06, Integration L01, Integration U01A, Integration U01B, `provider_test::test_hold_identity_and_end`, `race_test::test_privacy_deletion_during_run`, Integration P01, Integration U02A, Integration U02B |
| T18 | 25–2.000 Personen, no-op | `performance_test::test_noop_run_budget`, `performance_test::test_structure_scale`, Playwright `audit.spec.js` „the preview answers 10 parallel requests…“, Integration M08, CI `integration.yml` Job `t20`, Integration X01 |
| T19 | DE/EN, Tastatur, Labels, axe | Playwright `accessibility.spec.js` „axe: site overview…“, Playwright `accessibility.spec.js` „keyboard: the rule form can be filled…“, Playwright `audit.spec.js` „German and English…“, Playwright `audit.spec.js` „keyboard: an invalid rule shows its error at the field…“ |
| T20 | ADELE-Familie mit installiertem Tool unverändert | CI `integration.yml` Job `t20` |
| T21 | Nur der aktivierte Kurs ändert sich | `safety_test::test_only_activated_course_changes`, `observer_test::test_routing`, `config_test::test_routing_of_a_new_path`, Behat „activated from the preview…“, Integration M01, Behat „Without a rule the preview offers no activation…“ |
| T22 | Deaktivierung bei wartendem Auftrag, veraltete Revision | `safety_test::test_stale_revision_and_deactivation`, `config_test::test_rule_changes_raise_the_revision`, `actions_test::test_confirmation_and_revision`, Integration M01, Integration M07, Playwright `repair.spec.js` „after the repair the course is deactivated and activated again…“, Integration G01 |
| T23 | Host-Rolle | `hostrole_test::test_host_role_sources`, `hostrole_test::test_host_role_existing_group` |
| T24 | Mehrere Quellen, Delete/Re-add, parallele manuelle Einschreibung | `reconciler_test::test_two_sources_last_one_decides`, `sources_test::test_delete_and_readd_with_parallel_manual_enrolment`, `reconciler_test::test_new_phase_after_final_unenrolment`, Integration M02 |
| T25 | Standardwerte, Nachrichten aus, Restore inaktiv, keine 5.x-Freigabe | `automodes_test::test_preview_then_create_per_path`, `lifecycle_test::test_restore_is_inactive`, `security_test::test_hidden_host_name_is_not_disclosed`, Integration L01, Integration M05 |

## Audit-Nachweise M01–M09 als CI

| Nachweis | Automatisiert in |
|---|---|
| M01 D10/T21/T22 | `integration.yml` → Szenario M01 |
| M02 Quellen | M02, `sources_test` |
| M03 Verschieben G1→G2 | M03 |
| M04 Gruppierung/Gruppe | M04, `config_test::test_grouping_new_renamed_deleted`, Playwright „a deleted grouping…“ |
| M05 verborgener Host | M05, `security_test`, Playwright „the hidden host…“ (DOM) |
| M06 Privacy | M06, `provider_test` |
| M07 Race mit Barriere | M07 (zwei Prozesse, Dateibarriere an der Testnaht), `race_test` (in einem Prozess) |
| M08 no-op | M08, `performance_test` |
| M09 Paketvergleich | `release.yml` (Archiv aus Git, SHA-256, `AG_release_compare.sh`) |

## Re-Audit 2026120100, Abschnitt 6 – manuelle Nachweise als CI

| Nachweis | Automatisiert in |
|---|---|
| U02 Altphasen nach Upgrade (E1) | `integration.yml` Job `upgrade` → U02A/U02B (Vorbuild 2026112800), `legacy_test` |
| Ownership-/Privacy-Race | P01 (zwei Prozesse, Barriere), M07, `race_test::test_privacy_deletion_during_run`, `race_test::test_removal_that_does_not_take_is_an_error` |
| g:-Reparatur | G01, `config_test::test_repair_of_existing_group_rule`, Playwright `repair.spec.js` |
| Abfrageplan inverse API | X01 (EXPLAIN ANALYZE / ANALYZE FORMAT=JSON, 200 und 2000 fremde Pfade) |
| Finaler Archivvergleich | `release.yml` (M09) |
| Bestandsnamen (`cli/audit_names.php`) | nur bei produktiv installiertem Vorbuild nötig; bei Neuinstallation nicht anwendbar |

## Gegenproben

28 absichtlich falsche Varianten (Nachweis `mutationen/`); jede macht die genannten Tests rot:

| Variante | Fehler, den sie wieder einführt | rot in |
|---|---|---|
| M1 | Wiederbefüllung nach manueller Entfernung | `reconciler_test`, `sources_test`, `race_test` |
| M2 | Entfernen fremder Mitgliedschaften | `reconciler_test`, `race_test` |
| M3 | Phasenende schon bei Sperre | `reconciler_test`, `sources_test` |
| M4 | Opt-in und Revision ignoriert | `safety_test`, `config_test` |
| S1 | nie wirksame Quellen gespeichert | `sources_test`; Integration M02 |
| R1 | keine frische Prüfung vor dem Entfernen | `race_test`; Integration M07 |
| R2 | keine frische Prüfung vor dem Hinzufügen | `race_test` |
| R3 | Eigentum ohne gespeicherte Identität (`gmid`) | `race_test`, `legacy_test` |
| R4 | kein Rollback | `race_test` |
| R5 | keine Portionierung | `race_test` |
| A1 | Aktivierung ohne Revision der Vorschau | `actions_test` |
| A2 | keine Bestätigung | `actions_test` |
| A3 | Reparatur intakter Ziele | `config_test` |
| V1 | Name verborgener Hosts im Gruppennamen | `security_test` |
| P1 | kein Hold nach Privacy-Löschung | `provider_test` |
| P2 | Hold im Lauf ignoriert | `provider_test` |
| O2 | keine Prüfung des Plans in der Transaktion der Person | `race_test` |
| O3 | Entfernen ungeprüft | `race_test` |
| L1 | Altquellen-Prüfung behält alles | `legacy_test` |
| L2 | Migration übernimmt Marker ohne Herkunftsnachweis | `legacy_test` |
| H1 | Hold endet nie | `provider_test` |
| H2 | Hold ohne Einschreibungsidentität | `provider_test` |
| G1 | Verknüpfen ohne Mitziehen der Regel | `config_test` |
| G2 | Neuanlage ohne Gruppierung der Regel | `config_test` |
| G3 | Reparaturseite wie vor 2026120101 | Playwright `repair.spec.js` |
| I1 | local_adele pflegt den Knotenindex nicht | local `issue20_inverse_node_course_api_test` |
| I2 | Indextreffer nicht gegen das JSON geprüft | local `issue20_inverse_node_course_api_test` |
| I3 | kein Vertrag für gelöschte Kurse | local `issue20_inverse_node_course_api_test` |

## Nicht automatisiert / offen

- Behat mit JavaScript läuft nur in der CI (lokal kein Chromedriver); die Szenarien des Tools brauchen
  kein JavaScript und liefen lokal (PostgreSQL).
- Browser lokal nur auf PostgreSQL; MariaDB im Browser erst in der CI (`playwright.yml`, Matrix).
- GitHub-Läufe (CI, Browser, Integration, Release-Gate) entstehen erst nach dem Push der vier Stände
  2026120101; `.github/adele-pins.env` ist bis dahin leer (`.github/scripts/set-pins.sh` füllt es).
