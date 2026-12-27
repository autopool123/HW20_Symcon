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

Unter `EventHandlers/` liegen drei zusammengehörige Skripte mit klar getrennten Aufgaben:

- `HW20_Action_InventoryUpdate.php`: Custom Action der Integer-Trigger-Variable. Sie übernimmt den Aktionswert, startet den Worker synchron über `IPS_RunScriptWait()` und setzt den Trigger danach wieder auf 0.
- `HW20_Event_InventoryUpdate.php`: normales IP-Symcon-Skript mit der eigentlichen Inventory-Aktualisierung. Es enthält keinen Aktionskontext und verwendet weder `$_IPS['VARIABLE']` noch `$_IPS['VALUE']`.
- `HW20_Event_InventoryDaily.php`: wird durch das tägliche IP-Symcon-Ereignis gestartet und löst die Trigger-Variable über `RequestAction($InventoryUpdateVariableID, 1)` aus.

Die Bridge-Auswahl steht im Konfigurationsblock des normalen Worker-Skripts:

- `$BridgeKey = null`: alle konfigurierten Bridges (Standard).
- `$BridgeKey = 'PENTHAUS'`: nur die angegebene Bridge.

Die konfigurierte `BridgeInstanceID` ist lediglich der API-Zugang zum Modul und begrenzt den Update-Umfang nicht. Für alle Bridges muss das Request-Feld `bridge` entfallen.

Für die Symcon-Einrichtung:

1. Eine Integer-Variable als Trigger anlegen.
2. `HW20_Action_InventoryUpdate.php` als Custom Action dieser Variable zuordnen.
3. Das normale Skript `HW20_Event_InventoryUpdate.php` als Skriptobjekt anlegen und dessen Objekt-ID in `$InventoryUpdateScriptID` des Aktionsskripts eintragen.
4. Die Objekt-ID der Trigger-Variable in `HW20_Event_InventoryDaily.php` eintragen.
5. Das zyklische Ereignis täglich auf 03:00 Uhr einstellen.

Die Skripte sind im Repository versioniert. Die Einrichtung in IP-Symcon sowie PHP-Syntaxprüfung und Laufzeittest sind davon getrennte Schritte und müssen nach dem Übertragen auf die Symbox erfolgen.
