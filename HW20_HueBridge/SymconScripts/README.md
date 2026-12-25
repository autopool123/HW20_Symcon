# SymconScripts

Dieses Verzeichnis enthält eigenständige PHP-Skripte, die als Skriptobjekte
in IP-Symcon angelegt und ausgeführt werden.

Die Skripte ergänzen das Modul `HW20_HueBridge`, sind aber keine Bestandteile
der automatisch geladenen Moduldateien.

## Verzeichnisstruktur

- `Workflows/`: Manuell oder gezielt gestartete fachliche Abläufe und Tests, einschließlich kontrollierter Datenmigrationen.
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
