# Pflichtenheft – ADELE AutoGroup (`tool_adeleautogroup`)

**Stand:** 28.11.2026 · Version 1.1 · technische Umsetzungsspezifikation nach fachlicher Freigabe  
**Repository:** https://github.com/ralferlebach/moodle-tool_adeleautogroup  
**Referenz:** Lastenheft `Lastenheft_tool_adeleautogroup_v1.1.md`, Anforderungen L01–L14, freigegebene Entscheidungen D01–D10.  
**Mandat:** Technisches Blueprint und abnahmefähiger Entwicklungsauftrag; kein Implementierungscode. Alle Checklisten initial offen. Keine Repository-Dateien wurden durch den Auditor verändert.

## 1. Zielarchitektur und Abhängigkeiten

Admin-Tool am Moodle-Standardpfad `admin/tool/adeleautogroup`, Component `tool_adeleautogroup`. Es ist optional und abhängig von der ADELE-Familie, nicht umgekehrt. Keine Änderungen der vorhandenen Core- oder ADELE-Dateien als Voraussetzung der v1 annehmen. Sollte eine notwendige stabile read-only API fehlen, muss die Entwicklung sie als getrennten Schwesterplugin-Auftrag spezifizieren, reviewen und koordinieren. Keine direkten Schreibzugriffe auf Tabellen anderer Plugins, Moodle-Core-Gruppen oder Einschreibungen.

Baseline des letzten bestandenen ADELE-Audits: Release 0.8.0, Build 2026112800:

| Repository | SHA |
|---|---|
| [local_adele](https://github.com/ralferlebach/moodle-local_adele/tree/037069207ea61453d4054b0844025074690934e0) | `037069207ea61453d4054b0844025074690934e0` |
| [mod_adele](https://github.com/ralferlebach/moodle-mod_adele/tree/191ed7ae4a3d1930a277b8c1f4d7a27c7877fb9a) | `191ed7ae4a3d1930a277b8c1f4d7a27c7877fb9a` |
| [enrol_adele](https://github.com/ralferlebach/moodle-enrol_adele/tree/bb727447f079508165d5f63e4981fee4b45c08a8) | `bb727447f079508165d5f63e4981fee4b45c08a8` |

Erste Zielmatrix Moodle 4.5 (MOODLE_405_STABLE), PHP 8.3, MariaDB 10.11 und PostgreSQL 16 analog bestehender CI; Mindestabhängigkeiten der drei Schwesterplugins zunächst Build 2026112800, bei notwendiger API-Erweiterung entsprechend erhöhen. Eigene Versionierung des neuen Tools (Vorschlag erster Entwicklungsschritt 0.1.0-dev, Maturity Alpha; finale Version nach Freigabe). Keine zirkuläre neue Abhängigkeit. Das Baseline-Release bleibt unverändert, sofern keine neue API nötig wird. D08: Moodle 5.x ist verbindliches Erweiterungsziel, sobald alle drei Schwesterplugins die jeweilige konkrete Version freigegeben haben. Erst dann zusätzliche versionsspezifische CI mit passender PHP-/DB-Matrix, Install-/Upgrade- und vollständigen Regressionstests; kein vorsorgliches supported-Flag für ungeprüfte Versionen.

## 2. Verifizierte Anknüpfungspunkte und offene API-Fragen

Aus der Codebase am jeweiligen oben genannten SHA, read-only geprüft:

| Quelle | Nachweis / Verwendung |
|---|---|
| [enrol_adele: instance_manager.php](https://github.com/ralferlebach/moodle-enrol_adele/blob/bb727447f079508165d5f63e4981fee4b45c08a8/classes/local/instance_manager.php#L57-L95) | `KIND_TARGET=1`, `KIND_HOST=2`, `KIND_TEACHER=3`; `get_instances(lpid,kind)` liefert Instanzen pro Kurs. LP in `customint1`, Art in `customint2`. Zielinstanz enthält **keinen Hostkurs als Ursprungsmerkmal**. Art 3 nicht als Lernpfad-Zieleinschreibung interpretieren. |
| [local_adele: enrol_state.php](https://github.com/ralferlebach/moodle-local_adele/blob/037069207ea61453d4054b0844025074690934e0/classes/enrol_state.php#L69-L112) | `get_entitled_courseids(lpid,userid)` liefert deduplizierte berechtigte Zielkurse aus aktivem Userpfad (`accessible`, `completed`). Absicht/Berechtigung, nicht tatsächliche Einschreibung. |
| [local_adele: enrol_state.php](https://github.com/ralferlebach/moodle-local_adele/blob/037069207ea61453d4054b0844025074690934e0/classes/enrol_state.php#L192-L310) | `get_host_embeddings(lpid)`, `get_learningpaths_embedded_in_course(courseid)`, `get_host_candidate_userids`, `get_host_entitlement`. Die beiden letztgenannten sind Kandidaten-/Berechtigungsabfragen, kein historischer Herkunftsnachweis. `get_learningpaths_with_host_embeddings` dient einem engeren Host-Enrolment-Sweep und ist **nicht** der vollständige Katalog aller Einbindungen. |
| [local_adele: enrol_state.php](https://github.com/ralferlebach/moodle-local_adele/blob/037069207ea61453d4054b0844025074690934e0/classes/enrol_state.php#L313-L426) | `get_effectively_enrolled_courseids` und `is_participant` / `is_effective_participant` liefern Semantik eigener Einschreibungen und Rollen. Ersteres schließt ADELE-generierte Einschreibungen ausdrücklich aus; Site-Einstellung zu suspendierten Quellen berücksichtigen. Nicht auf tatsächliche ADELE-Zielinstanzen anwenden. |
| [mod_adele: host_policy.php](https://github.com/ralferlebach/moodle-mod_adele/blob/191ed7ae4a3d1930a277b8c1f4d7a27c7877fb9a/classes/local/host_policy.php) | `get_embeddings`, `get_embeddings_in_course`, `get_node_courseids`, `has_foreign_enrolment`, `get_entitlement`. Optionssemantik 1/2/3 gehört mod_adele; option 2 = Startnode, 3 = beliebige Node. Host-Modi visible/hidden/none; mehrere Aktivitäten desselben LP/H werden aggregiert. Nicht die mod-Tabelle in einem zweiten Plugin duplizieren. |
| [local_adele: learning_paths.php](https://github.com/ralferlebach/moodle-local_adele/blob/037069207ea61453d4054b0844025074690934e0/classes/learning_paths.php) | `get_learning_path_by_id` und weitere Pfadabfragen vorhanden. Für vollständige inverse Strukturabfrage Z→LP (einschließlich noch nie eingeschriebener Nutzer) ist bei Implementierung zu prüfen, ob eine geeignete öffentliche, gebatchte API existiert. Kein unbewiesener API-Name; falls nötig neue reine Lese-API im zuständigen Plugin beauftragen. |
| [enrol_adele: reconciler.php](https://github.com/ralferlebach/moodle-enrol_adele/blob/bb727447f079508165d5f63e4981fee4b45c08a8/classes/local/reconciler.php) | `reconcile_user` erstellt/reaktiviert/suspendiert Zieleinschreibungen, täglicher Sweep repariert Abweichungen. Keine Gruppenlogik einschleusen. Änderungen können asynchron erfolgen. |
| [enrol_adele: learning_path_reconciled](https://github.com/ralferlebach/moodle-enrol_adele/blob/bb727447f079508165d5f63e4981fee4b45c08a8/classes/event/learning_path_reconciled.php) | Event nur bei bewusstem Pfad-Recompute, nicht bei jedem per-user oder periodischem Abgleich. Deshalb **nicht alleiniger Trigger**. |
| [enrol_adele: user_access_revoked](https://github.com/ralferlebach/moodle-enrol_adele/blob/bb727447f079508165d5f63e4981fee4b45c08a8/classes/event/user_access_revoked.php) | Spezifisches Ereignis des vollständigen Pfadverlusts; kein allgemeines Suspendierungs-/Ablaufereignis. |
| [mod_adele: node_course_enrolled](https://github.com/ralferlebach/moodle-mod_adele/blob/191ed7ae4a3d1930a277b8c1f4d7a27c7877fb9a/classes/event/node_course_enrolled.php) | Lehrendenansicht-Grant, nicht universelles Zieleinschreibungsereignis. Nicht allein für AutoGroup nutzen. |

### 2.1 Kritische Designgrenze

Eine LP-bezogene Zieleinschreibung kann aus mehreren Quellen entstehen. Sie ist nicht pro Host-Activity und nicht pro Hostkurs angelegt. Selbst eine tatsächlich aktive ADELE-Host-Einschreibung ist keine sichere Herkunft, weil sie aus Startnode-/Node-Quellen abgeleitet sein kann. Daher v1 nach D02: aktuelle unabhängige Hostzugehörigkeit und tatsächlich qualifizierende LP-Zieleinschreibung zusammenführen; keine künstliche Herkunft behaupten. Sollen historische kausale Einbindungskurse unterschieden werden, muss die ADELE-Familie die jeweiligen Quellen als stabilen, mehrwertigen Vertrag liefern (separates Design/Issue). Eine fiktive erste/letzte Host-ID ist unzulässig.

### 2.2 Lesefassade

Zentrale adapterartige Lese-Fassade kapselt alle ADELE-Aufrufe, getrennt von AutoGroup-Regel-Engine. Sie liefert vollständige, deduplizierte Strukturbeziehungen Z→LP→H, die tatsächlichen wirksamen Teilnehmer-Einschreibungen je LP/Z, die unabhängige Host-Zugehörigkeit und deren Gültigkeit. Verwendet die ADELE-APIs statt eigene konkurrierende Policy. Für strukturelle Discovery nicht aus existierenden Enrolment-Instanzen oder Userpfaden allein ableiten; damit wären unbelegte Nodes unsichtbar. Für große Kohorten Batch-Leseverträge sicherstellen; private/implizite interne Verträge nicht als dauerhaft stabil voraussetzen. Rückgabe unterscheidet wirksam (für Neuzuweisung), vorübergehend inaktiv/weiterhin vorhanden (Phase erhalten), endgültig ausgeschrieben (bestätigte Löschung der Einschreibungsquelle) und unbekannt. Liefert stabile tatsächliche Einschreibungsidentitäten, um Suspendierung/Reaktivierung von echter Neueinschreibung zu unterscheiden; ein falsches Berechtigungsprädikat allein ist kein Löschbeleg. Struktur-/Rollenänderung ohne Ausschreibung ist gesondert zu behandeln. Unbekannt (inkompatible Version, Fehler, fehlende Berechtigung/Adapter) führt zu Blockierung und Retry, nicht zu negativen Aussagen oder Löschungen. Echte Löschung/Deaktivierung eines Objekts ist dagegen verifizierbar.

## 3. Komponenten (Sollstruktur, kein Code)

| Verantwortungsbereich | Inhalt |
|---|---|
| Admin-/Kursnavigation | Administrationsübersicht und kursbezogene Oberfläche, keine Änderung von Moodle-Core |
| Regelverwaltung | Formulare, Validator, Zugriffsschutz, aktive/inaktive Regeln und Gruppenziele |
| ADELE-Adapter / Discovery | Struktur und Einschreibungsstatus, Host-Relation, Kandidaten in Batches |
| Resolver | Regeln auf konkrete Zielgruppen und Quellen abbilden, keine Seiteneffekte in Vorschau |
| Group provisioner | Native Gruppe/Gruppierung einmalig erstellen/zuordnen, Mapping verwalten |
| Membership reconciler | Zustand vergleichen, Besitz/Override/Quellen-Union beachten, Core-API-Aktionen |
| Event observers | Betroffene Objekte markieren, Ereignisse verdichten, keine umfangreiche Synchronisation im Request |
| Ad-hoc- und Scheduled Tasks | Zielgerichtete Verarbeitung, Retry, Fallback-Sweep, Status und Budget |
| Datenschutz und Lifecycle | Privacy provider, Cleanup, Deinstallation und Restore-Semantik |
| Tests | PHPUnit (Engine, Integration, Lifecycle, Security, Privacy), Behat/Playwright, Last-/Querybudget |

Beispielhafte Struktur: `classes/local/`, `classes/form/`, `classes/task/`, `classes/privacy/`, `db/`, `lang/en/`, `lang/de/`, `templates/`, `tests/`, `docs/`. Konkrete Klassennamen sind Implementierungsentscheidung. Keine eigene Vue-/React-SPA erforderlich; Moodle-native Form-/Output-APIs bevorzugen.

## 4. Regelmodell und Discovery (L01–L04)

### 4.1 Regeltypen und Identität

Je Gruppenkurs K (Zielkurs Z oder optional Hostkurs H) explizit Regeln/Automatikprofile verwalten. Der Hostbetrieb ist separat zu konfigurieren (D01): tatsächliche wirksame KIND_HOST-Einschreibung im K für denselben LP; KIND_TEACHER ausgeschlossen. Host-Prädikat prüft unabhängige Kurszugehörigkeit gemäß D02, keine kausale Herkunft. Rollen Z und H können in einem Kurs koexistieren; gleiche native Gruppe und Quellen-Union deduplizieren. Auswahl:

- Zieltyp `existing`: vorhandene Gruppe per Gruppen-ID, Prädikat LP, H oder LP ∧ H. Unbeschränkte Regel ohne Prädikat nicht zulässig, außer expliziter Automatikmodus für alle relevanten Beziehungen.
- Automatik `per_path`, `per_host`, `per_path_host` (optional Filter auf LP/Host); expandiert je berechtigter Strukturbeziehung auf einen stabilen Gruppenschlüssel. Identität z. B. Z + Dimension + LP-ID und/oder Host-ID, nicht Name und nicht pro Node oder cmid. Mehrere Automatikprofile mit gleichem Schlüssel verwenden dasselbe eindeutig zugeordnete Objekt; Konflikte bei Gruppierung/Entfernen-Policy vor Aktivierung anzeigen und ablehnen oder bewusst einheitlich auflösen.
- Die aufgelöste Strukturbeziehung muss tatsächlich bestehen. LP-only umfasst auch nicht eingebundene LP; Host-only nur relevante Hosts. Mehrere Regeln sind OR bezogen auf dieselbe Gruppe; LP UND H innerhalb einer Regel werden für dasselbe Paar geprüft. Manuell verschiedene Gruppen zuordnen ist erlaubt.
- Regel und Ziel sind unabhängig: native Gruppen-ID bleibt erhalten, auch wenn Name/ID-Nummer/Gruppebeschreibung verändert wird. Gruppierungs-ID ebenfalls stabil. Kein automatischer Abgleich über Namen. Namenskollisionen in Vorschau behandeln (explizit vorhandene Gruppe verknüpfen oder eindeutigen neuen Namen bestätigen); niemals automatisch eine fremde Gruppe beanspruchen.

### 4.2 Konfigurationsoberfläche

Kursverwaltung: «ADELE – Automatische Gruppen» (Kursnavigation über für Moodle 4.5 geeigneten Callback/Hook, alternativ dokumentierter sicherer Kurslink). Anzeige der relevanten LP mit ID und der Hostkurse mit ID, nur bei berechtigter Offenlegung. Regel erstellen/bearbeiten, vorhandene Gruppe oder Auto-Modus wählen, Gruppierung optional (keine, vorhandene, explizit neu), gruppenbezogene Entfernen-Policy (Standard aus), Regelaktivierung und Vorschau. Übergeordneter Kursstatus standardmäßig inaktiv; eigener expliziter Aktivieren-Button nach gültiger Konfiguration und Vorschau, bestätigter Erstabgleich für Bestand. Kein Aktivieren anderer Kurse durch eine Regel. Deaktivierung stoppt alle automatischen Mutationen ohne Löschung; Reaktivierung nach erneuter Vorschau/Bestätigung. Anzeige des Kursstatus auch im zentralen Überblick. Regelübersicht mit Ziel-ID, Label, Quellen, Aktivität, Anzahl Kandidaten, letzter Lauf, Abweichungen und Ausnahmen (paged). Gruppen/Gruppierungen über Moodle-Standard bearbeiten. Admin kann siteweit verwalten, Kursverantwortliche nur zugewiesene Kurse. Daten zu nicht einsehbaren Quellen müssen geschützt oder die Konfiguration auf berechtigte Admins beschränkt sein. Kein unsicherer autocomplete-Endpunkt.

### 4.3 Erzeugung und Gruppierung

Erzeugen mit Moodle Groups API (`groups_create_group`, `groups_create_grouping`, `groups_assign_grouping`); Mapping-ID unmittelbar speichern, Lock + eindeutiger Schlüssel gegen Duplikate. Bei Wiederanlauf nach teilweisem Fehler keine zweite Gruppe anlegen; transaktionale Erzeugung und Mapping oder dokumentierte robuste Recovery. Gruppe ohne aktuelle Teilnehmer erzeugbar, wenn Kurs UND Profil ausdrücklich aktiviert; neue Strukturbeziehungen nur in entsprechend aktiviertem und konfiguriertem Kurs. Native Moodle-Standardeinstellungen, Gruppennachrichten aus; keine Änderungen an bestehenden Kurs-/Aktivitätseinstellungen (D09). Gruppierung beim Anlegen zuweisen, bestehende manuelle Gruppierung nicht periodisch zurücksetzen. Gelöschtes Mappingziel: blockieren, sichtbarer Reparaturstatus, explizit neu verknüpfen/anlegen. Nicht automatisch aus Gruppe/Gruppierung entfernen oder diese löschen. Namen lokalisierbar, deterministisch initial, Moodle-Längenbegrenzungen/escaping beachten, keine sensiblen personenbezogenen Daten in Namen.

## 5. Datenmodell (L04–L06, L09–L10)

Logische Entitäten, keine verbindliche XMLDB-Feldliste. Physische Tabellen mit `tool_adeleautogroup`-Prefix und Moodle-Längenlimits planen; normalisiert, keine Kopie von Nutzernamen, Rollen, Graph-JSON oder Moodle-Gruppenmitgliedschaften.

| Entität | Minimalinhalt / Constraints |
|---|---|
| Kurskonfiguration | Eindeutige Kurs-ID, expliziter Aktivierungsstatus (fehlend = inaktiv), freigegebene Betriebsrollen Z/H, Konfigurationsrevision, Aktivierungszeit und ggf. berechtigter Bearbeiter (Privacy). Kein implizites Opt-in; Restore/Kopie inaktiv. |
| Regel/Profil | ID, Zielkurs-ID, Modus, LP-/Hostfilter, bestehende Gruppe oder Automatikdimension, Aktivierung, optionale Gruppierungspolitik, Erstell-/Änderungszeit, ggf. Bearbeiter-ID (Privacy). Index Zielkurs/Aktivierung. |
| Zielmapping | stabiler normalisierter eindeutiger Schlüssel (Z, Dimension, LP/Host-IDs), Gruppen-ID, optional Gruppierungs-ID, Anlageherkunft und Lifecycle-Status. Kein SQL-NULL-bedingtes Umgehen der Eindeutigkeit: nicht vorhandene Dimensionen normalisiert. Eindeutigkeit des automatisch angelegten Objekts. |
| Gruppenpolicy | Zielkurs/Gruppe, Remove-Policy standardmäßig aus, konsistent für alle verbundenen Regeln, Konfigurationsversion. Falls logisch im Zielmapping realisiert, keine unnötige weitere Tabelle. |
| Membership-Verwaltung | eindeutiges Tupel Zielkurs/Gruppe/Person; Status, eigene Besitzreferenz, Identität der tatsächlich erzeugten Core-Mitgliedschaft, Quelle(n)/Phase, Ausnahmestatus, Zeitstempel. Nur so viel speichern, wie für Besitz-/Override- und Quellenentscheidungen nötig ist. |
| Tragende Quellen | Normalisierte Referenzen Regel-ID, LP-ID, Host-ID, tatsächliche user_enrolment-Identitäten für Ziel-/Hostseite (unabhängige Hostquellen ggf. mehrfach), Membership-Phase, letzter verifizierter Status, bestätigter Ausschreibungs-/Neubeginn-Nachweis. Gebatcht neu ableiten; minimalen Phasenstatus und notwendige Quellenidentitäten persistieren. Kein Zählen mehrfacher Nodes/Activities. |
| Dirty-/Taskstatus | zusammengefasste betroffene Kurs-/LP-/Nutzer-IDs, Retry/Status/Version, begrenzte Historie; Moodle Task API nutzen, keine zweite Job-Engine. |

Referenzen validieren; Moodle-API/Events für Löschung; kein Vertrauen in verwaiste IDs. Geschützte positive Kennung einer eigenen Gruppenmitgliedschaft: Native `groups_add_member(group,user,component,itemid)` mit Component `tool_adeleautogroup` und Item-ID des eigenen stabilen Membership-Datensatzes ist bevorzugt (API unterstützt Herkunftsmarker). Alternativ nur bei nachgewiesenem gleichwertigem Besitznachweis eine andere Lösung. Bereits vorhandene Mitgliedschaft wird von Moodle nicht neu erzeugt; deshalb niemals nach erfolgreichem Rückgabewert allein Besitz beanspruchen. Prüfe existierende Mitgliedschaft und tatsächliche Marker/Identität. Keine Umkennzeichnung fremder Core-Membership.

## 6. Zustandsmodell und Entfernung (L05–L06)

Der folgende Zustandsautomat ist fachlicher Kern (D02–D05, D10). Er ersetzt keine Einschreibung. Zustände beziehen sich auf die konkrete Zielgruppe, nicht auf den Nutzer global. Die Engine unterscheidet **Zuweisungsberechtigung** (aktuell wirksam) von **Phasenerhalt** (mindestens eine zuvor tragende Quelle noch nicht endgültig ausgeschrieben). Für neue Zuweisungen muss der Kurs wirksam aktiviert sein, eine aktive Regel und eine wirksame tatsächliche ADELE-Einschreibung als Lernender vorliegen; die Hostseite muss bei Hostregeln ebenfalls aktuell wirksam und unabhängig sein. Für bestehende Phasen reicht die fortbestehende Einschreibungsquelle auch bei Suspendierung, Zeitablauf oder Deaktivierung. Keine eigene Enrolment-Policy und keine Gruppenbereinigung durch bloßen Zugangsverlust.

| Zustand | Core-Mitgliedschaft / Herkunft | Aktion |
|---|---|---|
| Kurs nicht aktiviert/konfiguriert | beliebig | keine Gruppen-/Gruppierungs-/Mitgliedschaftsmutation, auch nicht aus alter Queue |
| wirksam, keine Ausnahme | fehlt | bei Übergang/Erstabgleich erstellen, Besitzreferenz speichern |
| wirksam | bereits manuell/fremd vorhanden | unverändert; nicht übernehmen |
| wirksam | eigene intakte Mitgliedschaft | unverändert; Quellen aktualisieren |
| wirksam oder vorübergehend inaktiv | zuvor eigene Mitgliedschaft manuell entfernt | Ausnahme setzen/erhalten; nicht wieder hinzufügen |
| wirksam oder vorübergehend inaktiv | nach manueller Entfernung manuell wieder hinzugefügt | Mitgliedschaft bleibt manuell; kein Besitzanspruch |
| mindestens eine tragende Quelle besteht, auch suspendiert | eigene Mitgliedschaft | erhalten, auch wenn andere Quelle endgültig ausgeschrieben wurde |
| ausschließlich vorübergehend inaktive Quellen (Suspendierung/Ablauf/deaktivierte Methode) | beliebig | keine Neuzuweisung, keine Entfernung, Phase und Override behalten |
| alle tragenden Quellen nachweislich endgültig ausgeschrieben, Remove an | eigene unveränderte Mitgliedschaft noch vorhanden | nur exakt diese native Mitgliedschaft entfernen; Phase beenden |
| alle tragenden Quellen nachweislich endgültig ausgeschrieben, Remove an | fehlt, verschoben, fremd/manuell neu angelegt | nichts entfernen; Phase abschließen |
| alle tragenden Quellen nachweislich endgültig ausgeschrieben, Remove aus | vorhandene Mitgliedschaft | nicht entfernen; Phase abschließen; vorhandenen Besitzmarker nicht auf fremde Mitgliedschaft übertragen |
| Regel-/Struktur-/Rollenänderung ohne endgültige Ausschreibung | beliebig | keine automatische Entfernung/kein Override-Reset; ggf. blockieren; explizit bestätigte Bereinigung separat |
| unbekannt / transienter Fehler | beliebig | keine Gruppenmutationen; Retry und sichtbar blockiert |

Phasenregel D04: Eine manuelle Ausnahme bleibt über alle gleichzeitig tragenden Gründe hinweg wirksam. Erst bestätigte endgültige Ausschreibung aus allen tragenden Quellen und anschließende echte qualifizierende Neueinschreibung eröffnet eine neue Phase. Ein neuer Datensatz allein reicht nicht, solange ein anderer tragender Grund fortbesteht. Suspendierung, Zeitablauf, Reaktivierung derselben Einschreibung, Rollenwechsel, Regel-Neuspeichern, Wiederholung eines Events oder unbekannter Status sind kein Phasenwechsel. Expliziter berechtigter Reset mit Bestätigung bleibt möglich. Bei Ereignisverlust und Delete/Re-add zwischen zwei Sweeps nur dann zurücksetzen, wenn die gespeicherten Einschreibungsidentitäten und aktuelle Daten den vollständigen Zykluswechsel beweisen; sonst Ausnahme konservativ erhalten und Status anzeigen. Bei Hostregeln gilt der letzte Verlust der unabhängigen Host-Einschreibungsquelle ebenfalls als Ausschreibung, wenn keine alternative regelbezogene Quelle die Gruppe trägt. Bestehende unabhängige Moodle-Einschreibungen im Gruppenkurs ändern nicht die Herkunft der AutoGroup-Mitgliedschaft. Regel-/Kursdeaktivierung friert die Automatik ein; keine stillschweigende Bereinigung. Bei Reaktivierung zunächst Zustand und manuelle Änderungen während der Pause rekonstruieren, keine pauschale Wiederbefüllung.

### 6.1 Moodle-Standardänderungen: verbindliches Verhalten

Moodle-Core erlaubt für markierte automatische Gruppenmitgliedschaften das Entfernen über `groups_remove_member_allowed` und gegebenenfalls den Component-Callback `allow_group_member_remove`. Standardmäßig wird ohne Callback das Entfernen erlaubt; ein expliziter Callback darf es nicht verbieten. Moodle-Standardberechtigungen bleiben maßgeblich. Eine Markierung durch das Tool darf nicht die gewohnte Teilnehmer-/Gruppen-UI sperren.

Core `group_member_removed` enthält Gruppen-ID und betroffene Nutzer-ID, jedoch keinen verlässlichen ursprünglichen Ownership-Marker in `other`. Deshalb Ereignis gegen eigenes Membership-Ledger prüfen. Bei vom Tool ausgelöster Entfernung muss die Reentrancy-/Transaktionsbehandlung den Vorgang von manuellem Entfernen unterscheiden (z. B. persistierter erwarteter Vorgang + Lock und Prüfung; keine globale Prozessflagge als einzige Absicherung). Abgleich erkennt auch verpasste Events anhand verschwundener eigener Mitgliedschaft und setzt bei weiterhin bestehender Einschreibungsphase konservativ die Ausnahme. Bei Delete/Re-add prüfen, ob neue Mitgliedschaft eigene Identität hat; fremde Markierung/abweichende Mitgliedschaft niemals löschen. Beobachter für `group_member_added` helfen, Wiederanlegen zu unterscheiden. Vollständige Kurs-Ausschreibung kann Core-seitig Gruppen entfernen, dies ist kein manueller Override, wenn endgültige Ausschreibung aller tragenden Quellen verifiziert ist. Bei unklarer Reihenfolge lieber konservativ nicht neu hinzufügen; bei bestätigtem neuen Berechtigungszyklus gemäß D04 wieder freigeben.

**Akzeptanzkritisch:** Nutzer verschiebt A von automatisch befüllter Gruppe G1 nach G2. Automatik darf weder G1 wieder befüllen, noch G2 bei endgültiger Ausschreibung entfernen. Bei vollständiger Moodle-Ausschreibung kann Core selbst sämtliche Gruppenmitgliedschaften löschen; das Tool darf keine Einschreibung erzeugen, um G2 künstlich zu erhalten. Dieses Verhalten in Dokumentation und E2E getrennt testen.

## 7. Synchronisationsmodell, Events und Tasks (L01, L05–L07, L10–L11)

### 7.1 Auslöser

Beobachte Moodle-Standard-Ereignisse `user_enrolment_created`, `user_enrolment_updated`, `user_enrolment_deleted`, Rollenänderungen und `group_member_added`, `group_member_removed`; Strukturänderungen der ADELE-Familie (`learnpath_created/updated/deleted`, `user_path_updated`, Änderungen/Löschung von `mod_adele`-Activities) sowie Gruppen-/Gruppierungslöschung und relevante Kurs-/Nutzerlöschung. Exakte Moodle-4.5-Klassen und Event-Payloads beim Implementieren gegen Core und ADELE verifizieren; nicht jedes Event ist vollständig oder in garantierter Reihenfolge. `learning_path_reconciled`, `learning_path_purged`, `user_access_revoked` als ergänzende Signale. Kein alleiniger Trigger über ADELE-Events, die nur einzelne Pfade erfassen. Hostkurs-Einschreibung oder Strukturänderung muss auch die zugehörigen Zielkurse neu bewerten, selbst wenn sich deren Einschreibedatensatz nicht ändert.

### 7.2 Ablauf

1. Observer validiert Kontext und markiert begrenzt betroffene Schlüssel ausschließlich für konfigurierte aktive Kurse; fügt deduplizierten Ad-hoc-Task hinzu. Ereignisse zur manuellen Änderung und endgültigen Ausschreibung für bereits verwaltete Zuordnungen dürfen während einer Pause nur notwendige Zustands-/Herkunftsinformationen sichern, niemals Gruppen ändern. Keine automatische Einrichtung bislang nicht konfigurierter Kurse. Kein Massenlauf innerhalb eines HTTP-Requests oder innerhalb einer noch nicht abgeschlossenen ADELE-Transaktion.
2. Task liest nach Commit aktuellen gültigen ADELE- und Core-Zustand. Prüft expliziten Kurs-Opt-in und gültige Konfigurationsrevision; berechnet nur tatsächlich betroffene aktive Regeln und strukturelle Beziehungen. Ein nach Deaktivierung gestarteter alter Task beendet sich ohne Gruppenmutation. Bei unbekanntem Zustand Abbruch/Retry ohne Mutation.
3. Unter geeigneten Moodle-Locks Zielmapping und Mitgliedschaft prüfen, nach Lock erneut Kursstatus, Revision und Daten lesen, Plan bilden und native Gruppen-APIs aufrufen. Aktivieren/Deaktivieren und Mutationen mit gemeinsamem Kurs-Lock serialisieren; nach bestätigter Deaktivierung darf kein alter Task weiter mutieren. Bei Batchgrenzen erneut prüfen. Datenbank-Constraints gegen Duplikate. Race mit manueller Core-UI durch Identitäts-/Versionsprüfung, konservative Reconciliation und Test gegen Concurrent remove/re-add behandeln; keine absolute Atomarität mit fremden Schreibpfaden behaupten, ohne sie nachzuweisen. Eigene Observer müssen keine Endlosschleife erzeugen.
4. Scheduled Task als Safety-Net (Vorschlag 15 Minuten, administrativ konfigurierbar), bidirektional über Soll- und Ist-Zustand eigener Regeln/Mappings einschließlich Ausnahmen; erkennt Zeitfensterabläufe (Phasenerhalt statt Entfernung), verpasste Events, bestätigte Ausschreibungen, Strukturänderungen und Fehler. Nur aktivierte Kurse bearbeiten. Größere Backfills portionieren. Keine Vollsynchronisation aller Moodle-Nutzer/Kurse pro Event. Cron-Ausfall sichtbar.
5. Vorschau ohne Mutation; bestätigter Ausführen-Button reiht Task ein, berechnet aktuellen Plan nochmals und zeigt Unterschiede/Bestätigungsbedarf bei destruktiven Aktionen. CLI optional für Admins, identischer Service, kein anderer Regelpfad. Laufprotokoll aggregiert Created/Added/Removed/Skipped/Overridden/Blocked/Errors; keine unbeschränkten personenbezogenen Rohlogs.

### 7.3 Performance-Vertrag (Vorschlag für Abnahme)

Gebatchte DB-Abfragen mit DML/Recordsets und indizierten Kurs-/Gruppen-/Nutzer-/Quellschlüsseln. Keine N+1 für Lookup von Namen, Pfadbeziehungen, Einschreibungen, Regeln oder Gruppenzuordnungen. Unvermeidliche native Einzelmutationen (Core-API/Event/Caches) separat von Lesephase messen. Tests: 25 / 100 / 500 / 2.000 Teilnehmer, mindestens drei überlappende LP/Hosts, multiple Nodes und Regeln; Warm-/Cold-Lauf, Erstbefüllung und unveränderter Reconcile. Nachweis der begrenzten Abfragen je Batch und linearer Mutation statt quadratischer Laufzeit. Vor Implementierung konkrete Query-/Zeitbudgets anhand reproduzierbarer CI-Messung freigeben; pro Event nur begrenzte Queue-/Lookup-Arbeit. Zielvorschlag: UI-Vorschau erste Seite 50 Einträge p95 < 3 s bei 500 Nutzern, 10 parallele Anforderungen; no-op-Reconciliation ohne Gruppenmutationen. Keine absolute Produktions-SLA aus kurzer CI-Last ableiten.

## 8. Sicherheit, Datenschutz, Betrieb (L08–L14)

- Eigene kurskontextbezogene Capabilities für Regeln verwalten, Vorschau/Status ansehen und Abgleich/Override-Freigabe; zusätzlich Moodle-Core-Rechte für Gruppenverwaltung (z. B. `moodle/course:managegroups`) prüfen. Siteadmin-Zugriff über Systemcapability nur für zentrale Verwaltung. Kontext auf jeder Serverroute/externen Funktion neu bestimmen, `require_login`, Capability und sesskey bei Mutation. Kein Vertrauen in Client-ID; Gruppe/Gruppierung gehören Zielkurs, LP/Z/H-Paar muss gültig und autorisiert sein. Keine Offenlegung fremder Nutzer/Kursnamen bei Suchfeldern, Vorschau, Logs, APIs. Gruppensichtbarkeit/Teilnahmefähigkeit und Gruppenmodus nicht heimlich ändern.
- Background-Tasks führen ausschließlich ausdrücklich aktivierte, validierte Regeln in explizit aktivierten, konfigurierten Kursen aus (D10). Berechtigungs-/Ownership-Modell dokumentieren (Regel bleibt Kurskonfiguration; Rollenverlust des Erstellers ist nicht automatisch Regelwiderruf). Keine Session-Impersonierung. Bei blockierter/gelöschter Konfiguration fail closed, Audit-Events für Aktivierung, Regeländerung, expliziten Override-Reset und Bereinigung. Keine Änderung der Einschreibungen, Rollen oder Kursrestriktionen; native Gruppen-APIs dürfen deren normalen Gruppeneffekt auslösen.
- Privacy provider: Metadaten, Kontexte, Export und Löschung eigener personenbezogener Membership-/Override-/Auditdaten, Userlist-Provider soweit erforderlich. Retention für abgeschlossene Phasen/Fehlerprotokolle begrenzen, aber aktive Ausnahme nicht vorzeitig löschen; Privacy-Deletion darf nicht durch sofortigen Wiederaufbau sinnlos werden. Verfahren mit Core-Löschung und bestehender Einschreibung dokumentieren und testen. Keine redundanten Namen/Profilinformationen.
- Neuinstallation/Upgrade mit XMLDB, Savepoints, keine manuell angelegten Tabellen, keine Reset-Mutationen bei Upgrade. Kursdeaktivierung stoppt Automatik und alte Queue-Aufträge; Wiederaktivierung nur nach Nutzerbestätigung und gezieltem Abgleich unter Erhalt der Ausnahmen. Keine automatisch aktivierten Kurse durch Neuinstallation, Upgrade, Restore oder Kopie. Deinstallation entfernt nur Tool-eigene Daten/Tasks/Config; Gruppen/Gruppierungen und Mitgliedschaften grundsätzlich erhalten (Core-Komponentenmarker-Lifecycle nachweisen, manuelle Pflege nach Uninstall weiterhin möglich; kein unkontrolliertes Löschen). Keine direkten Core-Tabellenupdates für Ownership. Kurs-/Gruppen-/Nutzerlöschung räumt verwaiste eigene Daten auf; kein automatisches Wiedererzeugen gelöschter Gruppen.
- Backup/Restore und Kursduplikation: v1 sichere explizite Entscheidung. Moodle-native Gruppen sichern/wiederherstellen; AutoGroup-Regeln und Overrides nicht still in anderen Kurs kopieren. Falls v1 kein Mapping der Regeln unterstützt, nach Restore neue Regelkonfiguration und ausdrückliche Kursaktivierung erforderlich, keine fremden IDs oder übernommenen Besitzmarker mit destruktiver Wirkung. Dokumentieren und automatisiert testen, einschließlich Restore mit gelöschten/anderen Quellen. Spätere Unterstützung via Backup/Restore-API mit vollständigem ID-Remapping und expliziter Aktivierung.
- Language-Strings DE/EN vollständig; Daten sanitizen und kontextgerecht escapen; native Form-/Output-APIs, Fokus, Labels, Fehleranzeige, keine Mauspflicht, keine doppelten DOM-IDs, axe-Regression. Keine neue Accessibility-Zertifizierung behaupten. Moodle-Coding-Standards, statische Analyse, keine toten Komponenten, DRY; kein PHP 8.1 in CI.

## 9. Test- und Abnahmematrix

Alle folgenden Tests sind verpflichtend, soweit zugehörige Muss-Anforderungen betroffen sind. AKs bezeichnen nachgewiesene Implementierung, DoDs tatsächliche CI-Ausführung. Nicht als grün markieren, bevor Testcode und Jobprotokolle geprüft sind.

| ID | Szenario | Erwartung / Ebene |
|---|---|---|
| T01 | Z in LP1/LP2; LP1 in H1/H2, LP2 in H3; Z noch ohne Einschreibungen | Vollständige Struktur-Discovery; Duplikat-Node/Activity dedupliziert (PHPUnit) |
| T02 | Manuelles Regelziel mit LP-only, H-only und LP∧H, mehrere Regeln | korrekte Schnitt-/Vereinigungslogik, kein Cross-Join falscher Paare (PHPUnit + Browser) |
| T03 | Nutzer nur durch ADELE-Host-Grant / nur Lehrender / nur manuell im Ziel | keine unqualifizierte Gruppenzuordnung; echte unabhängige Hostquelle und aktive LP-Zieleinschreibung erforderlich (Integration) |
| T04 | Host-Einschreibung geändert, Zieleinschreibung unverändert | Bei endgültiger Host-Ausschreibung letzte Hostquelle auswerten, bei Suspendierung erhalten; LP-Gruppe bleibt (Integration + Browser) |
| T05 | Auto-Modi LP, H, LP×H; beliebige Filtersätze, Namenskollision | Vorschau korrekt, nur autorisierte Gruppen erstellt; keine Namensübernahme; Wiederholung keine Duplikate (Integration + Browser) |
| T06 | Gruppen-/Gruppierungsname über Standard-UI geändert | IDs und Zuordnungen bleiben; keine Umbenennung zurück; keine neue Gruppe (E2E) |
| T07 | Gruppierung optional vorhanden/neu, danach manuell geändert | Anlage korrekt, keine periodische Rücksetzung oder Änderung von Gruppenmodus (Integration + Browser) |
| T08 | Zwei Quellen tragen dieselbe Gruppenmitgliedschaft; eine fällt weg | bleibt; erst letzte Quelle weg und Remove an → entfernen (Integration) |
| T09 | Suspendierung, Ablauf, Deaktivierung, endgültige Ausschreibung, Remove an/aus | Suspendierung/Ablauf/Deaktivierung: bestehende Gruppe und Override bleiben, keine Neuzuweisung; nur endgültige Ausschreibung aller tragenden Quellen erlaubt Entfernung bei Remove an; off immer ohne Tool-Entfernung; Core-Cleanup separat (PHPUnit + Browser) |
| T10 | G1 automatisch; Standard-UI Entfernen, G2 hinzufügen; Events und Sweep wiederholen | G1 bleibt entfernt, G2 bleibt; keine Sperre/Endlosschleife (E2E) |
| T11 | Bereits vorhandene manuelle/fremde Mitgliedschaft; manuelles Re-add nach Entfernen | keine Übernahme/Entfernung durch Tool, auch wenn letzte Quelle weg (Integration + E2E) |
| T12 | Manuelle Ausnahme bei mehreren Quellen, neue Quelle während gleicher Phase, dann alle weg und echte Neueinschreibung | keine Wiederzuweisung bei Suspendierung/Reaktivierung, bis vollständige endgültige Ausschreibung und echte Neueinschreibung nachgewiesen oder ausdrücklicher Reset (Integration + E2E) |
| T13 | Gleichzeitige Provisionierung/Member-Events, Duplicate Event, Retry, manuelles remove/re-add während Task | keine Duplikate/fremde Löschung; konservative Ausnahme, Wiederanlauf (Integration, konkurrierende Prozesse soweit möglich) |
| T14 | Gruppe/Gruppierung/LP/Host/Kurs gelöscht, Regel deaktiviert/gelöscht | sichtbarer Status, definierte Cleanup-Policy, keine ungewollte Neuerzeugung/Löschung (Integration + Browser) |
| T15 | ADELE ausgeschaltet, Adapterfehler, Version-Skew, Cron-Ausfall, fehlendes Event | keine Massenentfernung, Retry, Safety-Net konvergiert (Integration) |
| T16 | Manipulierte Ziel-/Gruppen-/Host-/LP-/Nutzer-IDs, fehlende Capability/sesskey, fremder Kurs | Server lehnt ab; keine Payload-/DOM-Leaks (PHPUnit/External API falls vorhanden + Browser) |
| T17 | Installation/Upgrade/Uninstall, Kurs-Backup/Restore, Privacy Export/Delete, Kurs-/Nutzerlöschung | keine stillen fremden Mappings, Einschreibungen und Gruppen intakt soweit Core es zulässt (Integration) |
| T18 | 25–2.000 Teilnehmer, überlappende Quellen, unveränderter Lauf | Querybudget, begrenzte Speicherlast, keine Mutationen im no-op; dokumentierte Zahlen (Performance CI) |
| T19 | DE/EN, Tastatur, Labels, Fokus, Fehler, Confirmation, aria/axe | barrierefreie Standard-UI, keine Hardcoded Strings (Browser + statische Prüfung) |
| T20 | Vollständige Familie ohne installiertes AutoGroup; mit Tool deaktiviert | bisherige ADELE-Funktion und CI unverändert, keine Rückabhängigkeit (Integrationsregression) |
| T21 | Zwei relevante Kurse, nur einer explizit aktiviert; Installation, Vorschau, Bestandsübernahme, Events, CLI und Sweep | ausschließlich aktivierter Kurs mutiert; Vorschau ohne Mutation; kein Opt-in durch andere Kurse oder globalen Task (Integration + Browser) |
| T22 | Kurs deaktivieren bei eingereihtem Task und laufendem Batch; manuelles Entfernen während Pause; Reaktivierung | nach bestätigter Deaktivierung keine Gruppenmutation; Alt-Task verwirft veraltete Revision; Override bleibt bis echte Neueinschreibung/Reset (Integration + Browser) |
| T23 | Separat aktivierter Hostbetrieb; aktive/suspendierte KIND_HOST, KIND_TEACHER, unabhängige H1/H2-Zugehörigkeit, Kurs zugleich Z/H | nur passende wirksame Lernendeneinschreibungen neu zuordnen; Quellen-Union; keine künstliche Herkunft und keine Änderung im nicht aktivierten Hostkurs (Integration + Browser) |
| T24 | Remove an/aus, mehrere Ziel- und unabhängige Host-Einschreibungsquellen; Delete/Re-add zwischen Sweeps; parallele manuelle Einschreibung | nur letzte bestätigte endgültige Ausschreibung erlaubt Tool-Entfernung; bei unklarer Historie kein Reset; echte neue Phase nachweisbar; andere Gruppen unverändert (Integration) |
| T25 | Standardgruppenanlage, Kursmodus und Nachrichten; Restore/Kopie; konditionale Moodle-5.x-Freigabe | native Standardeinstellungen, Nachrichten aus, bestehende Einstellungen unverändert; Restore/Kopie inaktiv; jede freigegebene 5.x-Zielversion mit kompletter CI (Integration + Browser, versionsbezogen) |

### 9.1 Rückverfolgbarkeit der freigegebenen Entscheidungen

| Entscheidung | Anforderungen | Tests |
|---|---|---|
| D01 | L01, L07 | T21, T23 |
| D02 | L01, L02 | T02–T04, T23 |
| D03 | L05, L06 | T08, T09, T12, T24 |
| D04 | L06 | T10–T13, T22, T24 |
| D05 | L05 | T08, T09, T11, T24 |
| D06 | L04, L13 | T14, T17 |
| D07 | L07 | T05, T21, T22 |
| D08 | L14 | T25 und gesamte Zielversionsmatrix |
| D09 | L03, L04 | T07, T25 |
| D10 | L07, L10, L13 | T16, T17, T20–T23, T25 |

Technische Präzisierungen (keine zusätzlichen fachlichen Freigaben): Hostbetrieb folgt dem ursprünglichen D01-Entwurf für tatsächliche ADELE-Host-Einschreibungen; keine Zuordnung allein aus regulärer Kursmitgliedschaft. Bei nicht eindeutig nachweisbarer endgültiger Ausschreibung oder bei Strukturänderung ohne Ausschreibung bleibt der bisherige Zustand konservativ erhalten. Aktivierung und Deaktivierung werden über eine persistierte Kursrevision sowie gemeinsame Locks abgesichert. Konkrete API-/Schema-/Performance-Details bleiben Entwicklungs- und Abnahmeaufgaben.

## 10. Arbeitsaufträge als Issue-Blueprint

Die folgenden Arbeitsblöcke sind zur Übernahme in GitHub-Issues vorgesehen. Initial alle offen; keine tatsächlichen Issues angelegt, weil im aktuellen Auftrag die Hefte ausgestellt werden sollen. Repository-Dateien/Commits bleiben Sache der Entwicklung.

### AG-01 (P0) – Repository-Bootstrap, Schnittstellenvertrag und CI

- [ ] AK1: Installierbares optionales Admin-Tool, korrekte Component, Versionen, Lizenz, Abhängigkeiten; keine Rückabhängigkeit.
- [ ] AK2: Dokumentierter Adapter-Vertrag einschließlich vollständiger Z→LP→H-Discovery, aktueller Host-Zuordnung, tatsächlicher Einschreibung, unbekanntem Zustand und Batchzugriff.
- [ ] AK3: README, Architektur- und Entscheidungsdokumentation, DE/EN-Strings, Entwicklungs-/Testanleitung; Lasten-/Pflichtenheft in `docs/` übernehmen.
- [ ] DoD1: Neuinstallation/Upgrade/Deaktivierung, API-Vertragstests und ADELE ohne Tool (T01/T03/T15/T20) auf beiden DBs bestanden; korrekte SHA-/Versionsmatrix und Prüfprotokolle.

### AG-02 (P1) – Regeln, Discovery, Gruppen/Gruppierungen

- [ ] AK1: Eigenständiger Kurs-Opt-in (D10), getrennte Z-/H-Betriebsrollen (D01), alle Regelmodi und Automatikdimensionen, Bestandsvorschau, native Gruppenanlage, stabile ID-Mappings, deduplizierte Struktur; Namenskonflikte konservativ behandelt.
- [ ] AK2: Gruppierungswahl/Anlage, Umbenennung und manuelle Änderungen bleiben erhalten; gelöschtes Ziel blockiert/reparierbar.
- [ ] DoD1: T01/T02/T05/T06/T07/T14/T21/T23/T25 tatsächlich grün auf beiden DBs und Browser-CI.

### AG-03 (P0) – Membership-Reconciliation und manuelle Ausnahmen

- [ ] AK1: Wirksame tatsächliche ADELE-Qualifikation, Host-Prädikat, Quellen-Union mit Phasenerhalt bei Suspendierung/Ablauf, Besitzmarker nur für neu angelegte Mitglieder, einheitliche Remove-Policy pro Gruppe standardmäßig aus, Entfernen ausschließlich bei bestätigter letzter endgültiger Ausschreibung.
- [ ] AK2: Moodle-Standard-Entfernen/Verschieben erlaubt, persistente Phasen-/Override-Logik, manuelle Wiederaufnahme/andere Gruppen geschützt; kein Enrolment-Schreiben.
- [ ] AK3: Locking, Idempotenz, Retry, korrekte Race-/Reentrancy-Behandlung und kein destruktiver Unknown-Pfad.
- [ ] DoD1: T03/T04/T08–T13/T15/T22–T24 tatsächlich grün auf beiden DBs; Standard-UI-Szenarien in Playwright/Behat. Negativ-Gegenprobe zeigt, dass Tests naive automatische Wiederbefüllung und fremdes Entfernen erkennen.

### AG-04 (P1) – Events, Tasks, Betrieb und Performance

- [ ] AK1: Kurs-Opt-in-Sperre inklusive Alt-Tasks und Konfigurationsrevision, vollständige Trigger und deduplizierte Ad-hoc-Verarbeitung, Safety-Net, Zeitablauf, bidirektionale Reconciliation, Vorschau/Status und expliziter Backfill.
- [ ] AK2: Batch-/Index-Strategie, Fehler-/Retry- und Monitoring-Konzept, keine N+1-Lookups oder Vollscans pro Event.
- [ ] DoD1: T04/T13/T15/T18/T21/T22/T24 mit Rohmessungen, no-op und verpasstem Event/Ablauf grün; Lastbudget dokumentiert und bestätigt.

### AG-05 (P0) – Security, Privacy, Lifecycle und Accessibility

- [ ] AK1: Kurskontext-/Capability-/sesskey-Matrix, serverseitige Validierung und nicht offengelegte Fremddaten.
- [ ] AK2: Privacy provider, Retention, Backup/Restore- und Deinstallationsentscheidung, Cleanup und sichere Reaktivierung.
- [ ] AK3: Lokalisierte native Oberfläche mit Tastatur-/Fokus-/Fehlerzuständen, keine Moodle-Core-Modifikation.
- [ ] DoD1: T14/T16/T17/T19/T21/T22/T25 auf DB-/Browser-CI tatsächlich grün, keine Pflicht-Skips.

### AG-06 (P0) – Release-Abnahme

- [ ] AK1: Alle L01–L14 umgesetzt/nachgewiesen und freigegebene D01–D10 vollständig zugeordnet, versionierte Schnittstellen- und Betriebsdokumentation; alle AG-Issues vollständig abnahmefähig.
- [ ] DoD1: PHPUnit auf MariaDB/PostgreSQL, Coding-Standards, Browser/Behat, Performance, Privacy und Security auf **denselben definierten vier Ziel-SHAs** grün. Checkouts explizit dokumentieren; keine Geschwisterversions-Race bei sequenziellen Pushs, bei Version-Skew erst erneut prüfen statt Floors senken. D08: 5.x-Matrix nach Freigabe aller drei Schwesterplugins für jede konkrete Zielversion; bis dahin keine 5.x-Kompatibilitätsbehauptung.
- [ ] DoD2: Installationspaket exakt aus Git-Zielstand, keine verwaisten ZIP-Overlay-Dateien, kein ungeprüfter Bundle-/Build-Drift, Testberichte/Story-Coverage/CI-Artefakte vorhanden. Release-Maturity nur nach gesonderter Entscheidung.
- [ ] DoD3: Unabhängiger Critical-Friend-Re-Audit und Issue-Schließungen nur bei vollständiger Evidenz. Keine Produktivinstallation oder Marketplace-Zertifizierung aus CI allein ableiten.

## 11. Repository-Einrichtung und erste Übergabe

Repository per GitHub API am 28.11.2026 überprüft: `ralferlebach/moodle-tool_adeleautogroup` existiert, Größe 0, Default-Branch-Konfiguration `main`, Issues aktiviert, öffentlich. Größe 0 weist auf leeren Inhalt hin; tatsächliche Branch-Existenz beim Initialcommit prüfen. Keine Dateien oder Branches angelegt. Die Entwickler richten initial Branch `main` und nach Projektkonvention `development` ein (nach Initialcommit), wählen GPL-kompatible Lizenz analog ADELE, legen README, `docs/Lastenheft.md`, `docs/Pflichtenheft.md`, Architekturentscheidungen, Plugin-Skeleton und CI auf Grundlage AG-01 an. Keine Tokens/Secrets in Repository/Artefakte. Die zwei Hefte sind hierfür bereitgestellte Übergabedokumente; kein Code und keine Workflow-Dateien in diesem Auftrag. Das bestehende Critical-Friends-Mandat verbietet dem Auditor Repository-Dateischreibzugriffe einschließlich Dokumentation.

Empfohlene Reihenfolge nach vorliegender fachlicher Freigabe D01–D10: AG-01 Adapter-/Discovery-Vertrag und Testfixture; AG-02 und AG-03 in gemeinsamer Integrationsiteration; AG-04/05 als verbindliche Qualitätsgates; AG-06 Releaseprüfung. Die manuelle Override-/Ownership-Semantik früh prototypisch im nativen Gruppen-UI nachweisen, da sie die größte technische Differenz zu einer gewöhnlichen Enrolment→Group-Synchronisation darstellt.

## 12. Referenzen (Moodle 4.5)

- [Groups API](https://moodledev.io/docs/4.5/apis/subsystems/group) und [PHP-API core_group](https://phpdoc.moodledev.io/4.5/de/dc8/group__core__group.html).
- [Core group/lib.php, MOODLE_405_STABLE](https://github.com/moodle/moodle/blob/MOODLE_405_STABLE/group/lib.php): `groups_add_member`, `groups_remove_member_allowed`, `groups_remove_member`, Group-/Grouping-APIs und Events; die Existenz eines Members wird vor Insert geprüft, Removal-Callback ist standardmäßig permissiv, Remove-Event enthält keine ursprüngliche component/itemid-Ownership. Diese Befunde sind Grundlage von Abschnitt 6.
- [Privacy API](https://moodledev.io/docs/4.5/apis/subsystems/privacy), [Task API](https://moodledev.io/docs/4.5/apis/subsystems/task), [Common plugin files / Event observers](https://moodledev.io/docs/4.5/apis/commonfiles).
- Die unveränderlichen ADELE-Quellreferenzen stehen in Abschnitt 2. Das technische Blueprint ist eine Sollkonzeption, kein Nachweis bereits implementierter Funktionalität. APIs, Event-Klassen und Berechtigungspfade im jeweiligen finalen Zielstand vor Implementierung verifizieren.
