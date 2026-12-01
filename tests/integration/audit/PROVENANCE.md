# Herkunft der Audit-Werkzeuge

Die drei Dateien in diesem Verzeichnis stammen unverändert aus
`ADELE_AutoGroup_0.1.0_Audit_Nachweise_20261201.zip` (Audit vom 01.12.2026). Sie sind die
lesenden Nachweiswerkzeuge des Auditors; die Integrations-CI ruft sie nur auf und ändert sie nicht.

| Datei | SHA-256 |
|---|---|
| `AG_snapshot.sh` | `aa7555d9d9c2217a442db47cf8ca9b71877b59c878d443c928784f79b38de07f` |
| `AG_snapshot.sql` | `d57b2bfccf616db8f6697ad241922fe5e1a2cfa5d57d2c9cbcaaaac6b6f0de04` |
| `AG_release_compare.sh` | `c80a096015eff994ca0a9d8158d4c4bbf821850c05ff3e509e275215be3cc5dc` |

`tests/integration/run.sh` prüft diese Prüfsummen vor jedem Lauf (`sha256sum -c`) und bricht ab,
wenn eine Datei verändert wurde. Neue Fassungen des Auditors werden als Ganzes ersetzt, zusammen
mit dieser Tabelle.

`AG_snapshot.sql` kennt die Spalte `errors` der Lauf-Tabelle (neu in 2026120100) nicht; die
RUN-Zeilen zeigen sie deshalb nicht. Das ist gewollt: die Werkzeuge bleiben die des Auditors.
