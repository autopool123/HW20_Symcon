# SymconScripts

Dieses Verzeichnis enthält eigenständige PHP-Skripte, die als Skriptobjekte
in IP-Symcon angelegt und ausgeführt werden.

Die Skripte ergänzen das Modul `HW20_HueBridge`, sind aber keine Bestandteile
der automatisch geladenen Moduldateien.

## Verzeichnisstruktur

- `Workflows/`: Manuell oder gezielt gestartete fachliche Abläufe und Tests.
- `Maintenance/`: Wartungs- und Diagnose-Skripte.
- `EventHandlers/`: Skripte, die durch IP-Symcon-Ereignisse gestartet werden.

Unterverzeichnisse werden bei Bedarf angelegt.

## Regeln

- Die hier abgelegten Skripte werden versioniert und lokal geprüft.
- Änderungen an Skripten erfolgen zuerst im Repository und werden anschließend
  kontrolliert nach IP-Symcon übertragen.
- Test- und Workflow-Skripte dürfen nur die in ihrer Beschreibung festgelegten
  Aufgaben ausführen.
- Zugangsdaten und andere Geheimnisse gehören nicht in dieses Verzeichnis.
- Die Git-Historie dient zur Nachverfolgung früherer Versionen; separate
  Kopien alter Skriptversionen werden nicht als Archiv angelegt.

## Workflows

Workflow-Skripte werden in IP-Symcon als eigenständige Skriptobjekte angelegt.
Ihre Konfiguration (z. B. Instanz-IDs) ist vor der Ausführung zu prüfen.


## Zentrale Datenhaltung

Frameworkweite Datenbestände liegen in der einzigen Instanz von `HW20_Core`.
`HueInventory` enthält das gemeinsame Inventory aller konfigurierten Hue-Bridges;
`HueCapabilities` enthält die dazugehörigen Capability-Daten aller Bridges.
Die einzelnen `HW20_HueBridge`-Instanzen verwalten nur ihre API-Kommunikation
und greifen für diese gemeinsamen Daten auf die Variablen der Core-Instanz zu.
Es darf genau eine `HW20_Core`-Instanz existieren.


## EventHandler – zyklische und manuelle Inventory-Aktualisierung

Die manuelle und die zyklische Aktualisierung starten direkt dasselbe normale
Worker-Skript `HW20_Event_InventoryUpdate.php`.

### Manueller Start

- Integer-Trigger-Variable: `Hue Inventory aktualisieren`, ID `43587`.
- Die Variable besitzt **keine Custom Action**.
- Ein aktiviertes ausgelöstes Ereignis reagiert auf **Bei bestimmtem Wert = 1**.
- Die Ereignisaktion startet direkt den Worker `HW20_Event_InventoryUpdate`
  (Symcon-Script-ID `44113`). Alternativ ist der dokumentierte PHP-Aufruf
  `IPS_RunScript(44113);` funktional gleichwertig.
- Das Worker-Skript setzt die Trigger-Variable in seinem `finally`-Block
  wieder auf 0. Der Wert 0 erfüllt die Ereignisbedingung nicht und startet
  deshalb keinen zweiten Lauf.

### Zyklischer Start

Das vorhandene zyklische Ereignis soll den Worker `HW20_Event_InventoryUpdate`
direkt starten, täglich um 03:00 Uhr. Ein separates tägliches Auslöseskript
und ein Aufruf über `RequestAction()` auf der Trigger-Variable sind dafür
nicht mehr erforderlich.

### Worker-Konfiguration

Die Bridge-Auswahl steht im Konfigurationsblock des Worker-Skripts:

- `$BridgeInstanceID = 51040`: API-Zugang über diese HW20_HueBridge-Instanz.
- `$BridgeKey = null`: alle konfigurierten Bridges (Standard).
- `$BridgeKey = 'PENTHAUS'`: nur die angegebene Bridge.

Die konfigurierte `BridgeInstanceID` ist lediglich der API-Zugang zum Modul
und begrenzt den Update-Umfang nicht. Für alle Bridges muss das Request-Feld
`bridge` entfallen.

### Aktueller Einrichtungs- und Teststatus (27.12.2026)

- Das ausgelöste Ereignis für Variable 43587 wurde auf der Symbox angelegt und
  der manuelle Start hat die Inventory-Datenvariablen aktualisiert.
- Die Ereignisbedingung lautet **Bei bestimmtem Wert = 1**.
- Worker-Version 1.3 setzt Variable 43587 nach Abschluss auf 0 zurück.
- Die Übernahme von Version 1.3 auf die Symbox und der abschließende Test des
  automatischen Zurücksetzens stehen noch aus.
- Das zyklische Ereignis soll direkt Script 44113 starten; Konfiguration und
  separater Laufzeittest sind noch zu bestätigen.
- Die Löschung der früheren Action- und Daily-Skripte im lokalen Git-Klon
  wurde vom Nutzer gemeldet. Remote-Commit und Symcon-Bereinigung sind noch
  nicht verifiziert.

Die Skripte sind im Repository versioniert. Die Einrichtung in IP-Symcon
sowie PHP-Syntaxprüfung und Laufzeittest sind davon getrennte Schritte und
müssen nach dem Übertragen auf die Symbox erfolgen.
