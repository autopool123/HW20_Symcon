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

Unter `EventHandlers/` liegen zwei zusammengehörige Skripte:

- `HW20_Event_InventoryUpdate.php`: Aktionsskript einer Integer-Trigger-Variable. Es ruft den Modulbefehl `update_inventory` über eine konfigurierte `HW20_HueBridge`-Instanz auf.
- `HW20_Event_InventoryDaily.php`: wird durch ein tägliches IP-Symcon-Ereignis gestartet und löst die Trigger-Variable aus. Das Ereignis selbst ist ein IP-Symcon-Objekt und wird nicht durch die PHP-Datei angelegt.

Die Bridge-Auswahl steht im Konfigurationsblock des Aktionsskripts:

- `$BridgeKey = null`: alle konfigurierten Bridges (Standard).
- `$BridgeKey = 'PENTHAUS'`: nur die angegebene Bridge.

Die konfigurierte `BridgeInstanceID` ist lediglich der API-Zugang zum Modul und begrenzt den Update-Umfang nicht. Für alle Bridges muss das Request-Feld `bridge` entfallen.

Für die Symcon-Einrichtung wird eine Integer-Variable angelegt und das Skript `HW20_Event_InventoryUpdate.php` als eigene Aktion zugeordnet. Die Objekt-ID dieser Variable wird anschließend im Konfigurationsblock von `HW20_Event_InventoryDaily.php` eingetragen. Das zyklische Ereignis wird täglich auf 03:00 Uhr eingestellt.

Die Skripte sind im Repository versioniert. Die Einrichtung in IP-Symcon sowie PHP-Syntaxprüfung und Laufzeittest sind davon getrennte Schritte und müssen nach dem Übertragen auf die Symbox erfolgen.
