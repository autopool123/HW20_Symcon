# HW20_HueBridge -- ergänzende Dokumentation

**Stand:** 08.12.2026\
**Modul:** `HW20_HueBridge`\
**Modultyp:** IP-Symcon Splitter

Dieses Dokument ergänzt die vorhandenen Kommentare im Modulcode. Es
beschreibt die Schnittstellen und Abläufe von `HW20_HueBridge` sowie die
Auslagerung des HTTP-Transports in `HW20_HueApi`. Es ersetzt nicht die
Moduldateien.

------------------------------------------------------------------------

## 1. Aufgabe des Moduls

`HW20_HueBridge` stellt die IP-Symcon-seitige Auftragsschnittstelle zur
Philips Hue Bridge bereit und koordiniert die Ereignisverarbeitung. Die
eigentliche HTTP-Kommunikation mit der lokalen Hue API V2 übernimmt die
separate Klasse `HW20_HueApi`.

Das Modul übernimmt zwei voneinander unabhängige Aufgaben:

1.  **Aktive API-Kommunikation:** Aufrufende Skripte übergeben einen
    Auftrag über `APIRequest`. Das Modul führt die API-Abfrage aus und
    legt das Ergebnis in `APIResponse` ab.
2.  **Ereignisverarbeitung:** Hue-Ereignisse kommen über den
    angeschlossenen SSE-Client beim Splitter an. Das Modul verarbeitet
    diese Ereignisse und aktualisiert die zugeordneten
    HW20-Symcon-Objekte.

Die aufrufenden Skripte müssen weder HTTPS-Verbindungen noch
Hue-Authentifizierung selbst implementieren.

## 2. Zentrale Konfiguration

Die Bridge-Konfiguration liegt zentral in `HW20_Definitions` unter der
Konstante `HW20_HUE_BRIDGES`.

Der Zugriff erfolgt über einen `BridgeKey`, beispielsweise `PENTHAUS`.
Die Konfiguration enthält insbesondere:

-   Bridge-Name
-   IP-Adresse
-   Hue-API-Zugangsschlüssel (`api_user`)

Das Modul lädt die Definitionen über `LoadHW20Definitions()` und löst
die konkrete Konfiguration mit `ResolveBridgeConfig()` auf.
`HW20_HueApi` erhält diese Auflösung über einen Callback; die
Bridge-Zugangsdaten werden dadurch nicht in der API-Klasse dupliziert.
Es gibt keine implizite Standardbridge für API-Aufrufe: Der BridgeKey
wird ausdrücklich im Auftrag angegeben.

## 3. Einzelne API-Abfrage: `HueRequest()`

`HueRequest()` ist die öffentliche Modul-Basisfunktion für genau einen
Aufruf an die Hue API V2. Sie bleibt als Kompatibilitätsschnittstelle in
`HW20_HueBridge` erhalten und delegiert den HTTP-Aufruf an
`HW20_HueApi::HueRequest()`.

**Signatur:**

``` php
public function HueRequest(
    string $BridgeKey,
    string $Method,
    string $ResourcePath,
    ?array $Payload = null
): array
```

Unterstützte HTTP-Methoden:

-   `GET` -- Ressource lesen
-   `PUT` -- Ressource bzw. Eigenschaften aktualisieren
-   `POST` -- API-Aktion ausführen bzw. Ressource anlegen, soweit von
    der Hue API unterstützt
-   `DELETE` -- Ressource löschen, soweit von der Hue API unterstützt

Der Resource-Pfad wird relativ zu `/clip/v2/resource/` angegeben.
Beispiel: `light`.

Bei `PUT` und `POST` kann ein Payload-Array übergeben werden. Es wird
als JSON übertragen.

### Rückgabe

Die Funktion liefert ein strukturiertes Array mit folgenden Feldern:

  Feld          Bedeutung
  ------------- --------------------------------------------------------
  `ok`          Gesamtergebnis aus HTTP-Status und Hue-API-Fehlerliste
  `http_code`   HTTP-Statuscode
  `data`        Von der Hue API gelieferte Daten
  `errors`      Fehlerliste der Hue API
  `error`       Zusammengefasster Fehlertext, falls vorhanden
  `raw`         Ursprüngliche HTTP-Antwort

Transportfehler, ungültige JSON-Antworten und von der Hue API gemeldete
Fehler werden berücksichtigt.

## 4. Sammelabfrage: `HueRequestMultiple()`

`HueRequestMultiple()` führt mehrere GET-Abfragen für dieselbe Bridge
nacheinander aus. Die öffentliche Modulmethode bleibt als
Kompatibilitätsschnittstelle erhalten und delegiert an
`HW20_HueApi::HueRequestMultiple()`.

**Signatur:**

``` php
public function HueRequestMultiple(
    string $BridgeKey,
    array $ResourcePaths
): array
```

Beispiel:

``` php
$Result = $this->HueRequestMultiple(
    'PENTHAUS',
    ['device', 'room', 'zone']
);
```

Eigenschaften:

-   Alle Ressourcen werden mit `GET` abgefragt.
-   Die Einzelantworten bleiben unter ihrem jeweiligen Ressourcennamen
    erhalten.
-   Leere oder ungültige Resource-Pfade werden als Fehler behandelt.
-   Doppelt angegebene Ressourcen werden als Fehler behandelt.
-   Fehler einzelner Abfragen werden gesammelt; die übrigen Abfragen
    werden weiterhin ausgeführt.
-   `ok` ist nur dann `true`, wenn alle angeforderten Ressourcen
    erfolgreich abgefragt wurden.

### Rückgabeformat

``` json
{
  "ok": true,
  "bridge": "PENTHAUS",
  "resources": {
    "device": {
      "ok": true,
      "http_code": 200,
      "data": [],
      "errors": [],
      "error": "",
      "raw": "..."
    },
    "room": {
      "ok": true,
      "http_code": 200,
      "data": [],
      "errors": [],
      "error": "",
      "raw": "..."
    },
    "zone": {
      "ok": true,
      "http_code": 200,
      "data": [],
      "errors": [],
      "error": "",
      "raw": "..."
    }
  },
  "errors": []
}
```

Die leeren Arrays und der gekürzte Raw-Inhalt sind hier nur Platzhalter
zur Darstellung der Struktur.

## 5. Öffentliche Auftragsschnittstelle: `RequestAction()`

Aufrufende Skripte verwenden die IP-Symcon-Aktionsschnittstelle. Sie
müssen `HueRequest()` oder `HueRequestMultiple()` nicht direkt aufrufen.

Die Auftragsdaten werden als JSON-String an die Aktion `APIRequest`
übergeben. `RequestAction()` erkennt anhand der enthaltenen Schlüssel,
ob eine Einzel- oder Sammelabfrage gewünscht ist.

### 5.1 Einzelabfrage

Auftragsformat:

``` php
$Request = [
    'bridge'   => 'PENTHAUS',
    'method'   => 'GET',
    'resource' => 'light',
    'payload'  => null
];

IPS_RequestAction(
    $BridgeInstanceID,
    'APIRequest',
    json_encode($Request)
);
```

Bei einer Einzelabfrage wird `HueRequest()` verwendet. Für
Schreibzugriffe können `method` und `payload` entsprechend gesetzt
werden.

### 5.2 Sammelabfrage

Auftragsformat:

``` php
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
```

Sobald der Schlüssel `resources` vorhanden ist, behandelt
`RequestAction()` den Auftrag als Sammelabfrage und ruft
`HueRequestMultiple()` auf.

Sammelabfragen unterstützen ausschließlich `GET`. Wird eine andere
Methode angegeben oder ist `resources` kein Array, liefert das Modul
eine entsprechende Fehlermeldung.

### 5.3 Ergebnis auslesen

Das Modul serialisiert das Ergebnis als JSON und schreibt es in die
String-Variable `APIResponse`.

Ein aufrufendes Skript liest die Antwort anschließend aus:

``` php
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

Bei einer Sammelabfrage befinden sich die Einzelantworten unter:

-   `$Response['resources']['device']`
-   `$Response['resources']['room']`
-   `$Response['resources']['zone']`

Das aufrufende Skript muss die Antwort auf `ok` prüfen und darf nicht
ungeprüft von einem erfolgreichen Abruf ausgehen.

**Hinweis:** `APIResponse` ist eine gemeinsame Ergebnisvariable der
Modulinstanz. Bei zeitlich überlappenden Aufträgen kann ein Auftrag die
Antwort eines anderen überschreiben. Die hier dokumentierte
Schnittstelle ist synchron für den üblichen unmittelbaren Aufruf mit
anschließendem Auslesen ausgelegt.

## 6. Variablen des Moduls

Das Modul registriert folgende String-Variablen:

  -----------------------------------------------------------------------
  Ident                   Anzeigename             Zweck
  ----------------------- ----------------------- -----------------------
  `APIRequest`            Hue API Request         Aktionsvariable für
                                                  API-Aufträge

  `APIResponse`           Hue API Response        JSON-Ergebnis des
                                                  letzten API-Auftrags
  -----------------------------------------------------------------------

`APIRequest` wird in `ApplyChanges()` mit `EnableAction()` als
Aktionsvariable aktiviert.

## 7. SSE-Ereignisverarbeitung über `ReceiveData()`

Die Ereignisverarbeitung wird nicht durch ein aufrufendes Skript
gestartet. Sie erfolgt automatisch über die IP-Symcon-Verbindung
zwischen SSE-Client (IO) und `HW20_HueBridge` (Splitter).

Ablauf:

1.  Der SSE-Client empfängt ein Hue-Ereignis.
2.  Der SSE-Client übergibt die Nachricht mit `SendDataToChildren()` an
    seine verbundenen Kindinstanzen.
3.  IP-Symcon ordnet die Nachricht anhand der Modulverbindungen dem
    zuständigen Splitter zu.
4.  IP-Symcon ruft automatisch `ReceiveData($JSONString)` in
    `HW20_HueBridge` auf.
5.  `ReceiveData()` dekodiert zunächst die äußere Symcon-Nachricht und
    anschließend den JSON-Inhalt in `Data`.
6.  Die enthaltenen Ressourcen werden durch
    `HW20_HueEventProcessor::NormalizeEvent()` normalisiert.
7.  Unterstützte Licht- und Gruppenereignisse werden einem
    HW20-Symcon-Objekt zugeordnet.
8.  `HW20_HueDeviceManager` übernimmt die Aktualisierung des Geräte-
    bzw. Gruppenstatus.

### Unterstützte Ereigniszuordnungen im aktuellen Code

-   `light`: Zuordnung über die Hue-Light-Resource-ID (`light_rid`)
-   `room` und `zone`: Zuordnung über die Gruppenressource und die
    zugehörige `grouped_light`-ID

Nicht unterstützte Ressourcentypen werden protokolliert und nicht als
Geräte- oder Gruppenstatus übernommen.

Ist die Bridge-Instanz über `BridgeEnabled` deaktiviert, verarbeitet
`ReceiveData()` keine eingehenden Ereignisse.

## 8. Fehlerbehandlung und Diagnose

Die aktive API-Kommunikation unterscheidet insbesondere:

-   ungültige oder fehlende Bridge-Konfiguration
-   ungültige HTTP-Methode
-   fehlenden Resource-Pfad
-   ungültigen Payload
-   cURL- bzw. Transportfehler
-   ungültige JSON-Antwort
-   HTTP-Fehlerstatus
-   Fehler, die innerhalb der Hue-API-Antwort gemeldet werden

Bei Sammelabfragen werden Fehler pro Ressource gesammelt. Ein Fehler bei
einer Ressource verhindert nicht, dass die übrigen angeforderten
Ressourcen ebenfalls abgefragt werden.

Die SSE-Verarbeitung protokolliert unter anderem Dekodierungsfehler,
Normalisierungsfehler, fehlende Zielobjekte und Fehler bei der
Aktualisierung.

## 9. Sicherheit und Betriebsbedingungen

Die Kommunikation zur lokalen Hue Bridge erfolgt über HTTPS. Der
Hue-API-Schlüssel wird aus `HW20_Definitions` geladen und nicht in den
aufrufenden Skripten dupliziert.

Die aktuelle Implementierung deaktiviert die TLS-Zertifikatsprüfung für
die lokale Bridge, da diese üblicherweise ein selbstsigniertes
Zertifikat verwendet. Diese Einstellung darf nicht ohne gesonderte
Sicherheitsprüfung auf andere Kommunikationsziele übertragen werden.

## 10. Zuständigkeiten im HW20-System

  ----------------------------------------------------------------------------
  Komponente                               Zuständigkeit
  ---------------------------------------- -----------------------------------
  `HW20_Definitions`                       Zentrale Bridge-Konfiguration

  `HW20_HueBridge`                         Auftragsschnittstelle,
                                           Bridge-Konfiguration, Delegation an
                                           die API-Klasse und
                                           SSE-Ereignisannahme

  `HW20_HueApi`                            Gekapselte HTTP-Kommunikation mit
                                           der Hue API V2

  `HW20_HueBridge::HueRequest()`           Öffentliche Modul-Schnittstelle für
                                           eine einzelne API-Abfrage;
                                           delegiert an `HW20_HueApi`

  `HW20_HueBridge::HueRequestMultiple()`   Öffentliche Modul-Schnittstelle für
                                           mehrere GET-Abfragen; delegiert an
                                           `HW20_HueApi`

  `HW20_HueApi`                            Führt den eigentlichen
                                           HTTP-Transport aus

  `RequestAction()`                        Auswahl und Ausführung der
                                           angeforderten Abfrageart

  `HW20_HueEventProcessor`                 Normalisierung eingehender
                                           Hue-Ereignisse

  `HW20_HueDeviceManager`                  Übernahme normalisierter Zustände
                                           in Symcon-Objekte

  Aufrufendes HW20-Skript                  Fachliche Auswertung,
                                           Datenaufbereitung und Speicherung
  ----------------------------------------------------------------------------

### Wichtige Architekturregel

Aufrufende Skripte sollen keine eigene Hue-HTTP-Kommunikation aufbauen.
Sie verwenden die `APIRequest`-Schnittstelle des Moduls. Die fachliche
Weiterverarbeitung -- beispielsweise das Erstellen und Speichern des
Hue-Inventars -- bleibt Aufgabe des aufrufenden Skripts.

## 11. Auslagerung des HTTP-Transports in `HW20_HueApi`

**Dokumentierter Stand:** 08.12.2026

### 11.1 Ziel der Änderung

Die HTTP-Kommunikation wurde aus `HW20_HueBridge` in eine eigenständige
PHP-Klasse `HW20_HueApi` ausgelagert. Damit werden die Aufgaben klarer
getrennt:

-   `HW20_HueBridge` bleibt das IP-Symcon-Modul und stellt die Instanz-
    und Aktionsschnittstelle bereit.
-   `HW20_HueApi` übernimmt den eigentlichen HTTP-Transport zur Hue API
    V2.
-   `HW20_HueBridge::ResolveBridgeConfig()` bleibt die zentrale Stelle
    zur Auflösung der Bridge-Konfiguration.
-   `HW20_HueEventProcessor` und `HW20_HueDeviceManager` behalten ihre
    bisherigen Aufgaben in der SSE-Ereignisverarbeitung.

Die SSE-Verarbeitung über `ReceiveData()` wurde in diesem Arbeitsschritt
nicht umgebaut.

### 11.2 Einbindung und Konstruktor

Die neue Klassendatei `HW20_HueApi.php` wird im Modul eingebunden. Das
Modul hält eine nullable Objektreferenz:

``` php
private ?HW20_HueApi $HueApi = null;
```

Die Klasse erhält beim Erzeugen einen Callback auf die vorhandene
Konfigurationsauflösung:

``` php
$this->HueApi = new HW20_HueApi(
    fn(string $Key): ?array => $this->ResolveBridgeConfig($Key)
);
```

Der Resolver liefert für einen gültigen BridgeKey die
Konfigurationswerte `key`, `name`, `ip` und `api_user`. Er normalisiert
den Schlüssel und prüft, ob die zentrale Konfiguration
`HW20_HUE_BRIDGES` vorhanden und vollständig ist. Bei ungültiger oder
unvollständiger Konfiguration wird `null` zurückgegeben.

### 11.3 Kompatibilitätsschnittstellen

Die öffentlichen Methoden in `HW20_HueBridge` bleiben bestehen:

-   `HueRequest($BridgeKey, $Method, $ResourcePath, $Payload)`
-   `HueRequestMultiple($BridgeKey, $ResourcePaths)`

Die Methoden dienen als Wrapper. Sie prüfen, ob das Klassenobjekt
vorhanden ist, und delegieren anschließend an die entsprechende Methode
von `HW20_HueApi`. Dadurch bleibt der bestehende Aufrufweg über
`RequestAction()` und `APIRequest` erhalten.

### 11.4 Lebenszyklus und bedarfsgesteuerte Initialisierung

Beim ersten Integrationstest wurde das Klassenobjekt in `ApplyChanges()`
erzeugt. Beim späteren Aufruf über `APIRequest` meldete die Diagnose in
`HueRequest()` jedoch:

``` text
HueApi-Objekt: NULL
```

Der Aufruf erreichte `HueRequest()` bereits, das Objekt war zu diesem
Zeitpunkt aber nicht vorhanden. Deshalb wurde zusätzlich eine
bedarfsgesteuerte Initialisierung direkt im `HueRequest()`-Wrapper
eingerichtet:

``` php
if ($this->HueApi === null) {
    $this->HueApi = new HW20_HueApi(
        fn(string $Key): ?array => $this->ResolveBridgeConfig($Key)
    );
}
```

Danach wird die Anfrage an die Klasse weitergegeben:

``` php
return $this->HueApi->HueRequest(
    $BridgeKey,
    $Method,
    $ResourcePath,
    $Payload
);
```

Die Initialisierung in `ApplyChanges()` bleibt im dokumentierten Stand
ebenfalls enthalten. Die bedarfsgesteuerte Initialisierung stellt
zusätzlich sicher, dass das Objekt unmittelbar beim tatsächlichen
API-Aufruf bereitsteht.

### 11.5 Durchgeführter Integrationstest

Der Test erfolgte über die bestehende `HW20_HueBridge`-Instanz und nicht
über eine separate Testklasse.

  Element                               Symcon-ID
  ----------------------------------- -----------
  `HW20_HueBridge`-Instanz                `51040`
  `APIRequest` -- Hue API Request         `49405`
  `APIResponse` -- Hue API Response       `27235`

Verwendeter lesender Testauftrag:

``` json
{
    "bridge": "PENTHAUS",
    "method": "GET",
    "resource": "light"
}
```

Aufrufweg:

``` text
APIRequest
    → RequestAction()
    → HW20_HueBridge::HueRequest()
    → HW20_HueApi::HueRequest()
    → Hue Bridge
    → APIResponse
```

Die zurückgegebene Antwort enthielt:

``` json
{
    "ok": true,
    "http_code": 200
}
```

Im Datenbereich wurden Hue-Lichtressourcen zurückgegeben; im
übermittelten Antwortausschnitt war unter anderem die Lampe `Testlampe`
enthalten.

**Bewertung:** Der GET-Aufruf der Ressource `light` über die Bridge
`PENTHAUS` war erfolgreich. Damit sind die Einbindung der Klasse, der
Konstruktor-Callback, die Konfigurationsauflösung und der lesende
HTTP-Aufruf über den bestehenden Modul-Aufrufweg praktisch bestätigt.

### 11.6 Abgrenzung des Testergebnisses

Der erfolgreiche Test bestätigt ausdrücklich den einzelnen GET-Aufruf
`light` für `PENTHAUS`. Nicht durch diesen Test nachgewiesen sind:

-   der separate Laufzeittest von `HueRequestMultiple()`,
-   Schreibzugriffe mit `PUT` und `POST`,
-   Löschzugriffe mit `DELETE`,
-   ein vollständiger Regressionstest aller Ressourcen und Bridges.

Diese Prüfungen bleiben weitere Arbeitsschritte.

### 11.7 Aktueller Architekturstand

  -----------------------------------------------------------------------
  Komponente                          Aufgabe nach der Auslagerung
  ----------------------------------- -----------------------------------
  `HW20_HueBridge`                    IP-Symcon-Instanz,
                                      RequestAction-Schnittstelle,
                                      Konfigurationsauflösung, Delegation
                                      und SSE-Ereignisannahme

  `HW20_HueApi`                       HTTP-Kommunikation mit der Hue API
                                      V2

  `HW20_HueEventProcessor`            Normalisierung eingehender
                                      Hue-Ereignisse

  `HW20_HueDeviceManager`             Übernahme der normalisierten
                                      Zustände in HW20-Symcon-Objekte
  -----------------------------------------------------------------------

Die Auslagerung betrifft den aktiven HTTP-Aufrufpfad. Sie ändert nicht
den bereits bestehenden SSE-Ereignisweg.


---

# Ergänzung – Scene Apply: API-Planer und Symbox-Dry-Run (18.12.2026)

**Zugehöriger Projektstatus:** `HW20_PROJEKTSTATUS.md`, Abschnitte 46–48  
**Implementierungsbranch:** `feature/dev-environment`

## 1. API-Einstieg

Der API-Befehl `apply_scene` wird in `HW20_HueBridge/module.php` verarbeitet. Der Dispatcher validiert die Request-Struktur und die Felder `scene_variable_id`, `scene_name`, `slot` und `mode`. Anschließend delegiert er an `HW20_TeachManager::ApplyScene()`.

Für den Dry Run wird der TeachManager ohne initialisierte HueApi erzeugt. Die Planerstellung ist damit von einer aktiven Hue-Bridge-Verbindung getrennt.

## 2. Auswahlregeln

- `scene_variable_id` ist verpflichtend.
- Mindestens `scene_name` oder `slot` muss angegeben werden.
- Sind Name und Slot angegeben, ist der Szenenname maßgeblich.
- Der Szenenname wird exakt mit dem gespeicherten Namen verglichen.
- Ein nicht gefundener Name wird nicht durch einen gültigen Slot ersetzt.
- `execute` ist im aktuellen TeachManager noch nicht implementiert; unterstützt ist ausschließlich `dry_run`.

## 3. Planablage

Der Plan wird in einer Stringvariable `InstructionJson` direkt unterhalb der Szenenvariable abgelegt. Er umfasst Metadaten, Hue-Anweisungen, OtherObject-Anweisungen, Validierung und Ausführungsstatus. Im Dry Run wird ausschließlich der Plan erstellt und gespeichert; Schaltbefehle werden nicht gesendet.

## 4. Symbox-Nachweise

Der Positivtest mit `HW20_Szenen_Test` (ID `25905`), `WohnzimmerEin` (Slot `1`) war erfolgreich. Der Plan wurde gespeichert und als gültig bewertet.

Der Negativtest verwendete den nicht vorhandenen Namen `DiesenNamenGibtEsNicht` zusammen mit Slot `1`. Die Symbox gab `ok=false`, `saved=false`, `valid=false`, die Meldung „Der angegebene Szenenname wurde nicht gefunden.“ und `plan=null` zurück. Damit ist der fehlende Fallback auf Slot 1 praktisch bestätigt.

Die tatsächliche Szenenausführung ist nicht Bestandteil dieser Tests und bleibt nicht implementiert bzw. nicht freigegeben.

## 5. Nächster geplanter Ablauf

Als nächster fachlicher Test wird eine reale HW20-Funktionsgruppe angelegt. Über diese Gruppe wird eine neue Szenen-JSON per Teach erstellt. Nach Prüfung der erzeugten Szenendaten wird ein weiterer Dry Run mit dieser neuen Szene durchgeführt. Erst danach wird die Ausführungsarchitektur separat betrachtet.
