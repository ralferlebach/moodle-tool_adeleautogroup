# local_adele: öffentliche Lese-API „Lernpfade mit Kurs X als Knoten“

**Status: umgesetzt in local_adele 2026120100 (#20)** – `enrol_state::get_learningpaths_with_node_course()`,
`get_node_courseids_of_learningpath()`, `get_node_courseids_of_path()`, `get_host_embeddings_for_paths()`,
`get_learningpath_names()`; mod_adele `host_policy::get_embeddings_for_paths()`. AutoGroup nutzt sie
seit 2026120100 (`adele_adapter::MIN_VERSION`), der Tabellen-Lesezugriff ist entfernt.

**Herkunft:** tool_adeleautogroup 0.1.0-dev (2026112800), Pflichtenheft v1.1 Abschnitt 2 und 2.2.
**Art:** Feature (reine Lese-API), keine Verhaltensänderung in ADELE.

## Befund (belegt)

Für die Strukturerkennung braucht AutoGroup die vollständige Menge der Lernpfade, in denen ein Kurs
Z ein Knotenkurs ist – auch solcher, in die noch niemand eingeschrieben ist (T01). `local_adele`
bietet dafür keine öffentliche Funktion:

- `enrol_state::get_entitled_courseids(lpid, userid)` geht vom Pfad und einer Person aus.
- `enrol_state::get_learningpaths_embedded_in_course()` beantwortet die Host-Frage (mod_adele), nicht
  die Knotenfrage.
- `learning_paths::get_learning_path_by_id()` liefert einen Pfad, keine inverse Suche.

AutoGroup liest deshalb `local_adele_learning_paths` **lesend** und wertet jeden Pfad mit
`\mod_adele\local\host_policy::get_node_courseids($lp, '3')` aus (ADELEs eigene Knotenlogik).
Das ist korrekt, koppelt aber an das Tabellenformat (`json`) und ist linear in der Zahl der Pfade.

## Vorschlag

```php
/**
 * Learning paths in which a course is a node course (any node), whether or not anyone is enrolled.
 *
 * @param int $courseid
 * @return int[] learning path ids, ascending, distinct
 */
public static function get_learningpaths_with_node_course(int $courseid): array;
```

Optional als Batch-Variante `get_node_courses_of_paths(array $lpids): array` (lpid ⇒ int[]).

## Abnahme

- [ ] Funktion in `local_adele\enrol_state` (oder `learning_paths`), dokumentiert als stabiler Vertrag.
- [ ] PHPUnit: Pfad mit Kurs in mehreren Knoten (dedupliziert), Pfad ohne Einschreibungen, gelöschter Pfad.
- [ ] Danach stellt AutoGroup den Adapter darauf um und hebt seine Abhängigkeit an.
