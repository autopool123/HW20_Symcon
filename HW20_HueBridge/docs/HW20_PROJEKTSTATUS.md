# HW20 – Projektstatus

**Stand:** 09.12.2026  
**Status:** Arbeitsgrundlage für die weitere Entwicklung

> Diese Datei ist der zentrale Einstiegspunkt für den aktuellen Entwicklungsstand.
> Besprochenes gilt nicht automatisch als umgesetzt. Eine Umsetzung wird erst als
> abgeschlossen eingetragen, wenn sie anhand des Quellcodes und – soweit sinnvoll –
> eines Tests bestätigt wurde.

## 1. Aktueller Projektstand

### 1.1 Umgesetzt und getestet

- Die Gruppenfunktionen und die Gruppenverwaltung sind abgeschlossen.
  - Grundlage: aktueller Projektstand laut Nutzer.
  - Die bestehenden Gruppenfunktionen sollen bei der Teach-Entwicklung grundsätzlich
    wiederverwendet und nicht unnötig verändert werden.
- Die neue Klasse `HW20_HueApi.php` wurde in `HW20_HueBridge` integriert.
- `HW20_HueBridge` delegiert die Hue-Kommunikation über die neue API-Klasse.
- Die API-Klasse erhält einen Resolver-Callback zur Auflösung der Bridge-Konfiguration.
- Eine bedarfsgesteuerte Initialisierung der API-Klasse wurde ergänzt.
- Ein GET-Aufruf über `APIRequest` / `APIResponse` wurde erfolgreich getestet
  (HTTP 200, gültige Antwort der Hue Bridge).

### 1.2 Beschlossen, aber noch nicht umgesetzt

- Die Teachfunktion soll in einer eigenen Klasse `HW20_TeachManager.php`
  realisiert werden.
- Die Teachfunktion soll nicht in `HW20_HueDeviceManager` integriert werden.
- `HW20_TeachManager` soll den Teach-Ablauf koordinieren und vorhandene
  Manager-/Modulfunktionen wiederverwenden.
- Die Teach-Klasse soll keine eigene Hue-Verbindung aufbauen.
- Benötigte Hue-API-Funktionen sollen im Zuge der Teach-Entwicklung schrittweise
  in `HW20_HueApi` übertragen und dort bei Bedarf optimiert werden.

### 1.3 Noch offen / nicht als umgesetzt bestätigt

- Anlage und Implementierung von `HW20_TeachManager.php`.
- Festlegung der konkreten Schnittstellen zwischen TeachManager,
  GroupManager, HueDeviceManager, HueBridge und HueApi.
- Auslesen der aktuellen Zustände der für eine Szene relevanten Gruppenmitglieder.
- Aufbau und Aktualisierung der Szenendaten im JSON.
- Backup- und Wiederherstellungsstrategie für die Szenendaten.
- Tests des vollständigen Teach-Ablaufs.
- Weitere Übertragung und Optimierung benötigter Funktionen aus der bisherigen
  Hue-API-Implementierung in `HW20_HueApi`.

## 2. Architekturüberblick

| Komponente | Zuständigkeit / Rolle |
|---|---|
| `HW20_HueBridge` | IP-Symcon-Modul und Orchestrierung der Hue-Bridge-Kommunikation |
| `HW20_HueApi` | Kapselt die HTTP-Kommunikation mit der Hue Bridge |
| `HW20_GroupManager` | Bestehende Gruppenverwaltung; gilt als abgeschlossen |
| `HW20_HueDeviceManager` | Verwaltung bzw. Zuordnung der Symcon-Geräte und ihrer Zustände |
| `HW20_TeachManager` | Geplante eigenständige Klasse zur Koordination des Teach-Ablaufs |

Die genaue Aufgabenteilung und die Methoden-Schnittstellen sind vor der Implementierung
anhand des aktuellen Quellcodes zu prüfen. Die Tabelle beschreibt die vorgesehene
Rollenverteilung, nicht den Nachweis bereits vorhandener Methoden.



### Ergänzte Architekturentscheidung – Gruppenverwaltung

- `HW20_GroupManager` gehört bewusst zu `HW20_Core`, weil Gruppen ein
  herstellerneutrales HW20-Konzept sind.
- `HW20_HueBridge` bleibt für Hue-spezifische Kommunikation und Verarbeitung
  zuständig.
- Die Einbindung des GroupManagers in `HW20_HueBridge/module.php` bleibt
  auskommentiert. Beide Komponenten sind eigenständige IP-Symcon-Module;
  eine Klassenverfügbarkeit über Modulgrenzen hinweg wird nicht durch das
  Include in `HW20_Core/module.php` hergestellt.
- Eine spätere modulübergreifende Nutzung muss über eine ausdrücklich
  definierte Schnittstelle erfolgen. Es wurde in diesem Schritt kein
  Programmcode geändert.

## 3. Nächstes Vorhaben: Teachfunktion

### Ziel

Eine Teachfunktion entwickeln, die anhand der ausgewählten Gruppen die relevanten
Mitglieder und deren aktuelle Zustände ermittelt und daraus die Szenendaten aufbaut
bzw. aktualisiert.

### Geplante Vorgehensweise

1. Aktuelle Projekt- und Klassenstruktur prüfen.
2. Bestehende Gruppenfunktionen und verfügbare Schnittstellen identifizieren.
3. Schnittstellen und Verantwortlichkeiten für `HW20_TeachManager` festlegen.
4. Benötigte Hue-API-Funktionen einzeln identifizieren und bei Bedarf schrittweise
   nach `HW20_HueApi` übertragen bzw. dort optimieren.
5. Zustände der relevanten Gruppenmitglieder ermitteln.
6. Szenendaten aufbauen und validieren.
7. Änderungen erst nach erfolgreicher Sicherung in das Szenen-JSON übernehmen.
8. Teach-Ablauf schrittweise testen und dokumentieren.

## 4. Sicherheitsanforderung für Szenendaten

Vor einer Änderung am bestehenden Szenen-JSON soll eine Sicherung erstellt werden.
Als vorgesehenes Zeitstempelformat wurde `YYYY-MM-DD_HH-MM-SS` besprochen.
Wenn die Sicherung fehlschlägt, darf die Änderung am ursprünglichen JSON nicht
fortgesetzt werden.

Die konkrete Backup-Implementierung und der Umgang mit Wiederherstellung bzw.
Fehlerfällen sind noch festzulegen und zu testen.

## 5. Arbeitsregeln für den Projektstatus

- **Umgesetzt und getestet:** durch Quellcode und/oder dokumentierten Test bestätigt.
- **Beschlossen, aber nicht umgesetzt:** Architektur- oder Funktionsentscheidung,
  für die noch kein fertiger Code vorliegt.
- **Offen / zu prüfen:** noch nicht entschieden, nicht geprüft oder nicht getestet.
- Keine Funktion wird allein deshalb als umgesetzt geführt, weil sie im Chat
  besprochen oder vorgeschlagen wurde.
- Nach jeder Arbeitssitzung werden Änderungen, Testergebnisse und der nächste
  konkrete Arbeitsschritt hier aktualisiert.
- Bei Unsicherheit wird der Status als „zu prüfen“ markiert, statt eine Umsetzung
  zu unterstellen.

## 6. Letzter dokumentierter Stand

**09.12.2026**

- Gruppenfunktionen: abgeschlossen.
- `HW20_HueApi` in `HW20_HueBridge`: integriert und GET-seitig erfolgreich getestet.
- Teach: Architektur und Vorgehensweise besprochen; eine separate Klasse
  `HW20_TeachManager.php` ist vorgesehen.
- Die eigentliche Teach-Implementierung ist noch nicht begonnen bzw. jedenfalls
  nicht als umgesetzt bestätigt.

**Nächster konkreter Schritt:** Die aktuellen Dateien und die tatsächliche
Klassenstruktur prüfen, bevor `HW20_TeachManager.php` angelegt oder bestehender
Code verändert wird.
