<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * German strings for tool_adeleautogroup.
 *
 * @package    tool_adeleautogroup
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activate'] = 'Aktivieren…';
$string['activate_confirm'] = 'Automatik für diesen Kurs jetzt aktivieren? Ab dann fügt das Werkzeug Gruppenmitgliedschaften hinzu und entfernt sie – nur wo eine Regel es vorsieht – so wie in dieser Vorschau. Gruppen werden nie gelöscht.';
$string['activate_invalidrule'] = 'Regel {$a} ist für den Kurs in seinem jetzigen Zustand nicht gültig. Bearbeiten oder deaktivieren Sie sie vor der Aktivierung.';
$string['activate_needsconfirm'] = 'Eine Aktivierung braucht die Bestätigung unter der Vorschau.';
$string['activate_norules'] = 'Die Automatik kann nur mit mindestens einer aktivierten Regel aktiviert werden.';
$string['activated'] = 'Die Automatik ist aktiv. Der erste Lauf ist eingeplant.';
$string['active'] = 'Aktiv';
$string['adapterunavailable'] = 'ADELE ist nicht in einer nutzbaren Version verfügbar ({$a}). Bis dahin wird nichts verändert.';
$string['addfailed'] = 'Die Gruppenmitgliedschaft konnte nicht angelegt werden.';
$string['addrule'] = 'Regel hinzufügen';
$string['adeleautogroup:manage'] = 'Automatische Gruppen eines Kurses konfigurieren';
$string['adeleautogroup:overview'] = 'Website-Übersicht der automatischen Gruppen sehen';
$string['adeleautogroup:view'] = 'Automatische Gruppen eines Kurses sehen';
$string['auditnames_none'] = 'Keine automatisch angelegte Gruppe trägt den Namen eines verborgenen Host-Kurses.';
$string['confirm_deactivate'] = 'Automatik für diesen Kurs deaktivieren? Bestehende Gruppen und Mitgliedschaften bleiben unverändert.';
$string['confirm_deleterule'] = 'Diese Regel löschen? Ihre Gruppen und Mitgliedschaften bleiben bestehen; die Automatik verwaltet sie nicht mehr.';
$string['confirm_resetexception'] = 'Diese manuelle Ausnahme zurücksetzen? Mit der nächsten qualifizierenden Einschreibung kann die Person wieder in die Gruppe aufgenommen werden.';
$string['confirm_reviewlegacy'] = 'Die Quellen unbekannter Herkunft jetzt prüfen? Eine Quelle, die jetzt qualifiziert, trägt normal weiter; eine, die nicht qualifiziert, entfällt, und eine Phase ohne Quelle endet mit dem nächsten Lauf (die Entfernen-Regel ihrer Regel gilt).';
$string['count_added'] = 'Hinzugefügt';
$string['count_blocked'] = 'Blockiert';
$string['count_created'] = 'Gruppen angelegt';
$string['count_errors'] = 'Fehler';
$string['count_excluded'] = 'Manuelle Ausnahmen';
$string['count_removed'] = 'Entfernt';
$string['count_skipped'] = 'Unverändert';
$string['coursepage'] = 'ADELE – Automatische Gruppen';
$string['coursepage_intro'] = 'Ordnet Teilnehmende von ADELE-Lernpfaden Gruppen dieses Kurses zu. Es geschieht nichts, bis die Automatik nach einer Vorschau aktiviert wird. Gruppen werden nie gelöscht; Mitgliedschaften werden nur entfernt, wo eine Regel es vorsieht, und erst, wenn die letzte tragende Einschreibung weg ist.';
$string['deactivate'] = 'Deaktivieren';
$string['deactivated'] = 'Die Automatik ist aus. Gruppen, Mitgliedschaften, Regeln und Ausnahmen bleiben erhalten.';
$string['editrule'] = 'Regel bearbeiten';
$string['error_group'] = 'Wählen Sie eine Gruppe dieses Kurses.';
$string['error_grouping'] = 'Wählen Sie eine Gruppierung dieses Kurses.';
$string['error_grouptaken'] = 'Diese Gruppe ist bereits Ziel einer anderen Regel-Dimension.';
$string['error_host'] = 'Dieser Kurs ist hier kein Host-Kurs eines Lernpfads.';
$string['error_hostinhostrole'] = 'In der Host-Rolle kann kein Host-Kurs gewählt werden.';
$string['error_mode'] = 'Dieser Modus ist für diese Rolle nicht verfügbar.';
$string['error_nopredicate'] = 'Wählen Sie einen Lernpfad oder einen Host-Kurs.';
$string['error_pair'] = 'Dieser Lernpfad ist nicht in diesen Host-Kurs eingebettet.';
$string['error_path'] = 'Dieser Lernpfad betrifft diesen Kurs in dieser Rolle nicht.';
$string['error_policyconflict'] = 'Eine andere Regel für dieselbe Gruppe ({$a}) sagt beim Entfernen etwas anderes. Regeln mit gemeinsamer Gruppe müssen übereinstimmen.';
$string['error_role'] = 'Diese Rolle ist für diesen Kurs nicht eingeschaltet.';
$string['event_course_activated'] = 'Automatische Gruppen aktiviert';
$string['event_course_deactivated'] = 'Automatische Gruppen deaktiviert';
$string['event_exception_reset'] = 'Manuelle Gruppen-Ausnahme zurückgesetzt';
$string['event_rule_created'] = 'Regel für automatische Gruppen angelegt';
$string['event_rule_deleted'] = 'Regel für automatische Gruppen gelöscht';
$string['event_rule_updated'] = 'Regel für automatische Gruppen geändert';
$string['exceptionreset'] = 'Die Ausnahme wurde zurückgesetzt.';
$string['exceptions'] = 'Manuelle Ausnahmen';
$string['exceptions_intro'] = 'Diese Personen wurden von Hand aus einer Gruppe genommen. Solange die tragende Einschreibung besteht, fügt das Werkzeug sie nicht wieder hinzu. Nach dem Zurücksetzen darf das Werkzeug die Person wieder hinzufügen.';
$string['filter_all'] = 'Alle';
$string['groupingmode_existing'] = 'Vorhandene Gruppierung';
$string['groupingmode_new'] = 'Neue Gruppierung';
$string['groupingmode_none'] = 'Keine Gruppierung';
$string['groupingname_per_host'] = 'ADELE – Host-Kurse';
$string['groupingname_per_path'] = 'ADELE – Lernpfade';
$string['groupingname_per_path_host'] = 'ADELE – Lernpfade je Host-Kurs';
$string['holdmaxdays'] = 'Privacy-Sperren höchstens (Tage)';
$string['holdmaxdays_desc'] = 'Nach einer Datenschutz-Löschung lässt die Automatik die Person im Kurs in Ruhe, solange die ADELE-Einschreibungen von damals bestehen, höchstens aber so lange. 0: ohne Grenze.';
$string['hostcourses'] = 'Host-Kurse';
$string['hostname_hidden'] = '#{$a}';
$string['hostrole_off'] = 'Host-Rolle ausschalten';
$string['hostrole_on'] = 'Host-Rolle einschalten';
$string['inactive'] = 'Inaktiv';
$string['invalidaction'] = 'Unbekannte Aktion.';
$string['label_hiddenhost'] = 'Verborgener Kurs (id: {$a})';
$string['label_host'] = '{$a->name} (id: {$a->id})';
$string['label_path'] = '{$a->name} (id: {$a->id})';
$string['label_target_group'] = 'Gewählte Gruppe';
$string['lastrun'] = 'Letzter Lauf';
$string['learningpath'] = 'Lernpfad';
$string['ledgerretention'] = 'Beendete Einträge aufbewahren (Tage)';
$string['ledgerretention_desc'] = 'Einträge beendeter Mitgliedschaften, die älter sind, löscht der Abgleichslauf samt ihren Quellen. 0 behält sie.';
$string['legacy_notice'] = '{$a} Mitgliedschaftsphase(n) werden von Quellen getragen, die vor Version 2026120101 gespeichert wurden. Ob diese Quellen je qualifiziert haben, ist nicht bekannt; sie bleiben, bis Sie sie prüfen.';
$string['legacyreviewed'] = 'Quellen geprüft: {$a->kept} behalten, {$a->dropped} entfernt. Ein Lauf wurde eingeplant.';
$string['locktimeout'] = 'Der Kurs wird gerade abgeglichen. Bitte versuchen Sie es gleich noch einmal.';
$string['maxchanges'] = 'Änderungen pro Lauf';
$string['maxchanges_desc'] = 'Ein Lauf hält nach so vielen Gruppenänderungen an und setzt in einer Folgeaufgabe fort.';
$string['members_excluded'] = 'Ausnahmen';
$string['members_foreign'] = 'Von Hand hinzugefügt';
$string['members_managed'] = 'Verwaltet';
$string['missinggroup'] = '(Gruppe gelöscht)';
$string['mode_existing'] = 'Vorhandene Gruppe';
$string['mode_per_host'] = 'Eine Gruppe je Host-Kurs';
$string['mode_per_path'] = 'Eine Gruppe je Lernpfad';
$string['mode_per_path_host'] = 'Eine Gruppe je Lernpfad und Host-Kurs';
$string['needsconfirm'] = 'Diese Aktion erfordert eine ausdrückliche Bestätigung.';
$string['norules'] = 'Noch keine Regeln.';
$string['nostructure'] = 'In den eingeschalteten Rollen betrifft kein Lernpfad diesen Kurs.';
$string['notactive'] = 'Die Automatik dieses Kurses ist nicht aktiv.';
$string['overview'] = 'ADELE-AutoGroup-Übersicht';
$string['overview_intro'] = 'Kurse mit einer Konfiguration für automatische Gruppen. Nur Anzahlen.';
$string['overview_none'] = 'Noch kein Kurs nutzt automatische Gruppen.';
$string['pattern_desc'] = 'Platzhalter: {lpname}, {lpid}, {coursename}, {courseid}. Wird nur beim Anlegen einer Gruppe verwendet; eine spätere Umbenennung bleibt erhalten.';
$string['pattern_host'] = 'Name einer Gruppe je Host-Kurs';
$string['pattern_host_default'] = 'Kurs {coursename} (id: {courseid})';
$string['pattern_path'] = 'Name einer Gruppe je Lernpfad';
$string['pattern_path_default'] = 'Lernpfad {lpname} (id: {lpid})';
$string['pattern_pathhost'] = 'Name einer Gruppe je Lernpfad und Host-Kurs';
$string['pattern_pathhost_default'] = 'Lernpfad {lpname} (id: {lpid}) – Kurs {coursename} (id: {courseid})';
$string['pluginname'] = 'ADELE AutoGroup';
$string['postonly'] = 'Diese Aktion kann nur über ein Formular (POST) ausgeführt werden.';
$string['preview'] = 'Vorschau';
$string['preview_intro'] = 'Was ein Lauf jetzt tun würde. Es wurde nichts verändert.';
$string['preview_nothing'] = 'Ein Lauf würde keine Mitgliedschaft ändern.';
$string['previewstale'] = 'Die Konfiguration hat sich seit der Vorschau geändert. Prüfen Sie die neue Vorschau und bestätigen Sie erneut.';
$string['previewstate_conflict'] = 'Blockiert: Gruppe mit diesem Namen existiert';
$string['previewstate_grouping'] = 'Blockiert: Gruppierung gelöscht';
$string['previewstate_missing'] = 'Blockiert: Gruppe fehlt';
$string['previewstate_new'] = 'Würde angelegt oder verknüpft';
$string['previewstate_ok'] = 'Vorhanden';
$string['previewstate_policy'] = 'Blockiert: Regeln widersprechen sich beim Entfernen';
$string['privacy:metadata:core_group'] = 'Das Werkzeug fügt Personen Gruppen hinzu und entfernt sie, gekennzeichnet als eigene Mitgliedschaften.';
$string['privacy:metadata:course'] = 'Die Konfiguration eines Kurses.';
$string['privacy:metadata:hold'] = 'Personen, deren Einträge gelöscht wurden, während sie eine ADELE-Einschreibung im Kurs behielten; die Automatik lässt ihre Gruppenmitgliedschaften dort unberührt.';
$string['privacy:metadata:hold:courseid'] = 'Der Kurs.';
$string['privacy:metadata:hold:timecreated'] = 'Wann die Einträge gelöscht wurden.';
$string['privacy:metadata:hold:ueids'] = 'Die ADELE-Einschreibungen der Person im Kurs, als die Sperre entstand; die Sperre endet, wenn keine davon mehr besteht.';
$string['privacy:metadata:hold:userid'] = 'Die Person.';
$string['privacy:metadata:member'] = 'Die Gruppenmitgliedschaften, die das Werkzeug für eine Person verwaltet, und manuelle Ausnahmen.';
$string['privacy:metadata:member:courseid'] = 'Der Kurs.';
$string['privacy:metadata:member:groupid'] = 'Die Gruppe.';
$string['privacy:metadata:member:phase'] = 'Wie oft die Mitgliedschaft neu begann.';
$string['privacy:metadata:member:status'] = 'Verwaltet, von Hand hinzugefügt, manuelle Ausnahme oder beendet.';
$string['privacy:metadata:member:timecreated'] = 'Wann der Eintrag angelegt wurde.';
$string['privacy:metadata:member:timemodified'] = 'Wann der Eintrag zuletzt geändert wurde.';
$string['privacy:metadata:member:userid'] = 'Die Person.';
$string['privacy:metadata:rule'] = 'Eine Regel eines Kurses.';
$string['privacy:metadata:source'] = 'Die Einschreibungen, die eine verwaltete Mitgliedschaft tragen.';
$string['privacy:metadata:source:hostid'] = 'Der Host-Kurs.';
$string['privacy:metadata:source:hostueid'] = 'Die Einschreibung im Host-Kurs.';
$string['privacy:metadata:source:lpid'] = 'Der Lernpfad.';
$string['privacy:metadata:source:memberid'] = 'Der Mitgliedschaftseintrag.';
$string['privacy:metadata:source:ueid'] = 'Die ADELE-Einschreibung.';
$string['privacy:metadata:timemodified'] = 'Wann zuletzt geändert.';
$string['privacy:metadata:usermodified'] = 'Wer zuletzt geändert hat.';
$string['queued'] = 'Ein Lauf ist eingeplant.';
$string['removefailed'] = 'Die Gruppenmitgliedschaft konnte nicht entfernt werden.';
$string['repair'] = 'Reparieren';
$string['repair_confirm'] = 'Bestätigung';
$string['repair_confirm_label'] = 'Ich möchte dieses Ziel reparieren. Die verknüpfte oder neue Gruppe tritt an die Stelle der fehlenden.';
$string['repair_groupingmissing'] = 'Die Gruppierung der Regel gibt es nicht mehr. Bearbeiten Sie zuerst die Regel (Gruppierung wählen oder keine), bevor Sie eine neue Gruppe anlegen.';
$string['repair_intro_conflict'] = 'Der Name der neuen Gruppe wird bereits von einer anderen Gruppe dieses Kurses verwendet. Verknüpfen Sie diese (oder eine andere) Gruppe oder legen Sie eine Gruppe mit anderem Namen an.';
$string['repair_intro_missing'] = 'Die Gruppe dieses Ziels wurde gelöscht. Verknüpfen Sie eine vorhandene Gruppe oder legen Sie eine neue an.';
$string['repair_intro_ok'] = 'Dieses Ziel ist in Ordnung.';
$string['repair_newgroupname'] = 'Neue Gruppe';
$string['repair_notneeded'] = 'Dieses Ziel muss nicht repariert werden.';
$string['repairmode'] = 'Reparieren durch';
$string['repairmode_create'] = 'Anlegen einer neuen Gruppe';
$string['repairmode_link'] = 'Verknüpfen einer vorhandenen Gruppe';
$string['resetexception'] = 'Ausnahme zurücksetzen';
$string['reviewlegacy'] = 'Quellen unbekannter Herkunft prüfen…';
$string['role'] = 'Rolle';
$string['role_host'] = 'Host-Kurs';
$string['role_target'] = 'Zielkurs';
$string['roles'] = 'Rollen dieses Kurses';
$string['rule_enabled'] = 'Aktiv';
$string['rule_enabled_label'] = 'Diese Regel anwenden';
$string['rule_group'] = 'Gruppe';
$string['rule_grouping'] = 'Gruppierung';
$string['rule_groupingmissing'] = 'Gruppierung gelöscht';
$string['rule_groupingmode'] = 'Gruppierung';
$string['rule_groupingmode_help'] = 'Neue Gruppen können einer Gruppierung zugeordnet werden: einer vorhandenen oder einer neuen, die beim Speichern der Regel angelegt wird.';
$string['rule_groupingname'] = 'Name der neuen Gruppierung';
$string['rule_hostfilter'] = 'Nur diese Host-Kurse';
$string['rule_hostid'] = 'Host-Kurs';
$string['rule_lpfilter'] = 'Nur diese Lernpfade';
$string['rule_lpfilter_help'] = 'Leer lassen für alle Lernpfade (und Host-Kurse) dieses Kurses.';
$string['rule_lpid'] = 'Lernpfad';
$string['rule_mode'] = 'Modus';
$string['rule_mode_help'] = 'Vorhandene Gruppe: alle, die die Bedingung erfüllen, kommen in eine gewählte Gruppe. Die anderen Modi legen je Lernpfad, je Host-Kurs oder je Paar eine Gruppe an.';
$string['rule_removepolicy'] = 'Entfernen';
$string['rule_removepolicy_help'] = 'Aus (Standard): Mitgliedschaften bleiben, wenn die Einschreibung endet. An: Das Werkzeug entfernt seine eigene Mitgliedschaft, wenn die letzte tragende Einschreibung gelöscht ist. Sperre oder Ablauf entfernen nie; von Hand hinzugefügte Mitgliedschaften werden nie entfernt.';
$string['rule_removepolicy_label'] = 'Mitgliedschaft nach endgültiger Ausschreibung entfernen';
$string['rule_role'] = 'Rolle';
$string['rule_role_help'] = 'Zielkurs: Personen, die ADELE eingeschrieben hat, weil dieser Kurs ein Knoten eines Lernpfads ist. Host-Kurs: Personen, die ADELE in diesen Kurs eingeschrieben hat, weil hier ein Lernpfad eingebettet ist.';
$string['rule_scope'] = 'Geltungsbereich';
$string['rules'] = 'Regeln';
$string['rulesaved'] = 'Die Regel wurde gespeichert.';
$string['run_origin'] = 'Ausgelöst durch';
$string['runnow'] = 'Jetzt abgleichen';
$string['runretention'] = 'Gespeicherte Läufe je Kurs';
$string['runretention_desc'] = 'Wie viele Läufe im Protokoll eines Kurses bleiben.';
$string['runs'] = 'Letzte Läufe';
$string['settings'] = 'Einstellungen';
$string['settings_names'] = 'Namen neuer Gruppen';
$string['settings_names_desc'] = 'Muster für die Namen der Gruppen, die das Werkzeug anlegt.';
$string['settings_operation'] = 'Betrieb';
$string['since'] = 'Seit';
$string['status'] = 'Status';
$string['status_active'] = 'Aktiv seit {$a}';
$string['status_inactive'] = 'Nicht aktiv. Es wird nichts automatisch verändert.';
$string['structure'] = 'Lernpfade dieses Kurses';
$string['sweepbudget'] = 'Zeitbudget des Abgleichs (Sekunden)';
$string['sweepbudget_desc'] = 'Der geplante Abgleich hört nach dieser Zeit auf und macht beim nächsten Lauf mit dem nächsten Kurs weiter.';
$string['target'] = 'Ziel';
$string['targetrole_off'] = 'Zielkurs-Rolle ausschalten';
$string['targetrole_on'] = 'Zielkurs-Rolle einschalten';
$string['targets'] = 'Zielgruppen';
$string['targetstatus'] = 'Zustand';
$string['targetstatus_conflict'] = 'Name belegt';
$string['targetstatus_missing'] = 'Gruppe fehlt';
$string['targetstatus_ok'] = 'OK';
$string['task_reconcile_course'] = 'Automatische Gruppen eines Kurses abgleichen';
$string['task_sweep'] = 'Automatische Gruppen abgleichen (Durchlauf)';
$string['unclear_notice'] = '{$a} Mitgliedschaft(en) tragen die Markierung dieses Tools, beim Upgrade ließ sich aber nicht belegen, dass diese Installation sie angelegt hat (in derselben Sekunde wie Installation und Datensatz hinzugefügt). Sie gelten als eigene Mitgliedschaften der Personen und werden von der Automatik nie entfernt. Sollen sie weg, entfernen Sie sie auf Moodles Gruppenseite.';
$string['unknownpath'] = 'Unbekannter Lernpfad';
