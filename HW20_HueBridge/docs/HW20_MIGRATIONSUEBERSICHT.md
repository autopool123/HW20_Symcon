# HW20 – Migrationsübersicht der Hue-Komponenten

**Stand:** 09.12.2026

> Diese Übersicht hält den im Repository geprüften Klassenstand fest. Sie ist noch keine vollständige Alt-gegen-Neu-Migrationsmatrix: Die ursprünglichen HueApi- und DeviceManager-Skriptdateien müssen dafür direkt verglichen werden.

## 1. Migrationsprinzip

Die bisherigen Symcon-Skriptdateien bleiben zunächst als Referenz erhalten. Funktionen werden nach Bedarf einzeln in die neue Klassenstruktur übertragen, angepasst und getestet. Eine erfolgreiche Einzelprüfung bedeutet nicht, dass die gesamte bisherige Funktionsbibliothek migriert ist.

## 2. HW20_HueApi

**Datei:** `HW20_HueBridge/HW20_HueApi.php`  
**Geprüfter Blob-SHA:** `467472f35bb0bdda1e2af5e9770966c5dd7d7f6b`

Aktuell vorhandene öffentliche Methoden:

| Methode | Aufgabe |
|---|---|
| `__construct()` | Resolver-Callback übernehmen |
| `ResolveBridgeConfig()` | Bridge-Konfiguration über den Callback auflösen |
| `HueRequest()` | HTTP-Aufruf für GET, PUT, POST und DELETE |
| `HueRequestMultiple()` | Mehrere GET-Ressourcen nacheinander abfragen |

### Nachgewiesener Test

Die Klasse ist in `HW20_HueBridge` eingebunden. Der Aufrufweg über `APIRequest` / `RequestAction()` und die Delegation an `HW20_HueApi::HueRequest()` wurden mit GET auf die Ressource `light` für die Bridge `PENTHAUS` getestet. Ergebnis: HTTP 200 und gültige Daten.

Nicht durch diesen Test nachgewiesen sind `HueRequestMultiple()`, PUT-/POST-Schreibzugriffe, DELETE sowie die vollständige Übernahme der fachlichen Funktionen aus der bisherigen HueApi-Skriptdatei.

**Weiterer Stand:** Die bisherige HueApi-Skriptdatei enthält zahlreiche weitere Funktionen. Diese sollen bei Bedarf einzeln identifiziert und in die neue Klasse übernommen bzw. dort optimiert werden. Die vollständige Funktionszuordnung Alt → Neu ist noch offen.

## 3. HW20_HueDeviceManager

**Datei:** `HW20_HueBridge/HW20_HueDeviceManager.php`  
**Geprüfter Blob-SHA:** `e0252cc2963d957707f531e59d45a7f7f851b2d2`

Aktuell vorhandene öffentliche Methoden:

| Methode | Aufgabe |
|---|---|
| `ApplyDeviceState()` | Gerätezustand in ein Symcon-Geräteobjekt übernehmen |
| `ApplyPresence()` | Konnektivitätsstatus übernehmen |
| `ApplyGroupState()` | Hue-spezifischen Gruppenzustand übernehmen |
| `NormalizeHueState()` | Hue-Zustandsdaten normalisieren |
| `CreateDeviceData()` | Standardisierte Gerätedaten erzeugen |
| `CreateGroupData()` | Hue-spezifische Gruppendaten erzeugen |
| `MergeDeviceData()` | Gerätedaten zusammenführen |

Die Klasse aktualisiert unter anderem `HueData`, Symcon-Stammdaten und native Variablen. Sie führt selbst keine HTTP-Kommunikation mit der Hue Bridge aus.

Die vollständige Gegenüberstellung mit der bisherigen DeviceManager-Skriptdatei ist noch offen. Erst nach direktem Vergleich können die alten Funktionen belastbar als vollständig übernommen, teilweise übernommen, ersetzt oder noch offen klassifiziert werden.

## 4. Weitere vorhandene Komponenten

| Datei | Öffentliche Methoden | Rolle |
|---|---|---|
| `HW20_HueEventProcessor.php` | `NormalizeEvent()` | Normalisierung eingehender Hue-Ereignisse |
| `module.php` | `Create()`, `Destroy()`, `ApplyChanges()`, `LoadHW20Definitions()`, `ResolveBridgeConfig()`, `HueRequest()`, `HueRequestMultiple()`, `RequestAction()`, `ReceiveData()`, `FindHueDeviceByDeviceID()`, `FindHueSymconObject()`, `GetConfigurationForm()` | Symcon-Modul, Schnittstellen und Orchestrierung |

## 5. Architektur und weitere Planung

- `HW20_HueBridge` bleibt das IP-Symcon-Modul und orchestriert die Hue-Kommunikation.
- `HW20_HueApi` kapselt den HTTP-Transport. Fachliche Hue-Funktionen werden schrittweise ergänzt.
- `HW20_HueEventProcessor` normalisiert eingehende Ereignisse.
- `HW20_HueDeviceManager` übernimmt Zustände und Daten in Symcon-Objekte; auch hier wird schrittweise migriert.
- `HW20_GroupManager` bleibt eine eigenständige, herstellerneutrale Komponente in `HW20_Core`. Die Gruppenfunktionen wurden aus Symcon-Skripten heraus getestet, sind aber noch nicht produktiv in den weiteren Ablauf eingebunden.
- `HW20_TeachManager` ist als eigene Klasse vorgesehen, aber noch nicht implementiert. Er soll den Teach-Ablauf koordinieren und vorhandene Komponenten verwenden, nicht selbst eine Hue-Verbindung aufbauen.

## 6. Noch erforderlicher Alt-Neu-Abgleich

Für die vollständige Migrationsmatrix werden die ursprünglichen Skriptdateien der bisherigen HueApi und des bisherigen HueDeviceManagers benötigt. Danach wird jede dort vorhandene Funktion einer Kategorie zugeordnet:

1. vollständig übernommen und getestet,
2. teilweise übernommen,
3. durch eine andere Methode bzw. einen neuen Ablauf ersetzt,
4. noch nicht übernommen,
5. nach fachlicher Prüfung nicht mehr benötigt.

Bis dahin lautet der Gesamtstatus für beide Funktionsbibliotheken: **teilweise migriert; Detailabgleich offen**.

## 7. Arbeitsregel

Vor jeder weiteren Migration werden die konkrete Alt-Funktion, ihre Aufrufstellen und Abhängigkeiten geprüft. Danach wird die Zielklasse festgelegt, die Funktion einzeln übertragen und getestet. Erst dann wird sie hier als übernommen dokumentiert.


## 8. Teach – Gruppenübergabe und Teilnehmerermittlung (Entscheidung)

Für den Teach-Aufruf werden Gruppen ausschließlich über ihre Symcon-Objekt-IDs
übergeben. Vorgesehene Schnittstelle:

`TeachGroups(array $GroupIDs): array`

Begründung und Regeln:

- Gruppennamen werden nicht als Identifikator oder Auswahlparameter verwendet.
- Namen sind nach bisheriger HW20-Festlegung nur innerhalb desselben Parents
  eindeutig; gleichlautende Namen unter unterschiedlichen Parents sind daher
  möglich.
- Die Symcon-Objekt-ID bezeichnet dagegen das konkrete Gruppenobjekt eindeutig.
- Der Gruppenname kann bei Bedarf aus den Gruppendaten zur Anzeige bzw. für
  Protokolle gelesen werden.
- Die Gruppenmitglieder werden über die in `HW20_GroupData` gespeicherten
  `object_id`- und `type`-Angaben ermittelt.

Geplanter erster Implementierungsschritt: übergebene Gruppen-IDs validieren,
Gruppendaten über die bestehende Gruppenverwaltung lesen und die Mitglieder
strukturiert als Teilnehmerliste zurückgeben. In diesem Schritt noch keine
Hue-Abfragen und keine Szenenänderungen. Anschließend wird die Ermittlung der
aktuellen Teilnehmerwerte ergänzt; dabei werden benötigte Funktionen aus dem
Legacy-Bestand einzeln geprüft, nur bei fachlichem Nutzen übernommen und bei
Bedarf optimiert.

Die konkrete modulübergreifende Zugriffsschnittstelle auf
`HW20_GroupManager` ist noch festzulegen. Es wird keine zweite
Gruppenverwaltung im `HW20_TeachManager` nachgebaut.


## 9. Architekturprüfung: gemeinsame HW20-Dienste

Die Symcon-Moduldokumentation sieht einen bibliotheksweiten Ordner
`libs/` für gemeinsam verwendete PHP-Bibliotheken vor. Dieser Ordner wird
nicht als eigenes Modul behandelt. Damit ist er der bevorzugte Ort für
herstellerneutrale HW20-Klassen, die von mehreren Modulen verwendet werden.

Wichtiger Ist-Befund:

- `HW20_Core/module.json` verwendet aktuell `"type": 3`.
- Symcon definiert Typ 3 als Geräte-Modul; Typ 0 bezeichnet ein Kern-Modul.
- Der Modulname `HW20_Core` macht das vorhandene Modul daher nicht automatisch
  zu einem Symcon-Kernmodul oder zu einem direkt aufrufbaren Dienst.
- `IPS_RequestAction()` ruft die RequestAction-Methode einer Instanz anhand
  eines Idents auf. Die Modul-Methode `RequestAction()` ist als Aktionsweg
  gedacht und besitzt keinen Rückgabewert. Sie ist daher keine geeignete
  synchrone RPC-Schnittstelle für beliebige strukturierte Dienstantworten.
- Der Symcon-Datenfluss mit `SendDataToParent()`, `ForwardData()`,
  `SendDataToChildren()` und `ReceiveData()` ist für verbundene
  I/O-/Splitter-/Device-Topologien vorgesehen und wäre für einen allgemeinen
  Zugriff beliebiger HW20-Module auf Core-Dienste unnötig an eine
  Parent-Child-Verbindung gekoppelt.

Vorläufige Architekturentscheidung:

1. Gemeinsam verwendete HW20-Fachklassen und Dienste werden in einer
   bibliotheksweiten Struktur unter `libs/` bereitgestellt.
2. HW20-Module laden diese Klassen über einen zentral festgelegten relativen
   Bibliothekspfad; sie greifen nicht auf PHP-Dateien anderer Modulordner zu.
3. Die Klassen kapseln ihre jeweilige Fachlogik und liefern strukturierte
   Rückgaben. Es werden keine parallelen Implementierungen in den
   Verbraucher-Modulen angelegt.
4. `HW20_Core` bleibt als Modul für Instanz-/Konfigurationsaufgaben bestehen.
   Ob und welche Aufgaben eine zentrale Core-Instanz zusätzlich übernehmen
   soll, wird getrennt von der gemeinsamen PHP-Bibliothek entschieden.
5. Vor einer Umsetzung sind die bestehende Bibliotheksstruktur und die
   Modulinstallation zu prüfen. Erst danach werden Dateien verschoben,
   Ladepfade angepasst und die Verbraucher getestet.

Für Teach bedeutet das: `HW20_TeachManager` soll den gemeinsamen
`HW20_GroupManager` als Bibliotheksklasse verwenden können, ohne eine
modulübergreifende Instanzkommunikation zu benötigen.
