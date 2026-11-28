# Lastenheft – ADELE AutoGroup (`tool_adeleautogroup`)

**Stand:** 28.11.2026 · Version 1.1 · fachliche Entscheidungen D01–D10 freigegeben  
**Repository:** https://github.com/ralferlebach/moodle-tool_adeleautogroup  
**Plugin-Familie:** `local_adele`, `mod_adele`, `enrol_adele`, neu `tool_adeleautogroup`  
**Referenz:** ADELE 0.8.0, Build 2026112800 (Moodle 4.5 / PHP 8.3)  
**Verbindlichkeit:** M = Muss, S = Soll, K = Kann; D01–D10 sind durch den Auftraggeber verbindlich entschieden. Alle AK/DoD-Checkboxen sind initial offen.

## 1. Ausgangslage und Ziel

ADELE stellt Lernpfade bereit, bindet diese als Aktivitäten in Moodle-Kurse ein und verwaltet daraus resultierende Einschreibungen in Zielkurse. Derselbe Zielkurs kann in mehreren Lernpfaden, derselbe Lernpfad in mehreren Einbindungskursen genutzt werden. Die dadurch entstehenden Teilpopulationen sollen in den Zielkursen anhand nativer Moodle-Gruppen unterscheidbar werden, z. B. für Betreuung, Gruppenfilter, Lehrendenübersichten und gruppenbezogene Aktivitäten. Die Gruppenverwaltung soll Lehrenden Arbeit abnehmen, ohne die manuelle Moodle-Gruppenverwaltung zu ersetzen.

Das neue Administrationswerkzeug ordnet berechtigte Teilnehmende regelbasiert Moodle-Gruppen zu, legt diese auf Wunsch an und kann sie Gruppierungen zuweisen. Es ergänzt die ADELE-Einschreibelogik, ändert sie aber nicht. Es ist weder eine eigene Einschreibemethode noch ein weiterer Lernpfad-Editor. Die drei bestehenden Plugins bleiben ohne das Tool eigenständig funktionsfähig.

## 2. Begriffe und Rollen

| Begriff | Bedeutung |
|---|---|
| Lernpfad (LP) | ADELE-Lernpfad mit stabiler Lernpfad-ID |
| Zielkurs (Z) | Moodle-Kurs, der in einem Node des Lernpfads referenziert wird; primärer Ort der Gruppenmitgliedschaft |
| Einbindungskurs / Hostkurs (H) | Moodle-Kurs mit einer `mod_adele`-Aktivität, die den Lernpfad einbindet |
| Gruppenkurs (K) | Kurs, in dem das Tool ausdrücklich aktiviert und konfiguriert wurde; Zielkurs Z oder optional Hostkurs H. Gruppen sind immer in K lokal. |
| Regel | Kursbezogene fachliche Zuordnung von LP, H oder LP und H zu einer Zielgruppe bzw. einem Automatikmodus |
| Gruppe | Native Moodle-Gruppe innerhalb genau eines Kurses |
| Gruppierung | Native Moodle-Gruppierung von Gruppen desselben Kurses; keine direkte Zuordnung von Personen zu Gruppierungen |
| Qualifizierende Einschreibung | Für eine neue Zuweisung: wirksame, regelbezogene ADELE-Einschreibung als Lernender. Für den Erhalt bestehender Mitgliedschaften und Ausnahmen zählt zusätzlich der noch nicht endgültig ausgeschriebene, vorübergehend inaktive Einschreibungszyklus (D03/D04). |
| Automatisch hinzugefügte Mitgliedschaft | Eine durch das Tool tatsächlich neu erzeugte Gruppenmitgliedschaft; nicht jede Person, die eine Regel erfüllt |
| Manuelle Ausnahme | Bewusst entfernte oder verschobene Person, die während derselben Berechtigungsphase nicht wieder automatisch der verlassenen Gruppe zugeordnet wird |

Administrierende konfigurieren das Tool und überwachen den Betrieb. Berechtigte Kursverantwortliche verwalten Regeln und Gruppen nur im eigenen Kurs. Lernende erhalten keine neue Oberfläche und keine Berechtigungen. Die Gruppenzuordnung kann bestehende gruppenbezogene Zugriffsbeschränkungen, Sichtbarkeit und Kommunikation beeinflussen; die Konfiguration ist deshalb eine bewusste administrative Entscheidung.

## 3. Fachlicher Funktionsumfang

### L01 – Regelbasierte Zuweisung (M)

Die nachfolgenden Zielkursregeln gelten entsprechend für einen separat aktivierten Hostkurs in seiner Rolle als Gruppenkurs (D01, D10).

- [ ] Für einen Zielkurs lässt sich eine vorhandene Moodle-Gruppe frei auswählen und eine Regel dafür aktivieren/deaktivieren.
- [ ] Regeln unterstützen Lernpfad-ID allein, Hostkurs-ID allein (beliebiger relevanter Lernpfad dieses Hosts) und Kombination Lernpfad-ID UND Hostkurs-ID; mehrere Regeln gelten additiv.
- [ ] Eine Person wird nur bei wirksamer qualifizierender Einschreibung im Gruppenkurs neu zugeordnet. Suspendierung, Zeitablauf oder vorübergehende Deaktivierung allein beenden weder eine vorhandene Gruppenmitgliedschaft noch eine manuelle Ausnahme. Erst endgültige Ausschreibung kann automatisches Entfernen auslösen (D03).
- [ ] Mehrere passende Quellen/Regeln führen pro Person und Zielgruppe nur zu einer Mitgliedschaft. Unterschiedliche Zielgruppen dürfen parallel bestehen.
- [ ] Mehrere Nodes desselben Lernpfads mit demselben Zielkurs und mehrere Aktivitäten desselben Lernpfads im selben Host führen nicht zu Duplikaten.

### L02 – Automatisches Anlegen von Gruppen (M)

- [ ] Der Kursverantwortliche kann alle Lernpfade ermitteln, in denen sein Zielkurs als Node-Kurs vorkommt, und die jeweiligen Hostkurse sehen, auch wenn gerade niemand eingeschrieben ist.
- [ ] Je Zielkurs stehen automatische Modi bereit: eine Gruppe je Lernpfad, eine je Hostkurs und eine je Kombination LP × H. Jede Variante kann einzeln ausgewählt werden.
- [ ] Automatik darf auf ausgewählte LP/Hosts eingeschränkt oder für alle relevanten Beziehungen im Zielkurs aktiviert werden. Neu hinzukommende Beziehungen werden nur innerhalb einer ausdrücklich aktivierten Regel berücksichtigt.
- [ ] Beispielnamen: `Lernpfad Mathematik (id: 42)`, `Kurs Maschinenbau I (id: 17)`, `Lernpfad Mathematik (id: 42) – Kurs Maschinenbau I (id: 17)`. Konfigurierbare initiale Namensmuster (LP-/Kursname, ID); keine personenbezogenen Daten im Namen.
- [ ] Vorschau listet geplante Gruppen, vorhandene Zuordnungen, mögliche Namenskonflikte und Anzahl betroffener Personen. Bestehende gleichnamige Gruppen werden niemals stillschweigend übernommen.

### L03 – Gruppierungen (M)

- [ ] Automatisch erzeugte Gruppen können beim Anlegen optional einer vorhandenen Gruppierung des Zielkurses zugeordnet werden.
- [ ] Alternativ kann eine neue Gruppierung je Automatikdimension im Zielkurs explizit angelegt werden (z. B. `ADELE – Lernpfade`, `ADELE – Einbindungskurse`, `ADELE – Lernpfad × Einbindungskurs`).
- [ ] Gruppierung ist optional. Die Aktivitäts-/Kurs-Gruppenmodi und bestehende Zugriffsbeschränkungen werden nicht automatisch verändert.
- [ ] Manuelle Gruppierungsänderungen und zusätzliche Gruppierungsmitgliedschaften bleiben bestehen; die automatische Zuordnung wird beim Erstellen vorgenommen, nicht laufend erzwungen.

### L04 – Umbenennen und Pflege (M)

- [ ] Gruppen und Gruppierungen lassen sich jederzeit über Moodle-Standardfunktionen umbenennen; das Plugin ordnet weiter derselben ID zu und überschreibt die neuen Namen nicht.
- [ ] Auch umbenannte Lernpfade und Hostkurse bleiben dieselbe Regelquelle; neue Namen beeinflussen nur die initiale Benennung neuer Gruppen.
- [ ] Wird eine Gruppe oder Gruppierung gelöscht, erhält die Regel einen sichtbaren Reparaturstatus. Keine stille Neuerzeugung eines zuvor bewusst gelöschten Objekts, kein Matching anhand des Namens. Berechtigter Nutzer kann explizit neu zuordnen oder neu anlegen.
- [ ] Entfernen einer Regel löscht nicht automatisch Moodle-Gruppen oder Gruppierungen. Es gibt eine explizite Vorschau vor Bereinigungsaktionen.

### L05 – Verlust der Einschreibung (M)

- [ ] Pro Zielgruppe ist automatisches Entfernen einheitlich konfigurierbar (alle Regeln für dieselbe Gruppe teilen diese Einstellung); Standard: aus. Bei aktivierter Option wird nur die vom Tool verwaltete Mitgliedschaft in der ursprünglich designierten Gruppe entfernt, wenn die letzte tragende Einschreibungsquelle endgültig durch Ausschreibung entfällt. Suspendierung, Ablauf oder Deaktivierung ohne endgültige Ausschreibung lösen keine Entfernung aus.
- [ ] Es wird niemals nach einer Person in anderen Gruppen gesucht, um sie dort zu entfernen. Die Regel hat keine Verfügung über eine manuell gewählte Zielgruppe.
- [ ] Bereits vor Automatik vorhandene oder nach manueller Entfernung neu manuell hinzugefügte Mitgliedschaften werden nicht als Plugin-eigen beansprucht und nicht automatisch entfernt.
- [ ] Bei ausgeschalteter Entfernung erfolgt kein aktives Entfernen durch das Tool. Moodle-Core darf bei vollständiger Ausschreibung unabhängig davon Gruppenmitgliedschaften löschen; das Tool darf diesen Standard nicht umgehen.
- [ ] Verlust einer von mehreren ADELE-Quellen darf nicht zu verfrühtem Entfernen führen. Bei hostbezogenen Regeln zählt auch die endgültige Ausschreibung aus der letzten unabhängigen, passenden Hostquelle. Struktur- und Regeländerungen ohne nachgewiesene endgültige Ausschreibung lösen keine automatische Bereinigung aus (D03/D05).

### L06 – Manuelle Änderungen haben Vorrang (M)

- [ ] Berechtigte Nutzer können jede automatisch erzeugte Mitgliedschaft in Moodle-Standardoberflächen entfernen oder verschieben. Keine neue Sperre, kein exklusiver Plugin-Editor.
- [ ] Die Automatik fügt eine manuell entfernte Person bei periodischem Abgleich, wiederholtem Einschreibeereignis, Regel-Neuspeicherung oder anderer noch aktiver Quelle nicht wieder in dieselbe Gruppe ein.
- [ ] Eine manuell gewählte neue Gruppe bleibt unangetastet. Andere Personen und Gruppenregeln funktionieren weiter.
- [ ] Eine explizite, berechtigte Wiederfreigabe der Automatik ist möglich; erneute Zuweisung außerdem bei einer echten Neueinschreibung nach endgültiger Ausschreibung aus allen tragenden Quellen für diese Gruppe (D04). Reaktivierung einer suspendierten Einschreibung ist keine Neueinschreibung.
- [ ] Keine versehentliche Wiederzuordnung durch Task-Wiederholungen, Upgrade, doppelte Events oder gleichzeitige Aktionen. Manuelle Ausnahme ist für berechtigte Verantwortliche erkennbar.

### L07 – Konfiguration, Vorschau und Bestandsübernahme (M/S)

- [ ] M: Kurskontextbasierte Verwaltungsseite mit Regeln, Automatikprofilen, Gruppierungszuordnung, Entfernen-Option, Aktivierungsstatus, Vorschau und nachvollziehbarem Ergebnis.
- [ ] M: Jeder Kurs ist zunächst deaktiviert, unabhängig von vorhandenen Regeln oder ADELE-Einschreibungen. Ein berechtigter Nutzer muss das Tool im jeweiligen Kurs ausdrücklich konfigurieren und aktivieren; Vorschau und Bestätigung ermöglichen Übernahme bereits qualifizierter Bestandsnutzer. Keine Vererbung der Aktivierung auf verknüpfte Kurse, kein globaler Massenlauf bei Installation/Upgrade.
- [ ] M: In deaktivierten oder noch nicht konfigurierten Kursen dürfen weder Events, geplante Tasks, manuelle Abgleichaufrufe noch bereits eingereihte Tasks Gruppen, Gruppierungen oder Mitgliedschaften automatisch verändern. Deaktivieren erhält bestehende Objekte, Regeln und manuelle Ausnahmen. Reaktivieren erfordert erneute ausdrückliche Bestätigung; Kurskopie/Restore startet inaktiv (D10).
- [ ] M: Berechtigter Nutzer kann einen Abgleich mit Vorschau auslösen; reguläre Synchronisation erfolgt automatisch und unabhängig vom Besuch der Verwaltungsseite.
- [ ] S: Zentraler administrativer Überblick über konfigurierte Kurse, Status, Fehler und ausstehende Tasks; Such-, Filter- und Paging-Funktionen.
- [ ] S: Aussagekräftiger Status pro Regel (aktiv, inaktiv, blockiert, Reparatur nötig), pro Mitgliedschaft (verwaltet, bereits manuell vorhanden, manuell ausgenommen, nicht mehr qualifiziert) sowie Zusammenfassung letzter Läufe.

## 4. Zuordnungssemantik – verbindliche fachliche Entscheidungen

D01–D10 sind vom Auftraggeber freigegeben. Die Begründungen und konkretisierten Randfälle dienen der Umsetzung; sie dürfen die Entscheidungen nicht abschwächen.

| ID | Freigegebene Entscheidung | Konsequenz |
|---|---|---|
| D01 (B) | In Zielkursen und optional auch in Einbindungskursen. | Hostbetrieb separat pro Kurs konfigurierbar, standardmäßig aus. Gruppen immer kurslokal. |
| D02 (A) | Zuordnung zu allen passenden Einbindungskurs-Gruppen entsprechend tatsächlicher Kurszugehörigkeit. | Host muss denselben LP einbinden; unabhängige wirksame Nicht-ADELE-Einschreibung und Teilnehmerstatus im Host sowie passende wirksame ADELE-Einschreibung im Gruppenkurs für Neuzuweisung. Kein historischer Herkunftsnachweis und keine Kettenzuordnung durch ADELE-Host-Grants. |
| D03 (B) | Erst bei endgültiger Ausschreibung, nicht bei vorübergehender Suspendierung, entfernen. | Kein Entfernen bei Suspendierung, Ablauf oder Deaktivierung ohne endgültige Ausschreibung. Erhalt der Gruppenmitgliedschaft und Phase; keine neuen Zuweisungen allein aufgrund inaktiver Einschreibungen. |
| D04 (B) | Mit einer echten Neueinschreibung beginnt eine neue automatische Zuordnungsphase. | Manuelle Ausnahme pro Kurs/Gruppe/Person bis nachgewiesene endgültige Ausschreibung aus allen tragenden Quellen und anschließende echte Neueinschreibung oder expliziter Reset. |
| D05 (A) | Erhalt, solange mindestens eine qualifizierende Quelle besteht; einheitliche Entfernen-Option pro Zielgruppe, standardmäßig aus. | Noch vorhandene, vorübergehend inaktive tragende Quellen schützen ebenfalls vor Entfernung gemäß D03. Konflikte mehrerer Regeln ablehnen. |
| D06 (A) | Gruppen und Gruppierungen erhalten; Löschung ausschließlich manuell. | Auch nach Pfad-/Host-/Regelverlust keine automatische Objektlöschung. |
| D07 (A) | Automatik zunächst deaktiviert; kursweise Aktivierung mit Vorschau und Bestandsübernahme. | Keine globale automatische Gruppenanlage. |
| D08 (B) | Zusätzlich Moodle 5.x, sobald alle Schwesterplugins dafür freigegeben sind. | Erste Matrix Moodle 4.5/PHP 8.3/MariaDB/PostgreSQL; jede konkrete 5.x-Version nach gemeinsamer Freigabe und eigener vollständiger CI-Matrix unterstützen, nicht pauschal behaupten. |
| D09 (A) | Native Moodle-Standardeinstellungen; Gruppennachrichten zunächst deaktiviert. Bestehende Kurs-/Aktivitätseinstellungen unverändert. | Keine erzwungene Sichtbarkeit, Gruppenmodi oder Zugriffsbeschränkungen. |
| D10 | Plugin muss pro Kurs erst durch den Nutzer aktiviert und konfiguriert werden. | Expliziter Kurs-Opt-in als eigenständige Sperre für jede automatische Mutation, zusätzlich zur Regelaktivierung. Keine Aktivierung durch Einschreibung, andere Kurse, Installation, Upgrade oder Restore. |

**Umsetzungspräzisierung:** D03/D04 unterscheiden aktive Neuzuweisungsberechtigung von fortbestehender Einschreibungsphase. Endgültige Ausschreibung bedeutet bestätigte Löschung der letzten einschlägigen Einschreibungsquelle, nicht bloß ein negatives Zugangsprädikat. Bei Hostregeln ist auch die endgültige Ausschreibung aus der letzten unabhängigen Hostquelle relevant. Bei bloßer Struktur-/Rollen-/Regeländerung ohne solche Löschung konservativ erhalten; explizite Bereinigung getrennt bestätigen. Für den optionalen Hostbetrieb gelten tatsächliche ADELE-Host-Einschreibungen (KIND_HOST), die im jeweiligen Hostkurs wirksam sind; KIND_TEACHER und reine manuelle Einschreibung allein begründen keine AutoGroup-Zuweisung. Ein Hostkriterium bleibt eine unabhängige Zugehörigkeitsprüfung gemäß D02, keine Herkunftsvermutung. Diese technischen Konkretisierungen sind keine zusätzlichen Nutzerentscheidungen.

### 4.1 Beispielmatrix

Zielkurs `Analysis Grundlagen` (Z=90) ist in LP42 und LP43 enthalten. LP42 wird in H17 und H18 eingebunden, LP43 in H19. Im Zielkurs wird Automatik für LP, H und Kombination aktiviert.

| Fall | Einschreibung und unabhängige Host-Zugehörigkeit | Erwartete Gruppen in Z90 |
|---|---|---|
| A | LP42 aktiv, H17 | LP42; H17; LP42×H17 |
| B | LP42 aktiv, H17 und H18 | LP42; H17; H18; LP42×H17; LP42×H18 |
| C | LP42 und LP43 aktiv, H17 und H19 | LP42; LP43; H17; H19; LP42×H17; LP43×H19 |
| D | LP42 aktiv, keine unabhängige Host-Zugehörigkeit (z. B. Anmeldung über Node-Quelle) | LP42; keine erfundene Hostgruppe |
| E | LP42 aktiv, nur ADELE-generierte Host-Einschreibung H18 | LP42; keine H18-Gruppe |
| F | nur manuell in Z90 eingeschrieben, keine qualifizierende ADELE-Zieleinschreibung | keine neue AutoGroup-Mitgliedschaft |
| G | LP42 inaktiv, LP43 bleibt aktiv, gemeinsame manuelle Zielgruppe G | G bleibt, wenn LP43 weiterhin zu G qualifiziert |
| H | Manuell aus H17-Gruppe entfernt/verschoben, LP42/H17 weiterhin gültig | H17 nicht erneut befüllen; andere Gruppen unverändert |

| I | LP42 suspendiert, bisherige LP42-Gruppe vorhanden | Gruppe und manuelle Ausnahmen erhalten, auch bei Remove an |
| J | letzte LP42-Quelle endgültig ausgeschrieben, andere Moodle-Einschreibung im Z bleibt | nur eigene designierte Mitgliedschaft bei Remove an entfernen; bei off behalten |
| K | danach echte qualifizierende LP42-Neueinschreibung | neue Zuordnungsphase, frühere manuelle Ausnahme endet |
| L | identische Daten, Z90 nicht ausdrücklich aktiviert | keine automatische Gruppenanlage oder Mitgliedschaftsänderung |

Bei einem reinen Hostkriterium wird die Beziehung Host–LP–Z geprüft, nicht ein beliebiger Kursbesuch des Nutzers. Bei kombinierter Regel werden die Prädikate auf dasselbe LP/Host-Paar angewendet, nicht unabhängig voneinander über beliebige Lernpfade.

## 5. Nichtfunktionale Anforderungen

| ID | Muss-Anforderung |
|---|---|
| L08 | Moodle-Core-Gruppen, -Gruppierungen, -Rollen und -Einschreibungen verwenden; keine Forks, keine Änderung des ADELE-Lernpfads oder der Einschreibeberechtigung durch AutoGroup. |
| L09 | Datenminimierung, kursbezogene Berechtigungen, Schutz gegen ID-Manipulation, keine Nutzer-/Hostdaten-Offenlegung außerhalb berechtigter Kontexte. Privacy API für eigene personenbezogene Zuordnungs-/Ausnahmedaten. |
| L10 | Idempotenz, Wiederanlauf nach Fehlern, konkurrierende Events/Tasks, Fail-closed bei unbekanntem ADELE-Zustand; keine Massenentfernung bei Fehler oder Version-Skew. |
| L11 | Eventnahe Aktualisierung über Moodle-Tasks, periodischer Reparaturabgleich auch bei versäumten Events; gebatchte/indizierte Verarbeitung, keine unbeschränkten Vollscans oder N+1-Strukturen. |
| L12 | Vollständige Lokalisierung mindestens DE/EN, native Moodle-Forms/Renderer/Navigation, barrierefrei bedienbar, klare Fehler- und Bestätigungszustände. |
| L13 | Installation, Upgrade, Deaktivierung, Deinstallation und Kurslöschung ohne Beeinträchtigung der drei ADELE-Plugins. Gruppen bleiben bei Tool-Deinstallation grundsätzlich Moodle-Gruppen. |
| L14 | Nachvollziehbare, automatisierte CI-Abnahme: PHPUnit, Behat/Playwright, Moodle Coding Standards, Security/Privacy, Performance und Paket-/Versionskonsistenz. Relevante Tests müssen tatsächlich ausgeführt werden. |

## 6. Abgrenzung

Nicht Teil der ersten Version: neue Einschreibemethode, Rollenvergabe, Kohortenverwaltung, zufällige Gruppenverteilung, Kapazitätsplanung, automatische gruppenbezogene Kurs-/Aktivitätseinstellungen, erzwungene Wiederzuweisung entgegen manuellen Eingriffen, automatische Löschung fremder oder leerer Gruppen, historische Herkunftsrekonstruktion ohne Datenbasis, universeller Gruppenregel-Editor für ADELE-fremde Einschreibungen, Moodle-Core-Fork. Backup/Restore der Tool-Konfiguration ist im Pflichtenheft ausdrücklich zu behandeln; kein stilles Kopieren von fremden IDs.

## 7. Abnahme und Liefergegenstände

- [ ] Alle Muss-Anforderungen L01–L14 fachlich freigegeben und über prüfbare AK nachgewiesen; Entscheidungen D01–D10 dokumentiert; Kurs-Opt-in und Ausschreibungs-/Neueinschreibungssemantik mit Negativtests belegt.
- [ ] Installierbares Admin-Tool, kursspezifische Konfiguration, automatischer Abgleich und verständliche Betriebs-/Nutzerdokumentation.
- [ ] Native Moodle-Oberflächen für manuelles Entfernen/Verschieben und Umbenennen funktionieren auch bei aktivierter Automatik nachweislich.
- [ ] Vollständige CI auf konsistenten Commit-SHAs aller vier Plugins; keine Pflicht-Skips; Rohprotokolle und Testmatrix archiviert.
- [ ] Kein stiller Eingriff in Einschreibung, ADELE-Policy oder bestehende Gruppen; alle destruktiven Aktionen nachvollziehbar und begrenzt.

**Nächster Schritt:** technische Umsetzung gemäß separatem Pflichtenheft Version 1.1. Die fachlichen Entscheidungen D01–D10 liegen vor; Implementierungs- und Testnachweise bleiben offen. Die genaue historische Herkunft eines Teilnehmenden darf nicht ohne nachgewiesene Datenbasis behauptet werden.
