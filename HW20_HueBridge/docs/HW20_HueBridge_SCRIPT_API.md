# HW20 HueBridge – Script- und Schnittstellen-API

**Stand: 01.01.2027 – API-Vertrag und Create/Update-Abgrenzung ergänzt**  
**Repository:** `autopool123/HW20_Symcon`  
**Branch:** `feature/dev-environment`

Diese Dokumentation beschreibt die aktuell im Code vorhandenen Einstiegspunkte für aufrufende IP-Symcon-Scripte. Sie unterscheidet bewusst zwischen der stabil vorgesehenen Modul-Schnittstelle, den direkt verwendbaren Manager-Klassen und internen Fachmethoden.

> **Wichtig:** Die Beschreibung bildet den implementierten Stand ab. Ein vorhandener API-Parameter bedeutet nicht automatisch, dass der gesamte dahinterliegende Lebenszyklus bereits praktisch getestet oder produktiv freigegeben ist. `dry_run` und `execute` sind implementiert; der reale End-to-End-Test mit Hue- und KNX-Teilnehmern bleibt dem Praxisprojekt vorbehalten.

## 1. Empfohlener Einstieg: HueBridge-Modulinstanz

Die zentrale externe Schnittstelle ist die `APIRequest`-Variable der jeweiligen `HW20_HueBridge`-Instanz.

Ein Aufruf erfolgt über:

```php
$BridgeInstanceID = 51040; // Beispiel: PENTHAUS
$Request = [
    'bridge' => 'PENTHAUS',
    'set_power_safe' => [
        'object_id' => 35301,
        'settings' => [
            'on' => true,
            'brightness' => 65
        ]
    ]
];

IPS_RequestAction(
    $BridgeInstanceID,
    'APIRequest',
    json_encode($Request, JSON_THROW_ON_ERROR)
);

$ResponseID = IPS_GetObjectIDByIdent('APIResponse', $BridgeInstanceID);
$Result = json_decode(GetValueString($ResponseID), true);
```

Die Modulinstanz verarbeitet den JSON-Auftrag in `ProcessAPIRequest()`. Das Ergebnis wird als JSON in `APIResponse` bereitgestellt. Die Beispiel-IDs sind installationsabhängig und müssen im jeweiligen Symcon-System ermittelt werden.

Pro Request sollte genau ein benannter Befehl übergeben werden. Das Modul wertet den ersten erkannten Befehl gemäß seiner internen Priorität aus.

## 2. Modulbefehle

### 2.1 Inventar und Provisionierung

| Befehl | Parameter / Form | Wirkung |
|---|---|---|
| `test_fetch_inventory` | `'test_fetch_inventory' => true` | Ruft die Bridge-Rohdaten ab. Lesender Diagnoseaufruf. |
| `test_normalize_inventory` | `'test_normalize_inventory' => true` | Ruft Rohdaten ab und führt die produktive Normalisierung aus. Ändert weder Inventory noch Symcon-Objekte. |
| `update_inventory` | `'update_inventory' => true`; optional `bridge => 'PENTHAUS'` | Aktualisiert Inventory und Capability-Daten. Ohne Bridge-Angabe werden die konfigurierten Bridges gemeinsam verarbeitet. Danach läuft die vorgesehene Provisionierung. Schreibender Vorgang. |
| `provision_object` | `'provision_object' => ['object_id' => 12345]` | Provisioniert gezielt ein bereits vorhandenes Hue-Device oder eine Zone anhand der Symcon-Objekt-ID. Benötigt den passenden `bridge`-Key im Request. |
| `resources` | `resources => ['light/<RID>', ...]`; optional `method => 'GET'` | Mehrere Hue-Ressourcen gesammelt abfragen. Ausschließlich GET. |

Beispiel für die gezielte Provisionierung:

```php
$Request = [
    'bridge' => 'PENTHAUS',
    'provision_object' => [
        'object_id' => 35301
    ]
];
```

**Architekturgrenze:** Der ProvisioningManager aktualisiert nur passende, bereits vorhandene Symcon-Objekte/Kategorien. Er ist nicht dafür vorgesehen, die übergeordnete Symcon-Kategoriestruktur neu aufzubauen. Die vollständige Liste erkannter Hue-Ressourcen stammt aus dem Inventory, nicht aus der Menge bereits provisionierter Symcon-Objekte.

### 2.2 Dauerhafte Provisioning-Übersicht

Ein erfolgreicher `update_inventory`-Lauf aktualisiert zusätzlich die zentrale JSON-Variable `HueProvisioningOverview` im einzigen `HW20_Core`.

Die Übersicht wird aus dem vollständigen zentralen `HueInventory` und der aktuellen Symcon-Objektstruktur aufgebaut. Sie ist damit unabhängig davon, welcher Request zuletzt in `APIResponse` steht.

**Die Variable befindet sich unter der HW20_Core-Instanz:**

- Ident: `HueProvisioningOverview`
- Typ: String / JSON
- Inhalt je Bridge: zuerst `existing`, danach `missing`
- `existing`: `ident`, `name`, `symcon_id`
- `missing`: `ident`, `name`

Beispiel für einen vollständigen Inventory-Lauf:

```php
$Request = [
    'update_inventory' => true
    // bridge bewusst weglassen: alle konfigurierten Bridges aktualisieren
];

IPS_RequestAction(
    $BridgeInstanceID,
    'APIRequest',
    json_encode($Request, JSON_THROW_ON_ERROR)
);
```

Auch bei einem gezielten Lauf mit `'bridge' => 'PENTHAUS'` wird die Übersicht anschließend aus dem vollständigen resultierenden Inventory für alle enthaltenen Bridges neu erzeugt. Die Einträge der anderen Bridges bleiben daher erhalten.

**Speicherstatus in APIResponse:**

| Feld | Bedeutung |
|---|---|
| `overview_saved` | `true`, wenn die neue Übersicht vollständig erzeugt und in die Core-Variable geschrieben wurde |
| `overview_errors` | Fehlerliste; bei erfolgreicher Erzeugung leer |

`overview_saved` ist getrennt von `ok`, `saved` und `provisioning_ok` zu betrachten. Das Inventory kann erfolgreich gespeichert sein, auch wenn die abgeleitete Übersicht wegen eines separaten Fehlers nicht aktualisiert werden konnte. In diesem Fall bleibt der vorherige Inhalt von `HueProvisioningOverview` erhalten.

**Verwendung:** Die Liste dient als Dokumentation und Arbeitsübersicht für fehlende Symcon-Kategorien. Fehlende Einträge werden nicht automatisch angelegt. Nach manuellem Anlegen einer passenden Kategorie wird sie beim nächsten Inventory-Lauf anhand des Ident als `existing` erkannt und mit der Symcon-ID aufgenommen.

Weitere technische Einzelheiten und das JSON-Schema stehen in `docs/HW20_PROVISIONING_OVERVIEW.md`.

### 2.3 Sichere Steuerung

| Befehl | Parameter | Verwendung |
|---|---|---|
| `set_power_safe` | `object_id`, `settings` | Bevorzugter, einheitlicher Steuerungseinstieg. Erkennt anhand der `HueData`, ob eine einzelne Leuchte oder eine Zone angesteuert wird. |
| `set_light_safe` | `light_object_id`, `settings` | Rückwärtskompatibler, expliziter Einstieg für ein einzelnes Hue-Licht. |
| `set_zone_safe` | `zone_object_id`, `settings` | Rückwärtskompatibler, expliziter Einstieg für eine Hue-Zone. |

Beispiel:

```php
$Request = [
    'bridge' => 'PENTHAUS',
    'set_power_safe' => [
        'object_id' => 35301,
        'settings' => [
            'on' => true,
            'brightness' => 65
        ]
    ]
];
```

Die konkreten unterstützten Einstellungsfelder werden im ControlManager zunächst technisch validiert. Bei Einzellichtern stammen die individuellen Fähigkeiten und Grenzwerte aus dem zentral gespeicherten `HueCapabilities`-Bestand; der Apply-Pfad führt dafür keinen Live-GET der Light-Ressource aus. Die gespeicherten individuellen Grenzen werden weiterhin angewendet. Fehlt der Capability-Datensatz oder ist er ungültig, wird der Schreibvorgang kontrolliert abgebrochen; es gibt keinen stillen Live-Fallback. Bei Zonen hängt das Verhalten von `HueData.InhibitLimits` ab (siehe Abschnitt 2.4.1).

**Phasenorientierte Scene-Apply-Ausführung:** `ApplyScene()` führt Hue-Teilnehmer nicht mehr vollständig nacheinander aus. Zuerst werden die Versorgungen aller ON-Ziele eingeschaltet; gemeinsam genutzte Versorgungsobjekte werden innerhalb der Szene nur einmal angefordert. Danach werden alle OFF-Ziele sofort per Hue ausgeschaltet. Ihre Versorgungen werden nach erfolgreichem Hue-OFF abgeschaltet, außer wenn dieselbe Versorgung von mindestens einem ON-Ziel benötigt wird. Anschließend folgt genau eine gemeinsame Stabilisierungszeit von zwei Sekunden, sofern mindestens eine Versorgung tatsächlich neu eingeschaltet wurde. OFF-Ziele, deren Versorgung durch ein anderes ON-Ziel neu eingeschaltet wurde, erhalten nach dieser Pause vorsorglich einen zweiten OFF-Befehl. Zum Schluss werden alle ON-Ziele mit ihren vollständigen Helligkeits- und Farbparametern eingeschaltet. Ein Vorab-OFF nach der Stabilisierung wird dabei nur für neu versorgte Einzellichter gesendet, niemals als Gruppen-OFF für eine Zone. Bei bereits versorgten Einzellichtern wird kein zusätzlicher Vorab-OFF ausgelöst.

Die genaue Bedeutung und Einheit der Werte ist der Implementierung von `HW20_HueControlManager::BuildChanges()` und den zugehörigen Validierungen zu entnehmen. Unbekannte oder nicht unterstützte Einstellungen dürfen nicht als gültig vorausgesetzt werden.

**Empfehlung:** Für neue aufrufende Scripte `set_power_safe` verwenden. Die expliziten Einzellicht-/Zonenbefehle bleiben für Kompatibilität und gezielte Aufrufe bestehen.

### 2.4 PowerSupply-Konfiguration

Für die Zuordnung eines Symcon-PowerSupply-Objekts zu einem Hue-Objekt wird die bestehende Modul-API um den Befehl `set_power_supply_config` erweitert. Die Konfiguration wird in der `HueData` des angegebenen Hue-Objekts gespeichert.

Der Befehl ist über die bestehende `APIRequest`-Schnittstelle implementiert. Er delegiert an `HW20_HueProvisioningManager::SetPowerSupplyConfig()`.

Geplante Request-Struktur:

```php
$Request = [
    'set_power_supply_config' => [
        'object_id' => 55412,
        'power_supplies' => [
            [
                'symcon_id' => 39812,
                'switch_allowed' => 3
            ]
        ]
    ]
];
```

- `object_id`: positive Symcon-Objekt-ID des Hue-Devices oder der Hue-Zone, deren `HueData` geändert werden soll.
- `power_supplies`: Liste der zugeordneten Symcon-PowerSupply-Objekte.
- `symcon_id`: positive Symcon-Objekt-ID des PowerSupply-Objekts.
- `switch_allowed`: Schaltberechtigung als Integer:
  - `0`: weder EIN noch AUS
  - `1`: nur EIN
  - `2`: nur AUS
  - `3`: EIN und AUS

**Wirksamkeit im Apply-Ablauf:** `switch_allowed` wird auch in der phasenorientierten Szenenausführung zentral in `HW20_HueControlManager::ProcessPowerSupplies()` geprüft. Bei einem tatsächlich erforderlichen Wechsel wird vor `RequestAction()` das passende Bit geprüft: Bit 1 für EIN, Bit 2 für AUS. Ist die Versorgung bereits im gewünschten Zustand, wird kein Schaltbefehl ausgeführt und daher keine Berechtigung benötigt. Bei fehlender Berechtigung wird die physische Versorgungsschaltung mit dem Status `not_allowed` übersprungen.

Die Berechtigung bezieht sich ausschließlich auf das Schalten des Symcon-PowerSupply-Objekts. Sie sperrt nicht den Hue-Befehl selbst: Ein Hue-ON/OFF kann weiterhin ausgeführt werden, auch wenn die zugehörige physische Versorgung nicht geschaltet werden darf. Die phasenorientierten Methoden `PreparePowerOn()` und `PowerOffAfterHue()` verwenden dieselbe Prüfung; die Phasenorchestrierung umgeht die Berechtigung nicht.

Der Befehl konfiguriert ausschließlich die Zuordnung in `HueData`. Er schaltet das PowerSupply-Objekt nicht und startet keine automatische Provisionierung. Die übrigen Felder der vorhandenen `HueData` müssen erhalten bleiben.

Die interne Zuständigkeit liegt beim bestehenden `HW20_HueProvisioningManager`; eine zusätzliche Manager-Klasse ist nicht erforderlich. `HW20_HueBridge::ProcessAPIRequest()` nimmt den Auftrag über die vorhandene `APIRequest`-Variable entgegen und delegiert ihn an den ProvisioningManager. Der Aufruf aus einem Anwendungsscript verwendet weiterhin den in Abschnitt 1 beschriebenen Weg über `IPS_RequestAction()`. Eine leere Liste `power_supplies => []` entfernt alle Zuordnungen. Ungültige Objekt-IDs, ungültige HueData-Identitäten und Werte außerhalb der Schaltmaske 0 bis 3 werden abgewiesen. Die Methode prüft, dass die referenzierte HueData zu einem vorhandenen Device oder einer vorhandenen Zone gehört, und verändert keine anderen HueData-Felder.

#### 2.4.1 Konfiguration der Zonengrenzwerte

Für eine vorhandene Hue-Zone kann das Feld `HueData.InhibitLimits` über den API-Befehl `set_zone_limit_config` gesetzt werden. Die Implementierung liegt in `HW20_HueProvisioningManager::SetZoneLimitConfig()`; eine zusätzliche Manager-Klasse ist nicht erforderlich.

Beispiel:

```php
$Request = [
    'set_zone_limit_config' => [
        'object_id' => 55412,
        'inhibit_limits' => false
    ]
];
```

- `object_id`: positive Symcon-Objekt-ID einer bereits vorhandenen Hue-Zone.
- `inhibit_limits`: Boolean oder `null`.
  - `true`: technischer Payload-Aufbau und Wertebereichsprüfung; anschließend direkter PUT an `grouped_light`. Keine Live-Abfrage der Zone oder ihrer Lampen und keine Capability-/Grenzwertprüfung im Apply-Pfad. Die Hue Bridge entscheidet über die Umsetzung.
  - `false`: bisheriger Prüfpfad mit Live-Abfrage der Zone und der beteiligten Lampen; gemeinsame Fähigkeiten und Min-/Max-Grenzen werden geprüft und angewendet.
  - `null`: Standardverhalten; entspricht aktuell `true`.

Der aktuelle optimierte `true`-Pfad wurde am 31.12.2026 auf der Symbox für `Z-WziDeckeQLights` (Objekt-ID 20904) erfolgreich bestätigt: `group_read_ms = 0`, `light_capability_read_count = 0`, `step = write_group`, HTTP 200. Die vollständige persistierte Aggregation von Zone-Capabilities ist davon getrennt und noch nicht implementiert.

Der Befehl akzeptiert ausschließlich Hue-Zonen, keine einzelnen Hue-Devices oder Räume. Die Methode prüft die vorhandene Objektkategorie, die direkte Stringvariable `HueData` sowie die Zonenidentität anhand von `resource_type`, `resource_id` und `grouped_light_id`. Es wird ausschließlich das Feld `InhibitLimits` geändert; alle übrigen HueData-Felder bleiben erhalten. Es findet keine Steuerung der Lampen und keine erneute Provisionierung statt.

**Hinweis:** Die frühere Beschreibung einer individuellen Mirek-Prüfung bei `InhibitLimits = true` ist überholt. Der aktuelle `true`-Pfad sendet die technisch validierten Sollwerte unverändert an `grouped_light`; die Hue Bridge übernimmt die Umsetzung. `InhibitLimits` bleibt vorerst als Kompatibilitäts-/Testschalter erhalten. Eine spätere Entfernung erfolgt erst nach Abschluss der Tests.

### 2.5 Teach-Vorbereitung und Szenen

| Befehl | Parameter | Aufgabe |
|---|---|---|
| `teach_groups` | Array von HW20-Gruppen-Objekt-IDs | Liest die ausgewählten Gruppen und löst ihre Teilnehmer auf. |
| `prepare_teach_participants` | Array von Gruppen-Objekt-IDs | Bereitet die Teilnehmer-Stammdaten für den Teach auf. |
| `read_teach_states` | Array von Gruppen-Objekt-IDs | Liest die aktuellen Zustände der Teach-Teilnehmer live von Hue (GET). |
| `teach_hue_scene` | `scene_variable_id`, `group_ids`, optional `scene_name`, `slot` | Teacht eine Szene aus den ausgewählten HW20-Gruppen in eine vorhandene Szenen-Stringvariable. |
| `apply_scene` | `scene_variable_id`, `scene_name` oder `slot`, `mode` | `dry_run` validiert und speichert nur den Plan. `execute` führt einen vollständig validierten Plan über HueControlManager bzw. `RequestAction()` aus und protokolliert Einzelergebnisse. |

Beispiel für einen Szenen-Teach:

```php
$Request = [
    'bridge' => 'PENTHAUS',
    'teach_hue_scene' => [
        'scene_variable_id' => 25905,
        'group_ids' => [58879],
        'scene_name' => 'WohnzimmerEin',
        'slot' => 1
    ]
];
```

Die Szenenvariable muss bereits existieren und vom Typ String sein. Der Teach aktualisiert die dort gespeicherten Szenendaten. Der Rückgabewert enthält unter anderem Status, aktualisierte/übersprungene Teilnehmer, JSON und Informationen zur Persistenz.

**Apply-Ausführung:** `dry_run` führt keinerlei Schaltbefehle aus. `execute` startet nur, wenn der gesamte Szenenplan fehlerfrei validiert wurde. Hue-Teilnehmer werden in gemeinsamen Phasen über `HW20_HueControlManager` ausgeführt: Versorgungen der ON-Ziele, OFF-Befehle, eine optionale gemeinsame Stabilisierung und abschließend ON-Befehle mit Szenenparametern. Gemeinsame Versorgungen werden dedupliziert und bleiben eingeschaltet, wenn sie von einem ON-Ziel benötigt werden. KNX-/sonstige `otherObjects` werden ausschließlich über `RequestAction($VariableID, $DesiredState)` angesteuert und **vor allen Hue-Teilnehmerphasen** ausgeführt. Fehler eines einzelnen OtherObjects werden protokolliert und brechen weder die übrigen OtherObjects noch die anschließende Hue-Ausführung ab. Danach werden die Hue-Teilnehmer phasenorientiert verarbeitet. `InstructionJson` wird vor der Ausführung und nach jedem einzelnen OtherObject sowie während der Hue-Ausführung aktualisiert. Der Execute-Pfad wurde auf der Symbox erfolgreich praktisch getestet. Ein Testlauf für `WohnzimmerEin` (Szenenvariable 25905, Slot 1) führte zwei Teilnehmer erfolgreich aus (`success_count = 2`, `failure_count = 0`); die Hue-Bridge bestätigte den Hue-Schreibzugriff mit HTTP 200, und der KNX-Aufruf über `RequestAction()` war erfolgreich. Zusätzlich wurde der Gruppen-/Teach-/Apply-Lebenszyklus mit einer neu angelegten HW20-Gruppe vom Nutzer als funktionierend bestätigt; Details stehen in `HW20_PROJEKTSTATUS.md`, Abschnitt 75. Gespeicherte `transition`-Werte werden beim Apply als nichtnegative Integer-Dauer in Millisekunden validiert und beim Hue-ON zusammen mit den übrigen Sollwerten übertragen. Der ControlManager bildet daraus Hue-API-v2 `dynamics.duration`. Der Wert wird sowohl beim Einzellicht (`light/{RID}`) als auch bei einer Zone (`grouped_light/{ID}`) im selben Schreibauftrag wie ON, Helligkeit und Farbe gesetzt. Für OFF-Ziele wird kein Transition-Wert übertragen. Szenen ohne gespeicherten Transition-Wert behalten ihr bisheriges Verhalten.

### 2.5.1 Transition bei Szenen und Safe-Steuerung

Das optionale Einstellungsfeld `transition` ist eine nichtnegative Integer-Dauer in **Millisekunden**. Beispiel:

```php
'settings' => [
    'on' => true,
    'brightness' => 65,
    'transition' => 750
]
```

Der Wert wird im `HW20_HueControlManager::BuildChanges()` auf einen Integer ab 0 geprüft und in der Hue-API-v2-Payload als `dynamics.duration` übertragen. Damit gilt die Unterstützung sowohl für einzelne Leuchten als auch für Hue-Zonen. Bei Szenen wird ein gespeicherter Transition-Wert beim Apply in den ON-Zielauftrag übernommen. Die Transition wird gemeinsam mit den übrigen ON-Parametern in einem Hue-Schreibauftrag gesendet. OFF-Aufträge erhalten keine Transition. Fehlt das Feld in einer älteren Szene, wird es nicht ergänzt und das bisherige Verhalten bleibt erhalten.

Die Einheit ist Millisekunden; beispielsweise bedeutet `750` eine Übergangsdauer von 750 ms. Der Wert wird nicht in Sekunden umgerechnet.

### 2.6 Allgemeine Einzelabfrage

Wenn kein benannter Befehl erkannt wird, verwendet das Modul die allgemeinen Felder:

```php
$Request = [
    'bridge' => 'PENTHAUS',
    'method' => 'GET',
    'resource' => 'light/RESOURCE_ID'
];
```

Dieser Weg ist für Diagnose und spezielle Hue-API-Abfragen gedacht. Für normale Bedienvorgänge ist die Safe-Steuerung zu verwenden. Schreibende Hue-Aufträge sollten nicht über einen unkontrollierten allgemeinen Aufruf aus der Visu heraus erfolgen.

## 3. Zentrales Variablen-Aktionsskript

Die Bedienvariablen der provisionierten Leuchten und Zonen verwenden das gemeinsame Custom-Action-Script:

- Datei: `HW20_HueBridge/HW20_globalHueActionScript.php`
- Symcon-Ident: `HW20_globalHueActionScript`
- bekannte Symcon-Script-ID in der Testinstallation: `33246`

Die Visu verändert die jeweilige Bedienvariable. IP-Symcon startet dadurch das gemeinsame Action-Script mit `$_IPS['VARIABLE']` und `$_IPS['VALUE']`. Das Script ermittelt das übergeordnete Objekt und dessen `HueData`, baut die passende Einstellung und ruft anschließend die zentrale Safe-Schnittstelle des HueBridge-Moduls auf.

Zugeordnete Bedienvariablen:

- `Hue_On`
- `Hue_Brightness`
- `Hue_Color_X`
- `Hue_Color_Y`
- `Hue_Color_RGB`
- `Hue_Mirek`

Besonderheit XY/RGB: Änderungen an X oder Y werden lokal übernommen und aktualisieren die RGB-Vorschau; sie lösen noch keinen Hue-Schreibzugriff aus. Die RGB-Aktion mit dem reservierten Commit-Wert `1` übernimmt die gespeicherten X/Y-Werte und stößt die sichere Farbsteuerung an.

Das zentrale Action-Script ist der bevorzugte Weg für direkte IPSView-Bedienvariablen. Ein aufrufendes Anwendungsscript sollte für programmatische Steuerung dagegen die Modulaktion `set_power_safe` verwenden.

### 3.1 Szenen-Button über eine Integer-Statusvariable (Entwurf)

Für einen Szenen-Button ist ein separates Symcon-Aktionsskript vorgesehen. Es ergänzt das zentrale Variablen-Aktionsskript für Hue-Leuchten/Zonen; `HW20_globalHueActionScript.php` wird dafür nicht verändert.

Die Integer-Statusvariable codiert Aktion und Szenenslot:

| Statuswert | Bedeutung |
|---:|---|
| `0` | Ruhezustand / keine Aktion |
| `1` bis `20` | Gespeicherten Szenenslot mit derselben Nummer über `apply_scene` ausführen |
| `101` bis `120` | Szenenslot `Statuswert - 100` mit `teach_hue_scene` neu teachen/aktualisieren |

Die Obergrenze 20 entspricht `HW20_MAX_SCENE_SLOTS` in `libs/HW20_Definitions.php`. Werte außerhalb der genannten Bereiche werden als ungültig behandelt. Nach der Verarbeitung wird die Statusvariable auf `0` zurückgesetzt; auch ein Fehler soll keinen alten Aktionswert stehen lassen.

**Explizite Konfiguration je Aktionsskript:**

- `BridgeInstanceID`: konkrete HW20_HueBridge-Instanz-ID. Eine automatische Ermittlung oder Auswahl einer Bridge ist ausdrücklich ausgeschlossen, da mehrere Bridge-Instanzen betrieben werden.
- `SceneVariableID`: vorhandene Szenen-Stringvariable.
- `GroupIDs`: feste Liste der HW20-Gruppen, die beim Teach verwendet werden. Für Apply wird die in der gespeicherten Szene hinterlegte Teilnehmerliste verwendet.

Beispielwerte aus früheren Tests (vor Verwendung in der eigenen Installation prüfen):

```php
$BridgeInstanceID = 51040;
$SceneVariableID = 25905;
$GroupIDs = [58879];
```

Das Skript übergibt den Auftrag an die konfigurierte Modulinstanz über `APIRequest` / `APIResponse`:

- Teach: `teach_hue_scene` mit `scene_variable_id`, `group_ids` und `slot`; `scene_name` bleibt `null`, damit der Slot adressiert wird und ein bestehender Szenenname erhalten bleibt.
- Play: `apply_scene` mit `scene_variable_id`, `slot` und `mode = execute`.
- Die bestehende Teach-/Apply-Implementierung und die Safe-Steuerung bleiben unverändert; das Aktionsskript ist nur der Auslöser.

**Status:** Ablauf und vollständiger Skriptentwurf wurden am 26.12.2026 besprochen. Das separate Aktionsskript ist noch nicht als Datei im Repository angelegt, nicht in Symcon eingebunden und nicht auf der Symbox getestet. Die genannten IDs sind historische Testwerte und keine automatische oder dauerhaft bestätigte Konfiguration.

**Vor einem Symbox-Einsatz noch zu prüfen:** Typ und Action-Konfiguration der Statusvariable, tatsächliche Bridge-/Szenen-/Gruppen-IDs, Rückgabewert und Inhalt von `APIResponse`, Fehler- und Reset-Verhalten sowie konkurrierende API-Aufrufe. Da `APIResponse` eine gemeinsame Antwortvariable der Modulinstanz ist, muss insbesondere ausgeschlossen werden, dass ein paralleler API-Aufruf die Antwort zwischen Request und Auslesen überschreibt.

## 4. Direkt verwendbare Manager-Klassen

Die folgenden Methoden sind im aktuellen Quellcode öffentlich. Öffentlich bedeutet nicht automatisch, dass sie bereits als langfristig stabile externe API freigegeben sind. Für neue Anwendungsscripte ist nach Möglichkeit die HueBridge-Modul-API vorzuziehen.

### 4.1 HW20_GroupManager

Datei: `libs/HW20_GroupManager.php`

| Methode | Zweck |
|---|---|
| `CreateGroup(int $ParentID, string $GroupName, array $Members = []): int` | Erstellt eine HW20-Gruppe als Symcon-Kategorie mit GroupData-Stringvariable. |
| `GetGroupData(int $GroupObjectID): array` | Liest und validiert die Gruppendaten. |
| `SetGroupName(int $GroupObjectID, string $GroupName): void` | Ändert den Gruppennamen. |
| `AddMember(int $GroupObjectID, int $MemberObjectID, string $MemberType): bool` | Fügt ein Symcon-Objekt als Gruppenmitglied hinzu. |
| `RemoveMember(int $GroupObjectID, int $MemberObjectID): bool` | Entfernt ein Mitglied. |
| `SetMembers(int $GroupObjectID, array $Members): void` | Ersetzt die Mitgliederliste. |
| `GetAllGroups(): array` | Sucht HW20-Gruppen im Symcon-Objektbaum. |
| `GroupExists(int $GroupObjectID): bool` | Prüft, ob das Objekt als HW20-Gruppe erkannt wird. |
| `GroupNameExists(int $ParentID, string $GroupName): bool` | Prüft einen Gruppennamen unter einer Kategorie. |
| `DeleteGroup(int $GroupObjectID): bool` | Löscht eine HW20-Gruppe. |

Die Gruppe ist eine HW20-interne logische Zusammenstellung von Symcon-Objekten. Sie ist nicht mit einem nativen Hue-Room oder einer Hue-Zone gleichzusetzen. Die Mitgliederliste muss die vom GroupManager erwartete Form mit Objekt-ID und Mitgliedstyp verwenden.

### 4.2 HW20_HueProvisioningManager

Datei: `HW20_HueBridge/HW20_HueProvisioningManager.php`

| Methode | Zweck |
|---|---|
| `ProvisionBridge(string $BridgeKey, array $BridgeData, callable $RequestMultiple, array $BridgeCapabilities = []): array` | Orchestriert die Provisionierung einer Bridge anhand normalisierter Inventory- und Capability-Daten. |
| `ProvisionObject(int $ObjectID, array $BridgeData, callable $RequestMultiple, array $BridgeCapabilities = []): array` | Provisioniert ein einzelnes vorhandenes Symcon-Objekt. |
| `SetPowerSupplyConfig(int $HueObjectID, array $PowerSupplies): array` | Aktualisiert ausschließlich `HueData.power_supplies` eines vorhandenen Hue-Devices oder einer Hue-Zone. |
| `PrepareBridgeProvisioning(string $BridgeKey, array $BridgeData, callable $RequestMultiple, array $BridgeCapabilities = []): array` | Führt Vorprüfungen und Datenvorbereitung für die Provisionierung aus. |

Diese Methoden erwarten normalisierte Daten und eine aufrufbare Request-Funktion. Sie sind primär Modul-/Orchestrierungsbestandteil. Für Anwendungsscripte ist der Modulbefehl `update_inventory` bzw. `provision_object` die geeignetere Schnittstelle.

### 4.3 HW20_HueDeviceManager

Datei: `HW20_HueBridge/HW20_HueDeviceManager.php`

| Methode | Zweck |
|---|---|
| `ApplyDeviceState(int $DeviceObjectID, string $BridgeKey, string $LightRID, array $State, string $Source = 'Hue API', array $Metadata = []): array` | Übernimmt einen Gerätezustand in die Symcon-Variablen. |
| `ApplyConnectivity(int $DeviceObjectID, string $Status, string $Source = 'Hue SSE'): array` | Aktualisiert den Verbindungs-/Erreichbarkeitsstatus. |
| `ApplyGroupState(int $GroupObjectID, string $BridgeKey, string $ResourceType, string $ResourceID, string $GroupedLightID, array $State, string $Source = 'Hue SSE'): array` | Übernimmt Zustände einer Hue-Gruppe bzw. Zone. |
| `ScanSymconInventory(): array` | Liefert einen lesenden Scan des vorhandenen Symcon-Objektbestands. |

Der Inventory-Scanner bleibt ausdrücklich read-only und liefert ein Array zurück. Er legt keine eigene Symcon-Variable an und speichert nicht automatisch JSON-Dateien. Die aufrufende Instanz entscheidet, ob und wo ein Scanergebnis gespeichert wird.

### 4.4 HW20_HueControlManager

Datei: `HW20_HueBridge/HW20_HueControlManager.php`

| Methode | Zweck |
|---|---|
| `SetPowerSafe(int $ObjectID, array $Settings): array` | Einheitlicher sicherer Steuerungseinstieg; erkennt Einzellicht oder Zone anhand der HueData. |
| `SetZonePowerSafe(int $ZoneObjectID, array $Settings): array` | Rückwärtskompatibler Zoneneinstieg. |
| `SetLightPowerSafe(int $LightObjectID, array $Settings): array` | Rückwärtskompatibler Einzellicht-Einstieg. |
| `SetRoomOrZoneSafe(int $GroupObjectID, array $Settings): array` | Sichere Steuerung einer unterstützten Hue-Zone. |
| `SetLightSafe(int $LightObjectID, array $Settings): array` | Fachmethode für die sichere Steuerung einer einzelnen Leuchte. |
| `PreparePowerOn(int $ObjectID, array $AlreadyHandledSupplyIDs = []): array` | Schaltet benötigte Versorgungen ohne eigene Wartezeit ein und überspringt bereits für andere Szenenteilnehmer bearbeitete Versorgungen. |
| `SetHueOnly(int $ObjectID, array $Settings): array` | Führt einen Hue-Befehl ohne Änderung der Versorgungen aus. |
| `PowerOffAfterHue(int $ObjectID, array $ExcludedSupplyIDs = []): array` | Schaltet Versorgungen nach erfolgreichem Hue-OFF aus und berücksichtigt gemeinsam benötigte Versorgungen. |
| `WaitForPowerStabilization(): array` | Führt die gemeinsame zweisekündige Stabilisierungszeit aus. |
| `SetPrePowerOnOffIfSingleLight(int $ObjectID): array` | Sendet den Vorab-OFF ausschließlich an ein Einzellicht. |

Der ControlManager ist die zentrale Steuerungsinstanz. Einzellichter verwenden die gespeicherten individuellen Fähigkeiten und Grenzwerte aus `HueCapabilities`; es erfolgt kein Live-GET der Light-Ressource im Apply-Pfad. Zonen verwenden bei `InhibitLimits = true` den direkten `grouped_light`-Schreibpfad ohne vorgelagerte Ressourcen- oder Capability-Abfragen. Bei `InhibitLimits = false` bleibt vorerst der bisherige Live-Prüfpfad aktiv. Hue-Räume werden nicht angesteuert; unterstützt sind einzelne Hue-Leuchten und Hue-Zonen.

### 4.5 HW20_HueCapabilityManager

Datei: `HW20_HueBridge/HW20_HueCapabilityManager.php`

| Methode | Zweck |
|---|---|
| `ExtractCapabilities(string $BridgeKey, string $ResourceID, array $Light): array` | Extrahiert Fähigkeiten und technische Grenzwerte einer Light-Ressource. |
| `GetCommonFeatures(array $Capabilities): array` | Ermittelt die Funktionen, die alle übergebenen Leuchten gemeinsam unterstützen. |
| `ValidateSettings(array $Settings, array $Capabilities): array` | Prüft Einstellungen gegen die übergebenen Fähigkeiten. |
| `BuildBridgeCapabilities(string $BridgeKey, array $InventoryBridge, array $ExistingBridge, callable $FetchLight): array` | Erstellt den Capability-Bestand einer Bridge und übernimmt bereits bekannte Datensätze anhand der Resource-ID. |
| `ApplyLimits(array $Settings, array $Capabilities, bool $AllowMissingBrightnessMinimum = false): array` | Wendet gemeinsame technische Grenzwerte auf Einstellungen an. |

Die Capability-Daten werden zentral in der Symcon-Stringvariable `HueCapabilities` gespeichert. Sie sind nicht identisch mit IP-Symcon-Variablenprofilen und werden nicht automatisch in `HueData` dupliziert.

### 4.6 HW20_TeachManager

Datei: `HW20_HueBridge/HW20_TeachManager.php`

| Methode | Zweck |
|---|---|
| `TeachGroups(array $GroupIDs): array` | Löst die ausgewählten HW20-Gruppen und ihre Teilnehmer auf. |
| `PrepareTeachParticipants(array $GroupIDs): array` | Bereitet die Stammdaten der Teach-Teilnehmer auf. |
| `ReadTeachStates(array $GroupIDs): array` | Liest die aktuellen Zustände der Teilnehmer. |
| `TeachHueScene(int $SceneVariableID, ?string $SceneName, ?int $Slot, array $GroupIDs): array` | Erstellt bzw. aktualisiert eine gespeicherte Szene. |
| `ApplyScene(int $SceneVariableID, ?string $SceneName, ?int $Slot, string $Mode): array` | Validiert die vollständige Szene; `dry_run` speichert den Plan ohne Aktionen, `execute` führt ihn über HueControlManager und `RequestAction()` aus. |

Die Teach-/Apply-Methoden sind über die Modulbefehle erreichbar. Die direkte Instanziierung ist für allgemeine Anwendungsscripte nicht erforderlich.

### 4.7 HW20_HueApi

Datei: `HW20_HueBridge/HW20_HueApi.php`

| Methode | Zweck |
|---|---|
| `ResolveBridgeConfig(string $BridgeKey): array` | Löst die Konfiguration einer Bridge auf. |
| `HueRequest(string $BridgeKey, string $Method, string $ResourcePath, ?array $Payload = null): array` | Führt eine einzelne Hue-API-Anfrage aus. |
| `HueRequestMultiple(string $BridgeKey, array $ResourcePaths): array` | Führt mehrere Hue-GET-Anfragen gebündelt aus. |

Die HueApi ist Infrastruktur und sollte nicht direkt von Visu- oder Anwendungsscripten zur Umgehung der Safe-Steuerung verwendet werden.

## 5. Objekt- und Gruppendetails für Visu-Detailseiten

Die benötigten Informationen liegen aktuell in mehreren Quellen:

| Datenquelle | Inhalt |
|---|---|
| `HueData` | Objektidentität, Bridge, Hue-IDs, Ressourcentyp und Referenzen |
| `HueCapabilities` | Unterstützte Funktionen und technische Grenzwerte der Light-Ressourcen |
| Symcon-Bedienvariablen | Aktueller Schaltzustand, Helligkeit, Farbe und Farbtemperatur |
| `GroupData` | HW20-Gruppenname und Gruppenmitglieder |

Eine bereits fertig nachgewiesene öffentliche Aggregator-Methode wie `GetObjectDetails($ObjectID)` bzw. `GetGroupDetails($GroupObjectID)`, die diese Daten für eine Visu-Detailseite zusammenführt, ist im aktuellen Stand noch nicht vorhanden. Das ist ein sinnvoller nächster Core-/API-Baustein. Die Visu sollte später nicht selbst mehrere Datenquellen zusammensuchen müssen.

## 6. Geplanter End-to-End-Praxistest

Das nächste Projekt soll den vollständigen Lebenszyklus mit echten Symcon-Objekten, mehreren HW20-Gruppen und realen Szenen nachweisen.

1. **Objekte und Zonen bereitstellen:** Geeignete vorhandene Hue-Devices und Hue-Zonen im Symcon-Baum identifizieren und über Inventory/Provisionierung übernehmen. Prüfen, dass nur passende vorhandene Kategorien aktualisiert werden.
2. **HW20-Gruppen erstellen:** Mehrere Gruppen mit unterschiedlichen Leuchten und Zonen anlegen. Mitgliederlisten und Gruppendaten kontrollieren.
3. **Teach vorbereiten:** Gruppen auflösen, Teilnehmer-Stammdaten vorbereiten und aktuelle Zustände lesen.
4. **Szenen teachen:** Mehrere Szenen mit unterschiedlichen Gruppen-/Teilnehmerkombinationen in einer vorhandenen Szenenvariable anlegen.
5. **Apply planen:** Gespeicherte Szenen validieren und Dry-Run-Pläne prüfen.
6. **Apply ausführen:** `execute` ist implementiert und auf der Symbox erfolgreich getestet. Der vollständige Gruppen-/Teach-/Apply-Lebenszyklus mit einer neu angelegten HW20-Gruppe wurde praktisch bestätigt.
7. **Detailseiten anbinden:** Als separates nächstes Arbeitspaket die Objekt-/Gruppendetail-Abfrage als einheitliche Schnittstelle bereitstellen und in IPSView verwenden.

## 7. Verbindliche Architekturregeln

- Branch für die laufende Entwicklung: `feature/dev-environment`; `main` bleibt unangetastet, sofern keine gesonderte Freigabe erfolgt.
- Vor Codeänderungen GitHub-Stand prüfen; Änderungen nur nach vorheriger Abstimmung.
- Hue-Ident-Konventionen unverändert beibehalten:
  - Bridge: `HW20_HueBridge_<BRIDGEKEY>`
  - Device: `HUE_<BRIDGEKEY>_<DEVICE_ID>`
  - Zone: `HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>`
- Vollständige Hue-IDs bleiben technische Identität; die bestehende Normalisierung bleibt erhalten.
- ProvisioningManager legt keine neuen übergeordneten Symcon-Kategorien an.
- `HueInventory`, `HueCapabilities` und `HueData` behalten ihre getrennten Aufgaben.
- Inventory-Scanner bleibt read-only und liefert ausschließlich ein Array zurück.
- Live-Sicherheitsprüfung vor Hue-Schreibzugriffen bleibt im ControlManager.
- Keine automatische Hue-Aktion durch bloße XY-Einstellung; RGB-Commit löst die Farbsteuerung aus.

## 8. Quellen im Repository

- `HW20_HueBridge/module.php` – Modul-Dispatcher und `ProcessAPIRequest()`
- `HW20_HueBridge/HW20_globalHueActionScript.php` – zentrale Variablen-Custom-Action
- `HW20_HueBridge/HW20_HueProvisioningManager.php`
- `HW20_HueBridge/HW20_HueDeviceManager.php`
- `HW20_HueBridge/HW20_HueControlManager.php`
- `HW20_HueBridge/HW20_HueCapabilityManager.php`
- `HW20_HueBridge/HW20_TeachManager.php`
- `HW20_HueBridge/HW20_HueApi.php`
- `libs/HW20_GroupManager.php`
- `libs/HW20_Definitions.php`
- `HW20_HueBridge/docs/HW20_PROJEKTSTATUS.md`


## 2.6 Zyklische und manuelle HueInventory-Aktualisierung

Für die wiederkehrende Aktualisierung des zentralen `HueInventory` sind drei eigenständige IP-Symcon-Skripte vorgesehen:

- `SymconScripts/EventHandlers/HW20_Action_InventoryUpdate.php`: Custom Action der Integer-Trigger-Variable.
- `SymconScripts/EventHandlers/HW20_Event_InventoryUpdate.php`: normales Skript mit der eigentlichen Inventory-Aktualisierung.
- `SymconScripts/EventHandlers/HW20_Event_InventoryDaily.php`: Auslöseskript für das tägliche IP-Symcon-Ereignis.

Das Action-Skript und der Worker haben bewusst unterschiedliche Aufgaben. Nur das Action-Skript liest `$_IPS['VARIABLE']` und `$_IPS['VALUE']`. Es startet den Worker mit `IPS_RunScriptWait()` und wartet auf dessen Ende. Der Worker läuft als normales Skript und enthält keine Abhängigkeit vom Aktionskontext. Die Trigger-Variable wird anschließend – auch bei einem Fehler – wieder auf 0 gesetzt.

### Bridge-Auswahl im Worker

Im Konfigurationsblock von `HW20_Event_InventoryUpdate.php`:

```php
$BridgeInstanceID = 51040;
$BridgeKey        = null;
```

- `null` oder leerer String: alle konfigurierten Bridges aktualisieren.
- Konkreter Schlüssel, z. B. `'PENTHAUS'` oder `'SPA'`: nur diese Bridge aktualisieren.

Bei `null` wird das Feld `bridge` bewusst nicht in den Request aufgenommen. Ohne Bridge-Angabe verarbeitet `update_inventory` alle konfigurierten Bridges.

### IP-Symcon-Einrichtung

1. Eine Integer-Variable für den Trigger anlegen (Wert 0 = Ruhe, Wert 1 = Aktualisierung anfordern).
2. `HW20_Action_InventoryUpdate.php` als Custom Action dieser Variable zuordnen.
3. Das normale Skriptobjekt `HW20_Event_InventoryUpdate.php` anlegen und seine Objekt-ID im Konfigurationsblock `$InventoryUpdateScriptID` des Action-Skripts eintragen.
4. Die Objekt-ID der Trigger-Variable im Konfigurationsblock von `HW20_Event_InventoryDaily.php` eintragen.
5. Ein zyklisches Ereignis anlegen, das `HW20_Event_InventoryDaily.php` täglich um 03:00 Uhr ausführt.

Das Tages-Skript verwendet `RequestAction($InventoryUpdateVariableID, 1)`. Dadurch wird die Custom Action der Trigger-Variable aufgerufen; `IPS_RequestAction()` wäre hierfür nicht geeignet, da es stattdessen eine Modulaktion adressiert.

### Parallelität und Verifikation

Der normale Worker verwendet eine IP-Symcon-Semaphore, um parallele Ausführungen dieses Inventory-Workflows zu verhindern. Diese Sperre koordiniert nicht automatisch beliebige andere Skripte, die dieselbe `APIResponse`-Variable der Bridge-Instanz verwenden. Die bestehende gemeinsame APIResponse bleibt daher eine bekannte Synchronisierungsgrenze.

Die Skripte sind im Repository angelegt bzw. aktualisiert. Eine lokale PHP-Syntaxprüfung, PHPStan/PHPUnit sowie die Einrichtung und ein Laufzeittest auf der Symbox sind noch durchzuführen. Insbesondere müssen die Script-ID im Action-Skript und die Trigger-Variable in IP-Symcon korrekt konfiguriert werden.


## 4.8 Capability-Provider im Scene-Apply-Pfad

Der Modulbefehl `apply_scene` übergibt dem `HW20_TeachManager` den Capability-Provider der Modulinstanz. Der TeachManager reicht diesen Provider bei `mode = execute` an den `HW20_HueControlManager` weiter. Damit verwendet die Einzellichtsteuerung innerhalb eines Szenenlaufs denselben zentral gespeicherten `HueCapabilities`-Bestand wie die direkten sicheren Steuerungsbefehle.

Der zweite Konstruktorparameter des `HW20_TeachManager` ist optional (`?callable $CapabilityProvider = null`) und rückwärtskompatibel. Bestehende Aufrufe für Teach- und Leseoperationen müssen nicht geändert werden. Für den Apply-Execute-Pfad mit Hue-Einzellichtern muss der Provider übergeben werden; ohne Provider bricht die sichere Einzellichtsteuerung kontrolliert mit `step = read_capabilities` ab. Der Dry-Run benötigt den Provider nicht.


## 9. Aktualisierung 01.01.2027 – Transition und Apply-Reihenfolge

Die auf GitHub implementierten und auf der Symbox bestätigten Änderungen:

- `transition` wird als nichtnegative Integer-Dauer in Millisekunden verarbeitet und über `dynamics.duration` an die Hue Bridge v2 übertragen.
- Die Transition wird sowohl für einzelne Lights als auch für `grouped_light`-Zonen unterstützt.
- Der gespeicherte Transition-Wert wird beim Szenen-Apply in die ON-Zielparameter übernommen. Bei OFF-Zielen wird er nicht verwendet.
- `other_instructions` (z. B. KNX) werden vor den Hue-Phasen über `RequestAction()` ausgeführt. Fehler werden je Teilnehmer protokolliert und stoppen die übrige Verarbeitung nicht.
- Die Hue-Ausführung bleibt phasenorientiert: Versorgungen für ON-Ziele vorbereiten, OFF-Ziele bearbeiten, gegebenenfalls einmal gemeinsam stabilisieren, anschließend ON-Ziele mit vollständigen Parametern ausführen.

Die Änderungen sind Bestandteil des Branches `feature/dev-environment`. PHPStan meldete nach den Korrekturen 0 Fehler; PHPUnit und der Symbox-Test wurden vom Nutzer als erfolgreich bestätigt.


## 10. Request-/Response-Vertrag der Modul-API

### 10.1 Transport und allgemeine Regeln

Alle Modulbefehle werden als JSON-Objekt über die Stringvariable APIRequest der konkreten HW20_HueBridge-Instanz übergeben. Die Antwort wird als JSON in APIResponse derselben Instanz geschrieben.

Beispiel:

    $BridgeInstanceID = 51040; // installationsabhängig
    $Request = [
        'bridge' => 'PENTHAUS',
        'set_power_safe' => [
            'object_id' => 35301,
            'settings' => ['on' => true, 'brightness' => 65]
        ]
    ];
    IPS_RequestAction($BridgeInstanceID, 'APIRequest',
        json_encode($Request, JSON_THROW_ON_ERROR));
    $ResponseID = IPS_GetObjectIDByIdent('APIResponse', $BridgeInstanceID);
    $Result = json_decode(GetValueString($ResponseID), true);

Wichtige Regeln:

- bridge ist bei bridgebezogenen Befehlen der konfigurierte Bridge-Key, beispielsweise PENTHAUS. Er ist kein Anzeigename und keine Symcon-Objekt-ID.
- Objekt-IDs müssen als JSON-Zahlen übergeben werden, nicht als numerische Strings.
- Pro Request darf nur ein benannter Befehl enthalten sein. Enthält ein Request mehrere Befehlsfelder, wird das erste Feld gemäß der Reihenfolge in ProcessAPIRequest() verarbeitet. Auf dieses Verhalten sollte sich kein Anwendungsscript stützen.
- Ein unbekannter bzw. nicht benannter Auftrag fällt auf die allgemeine Einzelabfrage (method, resource, optional payload) zurück.
- APIResponse ist eine gemeinsame Variable pro Modulinstanz. Parallele Aufrufer können sich gegenseitig überschreiben; eine transaktionssichere Request-ID-/Response-Zuordnung ist derzeit nicht Teil des Vertrags.

### 10.2 Befehle mit konkreten Request-Formen

#### test_fetch_inventory – rohe Bridge-Daten lesen

    ['bridge' => 'PENTHAUS', 'test_fetch_inventory' => true]

Liest die Hue-Ressourcen der ausgewählten Bridge. Es werden weder das zentrale Inventory noch Symcon-Objekte geändert. Rückgabe ist das Ergebnis von FetchBridgeInventory(), einschließlich ok, Bridge-Informationen, Rohdaten und gegebenenfalls errors.

#### test_normalize_inventory – normalisierte Daten prüfen

    ['bridge' => 'PENTHAUS', 'test_normalize_inventory' => true]

Liest die Bridge-Daten und führt die produktive Normalisierung aus, speichert das Ergebnis aber nicht. Erfolgsform:

    {"ok":true,"bridge":"PENTHAUS","data":{"devices":[],"rooms":[],"zones":[]},"errors":[]}

Die Arrays sind schematisch und enthalten im echten Ergebnis die erkannten Ressourcen.

#### update_inventory – Inventory, Capabilities und vorhandene Objekte aktualisieren

Alle konfigurierten Bridges:

    ['update_inventory' => true]

Nur eine Bridge:

    ['bridge' => 'PENTHAUS', 'update_inventory' => true]

Der Befehl ruft die Bridge-Ressourcen ab, normalisiert und validiert sie, aktualisiert den zentralen Capability-Bestand und speichert anschließend das zentrale Inventory. Danach wird die Provisionierung der bereits im Symcon-Baum vorhandenen Hue-Kategorien versucht und die HueProvisioningOverview neu erstellt.

Beispiel der äußeren Erfolgsantwort (Werte beispielhaft):

    {
      "ok": true,
      "saved": true,
      "updated": "2027-01-01T03:00:00+01:00",
      "bridges": {"PENTHAUS":{"devices":41,"rooms":8,"zones":20}},
      "bridge_count": 1,
      "provisioning_ok": true,
      "provisioning": {"PENTHAUS":{"ok":true,"devices_created":0,"devices_updated":0,"devices_skipped":0,"zones_created":0,"zones_updated":0,"zones_skipped":0,"inventory":[]}},
      "overview_saved": true,
      "overview_errors": []
    }

Die Zahlen und Zeitangaben sind illustrativ. ok=true und saved=true bestätigen das Speichern von Inventory/Capabilities; sie bedeuten nicht automatisch, dass jede Objekt-Provisionierung erfolgreich war. Dafür ist zusätzlich provisioning_ok und der jeweilige Eintrag in provisioning[BRIDGE] auszuwerten. overview_saved ist ein weiterer unabhängiger Status.

Bei einem Fehler vor dem Inventory-Speichern liefert der Befehl ok=false, saved=false und errors. Der bestehende Inventory-Inhalt wird bei den geprüften Fehlerfällen nicht durch einen unvollständigen Lauf ersetzt.

#### provision_object – eine vorhandene Hue-Kategorie aktualisieren

    [
      'bridge' => 'PENTHAUS',
      'provision_object' => ['object_id' => 35301]
    ]

Erwartete Erfolgsform:

    {
      "ok": true,
      "bridge": "PENTHAUS",
      "object_id": 35301,
      "resource_type": "device",
      "hue_id": "HUE-RESOURCE-ID",
      "created": false,
      "updated": true
    }

Für Zonen ist resource_type gleich zone. Die object_id ist die vorhandene Symcon-Kategorie. Das Objekt muss direkt unter der passenden verwalteten Bridge-Kategorie liegen und anhand seines Idents eindeutig einem Eintrag im gespeicherten HueInventory zugeordnet werden können. Der Befehl legt keine fehlende Kategorie an.

#### set_power_safe, set_light_safe, set_zone_safe

    [
      'bridge' => 'PENTHAUS',
      'set_power_safe' => [
        'object_id' => 35301,
        'settings' => ['on' => true, 'brightness' => 65, 'transition' => 750]
      ]
    ]

    [
      'bridge' => 'PENTHAUS',
      'set_light_safe' => [
        'light_object_id' => 35301,
        'settings' => ['on' => false]
      ]
    ]

    [
      'bridge' => 'PENTHAUS',
      'set_zone_safe' => [
        'zone_object_id' => 55412,
        'settings' => ['on' => true, 'brightness' => 50]
      ]
    ]

Alle drei Befehle liefern das strukturierte Ergebnis des ControlManagers. Die gemeinsame Grundform ist ok, step, error und details; erfolgreiche Ergebnisse enthalten zusätzlich die konkreten Steuerungs-/Versorgungsdetails. Die exakten Details hängen vom Ressourcentyp und den konfigurierten PowerSupplies ab. set_power_safe ist für neue Aufrufer zu bevorzugen.

#### set_power_supply_config

    [
      'set_power_supply_config' => [
        'object_id' => 55412,
        'power_supplies' => [
          ['symcon_id' => 39812, 'switch_allowed' => 3]
        ]
      ]
    ]

Erfolgreich wird das Ergebnis von HW20_HueProvisioningManager::SetPowerSupplyConfig() zurückgegeben. Der Befehl ändert ausschließlich HueData.power_supplies; er schaltet keine Versorgung. Eine leere Liste entfernt die Zuordnungen.

#### set_zone_limit_config

    [
      'set_zone_limit_config' => [
        'object_id' => 55412,
        'inhibit_limits' => false
      ]
    ]

Erfolgreich wird das Ergebnis von SetZoneLimitConfig() zurückgegeben. Der Befehl ändert ausschließlich HueData.InhibitLimits einer vorhandenen Zone. Zulässig sind true, false und null.

#### teach_groups, prepare_teach_participants, read_teach_states

    ['teach_groups' => [58879]]
    ['prepare_teach_participants' => [58879]]
    ['bridge' => 'PENTHAUS', 'read_teach_states' => [58879]]

Alle drei Befehle erwarten ein Array positiver HW20-Gruppen-Objekt-IDs. Sie liefern jeweils das strukturierte Ergebnis der gleichnamigen TeachManager-Methode. teach_groups löst Gruppen und Teilnehmer auf; prepare_teach_participants bereitet die Stammdaten vor; read_teach_states liest die Live-Zustände von Hue.

#### teach_hue_scene

    [
      'bridge' => 'PENTHAUS',
      'teach_hue_scene' => [
        'scene_variable_id' => 25905,
        'group_ids' => [58879],
        'scene_name' => 'WohnzimmerEin',
        'slot' => 1
      ]
    ]

Ergebnis ist das strukturierte Ergebnis von TeachHueScene() mit Status, Teilnehmer-/Fehlerinformationen und Persistenzangaben. scene_variable_id muss auf eine vorhandene Stringvariable zeigen. group_ids ist ein Array von HW20-Gruppen-IDs. scene_name und slot dürfen gemäß Methodenvertrag optional sein; die Kombination muss aber eine eindeutige Zielszene bestimmen.

#### apply_scene

    [
      'bridge' => 'PENTHAUS',
      'apply_scene' => [
        'scene_variable_id' => 25905,
        'slot' => 1,
        'mode' => 'dry_run'
      ]
    ]

Für die reale Ausführung wird mode auf execute gesetzt. Die äußere Antwort enthält ok, saved, valid, message, errors, warnings und plan. Der Plan enthält hue_instructions, other_instructions, validation, timing und execution. Im Execute-Modus werden die Teilnehmerergebnisse in plan.execution.results protokolliert; außerdem stehen success_count und failure_count zur Verfügung. Ein gespeicherter, aber ungültiger Plan hat saved=true, valid=false und führt keine Schaltbefehle aus.

#### resources – mehrere Hue-Ressourcen lesen

    [
      'bridge' => 'PENTHAUS',
      'method' => 'GET',
      'resources' => ['light/RESOURCE_ID', 'grouped_light/GROUP_ID']
    ]

Nur GET ist zulässig. Die Antwort ist das Ergebnis von HueRequestMultiple() mit ok, Bridge-Key, resources je Pfad und gegebenenfalls errors.

#### Allgemeine Einzelabfrage

    [
      'bridge' => 'PENTHAUS',
      'method' => 'GET',
      'resource' => 'light/RESOURCE_ID'
    ]

Optional kann ein Array-payload übergeben werden. Dieser Weg delegiert an HueRequest(); die Antwort ist deren strukturiertes API-Ergebnis. Für Steuerungen keine allgemeinen Schreibrequests aus Visu-/Anwendungsscripten verwenden, sondern die Safe-Befehle.

### 10.3 Allgemeine Fehlerbehandlung

Die Modul-API liefert bei vielen Validierungs-/Initialisierungsfehlern ok=false und ein Feld error oder errors. Die Form ist nicht bei jedem Befehl identisch, da die Manager ihre fachlichen Ergebnisstrukturen zurückgeben. Aufrufer sollten deshalb mindestens prüfen:

    if (!is_array($Result) || empty($Result['ok'])) {
        $Error = $Result['error']
            ?? (is_array($Result['errors'] ?? null)
                ? implode('; ', $Result['errors'])
                : 'Unbekannter HW20-API-Fehler');
        // Fehler protokollieren bzw. dem Benutzer anzeigen.
    }

Bei apply_scene zusätzlich valid, saved und im Execute-Modus plan.execution.failure_count prüfen. Bei update_inventory die getrennten Stati saved, provisioning_ok und overview_saved auswerten. Ein pauschales ok=true allein ist nicht in allen mehrstufigen Abläufen gleichbedeutend mit vollständig erledigter Nachverarbeitung.

## 11. Create- und Update-Methoden – tatsächliche Zuständigkeiten

Die Begriffe Create und Update müssen bei HW20 in drei Ebenen unterschieden werden.

### 11.1 HueInventory aktualisieren: update_inventory

update_inventory legt keine Symcon-Hue-Kategorien neu an. Der Befehl aktualisiert zuerst die zentralen Datenbestände HueInventory und HueCapabilities. Danach werden vorhandene, passende Symcon-Kategorien provisioniert.

Fehlende Kategorien werden in HueProvisioningOverview[BRIDGE].missing aufgeführt. Das automatische Anlegen der vollständigen Symcon-Kategoriestruktur ist ausdrücklich nicht Aufgabe des ProvisioningManagers.

### 11.2 Vorhandene Hue-Objekte aktualisieren: provision_object

provision_object aktualisiert genau eine bereits vorhandene Hue-Device- oder Hue-Zone-Kategorie. Es prüft die Kategorie, den direkten Bridge-Parent, den Ident und die Übereinstimmung mit dem gespeicherten Inventory. Anschließend werden Name, unterstützte Bedienvariablen, HueData und native Zustandswerte aktualisiert.

Die Provisionierung erhält vorhandene HueData-Felder, soweit sie nicht ausdrücklich durch aktuelle Inventory-/Provisionierungsdaten ersetzt werden. Dazu gehören insbesondere benutzerdefinierte Konfigurationsfelder wie PowerSupply-Zuordnungen und Zoneneinstellungen; die konkreten Merge-Regeln sind im jeweiligen CreateOrUpdate-Verfahren implementiert. Die Identität wird vor dem Schreiben geprüft.

### 11.3 Interne CreateOrUpdate-Methoden

Die Methoden

- HW20_HueProvisioningManager::CreateOrUpdateDevice()
- HW20_HueProvisioningManager::CreateOrUpdateZone()

sind private Methoden. Sie sind keine öffentliche Script-API und können von Anwendungsscripten nicht direkt aufgerufen werden.

Der Name CreateOrUpdate beschreibt das Aktualisieren der Objektstruktur und Variablen. Im aktuellen Provisionierungsablauf müssen die Device-/Zone-Kategorien bereits existieren. Fehlt die Kategorie, brechen die Methoden mit einem Fehler ab; sie rufen nicht IPS_CreateCategory() auf. Sie aktualisieren die Kategorie und legen bei Bedarf die zugehörigen Bedienvariablen an bzw. bringen deren Variablenbestand auf die anhand der Capability-Maske erforderliche Form. Konkret erledigt die private Methode CreateVariables() Folgendes: Für jede durch die Capability-Maske benötigte Variable wird anhand des Idents geprüft, ob sie bereits existiert. Fehlt sie, wird sie mit dem definierten Variablentyp, Namen, Profil und Defaultwert angelegt. Existiert sie, werden Objekt- und Variablentyp geprüft; inkompatible Bestandsobjekte führen zu einem Fehler. Nicht mehr von der aktuellen Maske benötigte Altvariablen werden durch diese Methode nicht automatisch gelöscht. Anschließend wird die zentrale Custom Action HW20_globalHueActionScript an die vorhandenen Bedienvariablen gebunden. Das zentrale Aktionsskript wird nur aktualisiert, wenn es leer ist oder den HW20-eigenen Versionsmarker enthält; fremder Scriptinhalt wird nicht überschrieben.

### 11.4 Tatsächliche Create-Funktion für HW20-Gruppen

Eine echte öffentliche Create-Methode gibt es im gemeinsamen HW20_GroupManager:

    $GroupManager = new HW20_GroupManager();
    $GroupID = $GroupManager->CreateGroup(
        $ParentCategoryID,
        'HW20_PH-Wohnzimmer',
        [
            ['object_id' => 35301, 'type' => 'hue'],
            ['object_id' => 39812, 'type' => 'knx']
        ]
    );

Sie erstellt eine neue Symcon-Kategorie unterhalb der angegebenen vorhandenen Parent-Kategorie und darin die Stringvariable GroupData. Die Mitglieder werden normalisiert und gespeichert. Die Methode gibt die neue Gruppen-Objekt-ID zurück und entfernt bei einem Fehler die neu erstellte Kategorie wieder.

Weitere öffentliche Gruppenänderungen:

- SetGroupName(): ändert Namen und GroupData, Mitglieder bleiben erhalten.
- AddMember(): fügt ein Mitglied hinzu; liefert false, wenn es bereits identisch vorhanden ist.
- RemoveMember(): entfernt ein Mitglied; liefert false, wenn es nicht vorhanden war.
- SetMembers(): ersetzt die komplette Mitgliederliste.
- DeleteGroup(): löscht eine HW20-Gruppe.

Diese Methoden sind direkte Klassenmethoden und derzeit keine benannten Befehle von HW20_HueBridge::ProcessAPIRequest(). Für sie muss das aufrufende Script die gemeinsame Bibliotheksdatei laden und den GroupManager instanziieren. Es gibt aktuell keinen Modulbefehl create_group, update_group oder delete_group.

### 11.5 Konsequenz und offene Architekturentscheidung

Der aktuelle Stand unterstützt:
- Create von HW20-Gruppen über HW20_GroupManager::CreateGroup().
- Update von HW20-Gruppen über die Set-/Add-/Remove-Methoden.
- Update des Hue-Inventars und der Capability-Daten über update_inventory.
- Update vorhandener Hue-Device-/Zone-Kategorien über update_inventory bzw. provision_object.

Der aktuelle Stand unterstützt nicht:
- automatische Erstellung fehlender Hue-Device-/Zone-Kategorien durch update_inventory;
- einen öffentlichen Modulbefehl zum Erstellen einer Hue-Kategorie;
- einen öffentlichen Modulbefehl zum Anlegen oder Aktualisieren einer HW20-Gruppe.

Das ist eine bewusste Architekturgrenze. Falls die Visu künftig Gruppen verwalten oder fehlende Hue-Kategorien direkt anlegen soll, wäre dafür eine ausdrücklich freizugebende API-Erweiterung erforderlich. Dabei müssten Parent-Kategorie, Ident-Konventionen, Duplikatverhalten, Rollback und Datenhoheit festgelegt werden. Diese Erweiterung wird hier nicht stillschweigend eingeführt.
