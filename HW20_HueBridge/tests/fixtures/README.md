# HW20 HueBridge – Testdaten (Fixtures)

Dieser Ordner enthält reproduzierbare, statische Testdaten für Entwicklung,
Validierung und Regressionstests der HW20_HueBridge.

## Zweck

- Größere JSON-Beispiele außerhalb des Chatverlaufs bereitstellen.
- Datenstrukturen gezielt gegen aktive Definitionen und die Projektdokumentation prüfen.
- Fehlerfälle reproduzierbar machen, ohne jedes Mal reale Hue-Abfragen auszuführen.
- Testdaten eindeutig von produktiven Laufzeitdaten und Zugangsdaten trennen.

## Ablage

Hier liegen ausschließlich Testeingaben und anonymisierte Beispieldaten.

Vorgesehene Bereiche (Dateien werden erst angelegt, wenn passende reale Testdaten
vorliegen):

- `inventory/`: normalisierte Inventory-Beispiele für Devices, Rooms und Zones.
- `huedata/`: anonymisierte HueData-Beispiele für Geräte und Gruppen.
- `api/`: anonymisierte APIRequest-/APIResponse-Beispiele.
- `sse/`: anonymisierte SSE-Ereignisse und partielle Updates.

Die Unterordner werden bei Bedarf durch ihre jeweiligen Dateien angelegt.

## Regeln für Testdaten

1. Keine Bridge-Keys mit geheimem Inhalt, API-Usernamen, Tokens, Passwörter,
   privaten Schlüssel oder sonstige Zugangsdaten einchecken.
2. Reale IP-Adressen, persönliche Gerätenamen und andere private Angaben vor
   dem Commit anonymisieren, sofern sie für den Test nicht zwingend erforderlich sind.
3. JSON-Dateien müssen syntaktisch gültig und UTF-8-kodiert sein.
4. Jede größere Fixture-Datei soll kurz dokumentieren, woher sie stammt,
   welchen Sachverhalt sie abbildet und ob sie anonymisiert oder synthetisch ist.
5. Rohantworten der Hue-API klar als Rohdaten kennzeichnen. Normalisierte
   Inventory-Beispiele dürfen nicht mit HueData oder Live-Zuständen vermischt werden.
6. Testdaten sind keine produktiven Konfigurationsdateien und werden vom Modul
   nicht automatisch geladen.

## Namenskonvention

Dateinamen beschreiben Inhalt und Zweck, zum Beispiel:

- `inventory/devices_complete.json`
- `inventory/rooms_zones_membership.json`
- `huedata/device_with_optional_fields.json`
- `api/test_fetch_inventory_success.json`
- `sse/connectivity_partial_update.json`

Für Fehlerfälle kann der Dateiname den erwarteten Fehler benennen, zum Beispiel
`inventory/duplicate_device_id.json`.

## Verwendung in der Zusammenarbeit

Im Chat genügt künftig der Repository-Pfad und die gewünschte Prüfung, zum Beispiel:

`HW20_HueBridge/tests/fixtures/inventory/devices_complete.json`

Die Datei wird dann direkt aus dem vereinbarten GitHub-Branch gelesen und geprüft.
