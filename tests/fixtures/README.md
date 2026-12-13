# HW20 – Testdaten (Fixtures)

Dieser Ordner enthält statische, reproduzierbare Testdaten für Entwicklung,
Validierung und Regressionstests. Er liegt bewusst außerhalb des Symcon-Modulordners.

## Struktur

- `api/`: anonymisierte Hue-API-Rohantworten sowie APIRequest-/APIResponse-Beispiele
- `inventory/`: normalisierte Inventory-Beispiele
- `huedata/`: anonymisierte HueData-Beispiele für Geräte und Gruppen
- `sse/`: anonymisierte SSE-Ereignisse und partielle Updates

Unterordner werden angelegt, sobald passende Testdaten vorliegen.

## Regeln

1. Keine Bridge-Zugangsdaten, Tokens, Passwörter oder privaten Schlüssel einchecken.
2. Reale IP-Adressen und persönliche Bezeichnungen anonymisieren, sofern sie für den Test nicht erforderlich sind.
3. JSON-Dateien müssen gültiges UTF-8-JSON sein.
4. Jede Fixture soll Herkunft, Zweck und Anonymisierungsstatus dokumentieren.
5. Rohantworten der Hue-API klar von normalisiertem Inventory, HueData und Live-Zuständen trennen.
6. Diese Dateien sind ausschließlich Testmaterial. Das Symcon-Modul lädt oder verarbeitet diesen Ordner nicht automatisch.

## Verwendung

Im Chat genügt künftig der Repository-Pfad und die gewünschte Prüfung.
