# HW20 Workflow – Inventory und Provisionierung

**Stand:** 23.12.2026  
**Branch:** `feature/dev-environment`  
**Zweck:** Reproduzierbare Schritt-für-Schritt-Dokumentation des Inventory-Aufrufs und der anschließenden Provisionierung auf der realen IP-Symcon-Symbox.

Diese Anleitung dokumentiert den praktischen Ablauf des Symcon-Testskripts `HW20_Workflow_Inventory`. Das Skript ist ein Diagnose- und Arbeitsgerüst. Es soll schrittweise erweitert werden und später als Vorlage für weitere spezielle HW20-Anwendungsskripte dienen. Die einzelnen Abschnitte und ihre Ergebnisse sind deshalb nachvollziehbar zu dokumentieren.

## 1. Geltungsbereich und Sicherheitsgrenzen

- Der hier dokumentierte Aufruf verwendet die vorhandene Instanz `HW20_HueBridge` für die Bridge `PENTHAUS`.
- Der Test stößt ein vollständiges Inventory-Update einschließlich der anschließenden Provisionierung an.
- Der Inventory-Scanner selbst bleibt read-only und liefert seine Scan-Ergebnisse als Array. Er erhält keine eigene automatische JSON-Datei- oder Symcon-Variablen-Persistenz.
- Das Modul darf im Rahmen der Provisionierung nur bereits vorhandene Device- und Zone-Kategorien aktualisieren. Fehlende Kategorien werden übersprungen; der ProvisioningManager legt keine neuen übergeordneten Kategorien an.
- Bestehende Ident-Konventionen und vollständige Hue-Resource-IDs bleiben unverändert.
- Vor einem erneuten Lauf ist zu beachten, dass `update_inventory=true` das Inventory aktualisiert und speichert. Für einen späteren Fehlerfalltest ist deshalb vorher eine Sicherung des bestehenden `HueInventory` erforderlich.

## 2. Testvoraussetzungen

| Einstellung | Wert |
|---|---|
| IP-Symcon-Modulinstanz | `51040` |
| Bridge-Key | `PENTHAUS` |
| Aufrufvariable | `APIRequest` |
| Antwortvariable | `APIResponse` |
| Testskript | `HW20_Workflow_Inventory` |

Die Variablen `APIRequest` und `APIResponse` werden im Testskript über ihren Ident innerhalb der Bridge-Instanz ermittelt. Die Instanz-ID und der Bridge-Key sind vor einem Test auf einer anderen Installation anzupassen.

## 3. Schritt-für-Schritt-Ablauf

### Schritt 1 – Request festlegen

Der Test verwendet folgenden Request:

```json
{
  "bridge": "PENTHAUS",
  "update_inventory": true
}
```

Bedeutung:

- `bridge`: Eindeutiger Bridge-Key der zu aktualisierenden Hue-Bridge.
- `update_inventory`: Fordert das vollständige Inventory-Update an. Nach erfolgreicher Erfassung und Speicherung wird die Provisionierung angestoßen.

### Schritt 2 – Request- und Response-Variablen auflösen

Das Testskript ermittelt innerhalb der Instanz `51040` die Variablen über ihre Idents:

- `APIRequest`: nimmt den JSON-Request entgegen.
- `APIResponse`: enthält die JSON-Antwort des Moduls.

Der Request wird mit `json_encode()` in einen JSON-String umgewandelt.

### Schritt 3 – Modulaufruf ausführen

Der Aufruf erfolgt über die öffentliche Symcon-Aktion:

```php
IPS_RequestAction($BridgeInstanceID, 'APIRequest', $RequestJSON);
```

Für den dokumentierten Test sind `$BridgeInstanceID = 51040` und `$RequestJSON` der in Schritt 1 gezeigte Request.

### Schritt 4 – APIResponse lesen und dekodieren

Nach dem Aufruf liest das Skript den Inhalt der Variable `APIResponse` mit `GetValueString()` und dekodiert ihn mit `json_decode()`.

Für die Auswertung sind insbesondere diese Felder maßgeblich:

- `ok`: Ergebnis des Inventory-Updates.
- `saved`: ob das Inventory gespeichert wurde.
- `updated`: Zeitpunkt der Aktualisierung.
- `bridges`: erkannte Geräte-, Raum- und Zonenzahlen je zurückgemeldeter Bridge.
- `bridge_count`: Anzahl der konfigurierten bzw. berücksichtigten Bridges gemäß Modulantwort.
- `provisioning_ok`: Gesamtergebnis der anschließenden Provisionierung.
- `provisioning.<BRIDGE>.devices_created / devices_updated / devices_skipped`: Ergebnis der Device-Provisionierung.
- `provisioning.<BRIDGE>.zones_created / zones_updated / zones_skipped`: Ergebnis der Zone-Provisionierung.
- `provisioning.<BRIDGE>.inventory`: Einzelliste mit Name, Ressourcentyp, vollständiger Hue-ID, Symcon-Ident, Kategorieverfügbarkeit und Aktion.

### Schritt 5 – Ergebnis richtig bewerten

Die drei Statusfelder dürfen nicht gleichgesetzt werden:

| Feld | Aussage |
|---|---|
| `ok` | Inventory-Aktualisierung erfolgreich |
| `saved` | Inventory gespeichert |
| `provisioning_ok` | anschließende Provisionierung erfolgreich |

Ein Lauf mit `ok=true` und `saved=true`, aber `provisioning_ok=false`, ist daher kein vollständig erfolgreicher Gesamtlauf. In diesem Fall ist das Inventory bereits gespeichert; ein Provisionierungsfehler rollt das Inventory nicht automatisch zurück.

### Schritt 6 – Einzelobjekte und übersprungene Kategorien prüfen

In der Liste `provisioning.<BRIDGE>.inventory` gilt:

- `action = updated`: passendes Symcon-Kategorieobjekt war vorhanden und wurde aktualisiert.
- `action = skipped` bei `category_exists = false`: die passende Symcon-Kategorie fehlt und wurde gemäß Architekturentscheidung nicht automatisch angelegt.
- `created` wäre nur für die jeweils ausdrücklich unterstützten untergeordneten Provisionierungsobjekte zu interpretieren; die hier dokumentierten Zähler `devices_created` und `zones_created` beziehen sich auf die vom Modul ausgewiesenen Device-/Zone-Provisionierungsergebnisse.

Die übersprungenen Einträge sind kein Fehler, sofern die betreffenden Kategorien bewusst noch nicht in Symcon angelegt wurden.

## 4. Symbox-Test vom 23.12.2026 – erfolgreicher Gesamtlauf

**Ausführung:** 23.12.2026, 21:25:54 Uhr (+01:00)  
**Instanz:** 51040  
**Bridge:** PENTHAUS

### 4.1 Rückgemeldete Gesamtwerte

| Kennzahl | Ergebnis |
|---|---:|
| `ok` | `true` |
| `saved` | `true` |
| `provisioning_ok` | `true` |
| `bridge_count` | 2 |
| Devices | 41 |
| Rooms | 8 |
| Zones | 20 |

Die Bridge-Zusammenfassung der Antwort enthält PENTHAUS mit 41 Devices, 8 Rooms und 20 Zones. `bridge_count=2` ist die separate Gesamtangabe aus der Modulantwort.

### 4.2 Provisionierung PENTHAUS

| Ressourcentyp | Erstellt | Aktualisiert | Übersprungen |
|---|---:|---:|---:|
| Devices | 0 | 35 | 6 |
| Zones | 0 | 3 | 17 |
| **Gesamt** | **0** | **38** | **23** |

Damit wurden 35 vorhandene Device-Kategorien und 3 vorhandene Zone-Kategorien aktualisiert. Sechs Devices und 17 Zones wurden übersprungen, weil für sie keine passende Symcon-Kategorie vorhanden war. Es wurden keine neuen übergeordneten Device-/Zone-Kategorien angelegt.

### 4.3 Bewertung

Der Gesamtlauf ist erfolgreich:

- Inventory erfolgreich aktualisiert und gespeichert.
- Capability-Auswertung erfolgreich durchlaufen.
- Provisionierung erfolgreich abgeschlossen.
- Vorhandene Kategorien aktualisiert.
- Fehlende Kategorien entsprechend der vereinbarten Architektur übersprungen.
- Die vollständigen Hue-Resource-IDs sind in den zurückgegebenen Idents enthalten.

Der vollständige Request und die vollständige APIResponse dieses Laufs sind im zugehörigen Testprotokoll vom 23.12.2026 abgelegt.

## 5. Fehleranalyse und behobener Capability-Fehler

Beim vorherigen Lauf am 23.12.2026 um 21:09:49 Uhr waren:

- `ok=true`
- `saved=true`
- `provisioning_ok=false`

Die Provisionierung meldete:

```
Ungültiger Capability-Datensatz für Light ok.
```

Ursache war, dass ein einzelner Capability-Datensatz direkt an `GetCommonFeatures()` übergeben wurde. Diese Methode erwartet eine Sammlung von Capability-Datensätzen, indiziert über die jeweilige Hue Light Resource ID. Sie interpretierte deshalb das Feld `ok` des einzelnen Datensatzes fälschlich als Resource-ID.

Der abgestimmte Minimalpatch in `HW20_HueProvisioningManager.php` verpackt den einzelnen Datensatz an beiden Aufrufstellen in eine Sammlung mit der vollständigen Light Resource ID als Schlüssel. Die gemeinsame Capability-Auswertung bleibt unverändert.

**GitHub-Commit:** `2635611e133a092b8c977313acf3084478dc150f`  
**Geänderte Datei:** `HW20_HueBridge/HW20_HueProvisioningManager.php`

Nach lokaler Syntaxprüfung, PHPStan und PHPUnit (vom Nutzer als fehlerfrei bestätigt) wurde ausschließlich diese PHP-Datei auf die Symbox übernommen. Der anschließende Inventory-Lauf um 21:25:54 Uhr bestätigte die erfolgreiche Provisionierung.

## 6. Nächster geplanter Test – nicht erreichbare Bridge

Der erfolgreiche Normalfall ist bestätigt. Als nächster separater Test ist der Fehlerfall einer vorübergehend nicht erreichbaren konfigurierten Hue-Bridge vorgesehen.

**Vorbereitung:**

1. Aktuellen Wert der bestehenden `HueInventory`-Variable sichern.
2. Sicherstellen, dass die zu testende Bridge vorübergehend nicht erreichbar ist.
3. Den gleichen Inventory-Aufruf kontrolliert ausführen.
4. APIResponse vollständig sichern und auswerten.
5. Den Wert von `HueInventory` mit der vorherigen Sicherung vergleichen.

**Erwartetes Ergebnis gemäß Projektentscheidung:**

- `ok = false`
- `saved = false`
- Die bestehende `HueInventory`-Variable bleibt unverändert.

Dieser Fehlerfalltest ist noch nicht durchgeführt und darf erst nach gesicherter Ausgangslage erfolgen.

## 7. Dokumentations- und Arbeitsregeln für weitere Workflow-Schritte

- Jeder Workflow-Schritt erhält eine eindeutige Überschrift, Zweck, Voraussetzungen, konkrete Eingaben/Aufrufe, erwartete Ergebnisse und tatsächliche Testergebnisse.
- Jeder Symbox-Test wird mit Datum/Uhrzeit, Instanz, Bridge-Key, Request, vollständiger Response, Statusbewertung und offenen Punkten protokolliert.
- Soll- und Ist-Ergebnis werden getrennt dargestellt.
- Fehlgeschlagene Läufe bleiben als Historie erhalten; sie werden nicht durch spätere erfolgreiche Läufe überschrieben.
- Codeänderungen werden erst nach Prüfung des aktuellen GitHub-Stands und ausdrücklicher Abstimmung vorgenommen.
- Nach einer Codeänderung werden Commit, betroffene Dateien, lokale Prüfungen, Symbox-Übernahme und Symbox-Ergebnis getrennt dokumentiert.
- Der Workflow wird schrittweise erweitert. Es werden keine späteren Schritte als erledigt markiert, bevor der jeweilige Test tatsächlich ausgeführt und bewertet wurde.


## 8. Dauerhafte Provisioning-Übersicht im HW20_Core

**Stand:** 25.12.2026 – Implementierung auf `feature/dev-environment`; Symbox-Test noch ausstehend.

### 8.1 Zweck

Die Liste der vorhandenen und fehlenden Hue-Objekte ist nicht mehr ausschließlich in `APIResponse` verfügbar. Nach einem Inventory-Lauf wird sie zusätzlich in der zentralen Core-Variable abgelegt. Damit bleibt sie auch nach anderen Requests griffbereit.

### 8.2 Wo ist die Liste zu finden?

1. Im Symcon-Objektbaum die einzige Instanz `HW20_Core` öffnen.
2. Unter dieser Instanz die Stringvariable **Hue Provisioning Overview** suchen.
3. Den Variableninhalt öffnen. Er enthält das JSON mit allen Bridges.

Die Variable hat den Ident `HueProvisioningOverview`. Sie liegt direkt unter `HW20_Core`, nicht unter einer einzelnen `HW20_HueBridge`-Instanz.

### 8.3 Aufbau und Bedeutung

Je Bridge enthält die JSON-Struktur zwei Listen:

- `existing`: Symcon-Kategorieobjekt ist vorhanden. Jeder Eintrag enthält `ident`, `name` und `symcon_id`.
- `missing`: erwartetes Symcon-Kategorieobjekt fehlt. Jeder Eintrag enthält `ident` und `name`.

Die Bridges werden alphabetisch sortiert. Innerhalb jeder Bridge kommt `existing` vor `missing`; beide Listen sind nach Name sortiert.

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
  }
}
```

### 8.4 Inventory-Aufruf und Aktualisierung

Für den vollständigen Lauf über alle konfigurierten Bridges wird `bridge` weggelassen:

```php
$Request = [
    'update_inventory' => true
];
```

Ein gezielter Lauf kann weiterhin mit Bridge-Key erfolgen:

```php
$Request = [
    'bridge' => 'PENTHAUS',
    'update_inventory' => true
];
```

Auch bei einem gezielten Bridge-Lauf wird die Übersicht anschließend für alle Bridges des vollständigen resultierenden zentralen Inventory neu aufgebaut. Die anderen Bridges bleiben somit in der Übersicht enthalten.

### 8.5 Statuskontrolle

In der `APIResponse` sind zusätzlich diese Felder zu prüfen:

| Feld | Erwartung / Bedeutung |
|---|---|
| `overview_saved` | `true`, wenn die neue Übersicht gespeichert wurde |
| `overview_errors` | Leeres Array bei erfolgreicher Erstellung; sonst Fehlerbeschreibung |

Die Felder sind unabhängig von `ok`, `saved` und `provisioning_ok`. Ein erfolgreich gespeichertes Inventory wird nicht zurückgerollt, wenn die abgeleitete Übersicht nicht erzeugt werden konnte. In diesem Fall bleibt der vorherige Inhalt der Core-Variable erhalten.

### 8.6 Fehlende Kategorie anlegen und erneut prüfen

1. In der Liste `missing` den gewünschten Eintrag auswählen.
2. Den vollständigen Wert aus `ident` exakt übernehmen.
3. Den zugehörigen Symcon-Kategorieeintrag mit dem dokumentierten Namen aus `name` und diesem Ident manuell anlegen.
4. Beim nächsten Inventory-Lauf wird die Kategorie anhand ihres Idents gesucht.
5. Bei erfolgreicher Erkennung erscheint der Eintrag unter `existing` und enthält zusätzlich seine aktuelle `symcon_id`.

Die Provisionierung legt weiterhin keine übergeordneten Kategorien automatisch an. Die Übersicht dokumentiert nur den Bestand und verändert keine Symcon-Objektstruktur.

### 8.7 Technische Referenz

Das JSON-Schema, die Erkennungsregeln, die Datenhoheit und die Fehlerbehandlung sind ausführlicher in `HW20_PROVISIONING_OVERVIEW.md` dokumentiert.


## 9. Manuelle und zyklische Auslösung über einen gemeinsamen Worker

**Stand:** 27.12.2026 – manueller Ereignisweg auf der Symbox praktisch ausgelöst; Version 1.3 des Workers auf GitHub eingecheckt. Abschließende Tests stehen noch aus.

### 9.1 Gemeinsamer Worker

Beide Auslöser verwenden direkt das normale IP-Symcon-Skript
`HW20_Event_InventoryUpdate.php` (Symcon-Script-ID in der aktuellen Installation:
`44113`). Das Skript führt den Request `update_inventory=true` über die
konfigurierte `HW20_HueBridge`-Instanz aus und wertet die zugehörige
`APIResponse` aus.

### 9.2 Manueller Auslöser

- Integer-Variable `Hue Inventory aktualisieren`, ID `43587`.
- Keine Custom Action an der Variable.
- Ausgelöstes Ereignis mit Bedingung **Bei bestimmtem Wert = 1**.
- Ereignisaktion startet direkt Script 44113. In der Symbox wurde dafür
  alternativ die PHP-Aktion `IPS_RunScript(44113);` eingerichtet.
- Das Ereignis wurde auf der Symbox ausgelöst. Die Variablen
  `HueInventory`, `HueCapabilities` und `HueProvisioningOverview`
  wurden danach aktualisiert; eine sichtbare Fehlermeldung trat nicht auf.

### 9.3 Zurücksetzen des Triggers

Worker-Version 1.3 setzt die Trigger-Variable 43587 im `finally`-Block auf 0.
Da das Ereignis ausschließlich auf Wert 1 reagiert, darf das Zurücksetzen auf
0 keinen zweiten Inventory-Lauf auslösen. Der Test dieses Verhaltens auf der
Symbox steht noch aus.

### 9.4 Zyklischer Auslöser

Das vorhandene zyklische Ereignis soll den Worker 44113 direkt starten,
täglich um 03:00 Uhr. Ein zusätzliches Tages-Auslöseskript oder ein Aufruf
über `RequestAction()` auf der Trigger-Variable ist nicht mehr vorgesehen.
Der direkte zyklische Start ist noch separat zu konfigurieren bzw. zu testen.

### 9.5 Änderungen und offene Punkte

- Worker-Datei: `HW20_HueBridge/SymconScripts/EventHandlers/HW20_Event_InventoryUpdate.php`
- Worker-Version: 1.3
- Commit: `a8649f49011c3f5cf71735c862a118459a8e9e77`
- Projektstatus-Dokumentation: Commit `812a35597f2ea5261612705c2809d2f426f74d59`
- Die nicht mehr benötigten Dateien `HW20_Action_InventoryUpdate.php` und
  `HW20_Event_InventoryDaily.php` wurden laut Nutzer im lokalen Git-Klon
  gelöscht. Ob diese Löschungen bereits auf den Remote-Branch übertragen
  wurden, ist nicht geprüft.
- Die alten Symcon-Skriptobjekte sollen erst nach erfolgreichem Test der
  neuen manuellen und zyklischen Auslöser gelöscht werden.
- Vor dem nächsten Test Worker-Version 1.3 auf die Symbox übertragen.
- Anschließend prüfen: manueller Start, Trigger-Reset auf 0, kein zweiter
  Lauf durch den Reset und separater zyklischer Start.
