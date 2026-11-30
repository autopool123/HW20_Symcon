# HW20_Core

Zentrale Basiskomponente des HW20-Frameworks.

`HW20_Core` stellt gemeinsame Konfigurationsinformationen für die weiteren HW20-Module bereit. In der ersten Ausbaustufe liegt der Schwerpunkt auf der zentralen Hue-Umgebung und der Verwaltung der Bridge-Konfigurationen.

## Inhaltsverzeichnis

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanz in Symcon](#4-einrichten-der-instanz-in-symcon)
5. [Statusvariablen und Profile](#5-statusvariablen-und-profile)
6. [Visualisierung](#6-visualisierung)
7. [PHP-Schnittstelle](#7-php-schnittstelle)

## 1. Funktionsumfang

Das Modul übernimmt zentrale Aufgaben innerhalb des HW20-Frameworks.

Aktueller Funktionsumfang:

- Laden der zentralen HW20-Secrets.
- Bereitstellung der Hue-Bridge-Konfiguration.
- Verwaltung der Konfiguration mehrerer Hue Bridges.
- Prüfung der Hue-Umgebung über einen integrierten Test-Button.
- Bereitstellung einer gemeinsamen Konfigurationsbasis für weitere HW20-Module.

Unterstützte Hue Bridges:

| Schlüssel | Bezeichnung |
|---|---|
| SPA | Hue-SPA-002-66 |
| PENTHAUS | Hue-Penthaus-40 |

Die Zugangsdaten werden ausschließlich im zentralen Secrets-Skript verwaltet. Sie werden nicht in der Modulkonfiguration gespeichert.

## 2. Voraussetzungen

- IP-Symcon ab Version 7.1
- Installierte HW20_Symcon-Modulbibliothek
- Vorhandene HW20-Objektstruktur
- Vorhandenes Skript `HW20_Secrets`

Erforderliche Objektstruktur:

```text
Wurzel (ID 0)
└── globalObjects
    └── HW20_Secrets
```

Das Skript `HW20_Secrets` muss folgende Konstanten bereitstellen:

- `HW20_HUE_SPA_BRIDGE_IP`
- `HW20_HUE_SPA_API_USER`
- `HW20_HUE_PH_BRIDGE_IP`
- `HW20_HUE_PH_API_USER`

## 3. Software-Installation

Die Installation erfolgt über die HW20_Symcon-Modulbibliothek.

GitHub-Repository:

https://github.com/autopool123/HW20_Symcon

Alternativ kann die Modulbibliothek über die Modulverwaltung von IP-Symcon eingebunden werden.

## 4. Einrichten der Instanz in Symcon

Unter „Instanz hinzufügen“ kann das Modul `HW20_Core` mithilfe des Schnellfilters gefunden und als Instanz angelegt werden.

Die Instanz benötigt keine zusätzlichen Konfigurationsparameter.

Die Position der Core-Instanz innerhalb des Objektbaums ist unabhängig von der Suche nach den zentralen HW20-Konfigurationsdaten.

### Konfigurationsseite

| Element | Beschreibung |
|---|---|
| Hue Environment testen | Startet die Prüfung der zentralen Hue-Konfiguration. |

### Test der Hue-Umgebung

Über den Button „Hue Environment testen“ werden folgende Prüfungen durchgeführt:

1. Laden des zentralen Secrets-Skripts.
2. Prüfung der erforderlichen Hue-Konstanten.
3. Ermittlung der Konfiguration der Bridge SPA.
4. Ermittlung der Konfiguration der Bridge PENTHAUS.
5. Prüfung auf vollständige Konfigurationsdaten.

Das Ergebnis wird im Debug-Protokoll der Instanz ausgegeben.

API-Zugangsdaten werden dabei nicht im Debug-Protokoll angezeigt.

## 5. Statusvariablen und Profile

Das Modul legt derzeit keine eigenen Statusvariablen oder Variablenprofile an.

## 6. Visualisierung

`HW20_Core` ist ein Hintergrundmodul.

Es stellt keine eigene Visualisierung und keine WebFront-Elemente bereit.

Die Kommunikation mit anderen HW20-Modulen erfolgt über die interne Modulschnittstelle.

## 7. PHP-Schnittstelle

Der Core stellt derzeit folgende öffentliche Methoden innerhalb seiner Modulklasse bereit:

### GetAvailableBridges()

Liefert die Schlüssel der verfügbaren Hue Bridges.

Rückgabe:

```php
[
    'SPA',
    'PENTHAUS'
]
```

### GetBridgeConfig()

Liefert die Konfigurationsdaten einer bestimmten Hue Bridge.

Parameter:

| Parameter | Typ | Beschreibung |
|---|---|---|
| `$bridgeKey` | string | Bridge-Schlüssel `SPA` oder `PENTHAUS` |

Rückgabe:

Ein Array mit folgenden Einträgen:

| Schlüssel | Beschreibung |
|---|---|
| `key` | Bridge-Schlüssel |
| `name` | Bridge-Bezeichnung |
| `ip` | IP-Adresse der Bridge |
| `api_user` | API-Zugangsdaten |

Bei einem unbekannten Bridge-Schlüssel oder einem Fehler beim Laden der Secrets wird `NULL` zurückgegeben.

### LoadSecrets()

Interne Methode zum Laden und Prüfen der zentralen HW20-Secrets.

Diese Methode ist privat und kann nicht direkt von anderen Modulen aufgerufen werden.

---

**Hinweis zum Entwicklungsstand**

Die Schnittstelle wird im Rahmen der Weiterentwicklung des HW20-Frameworks schrittweise erweitert. Weitere gemeinsame Definitionen und Funktionen werden zu einem späteren Zeitpunkt in den Core übernommen.