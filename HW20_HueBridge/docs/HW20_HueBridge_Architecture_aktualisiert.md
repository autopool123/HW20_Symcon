# HW20 – HueBridge
## Technische Architekturdokumentation

**Version:** 1.2 – Arbeitsfassung  
**Stand:** 03.12.2026  
**System:** IP-Symcon 9.0  
**Modul:** `HW20_HueBridge`  
**Dokumentationssprache:** Deutsch

---

## 1. Zielsetzung

Das Modul `HW20_HueBridge` bildet die Verbindung zwischen einer Philips Hue Bridge und der HW20-Umgebung innerhalb von IP-Symcon.

Es empfängt Ereignisse der Hue Bridge über deren EventStream und übergibt die daraus gewonnenen Zustandsinformationen an die HW20-Geräteverwaltung.

Ziel ist eine eigene, von externen Hue-Modulen unabhängige Integration. Das vorhandene Philips-Hue-Modul von Kai Schnittcher bleibt unverändert und kann weiterhin parallel verwendet werden.

Die HW20-Integration soll langfristig folgende Aufgaben übernehmen:

- Verbindung zu einer oder mehreren Hue Bridges
- Kommunikation mit der Hue API
- Empfang und Verarbeitung von Ereignissen über SSE
- Verwaltung der Hue-Geräte und ihrer Ressourcen
- Abbildung der Geräte in IP-Symcon
- Verwaltung von Räumen und Zonen
- Speicherung der Hue-Daten in einer einheitlichen Datenstruktur
- Aktualisierung der nativen IP-Symcon-Variablen
- Spätere Erweiterung um weitere Hue-Ressourcentypen und Gerätefunktionen

**Aktueller Schwerpunkt:** Die eigenständige REST- und EventStream-Anbindung sowie die zuverlässige Übernahme von Hue-Ressourcen und Lichtzuständen in die vorhandenen HW20-Daten- und Geräteobjekte.

## 2. Grundlegende Architektur

Die Architektur besteht aus mehreren voneinander abgegrenzten Komponenten.

| Komponente | Aufgabe |
|---|---|
| `HW20_Core` | Zentrale HW20-Komponente und übergeordnete Framework-Funktionen |
| `HW20_Definitions` | Zentrale Definitionen, Konstanten, Idents und Standarddatenstrukturen |
| `HW20_Secrets` | Verwaltung vertraulicher Zugangsdaten für die HW20-Kommunikation |
| `HW20_HueBridge` | REST-Kommunikation mit der Hue Bridge sowie Empfang und Verarbeitung der SSE-Ereignisse |
| Symcon SSE Client | Stellt die dauerhafte SSE-Verbindung zur Hue Bridge her |
| `HW20_HueEventProcessor` | Normalisiert eingehende Hue-Ereignisse |
| `HW20_HueDeviceManager` | Übernimmt Gerätezustände in die HW20-Geräteobjekte |

### 2.1 Aufgabenverteilung

Die Komponenten haben bewusst unterschiedliche Verantwortlichkeiten.

**HW20_HueBridge**

- Ist die Schnittstelle zwischen dem Symcon-Kommunikationssystem und der Hue Bridge.
- Empfängt die vom SSE Client gelieferten Ereignisse.
- Erkennt den jeweiligen Ressourcentyp.
- Veranlasst die Suche nach dem zugehörigen HW20-Objekt.
- Übergibt die normalisierten Zustandsdaten an den DeviceManager.

**HW20_HueEventProcessor**

- Prüft und interpretiert die Struktur eines Hue-Ereignisses.
- Erkennt den Ereignistyp.
- Ermittelt die relevante Ressourcenidentität.
- Extrahiert die enthaltenen Zustandsinformationen.
- Liefert ein einheitliches normalisiertes Ergebnis zurück.

**HW20_HueDeviceManager**

- Verwaltet die Daten eines bereits identifizierten Geräteobjekts.
- Aktualisiert die Stammdaten und Aktualisierungsinformationen in `HueData`.
- Schreibt normalisierte laufende Zustände in die zugehörigen nativen Symcon-Variablen.
- Übernimmt auch partielle Zustandsänderungen, ohne einen parallelen Zustand in `HueData` zu führen.
- Führt keine eigene Kommunikation mit der Hue Bridge durch.

### 2.2 Abgrenzung zu HW20_Core und Definitions

`HW20_Core`, `HW20_Definitions` und `HW20_Secrets` gehören zur übergeordneten HW20-Umgebung.

Sie sind nicht Bestandteil des eigentlichen SSE-Datenstroms.

Die zentrale Definition `HW20_HUE_DEVICE_DATA_DEFAULT` wird vom DeviceManager zur Erzeugung und Normalisierung der HueData-Struktur verwendet.

Die Bridge-Instanz lädt die benötigten Definitionen über die vorhandene HW20-Definitionsstruktur.

## 3. Moduldefinition und Kommunikationsarchitektur

### 3.1 Moduldefinition

Das Modul besitzt folgende Kennungen:

| Eigenschaft | Wert |
|---|---|
| Modulname | `HW20_HueBridge` |
| Modul-GUID | `{17F063A6-7590-88F0-CE2E-9AD735D8B1E8}` |
| Library-GUID | `{C4127120-21D8-CDD0-0B8F-B3A4CE15C8B3}` |
| ModulType | `2` – Splitter |
| Prefix | `HWHUE` |

Die Kommunikationsbeziehungen sind in `module.json` definiert.

**parentRequirements:**

`{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}`

**implemented:**

`{5A709184-B602-D394-227F-207611A33BDF}`

Damit ist die Bridge-Instanz als Splitter an den Symcon SSE Client angebunden.

### 3.2 Symcon SSE Client

Für den Empfang der Hue-Ereignisse wird der native Symcon SSE Client verwendet.

Die zugehörige Modul-GUID lautet:

`{2FADB4B7-FDAB-3C64-3E2C-068A4809849A}`

Der SSE Client übernimmt die technische Verbindung und stellt die empfangenen Daten der übergeordneten `HW20_HueBridge`-Instanz zur Verfügung.

Die Bridge muss deshalb keine eigene dauerhafte HTTP-Verbindung für den EventStream implementieren.

### 3.3 SSE-Verbindung

Die aktuell verwendete Verbindung für PENTHAUS lautet:

| Einstellung | Wert |
|---|---|
| URL | `https://192.168.188.40/eventstream/clip/v2` |
| Accept | `text/event-stream` |
| Authentifizierung | `hue-application-key` |
| Protokoll | HTTPS / Server-Sent Events |

Der Hue-Anwendungsschlüssel wird als HTTP-Header an den SSE Client übergeben.

Die Authentifizierung für diesen Datenstrom erfolgt damit innerhalb des SSE Clients. Sie ist keine eigene Eigenschaft der `HW20_HueBridge`-Instanz.

Die Einstellungen zur Zertifikatsprüfung werden in der SSE-Client-Konfiguration vorgenommen.

### 3.4 Aktivierung der Bridge-Verarbeitung

Die Bridge-Instanz besitzt die Eigenschaft `BridgeEnabled`.

Diese Eigenschaft steuert, ob die empfangenen Ereignisse innerhalb der HW20-Bridge verarbeitet werden.

Ist die Verarbeitung deaktiviert, beendet `ReceiveData()` die Verarbeitung frühzeitig.

Wichtig: Die Deaktivierung der HW20-Verarbeitung bedeutet nicht zwangsläufig, dass der SSE Client seine Verbindung beendet. Der Datenstrom kann weiterhin bestehen, während die HW20-Bridge die Ereignisse ignoriert.

Die Verbindung und die Verarbeitung sind somit zwei getrennte Zustände.

### 3.5 Mehrbridge-Konzept

Die Architektur ist für mehrere Hue Bridges vorgesehen.

Jede Bridge erhält einen eigenen technischen `BridgeKey`, beispielsweise:

- `PENTHAUS`
- `SPA`

Weitere Bridges können nach demselben Prinzip ergänzt werden.

Der BridgeKey dient innerhalb von HW20 zur eindeutigen Zuordnung von Ressourcen und Geräteobjekten.

Die aktuelle Implementierung von `FindHueSymconObject()` verwendet für die Objektsuche noch die fest eingetragene Parent-Kategorie `35328` (PENTHAUS). Diese Einschränkung ist beim derzeitigen Testaufbau bewusst vorhanden und muss vor einer allgemeinen Mehrbridge-Nutzung erweitert werden.

### 3.6 REST-Kommunikation mit der Hue API

Neben dem dauerhaften SSE-Empfang stellt `HW20_HueBridge` inzwischen auch die synchrone Kommunikation mit der Hue REST API V2 bereit.

Die REST-Kommunikation ist bewusst in der Bridge-Instanz gekapselt. Aufrufende HW20-Skripte müssen weder die HTTPS-Verbindung noch die Authentifizierung oder die Verarbeitung der HTTP-Antwort selbst implementieren.

Die zentrale Methode lautet:

`HueRequest()`

Sie führt eine einzelne Anfrage an eine konfigurierte Hue Bridge aus.

Signatur:

```php
public function HueRequest(
    string $BridgeKey,
    string $Method,
    string $ResourcePath,
    ?array $Payload = null
): array
```

Parameter:

| Parameter | Bedeutung |
|---|---|
| `BridgeKey` | HW20-interne Kennung der Hue Bridge, beispielsweise `PENTHAUS` |
| `Method` | HTTP-Methode, beispielsweise `GET`, `PUT` oder `POST` |
| `ResourcePath` | Hue-API-Ressource ohne den festen API-Präfix, beispielsweise `light` oder `device` |
| `Payload` | Optionaler Request-Body als PHP-Array |

Die Methode löst anhand des BridgeKey die zugehörige Bridge-Konfiguration auf. Dazu werden die zentralen Definitionen aus `HW20_Definitions` verwendet, insbesondere `HW20_HUE_BRIDGES`.

Der REST-Endpunkt wird unter dem Pfad `/clip/v2/resource/` angesprochen. Die Verbindung erfolgt per HTTPS und verwendet den für die jeweilige Bridge hinterlegten Anwendungsschlüssel.

Die Antwort wird als PHP-Array mit einer einheitlichen Struktur zurückgegeben:

| Feld | Bedeutung |
|---|---|
| `ok` | Gibt an, ob die Anfrage erfolgreich war |
| `http_code` | HTTP-Statuscode der Antwort |
| `data` | Von der Hue API gelieferte Nutzdaten |
| `errors` | Von der Hue API gemeldete Fehler |
| `error` | Lokale bzw. technische Fehlerbeschreibung |
| `raw` | Unverarbeitete HTTP-Antwort |

Die Methode kapselt damit sowohl den eigentlichen HTTP-Aufruf als auch die Dekodierung und Fehleraufbereitung.

### 3.7 Sammelabfragen mit HueRequestMultiple()

Für mehrere Ressourcen derselben Bridge steht zusätzlich zur Einzelabfrage die Methode `HueRequestMultiple()` zur Verfügung.

Signatur:

```php
public function HueRequestMultiple(
    string $BridgeKey,
    array $ResourcePaths
): array
```

Die Methode führt für jeden angegebenen Ressourcennamen eine einzelne GET-Anfrage über `HueRequest()` aus.

Beispiel:

```php
$Result = $this->HueRequestMultiple(
    'PENTHAUS',
    ['device', 'room', 'zone']
);
```

Die Ergebnisse werden unter dem jeweiligen Ressourcennamen zusammengefasst:

```json
{
  "ok": true,
  "bridge": "PENTHAUS",
  "resources": {
    "device": {
      "ok": true,
      "http_code": 200,
      "data": []
    },
    "room": {
      "ok": true,
      "http_code": 200,
      "data": []
    },
    "zone": {
      "ok": true,
      "http_code": 200,
      "data": []
    }
  },
  "errors": []
}
```

Das Beispiel zeigt die Struktur; die `data`-Arrays enthalten bei einer tatsächlichen Abfrage die von der Hue Bridge gelieferten Ressourcen.

Die Sammelabfrage prüft unter anderem einen leeren BridgeKey, eine leere Ressourcenliste, ungültige Ressourceneinträge und doppelte Ressourcennamen. Fehler einzelner Teilabfragen werden gesammelt. Die Ergebnisse erfolgreicher und fehlgeschlagener Einzelabfragen bleiben jeweils unter `resources` nachvollziehbar.

`HueRequestMultiple()` ist eine interne PHP-Schnittstelle der Bridge-Klasse. Für den Aufruf aus einem separaten Symcon-Skript wird die nachfolgend beschriebene `APIRequest`-Schnittstelle verwendet.

### 3.8 Aufrufschnittstelle über RequestAction()

Die REST-Funktionen werden von außen über die Symcon-Aktionsschnittstelle der Bridge-Instanz angesprochen.

Dafür registriert das Modul die String-Variablen:

- `APIRequest` – nimmt den JSON-kodierten Auftrag entgegen.
- `APIResponse` – enthält das JSON-kodierte Ergebnis.

Der Aufruf erfolgt mit `IPS_RequestAction()` auf der Modulinstanz und dem Action-Ident `APIRequest`.

Eine Sammelabfrage wird beispielsweise so ausgelöst:

```php
$BridgeInstanceID = 51040;
$APIResponseID    = 27235;

$Request = [
    'bridge'    => 'PENTHAUS',
    'resources' => [
        'device',
        'room',
        'zone'
    ]
];

IPS_RequestAction(
    $BridgeInstanceID,
    'APIRequest',
    json_encode($Request)
);

$Response = json_decode(
    GetValueString($APIResponseID),
    true
);
```

Die Instanz verarbeitet den Auftrag in `RequestAction()`:

1. JSON-Auftrag dekodieren und prüfen.
2. BridgeKey auslesen.
3. Bei einem Eintrag `resources` die Sammelabfrage über `HueRequestMultiple()` ausführen.
4. Andernfalls eine Einzelabfrage über `HueRequest()` ausführen.
5. Das Ergebnis als JSON in `APIResponse` schreiben.

Für eine Einzelabfrage wird statt `resources` der Schlüssel `resource` verwendet. Zusätzlich können `method` und bei schreibenden HTTP-Methoden `payload` übergeben werden.

Beispiel einer GET-Einzelabfrage:

```php
$Request = [
    'bridge'   => 'PENTHAUS',
    'method'   => 'GET',
    'resource' => 'light',
    'payload'  => null
];
```

Wichtig: `IPS_RequestAction()` liefert das fachliche Ergebnis nicht als Rückgabewert der PHP-Funktion. Das aufrufende Skript liest das Ergebnis anschließend aus der `APIResponse`-Variable der Bridge-Instanz. Die im Beispiel genannten Objekt- und Variablen-IDs beziehen sich auf den aktuellen Testaufbau und sind installationsabhängig.

#### 3.8.1 APIRequest als externer Aufrufweg – interne Direktaufrufe

Die `APIRequest`-Schnittstelle ist ein zusätzlicher, bewusst verfügbarer Zugang zu den vom Modul freigegebenen Funktionen. Sie dient insbesondere dazu, Modulkommandos aus separaten Symcon-Skripten, anderen Modulen oder Automatisierungen auszulösen und einzelne Funktionen unabhängig vom internen Ablauf zu testen.

Für interne Modulabläufe – beispielsweise die spätere Szenenverarbeitung über `Apply` – ist `RequestAction()` dagegen nicht als Umweg zu verwenden. Der interne Ablauf ruft die zuständigen Manager- bzw. Fachfunktionen direkt auf. Ein interner JSON-Auftrag mit anschließender Serialisierung, Dispatch über `RequestAction()` und Rücklesen aus `APIResponse` würde zusätzliche Verarbeitungsschritte verursachen, ohne fachlichen Mehrwert zu liefern.

**Verbindliches Architekturprinzip:**

- Die Fachlogik wird genau einmal in den zuständigen Manager-/Control-Funktionen implementiert.
- Interne Modulabläufe rufen diese Funktionen direkt auf.
- Externe Aufrufer und unabhängige Funktionstests verwenden `APIRequest`; der Dispatcher validiert den Auftrag und delegiert an dieselben Funktionen.
- `APIRequest` enthält keine duplizierte Fachlogik und ist kein interner Ersatz für direkte Methodenaufrufe.

Damit bleiben internes Laufzeitverhalten und externe Steuerbarkeit getrennt, während beide denselben Funktionsumfang und dasselbe Verhalten nutzen.

### 3.9 Abgrenzung zwischen REST und SSE

REST und SSE erfüllen unterschiedliche Aufgaben:

| Kommunikationsweg | Aufgabe |
|---|---|
| REST API (`HueRequest()`) | Gezieltes Abrufen oder Ändern von Hue-Ressourcen |
| Sammelabfrage (`HueRequestMultiple()`) | Gebündeltes Abrufen mehrerer Ressourcen einer Bridge |
| SSE (`ReceiveData()`) | Laufender Empfang von Änderungen und Ereignissen |

Die REST-Schnittstelle ersetzt nicht den SSE-Datenstrom. Umgekehrt ist SSE nicht für den initialen vollständigen Abruf des Geräte- und Gruppenbestands gedacht.

Für die HW20-Integration ergibt sich damit eine klare Aufgabenteilung: REST liefert gezielt den aktuellen Ressourcenbestand bzw. führt API-Kommandos aus; SSE meldet laufende Änderungen; EventProcessor und DeviceManager übernehmen weiterhin die Normalisierung und Zustandsverarbeitung.

### 3.10 Inventory-Aktualisierung durch ein separates Skript

Die Erstellung und Speicherung des HW20-Hue-Inventories bleibt Aufgabe des separaten Skripts `HW20 Hue Inventory Save`. Die Inventarlogik wird ausdrücklich nicht in das Bridge-Modul verlagert.

Die bestehende Inventory-Logik soll künftig die REST-Schnittstelle der `HW20_HueBridge`-Instanz verwenden, um je Bridge die Ressourcen `device`, `room` und `zone` abzurufen. Die Umstellung des Skripts auf diese Schnittstelle ist der nächste Integrationsschritt. Anschließend übernimmt das Skript weiterhin die fachliche Aufbereitung und Validierung der Daten und speichert das fertige JSON in der zentralen Inventory-Variable.

Die Aufgaben sind damit getrennt:

| Komponente | Aufgabe |
|---|---|
| `HW20_HueBridge` | Bridge-Konfiguration auflösen und REST-Anfragen ausführen |
| `HW20 Hue Inventory Save` | API-Ergebnisse prüfen, normalisieren und Inventory-Struktur aufbauen |
| `HW20_HueData` | Zentrale Speicherung des fertigen Inventory-JSON |

Die zentrale Inventory-Variable ist im aktuellen Aufbau `HW20_Hue_Bridges_Contents` (Objekt-ID `38491`). Die Zuordnung erfolgt über die Definition `HW20_HUE_INVENTORY_VARIABLE_ID`; die Objekt-ID ist installationsabhängig und wird hier nur zur Dokumentation des aktuellen Systems genannt.

Die bestehende Inventory-Logik speichert das neue Inventory erst, wenn die benötigten Bridge- und Ressourcenabfragen erfolgreich waren. Bei einem Fehler wird das bisherige Inventory nicht durch einen unvollständigen Datenbestand ersetzt. Dieses Validierungs- und Speicherverhalten bleibt bei der Umstellung auf die neue Bridge-Schnittstelle erhalten.

Die aktuelle Inventory-Struktur enthält unter anderem:

- die verwendete Definitionszuordnung,
- die konfigurierten Bridges,
- Geräte einschließlich ihrer Metadaten und Service-Referenzen,
- Räume einschließlich ihrer Kinderreferenzen,
- Zonen einschließlich ihrer Kinderreferenzen.

Die vorhandene Inventory-Formatierung und die Zuordnungslogik für Räume und Zonen bleiben Bestandteil des separaten Skripts bzw. der bestehenden HW20-Datenverwaltung.

## 4. Verarbeitung der Hue-Ereignisse

### 4.1 Aufbau eines EventStream-Ereignisses

Der Hue EventStream übermittelt Ereignisse als JSON-Daten.

Ein Ereignis enthält unter anderem:

- den Typ der betroffenen Ressource,
- die Ressourcen-ID,
- gegebenenfalls eine Referenz auf ein übergeordnetes Objekt,
- die geänderten Zustandsinformationen.

Für die Verarbeitung muss zwischen dem eigentlichen Ressourcentyp und der Eigentümer- bzw. Zuordnungsreferenz unterschieden werden.

Ein besonders wichtiger Fall ist der Ereignistyp `grouped_light`.

### 4.2 Relevante Originalparameter

Die folgenden Bezeichnungen sind die Namen der Felder, wie sie in den Hue-Ereignisdaten vorkommen.

| Originalparameter | Bedeutung |
|---|---|
| `type` | Ereignis- bzw. Ressourcentyp |
| `id` | RID der im Ereignis beschriebenen Ressource |
| `owner` | Referenz auf das übergeordnete Objekt |
| `owner.rtype` | Ressourcentyp des Eigentümers, beispielsweise `room` oder `zone` |
| `owner.rid` | RID des übergeordneten Raums oder der Zone |
| `on.on` | Ein-/Aus-Zustand |
| `dimming.brightness` | Helligkeit in Prozent |
| `color.xy.x` | X-Koordinate des Farbwerts |
| `color.xy.y` | Y-Koordinate des Farbwerts |
| `color_temperature.mirek` | Farbtemperatur im Mirek-Format |

Die Verfügbarkeit der Zustandsfelder hängt vom jeweiligen Ereignis und Ressourcentyp ab. Nicht jedes Ereignis enthält sämtliche Felder.

### 4.3 Besonderheit `grouped_light` und `owner`

Bei einem `grouped_light`-Ereignis beschreibt `id` nicht direkt die RID des Raums oder der Zone.

Die Zuordnung erfolgt über das Feld `owner`.

Beispiel:

```json
{
  "type": "grouped_light",
  "id": "GROUPED_LIGHT_RID",
  "owner": {
    "rtype": "zone",
    "rid": "ZONE_RID"
  },
  "on": {
    "on": true
  },
  "dimming": {
    "brightness": 65.0
  }
}
```

Bedeutung:

| Hue-Originalparameter | Bedeutung | HW20-Zuordnung |
|---|---|---|
| `type` | Ereignistyp | Ereignistyp für die Normalisierung |
| `id` | RID des `grouped_light`-Dienstes | `grouped_light_id` |
| `owner.rtype` | Typ des übergeordneten Objekts | `resource_type` |
| `owner.rid` | RID des übergeordneten Objekts | `resource_id` |
| `on.on` | Ein-/Aus-Zustand der Gruppe | `state.on` |
| `dimming.brightness` | Gruppenhelligkeit | `state.brightness` |

Für die Suche eines Symcon-Gruppenobjekts sind daher folgende Informationen entscheidend:

1. BridgeKey
2. `owner.rtype`
3. `owner.rid`

Die `grouped_light`-RID ist eine zusätzliche Identifikation des zugehörigen Dienstes.

Diese Unterscheidung ist wesentlich: Die Gruppenressource und ihr gruppierter Lichtdienst sind zwei unterschiedliche Hue-Ressourcen.

### 4.4 Ereignistypen und aktueller Verarbeitungsstand

| Ereignistyp | Bedeutung | Aktueller Stand |
|---|---|---|
| `light` | Einzelner Lichtdienst | Wird verarbeitet |
| `grouped_light` | Gruppierter Lichtdienst eines Raums oder einer Zone | Wird erkannt und normalisiert; Gruppenobjekt-Aktualisierung noch offen |
| `bridge_home` | Übergeordnete Hue-Bridge- bzw. Home-Ressource | Wird ignoriert |
| `room` | Raumressource | Als Ressourcentyp innerhalb der Ereignisverarbeitung relevant |
| `zone` | Zonenressource | Als Ressourcentyp innerhalb der Ereignisverarbeitung relevant |

Wichtig: Bei einem `grouped_light`-Ereignis sind `room` und `zone` keine Ereignistypen des äußeren Ereignisses. Sie stehen in `owner.rtype`.

### 4.5 ReceiveData()

Die Methode `ReceiveData()` ist der Eingangspunkt für die von Symcon übermittelten SSE-Daten.

Der Ablauf ist derzeit:

1. Prüfen der Eigenschaft `BridgeEnabled`.
2. Laden der HW20-Definitionen.
3. Dekodieren der äußeren Symcon-Nachricht.
4. Auslesen des inneren Feldes `Data`.
5. Dekodieren des eigentlichen JSON-Ereignisses.
6. Durchlaufen der enthaltenen Ereignisse und Ressourcen.
7. Übergabe an `HW20_HueEventProcessor`.
8. Prüfung des Normalisierungsergebnisses.
9. Ignorieren ausdrücklich gekennzeichneter Ereignisse.
10. Weiterverarbeitung abhängig vom Ressourcentyp.

Bei `light` wird das zugehörige Symcon-Geräteobjekt gesucht und anschließend der DeviceManager aufgerufen.

Bei Gruppenereignissen wird derzeit die erkannte Gruppenzuordnung protokolliert. Eine Aktualisierung der Symcon-Gruppenobjekte ist noch nicht implementiert.

### 4.6 HW20_HueEventProcessor

Der EventProcessor übernimmt die Umwandlung der Hue-Ereignisse in eine einheitliche interne Struktur.

Die zentrale Methode lautet:

`NormalizeEvent()`

Sie prüft den BridgeKey und den Ressourcentyp und ermittelt abhängig vom Ereignis die relevanten Identifikatoren.

Für `light` gilt:

- `id` ist die Light-RID.
- `light_rid` erhält denselben Wert.

Für `grouped_light` gilt:

- `id` ist die Grouped-Light-RID.
- `owner.rtype` bestimmt den Gruppentyp.
- `owner.rid` bestimmt die RID des Raums oder der Zone.

Die Normalisierung berücksichtigt außerdem die vorhandenen Zustandsfelder.

Das Ergebnis enthält unter anderem:

| Feld | Inhalt |
|---|---|
| `bridge` | Normalisierter BridgeKey |
| `resource_type` | Ressourcentyp bzw. Gruppentyp |
| `resource_id` | RID der betroffenen Ressource |
| `light_rid` | Light-RID, sofern vorhanden |
| `grouped_light_id` | RID des gruppierten Lichtdienstes |
| `name` | Name, sofern im Ereignis vorhanden |
| `state` | Extrahierte Zustandsdaten |
| `raw` | Ursprüngliche Ereignisdaten |

Nicht unterstützte Ereignistypen werden mit einem Fehlerstatus zurückgegeben.

`bridge_home` wird dagegen ausdrücklich als ignoriertes Ereignis gekennzeichnet. Die Bridge-Verarbeitung überspringt solche Ereignisse ohne Fehler.

## 5. Geräteidentifikation und Zustandsaktualisierung

### 5.1 Identifikation eines einzelnen Lichts

Bei einem `light`-Ereignis wird die Light-RID als technische Identität verwendet.

Die Methode `FindHueSymconObject()` sucht das passende HW20-Geräteobjekt.

Dabei werden die vorhandenen HueData-Daten des Objekts ausgewertet. Die Zuordnung erfolgt anhand der Light-RID und des BridgeKey.

Der Anzeigename des Objekts ist nicht die technische Identität.

### 5.2 Technische Identität und Symcon-Objekt

Es ist wichtig, folgende Kennungen auseinanderzuhalten:

| Kennung | Bedeutung |
|---|---|
| BridgeKey | Technische Kennung der Hue Bridge innerhalb von HW20 |
| Device RID | Identität des Hue-Geräts |
| Light RID | Identität des Hue-Lichtdienstes |
| Grouped-Light RID | Identität des gruppierten Lichtdienstes |
| Room RID | Identität eines Hue-Raums |
| Zone RID | Identität einer Hue-Zone |
| Symcon Object ID | Lokale IP-Symcon-Objekt-ID |

Die Hue-RIDs sind UUIDs und werden von der Hue Bridge vergeben.

Die Symcon Object ID ist dagegen eine lokale Kennung innerhalb der IP-Symcon-Installation.

### 5.3 ApplyDeviceState()

Die Methode `ApplyDeviceState()` befindet sich in `HW20_HueDeviceManager`.

Signatur:

```php
public function ApplyDeviceState(
    int $DeviceObjectID,
    string $BridgeKey,
    string $LightRID,
    array $State,
    string $Source = 'Hue API',
    array $Metadata = []
): bool
```

Die Methode erhält das bereits identifizierte Symcon-Geräteobjekt.

Sie führt selbst keine Suche nach einem Geräteobjekt durch und ruft auch nicht die Hue Bridge auf.

Ihre Aufgaben sind:

1. HueData-Variable im Geräteobjekt finden.
2. JSON-Daten einlesen und prüfen.
3. Stammdaten und technische Zuordnungen aktualisieren.
4. Eingehende Zustandsinformationen normalisieren.
5. Aktualisierungszeitpunkt und Datenquelle speichern.
6. Datenstruktur über `CreateDeviceData()` normalisieren; dabei wird kein `state`-Bereich in HueData geführt.
7. HueData-JSON mit Stammdaten und Aktualisierungsinformationen speichern.
8. Die tatsächlich im Ereignis enthaltenen Zustandswerte in die vorhandenen nativen Symcon-Variablen schreiben.

### 5.4 Partielle Zustandsänderungen

Ein SSE-Ereignis enthält häufig nur die tatsächlich geänderten Eigenschaften. Deshalb darf es nicht als vollständiger Gerätezustand behandelt werden.

`ApplyDeviceState()` und `ApplyGroupState()` normalisieren ausschließlich die im Ereignis enthaltenen Eigenschaften und schreiben diese in die jeweils vorhandenen nativen Symcon-Variablen.

Nicht im Ereignis enthaltene Variablen bleiben unverändert. Ein paralleler laufender Zustand wird nicht in HueData gespeichert.

Beispiel: Ein Ereignis enthält ausschließlich eine neue Helligkeit. Dann wird nur die native Helligkeitsvariable aktualisiert; Ein/Aus, X/Y und Mirek bleiben unberührt.

Diese partielle Verarbeitung ist für die EventStream-Verarbeitung zwingend erforderlich.

## 6. HueData – Datenstruktur

### 6.1 Grundstruktur

Die zentrale Standardstruktur wird über `HW20_HUE_DEVICE_DATA_DEFAULT` in `HW20_Definitions` definiert.

Sie bildet die technische Objektbeschreibung eines Hue-Geräts.

Die Struktur enthält technische Identität, Gruppenzuordnungen, optionale Versorgungsinformationen, Verfügbarkeitsinformationen und Aktualisierungsinformationen. Laufende Gerätezustände wie Ein/Aus, Helligkeit und Farbe werden ausschließlich in nativen Symcon-Variablen geführt und sind kein Bestandteil der HueData-Struktur.

### 6.2 Top-Level-Felder und Hue-Originalparameter

| HW20-Feld | Hue-Originalparameter / Quelle | Bedeutung |
|---|---|---|
| `name` | Im bisherigen Inventory als `name` geführt; Hue-Ursprung ist anhand des aktuellen Ausschnitts nicht abschließend verifiziert | Lesbarer Name des Geräts |
| `symcon_id` | Kein Hue-Parameter | Lokale IP-Symcon Object ID |
| `bridge` | Kein Hue-Parameter | HW20-interner BridgeKey |
| `device_id` | `device.id` | RID der Hue-Geräteressource |
| `light_rid` | `services[].rid` bei dem Service mit `rtype = light` | RID des Lichtdienstes |
| `legacy_id` | Hue V1 Legacy-ID | Frühere V1-Kennung der Lampe |
| `legacy_id_v1` | Hue V1 Ressourcenpfad, beispielsweise `/lights/25` | V1-kompatible Ressourcenreferenz |

**Hinweis zu `services`:**

Ein Hue-Gerät kann mehrere Dienste besitzen. Deshalb ist nicht irgendeine `services[].rid` gemeint, sondern die RID desjenigen Service-Eintrags, dessen `rtype` den Wert `light` besitzt.

Die Device-RID und die Light-RID sind unterschiedliche Ressourcenidentitäten.

Die Hue API V2 verwendet die UUIDs als technische Referenzen. Die V1-Kennung ist eine zusätzliche Legacy-Referenz und darf nicht mit der V2-RID verwechselt werden.

### 6.3 Gruppenzuordnungen – `groups`

Die Datenstruktur enthält zwei Listen:

```json
{
  "groups": {
    "rooms": [],
    "zones": []
  }
}
```

Jeder Eintrag enthält:

```json
{
  "rid": "RESOURCE_ID",
  "name": "Gruppenname"
}
```

#### Räume

| HW20-Feld | Hue-Originalparameter / Quelle | Bedeutung |
|---|---|---|
| `groups.rooms[].rid` | `room.id` | RID der Hue-Raumressource |
| `groups.rooms[].name` | Im normalisierten Inventory `room.name` | Lesbarer Raumname |
| `room.children[].rtype` | `children[].rtype` | Typ der referenzierten Ressource |
| `room.children[].rid` | `children[].rid` | RID des enthaltenen Objekts |

Die bisherige Funktion `HW20_HueGetDeviceGroupRefs()` ermittelt Raumzugehörigkeiten über die `children`-Referenzen.

Ein Raum enthält in diesem Modell Referenzen auf Geräte:

- `children[].rtype = device`
- `children[].rid` entspricht der `device_id` des Hue-Geräts.

Damit wird die Raumzugehörigkeit über die Device-RID ermittelt.

#### Zonen

| HW20-Feld | Hue-Originalparameter / Quelle | Bedeutung |
|---|---|---|
| `groups.zones[].rid` | `zone.id` | RID der Hue-Zonenressource |
| `groups.zones[].name` | Im normalisierten Inventory `zone.name` | Lesbarer Zonenname |
| `zone.children[].rtype` | `children[].rtype` | Typ der referenzierten Ressource |
| `zone.children[].rid` | `children[].rid` | RID des enthaltenen Objekts |

Die bisherige Funktion `HW20_HueGetDeviceGroupRefs()` ermittelt Zonenzugehörigkeiten über die `children`-Referenzen.

Eine Zone enthält in diesem Modell Referenzen auf Lichtressourcen:

- `children[].rtype = light`
- `children[].rid` entspricht der `light_rid` des Geräts.

Damit wird die Zonenzugehörigkeit über die Light-RID ermittelt.

#### Wichtige Unterscheidung: Room und Zone

Die Zuordnung erfolgt bewusst unterschiedlich:

| Gruppentyp | Referenz im `children`-Eintrag | Vergleich mit |
|---|---|---|
| Room | `rtype = device` | `device_id` |
| Zone | `rtype = light` | `light_rid` |

Die Gruppenreferenzen werden in HueData gespeichert, unabhängig davon, ob für jeden Hue-Raum oder jede Hue-Zone auch ein eigenes Symcon-Gruppenobjekt existiert.

Eine Hue-Zugehörigkeit darf daher nicht davon abhängig gemacht werden, ob HW20 das betreffende Gruppenobjekt angelegt hat.

**Hinweis zur Bezeichnung:** Die hier aufgeführten `room.name`- und `zone.name`-Felder beziehen sich auf die bisherige normalisierte Inventory-Struktur des HW20 DeviceManagers. Die konkrete Abbildung aus der unverarbeiteten Hue-API-Antwort – beispielsweise aus einem Metadatenobjekt – muss anhand der Inventory-Erzeugung dokumentiert werden. Die normalisierte Feldbezeichnung darf nicht ohne Prüfung als unveränderter Hue-Originalparameter ausgegeben werden.

### 6.4 Versorgungsinformationen – `power_supplies`

Die Versorgungskonfiguration wird einheitlich als Array geführt. Das gilt sowohl für einzelne Hue-Lichtgeräte als auch für Hue-Räume und Hue-Zonen. Eine einzelne Lampe muss dafür nicht als eigenes Symcon-Geräteobjekt angelegt sein; die Versorgung wird am steuerbaren Symcon-Objekt (Einzellampe oder Gruppe/Zone) konfiguriert.

```json
{
  "power_supplies": [
    {
      "symcon_id": 39812,
      "switch_allowed": 3
    },
    {
      "symcon_id": 39813,
      "switch_allowed": 1
    }
  ]
}
```

Jeder Array-Eintrag beschreibt eine eigenständige vorgeschaltete Versorgung, beispielsweise eine KNX-Schaltvariable.

| HW20-Feld | Hue-Originalparameter | Bedeutung |
|---|---|---|
| `power_supplies[].symcon_id` | Kein Hue-Parameter | Symcon Object ID der jeweiligen Versorgungsvariable |
| `power_supplies[].switch_allowed` | Kein Hue-Parameter | Individuelle Schaltfreigabe dieser Versorgung |

Die Werte von `switch_allowed` gelten pro Eintrag:

| Wert | Bedeutung |
|---:|---|
| `0` | Automatisches Schalten weder EIN noch AUS |
| `1` | EIN erlaubt |
| `2` | AUS erlaubt |
| `3` | EIN und AUS erlaubt |

Diese Angaben sind HW20-interne Steuerungsinformationen. Sie stammen nicht aus der Hue Bridge. Die Konfiguration wird sowohl in der HueData eines einzelnen Lichtobjekts als auch in der HueData eines Gruppen-/Zonenobjekts geführt. Bei einem Objekt ohne zugehörige Versorgung ist das Array leer.

#### 6.4.1 Verhalten der Versorgungssteuerung

Die Versorgungen werden einzeln und unabhängig voneinander bearbeitet:

1. Für jede Versorgung wird der aktuelle Zustand ermittelt.
2. Die jeweilige `switch_allowed`-Freigabe wird separat ausgewertet.
3. Eine nicht freigegebene Versorgung wird übersprungen; sie blockiert keine anderen Einträge.
4. Ein Fehler beim Prüfen oder Schalten einer Versorgung wird im Einzelergebnis festgehalten. Die Verarbeitung der übrigen Versorgungen wird fortgesetzt.
5. **Beim Einschalten:** Alle freigegebenen Einschaltanforderungen werden zuerst abgesetzt. Nach einer einmaligen Stabilisierungszeit wird der Hue-Safe-Schaltbefehl ausgeführt – auch wenn einzelne Versorgungen nicht geschaltet werden konnten.
6. **Beim Ausschalten:** Zuerst wird der Hue-Safe-Ausschaltbefehl ausgeführt. Nur wenn dieser erfolgreich zurückkehrt, werden anschließend die freigegebenen Versorgungen ausgeschaltet. So wird eine möglicherweise noch eingeschaltete Lampe nicht vorzeitig stromlos gemacht.
7. Das Gesamtergebnis weist Versorgungs- und Hue-Ergebnis getrennt aus. Ein fehlgeschlagener Schaltversuch darf nicht als erfolgreich gemeldet werden.

Eine fehlende Freigabe oder ein Fehler einer einzelnen Versorgung blockiert weder die übrigen Versorgungseinträge noch den Hue-Einschaltbefehl.

#### 6.4.2 Gemeinsame Steuerungslogik

Einzellicht und Gruppe/Zone verwenden dieselbe übergeordnete Power-Steuerungslogik. Die öffentlichen Wrapper `SetLightPowerSafe()` und `SetZonePowerSafe()` verarbeiten das jeweilige `power_supplies`-Array und rufen anschließend die passende Hue-spezifische Safe-Funktion (`SetLightSafe()` beziehungsweise `SetZoneSafe()`) auf. Die Safe-Funktionen behalten ihre Aufgabe der Hue-spezifischen Validierung und Steuerung; die Versorgungsorchestrierung liegt in der gemeinsamen übergeordneten Steuerungslogik.

**Umsetzungsstatus:** Die gemeinsame Power-Orchestrierung ist implementiert. Die bestehenden API-Kommandos `set_light_safe` und `set_zone_safe` delegieren an die jeweiligen Power-Wrapper. Interne Aufrufer wie die spätere Scene-/Apply-Verarbeitung sollen dieselben Wrapper direkt aufrufen; ein interner Umweg über `APIRequest`/`RequestAction()` ist nicht vorgesehen.

### 6.5 Laufende Gerätezustände – native Symcon-Variablen

Laufende Zustände wie Ein/Aus, Helligkeit, XY-Farbe und Farbtemperatur (Mirek) sind **kein Bestandteil von HueData**.

Sie werden in den jeweils vorhandenen nativen Symcon-Variablen geführt. Die Zuordnung der Hue-Eigenschaften lautet:

| Hue-Originalparameter | Native Symcon-Variable | Bedeutung |
|---|---|---|
| `on.on` | Ein/Aus | Ein-/Aus-Zustand |
| `dimming.brightness` | Helligkeit | Helligkeit in Prozent |
| `color.xy` | X und Y | XY-Farbkoordinaten |
| `color_temperature.mirek` | Mirek | Farbtemperatur im Mirek-Format |

Die Werte können initial über die Hue API oder laufend über SSE-Ereignisse geliefert werden. Der DeviceManager normalisiert sie und aktualisiert nur die Variablen, für die das jeweilige Ereignis tatsächlich Werte enthält.

Nicht im Ereignis enthaltene Zustandsvariablen bleiben unverändert. Die Verfügbarkeit der jeweiligen Eigenschaften hängt von den Fähigkeiten des Geräts ab. Nicht jedes Hue-Gerät unterstützt beispielsweise Farbe oder Farbtemperatur.

### 6.6 Anwesenheit – `presence`

```json
{
  "presence": {
    "present": true,
    "last_seen": 0,
    "status": "unknown"
  }
}
```

| HW20-Feld | Hue-Originalparameter / Quelle | Bedeutung |
|---|---|---|
| `presence.present` | Ergebnis der Inventory-Synchronisierung | Gerät wurde im Inventory gefunden |
| `presence.last_seen` | HW20-Zeitstempel | Zeitpunkt der letzten bestätigten Anwesenheit |
| `presence.status` | HW20-interner Status | Verfügbarkeit des Geräts |

Verwendete Statuswerte:

- `unknown`
- `available`
- `missing`

Die Anwesenheitsinformationen werden durch die HW20-Verwaltung geführt. Sie sind nicht mit einem einzelnen `present`-Feld eines Hue-SSE-Ereignisses gleichzusetzen.

### 6.7 Aktualisierungsinformationen

```json
{
  "last_update": {
    "unix": 0,
    "datetime": ""
  },
  "last_source": ""
}
```

| HW20-Feld | Hue-Originalparameter | Bedeutung |
|---|---|---|
| `last_update.unix` | Kein Hue-Parameter; HW20 verwendet `time()` | Letzter Aktualisierungszeitpunkt als Unix-Zeit |
| `last_update.datetime` | Kein Hue-Parameter; HW20 formatiert den Zeitstempel | Lesbarer Aktualisierungszeitpunkt |
| `last_source` | Kein Hue-Parameter | Herkunft der letzten Aktualisierung |

Mögliche Datenquellen sind beispielsweise:

- `Hue API`
- `Hue SSE`

Der Zeitstempel beschreibt den Zeitpunkt, zu dem HW20 die Daten übernommen hat. Er ist nicht automatisch identisch mit einem Zeitstempel der Hue Bridge.

### 6.8 Erzeugung und Zusammenführung der Datenstruktur

Der DeviceManager verwendet:

- `CreateDeviceData()`
- `MergeDeviceData()`

`CreateDeviceData()` basiert auf `HW20_HUE_DEVICE_DATA_DEFAULT`.

Die Methode stellt sicher, dass die erwartete Grundstruktur vorhanden ist.

Die verschachtelten Bereiche werden über `MergeDeviceData()` zusammengeführt.

Dabei gilt:

- Assoziative Arrays werden rekursiv zusammengeführt.
- Listen werden vollständig durch die neu übergebene Liste ersetzt.
- Nicht übergebene Werte bleiben bei der Zusammenführung der assoziativen Bereiche erhalten.

Die derzeitige Pflichtfeldprüfung verlangt:

- `bridge`
- `device_id`
- `light_rid`

**Bekannte Einschränkung:** Die Pflichtfeldprüfung verlangt aktuell auch eine `light_rid`. Für spätere nicht lichtbezogene Hue-Geräte, beispielsweise Sensoren oder andere Ressourcentypen, ist diese Voraussetzung nicht allgemein geeignet. Die Datenstruktur muss vor einer vollständigen Erweiterung auf alle Hue-Gerätetypen entsprechend überarbeitet werden.

## 7. Fehlerbehandlung und Ereignisfilterung

Die Verarbeitung ist in mehrere Prüfschritte unterteilt.

### 7.1 Eingangsdaten

Die äußere Symcon-Nachricht und das darin enthaltene JSON werden getrennt dekodiert.

Ungültige JSON-Daten oder fehlende Datenfelder führen zu einer entsprechenden Diagnosemeldung.

### 7.2 EventProcessor

Der EventProcessor prüft:

- BridgeKey
- Ereignistyp
- Ressourcenidentität
- gegebenenfalls Eigentümerreferenz
- Zustandsdaten

Nicht unterstützte Ereignistypen werden als nicht erfolgreich normalisiert zurückgegeben.

### 7.3 Ignorierte Ereignisse

Ein Ereignis kann ausdrücklich als ignoriert gekennzeichnet werden.

Das ist beispielsweise bei `bridge_home` der Fall.

Die Bridge-Verarbeitung prüft das Feld `ignored` und überspringt das Ereignis.

Dadurch wird eine globale Hue-Ressource nicht fälschlich als Geräte- oder Gruppenobjekt behandelt.

### 7.4 Nicht zugeordnete Ressourcen

Nicht jedes Hue-Ereignis muss zu einem HW20-Objekt gehören.

Wenn für eine Ressource kein passendes Symcon-Objekt gefunden wird, ist das zunächst kein Fehler.

Das kann beispielsweise bei Ressourcen vorkommen, die noch nicht in HW20 übernommen wurden.

Die Verarbeitung darf solche Ereignisse nicht mit einer ungültigen Objektzuordnung verwechseln.

### 7.5 Fehler innerhalb des DeviceManagers

Der DeviceManager prüft unter anderem:

- Existenz der HueData-Variable
- Gültigkeit des gespeicherten JSON
- Vorhandensein der zentralen Definition
- Gültigkeit der verschachtelten Datenbereiche
- erforderliche Pflichtfelder
- erfolgreiche JSON-Kodierung

Fehler werden über Exceptions gemeldet und in der aufrufenden Bridge-Verarbeitung abgefangen und protokolliert.

## 8. Implementierungs- und Teststand

### 8.1 Implementierte Komponenten

| Bestandteil | Status |
|---|---|
| Moduldefinition `HW20_HueBridge` | Implementiert |
| Splitter-Kommunikation | Implementiert |
| Anbindung an Symcon SSE Client | Implementiert |
| `BridgeEnabled`-Prüfung für SSE-Verarbeitung | Implementiert |
| REST-Einzelabfrage `HueRequest()` | Implementiert und getestet |
| REST-Sammelabfrage `HueRequestMultiple()` | Implementiert und getestet |
| Aufruf über `APIRequest` / `APIResponse` und `RequestAction()` | Implementiert und getestet |
| REST-Abruf von `device`, `room` und `zone` | HTTP 200 für alle drei Ressourcen bestätigt |
| Separates Skript zur Inventory-Erstellung über die Bridge-Schnittstelle | Vorhanden; Umstellung auf die neue Schnittstelle vorgesehen bzw. in Arbeit |
| Laden der HW20-Definitionen | Implementiert |
| `HW20_HueEventProcessor` | Implementiert |
| Normalisierung von `light`-Ereignissen | Implementiert |
| Normalisierung von `grouped_light`-Ereignissen | Implementiert |
| Ignorieren von `bridge_home` | Implementiert |
| Suche nach Lichtobjekten | Implementiert |
| `HW20_HueDeviceManager` | Implementiert |
| Aktualisierung der HueData-Stammdaten und Aktualisierungsinformationen | Implementiert |
| Aktualisierung nativer Variablen | Implementiert |
| Aktualisierung der Gruppenreferenzen aus HueData | Vorhanden |

### 8.2 Noch nicht implementierte Bereiche

| Bestandteil | Status |
|---|---|
| Aktualisierung von Raumobjekten durch Gruppenereignisse | Offen |
| Aktualisierung von Zonenobjekten durch Gruppenereignisse | Offen |
| Suche nach Gruppenobjekten über `owner.rtype` und `owner.rid` | Offen |
| Übernahme des `grouped_light`-Zustands in Gruppen-HueData | Offen |
| Allgemeine Mehrbridge-Objektsuche | Offen |
| Erweiterung der HueData-Struktur für nicht lichtbezogene Geräte | Offen |
| Allgemeine Ressourcenverwaltung für weitere Hue-Diensttypen | Offen |

Die Gruppenereignisse werden aktuell erkannt und protokolliert, aber noch nicht zur Aktualisierung von Gruppenobjekten verwendet.

### 8.3 Praktischer Teststand vom 02.12.2026

Die neue `HW20_HueBridge`-Instanz wurde mit der PENTHAUS-Bridge verbunden.

Die SSE-Verbindung lieferte tatsächliche Hue-Ereignisse.

Ein Licht-Ereignis wurde erfolgreich verarbeitet.

Beispiel des betroffenen Lichts:

| Eigenschaft | Wert |
|---|---|
| Name | `wzi-film` |
| Symcon Object ID | `35301` |
| Light RID | `6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37` |
| Device RID | `ed4cf059-0d29-4138-8ad4-e64c33edf27c` |
| Legacy ID | `25` |
| BridgeKey | `PENTHAUS` |

Die Verarbeitung aktualisierte:

- HueData-JSON
- Ein-/Aus-Zustand
- Helligkeit
- XY-Farbwert
- Aktualisierungszeitpunkt
- Datenquelle

Der gespeicherte Zustand enthielt unter anderem:

```json
{
  "state": {
    "on": true,
    "brightness": 31.62,
    "xy": {
      "x": 0.4608,
      "y": 0.4139
    },
    "mirek": null
  },
  "last_source": "Hue SSE"
}
```

Die Raum- und Zonenereignisse wurden ebenfalls erkannt.

Das `bridge_home`-Ereignis wurde nach der Anpassung des EventProcessors ohne Fehler ignoriert.

Damit ist der grundlegende SSE-Empfang einschließlich der Verarbeitung einzelner Lichtzustände praktisch nachgewiesen.

### 8.4 REST-Kommunikation – Teststand vom 03.12.2026

Die REST-Kommunikation wurde über die `HW20_HueBridge`-Instanz auf der PENTHAUS-Bridge getestet.

Eine Einzelabfrage der Ressource `light` lieferte HTTP 200.

Anschließend wurde eine Sammelabfrage mit den Ressourcen `device`, `room` und `zone` über `APIRequest` ausgelöst. Die zurückgegebene Antwort enthielt die drei Ressourcenergebnisse unter `resources`. Die Abfragen wurden erfolgreich ausgeführt; für alle drei Ressourcen wurde HTTP 200 bestätigt.

Der Test erfolgte über:

- Modulinstanz `51040`
- Action-Ident `APIRequest`
- Antwortvariable `27235`

Diese IDs dokumentieren ausschließlich den aktuellen Testaufbau.

Damit sind die REST-Kommunikation, die Sammelabfrage und die JSON-Antwortübergabe über die Symcon-Aktionsschnittstelle praktisch nachgewiesen.

### 8.5 Moduldateien und Ablage

Der aktuelle Modulstand besteht unter anderem aus:

```text
HW20_HueBridge/
│
├── module.php
├── module.json
├── form.json
├── locale.json
├── HW20_HueDeviceManager.php
├── HW20_HueEventProcessor.php
├── README.md
│
└── docs/
    └── HW20_HueBridge_Architecture.md
```

Die Dokumentation liegt im lokalen Projektverzeichnis und gehört zur Projekt- bzw. Repository-Struktur.

Sie ist für die Ausführung des Symcon-Moduls nicht erforderlich.

Die PHP-Dateien müssen mit `<?php` unmittelbar am Anfang der Datei beginnen. Vor dem PHP-Starttag darf kein Leerzeichen oder Zeilenumbruch stehen.

## 9. Technische Entscheidungen und wichtige Abgrenzungen

### 9.1 Hue-Gruppenmitgliedschaft und Symcon-Gruppenobjekte

Eine Hue-Gruppe und ein HW20-Gruppenobjekt sind nicht dasselbe.

Die Hue Bridge verwaltet die tatsächlichen Räume, Zonen und deren Mitgliedschaften.

HW20 speichert die Gruppenzugehörigkeit eines Geräts in `HueData.groups`.

Ein Symcon-Gruppenobjekt muss nicht für jede Hue-Gruppe existieren.

Die spätere Gruppenverarbeitung muss deshalb zwei Dinge unabhängig behandeln:

1. Die Zuordnung eines Geräts zu Hue-Räumen und Hue-Zonen.
2. Die Existenz und Aktualisierung eines entsprechenden Symcon-Gruppenobjekts.

### 9.2 Gruppenidentifikation

Für die spätere Suche eines Symcon-Gruppenobjekts sind die Informationen aus `grouped_light.owner` maßgeblich.

Die technische Identität wird aus folgenden Elementen gebildet:

- BridgeKey
- `owner.rtype`
- `owner.rid`

Die bisherige Gruppenobjektstruktur verwendet ein Ident nach folgendem Schema:

```text
HUE_<BRIDGEKEY>_<RESOURCE_TYPE>_<RESOURCE_ID>
```

Die Ressourcen-ID wird für den Symcon-Ident technisch bereinigt.

Beispiel:

```text
HUE_PENTHAUS_ZONE_<RESOURCE_ID>
```

Der Anzeigename der Kategorie ist davon unabhängig.

### 9.3 Kein unnötiger REST-Aufruf bei SSE-Ereignissen

Ein SSE-Ereignis liefert bereits die geänderten Zustandsinformationen.

Die Verarbeitung soll diese Informationen direkt übernehmen.

Ein erneuter REST-Aufruf nur zur Ermittlung desselben Zustands ist für die normale Ereignisverarbeitung nicht erforderlich.

Die Methode `ApplyDeviceState()` ist deshalb bewusst so aufgebaut, dass sie keine eigene Hue-Kommunikation ausführt.

### 9.4 Bestehendes Philips-Hue-Modul

Das vorhandene Philips-Hue-Modul von Kai Schnittcher bleibt unverändert.

Die HW20-Integration verwendet ihre eigene Modulstruktur und ihre eigene SSE-Anbindung.

Dadurch bleiben bestehende Funktionen und Updates des externen Moduls unabhängig von der HW20-Entwicklung.

## 10. Nächste Entwicklungsschritte

Die nächsten Schritte bauen auf dem erfolgreich getesteten Licht-Ereignis auf.

### 10.1 Gruppenereignisse vervollständigen

Als nächster logischer Entwicklungsschritt soll die Verarbeitung von `grouped_light` abgeschlossen werden.

Dazu gehören:

1. Ermittlung des Gruppentyps aus `owner.rtype`.
2. Ermittlung der Gruppen-RID aus `owner.rid`.
3. Suche des passenden Symcon-Gruppenobjekts über den technischen Ident.
4. Prüfung der gespeicherten `grouped_light_id`.
5. Übernahme der normalisierten Ereigniswerte in die vorhandenen nativen Symcon-Variablen.
6. Aktualisierung der HueData-Stammdaten und Aktualisierungsinformationen, ohne einen laufenden Zustand zu speichern.

Dabei darf kein Gruppenobjekt automatisch nur deshalb angelegt werden, weil ein einzelnes Licht Mitglied einer Hue-Zone oder eines Hue-Raums ist.

### 10.2 Mehrbridge-Fähigkeit vervollständigen

Die bisherige feste PENTHAUS-Parent-Kategorie muss durch eine bridgebezogene Zuordnung ersetzt werden, sobald die allgemeine Mehrbridge-Verarbeitung umgesetzt wird.

### 10.3 HueData erweitern

Die derzeitige HueData-Struktur ist auf Lichtgeräte ausgerichtet.

Für weitere Hue-Gerätetypen muss die Datenstruktur so erweitert werden, dass auch Geräte ohne `light`-Service eindeutig abgebildet werden können.

Dabei sind insbesondere die Ressourcenidentität und die vorhandenen Dienste eines Geräts zu berücksichtigen.

### 10.4 Weitere Hue-Ressourcen

Nach Abschluss der Licht- und Gruppenverarbeitung können weitere Ereignis- und Ressourcentypen ergänzt werden.

Die bestehende Trennung zwischen EventProcessor, Bridge und DeviceManager soll dabei erhalten bleiben.

---

## 11. Zusammenfassung

Die `HW20_HueBridge` stellt die eigenständige REST- und EventStream-Anbindung der HW20-Hue-Integration bereit.

Der SSE-Empfang funktioniert und einzelne Lichtzustände werden erfolgreich verarbeitet und in den bestehenden HW20-Geräteobjekten gespeichert.

Die Zuständigkeiten sind klar getrennt:

- `HW20_HueBridge` führt REST-Anfragen aus und empfängt bzw. verteilt SSE-Ereignisse.
- `HW20_HueEventProcessor` normalisiert die Hue-Daten.
- `HW20_HueDeviceManager` aktualisiert die Geräteobjekte.

Die HueData-Struktur bildet die technische Identität, Gruppenzugehörigkeit, Gerätezustände und Aktualisierungsinformationen ab.

Die Verarbeitung von Licht-Ereignissen ist praktisch getestet. Auch die REST-Einzel- und Sammelabfragen wurden erfolgreich gegen die PENTHAUS-Bridge ausgeführt; `device`, `room` und `zone` lieferten HTTP 200. Die Gruppenereignisse werden bereits erkannt und normalisiert; ihre Übernahme in die Gruppenobjekte ist weiterhin ein offener Entwicklungsschritt.

**Dokumentationshinweis:** Die Zuordnungstabellen unterscheiden bewusst zwischen Originalparametern der Hue API bzw. des EventStreams, normalisierten Inventory-Feldern und HW20-internen Datenfeldern. Wo der konkrete Ursprung eines Feldes im vorliegenden Code noch nicht eindeutig belegt ist, ist dies ausdrücklich gekennzeichnet.