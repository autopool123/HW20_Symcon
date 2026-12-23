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
