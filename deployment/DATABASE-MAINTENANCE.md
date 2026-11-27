# Wartungsseite bei Datenbankausfall

Kann die konfigurierte Datenbankverbindung nicht aufgebaut werden, liefert
CrossChAPP im Browser eine eigenständige Wartungsseite mit seiner normalen
Kopfzeile. Sie benötigt weder Datenbank, Anmeldung noch externe Dienste. Für
`/api/`-Anfragen wird stattdessen JSON mit dem technischen Code
`database_unavailable` ausgegeben. Beide Antworten verwenden HTTP 503,
`Cache-Control: no-store` und `Retry-After: 60`.

Die neuen Seitentexte stehen zentral in `app/locales/de.php` und `en.php`.
`PageTranslations` wählt anhand von `Accept-Language`; der zentrale Rückfall ist
Deutsch. Der Erneut-versuchen-Link erhält die aktuelle origin-relative URL,
einschließlich der gewählten Ansicht bzw. eines Chapter-Kurzlinks. Unsichere
absolute oder protokollrelative Ziele werden verworfen.

Die Behandlung ist auf Fehler beim Verbindungsaufbau begrenzt: MySQL-
Verbindungs-SQLSTATEs bzw. die Transportfehler 2002, 2003, 2005, 2006, 2013 und
2055 sowie SQLite `SQLITE_CANTOPEN`. Falsche Zugangsdaten, fehlende MySQL-Schemata,
SQL-, Programmier- und Migrationsfehler werden nicht als Wartung verborgen.
CLI-Aufrufe behalten die ursprüngliche PDO-Ausnahme. Im HTTP-Ausfallpfad wird
ausschließlich `crosschapp.database_unavailable` protokolliert; PDO-Texte,
Verbindungsdaten und Pfade werden nicht in die Wartungsantwort übernommen.

`GET /api/health.php` prüft die Datenbankverbindung mit `SELECT 1`. Dabei werden
keine Migrationen, Seeds, Tabellen oder SQLite-Dateien angelegt. Der erfolgreiche
Probeaufruf bestätigt Erreichbarkeit, keine vollständige Datenintegrität oder
fachliche Funktionsfähigkeit. Der Wartungsmechanismus startet keine Datenbank
und repariert keine Daten. Ein Datenbankausfall macht dadurch auch den Web-
Healthcheck ehrlich fehlerhaft; das bisherige konstante `ok: true` entfällt.

Lokale Prüfung: `php tests/database-maintenance.php`; zusätzlich gehören die
HTTP-Header, API-JSON-Ausgabe, statischen Styles sowie die DE/EN-Darstellung auf
schmalen und großen Bildschirmen zur Abnahme. Alle Tests verwenden isolierte
lokale Daten. Dieser Patch enthält keine Schemaänderung und keine Migration.
