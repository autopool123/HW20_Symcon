# HW20 – Technische Dokumentation der Hue-Provisioning-Übersicht

**Stand:** 25.12.2026  
**Branch:** `feature/dev-environment`  
**Status:** Implementiert, lokale und Symbox-Verifikation noch ausstehend

## 1. Zweck

Die Provisioning-Übersicht stellt dauerhaft dar, welche Hue-Devices und Hue-Zones aus dem zentralen Inventory bereits als Symcon-Objekte vorhanden sind und welche noch fehlen.

Die Übersicht ist unabhängig vom jeweils letzten Request und dessen `APIResponse`. Sie dient als kompakte Bestandsdokumentation und als Arbeitsliste für das manuelle Anlegen fehlender Symcon-Kategorien.

## 2. Datenhoheit

Die Übersicht ist ausdrücklich **keine zweite Inventory-Quelle**:

- `HueInventory` im zentralen `HW20_Core` bleibt die maßgebliche Quelle der Hue-Strukturdaten.
- Die Symcon-Objektstruktur ist die maßgebliche Quelle für das Vorhandensein und die Symcon-Objekt-ID.
- `HueProvisioningOverview` ist eine daraus abgeleitete, jederzeit neu erzeugbare Übersicht.
- `APIResponse` bleibt die Antwort des jeweils letzten Requests und wird nicht als dauerhafte Datenhaltung für diese Übersicht verwendet.

## 3. Zentrale Symcon-Variable

| Eigenschaft | Wert |
|---|---|
| Modul | `HW20_Core` |
| Variablen-Ident | `HueProvisioningOverview` |
| Anzeigename | Hue Provisioning Overview |
| Typ | String |
| Profil | `~TextBox` |
| Position | 92 |

Die Variable wird in `HW20_Core::Create()` und `HW20_Core::ApplyChanges()` registriert. Bei bestehenden Core-Instanzen wird sie dadurch nach einem Modulupdate und anschließendem `ApplyChanges` angelegt.

## 4. JSON-Schema

Die oberste Ebene enthält je Bridge einen Eintrag. Die Bridge-Keys werden alphabetisch sortiert.

Pro Bridge gibt es zwei Listen in fester Reihenfolge:

1. `existing`: bereits vorhandene Symcon-Kategorieobjekte.
2. `missing`: im Inventory vorhandene Hue-Ressourcen, für die das erwartete Symcon-Kategorieobjekt fehlt.

Beispiel:

```json
{
  "PENTHAUS": {
    "existing": [
      {
        "ident": "HUE_PENTHAUS_...",
        "name": "Wohnzimmer Decke",
        "symcon_id": 12345
      }
    ],
    "missing": [
      {
        "ident": "HUE_PENTHAUS_ZONE_...",
        "name": "Terrasse"
      }
    ]
  },
  "SPA": {
    "existing": [],
    "missing": []
  }
}
```

### 4.1 Felder

| Feld | Vorhanden (`existing`) | Fehlend (`missing`) |
|---|---|---|
| `ident` | Ja | Ja |
| `name` | Ja | Ja |
| `symcon_id` | Ja | Nein |

Es werden absichtlich keine Hue-IDs als separates Feld, Ressourcentypen, Capability-Daten, Zustände oder weitere Metadaten dupliziert. Der vollständige technische Ident und der lesbare Objektname reichen für die vorgesehene Dokumentations- und Arbeitsfunktion aus.

Innerhalb von `existing` und `missing` werden die Einträge nach Name sortiert; bei gleichem Namen entscheidet der Ident.

## 5. Ermittlung vorhandener und fehlender Objekte

Die Methode `HW20_HueProvisioningManager::BuildProvisioningOverview(string $BridgeKey, array $BridgeData): array` verarbeitet die normalisierten Bridge-Daten.

Für jedes Device wird der bestehende Ident nach der verbindlichen Konvention gebildet:

`HUE_<BRIDGEKEY>_<NORMALIZED_DEVICE_ID>`

Für jede Zone gilt:

`HUE_<BRIDGEKEY>_ZONE_<NORMALIZED_RESOURCE_ID>`

Die Normalisierung erfolgt mit der vorhandenen `SanitizeIdent()`-Logik. Die vollständige Hue-Resource-ID bleibt Bestandteil des Ident-Verfahrens; die bestehende Normalisierung und Kollisionsprüfung des Inventory-/Provisionierungsablaufs werden nicht ersetzt.

Die Methode sucht das erwartete Objekt unter der zugehörigen Bridge-Kategorie:

- Objekt gefunden und es ist eine Symcon-Kategorie: Eintrag in `existing`, `symcon_id` wird ergänzt.
- Objekt nicht gefunden: Eintrag in `missing`.
- Unter dem erwarteten Ident existiert ein Objekt, das keine Kategorie ist: kontrollierter Fehler. Die Übersicht wird in diesem Fall nicht als vollständig gespeichert.

Die Methode führt keine Anlage, Änderung oder Löschung von Symcon-Objekten aus. Sie liest ausschließlich Inventory-Daten und Symcon-Objektstruktur.

## 6. Aktualisierungszeitpunkt und Vollständigkeit

Nach erfolgreichem Speichern des zentralen Inventory wird die Übersicht neu aufgebaut.

Dabei werden die Bridge-Daten aus dem vollständigen resultierenden Inventory verwendet. Deshalb gilt:

- Vollständiger Request ohne `bridge`: Übersicht für alle im Inventory enthaltenen Bridges.
- Einzel-Bridge-Request mit `bridge`: Die Übersicht wird trotzdem für alle Bridges des resultierenden vollständigen Inventory neu ausgewertet. Das Update einer Bridge darf die Einträge der anderen Bridges nicht aus der Übersicht entfernen.

Die Übersicht wird nur überschrieben, wenn die Auswertung für alle enthaltenen Bridges vollständig war und die JSON-Kodierung erfolgreich abgeschlossen wurde. Bei Fehlern bleibt der vorherige Variableninhalt erhalten.

Die Modulantwort enthält zusätzlich:

- `overview_saved`: `true`, wenn die neue JSON-Übersicht erfolgreich in die Core-Variable geschrieben wurde.
- `overview_errors`: Liste der Fehler bei Ermittlung oder Speicherung; im Erfolgsfall leer.

Ein Fehler beim Erzeugen der Übersicht macht ein bereits erfolgreich gespeichertes Inventory nicht rückgängig. Deshalb sind `ok`, `saved`, `provisioning_ok` und `overview_saved` getrennt zu bewerten.

## 7. Abgrenzung zur Provisionierung

Die Übersicht ändert die bestehende Provisionierungsregel nicht:

- Der ProvisioningManager legt keine übergeordneten Symcon-Kategorien an.
- Vorhandene passende Kategorien werden durch die reguläre Provisionierung aktualisiert.
- Fehlende Kategorien werden übersprungen und in der Übersicht unter `missing` geführt.
- Das manuelle Anlegen der fehlenden Kategorie bleibt ein separater Symcon-Arbeitsschritt.
- Nach dem nächsten Inventory-Lauf wird das Objekt anhand seines Ident erkannt und von `missing` nach `existing` verschoben; zusätzlich wird seine Symcon-ID dokumentiert.

## 8. Implementierte Dateien

| Datei | Aufgabe |
|---|---|
| `HW20_Core/module.php` | Registrierung der zentralen Variable |
| `HW20_HueBridge/HW20_HueProvisioningManager.php` | Aufbau der Bridge-Übersicht und Ermittlung der Symcon-IDs |
| `HW20_HueBridge/module.php` | Aktualisierung und Speicherung nach Inventory-Lauf |

## 9. Verifikation – noch ausstehend

Die Implementierung ist auf GitHub eingecheckt. Vor der Einstufung als praktisch abgeschlossen stehen noch aus:

1. Lokaler PHP-Syntaxcheck der drei geänderten PHP-Dateien.
2. PHPStan und PHPUnit.
3. Synchronisierung der Module auf die Symbox.
4. `ApplyChanges` der zentralen `HW20_Core`-Instanz.
5. Vollständigen Inventory-Lauf ohne `bridge` ausführen.
6. `HueProvisioningOverview` im Core prüfen: Bridge-Reihenfolge, `existing` vor `missing`, korrekte Idents, Namen und Symcon-IDs.
7. Nur eine Bridge aktualisieren und prüfen, dass die Übersicht weiterhin alle Bridges enthält.
8. Eine zuvor fehlende Kategorie nach dem vereinbarten Verfahren anlegen und nach erneutem Inventory-Lauf die Verschiebung von `missing` nach `existing` samt Symcon-ID prüfen.

Bis diese Tests erfolgt sind, lautet der Status: **Implementiert, aber noch nicht praktisch verifiziert.**
