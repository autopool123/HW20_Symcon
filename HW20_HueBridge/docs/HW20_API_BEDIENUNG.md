# HW20_HueBridge – APIRequest-Bedienungsanleitung

**Stand: 20.12.2026**  
**Gültig für:** HW20_HueBridge/module.php auf feature/dev-environment

Diese Anleitung beschreibt die über die Symcon-Stringvariablen APIRequest und APIResponse erreichbare Schnittstelle. Die Kommandos werden in HW20_HueBridge::ProcessAPIRequest() ausgewertet. Maßgeblich ist immer der aktuelle Quellcode; diese Übersicht wird bei Änderungen ergänzt.

## 1. Bedienung in IP-Symcon

1. Die Instanz HW20_HueBridge im Objektbaum öffnen.
2. Die Stringvariable APIRequest auswählen.
3. Den gewünschten JSON-Auftrag vollständig in den Wert der Variable eintragen.
4. Die Aktion der Variable auslösen (Wert übernehmen/Variable ausführen).
5. Das Ergebnis in der Stringvariable APIResponse lesen.

Die Antwort wird formatiert als JSON ausgegeben. Ein JSON-Fehler wird mit ok: false und einer Fehlermeldung zurückgegeben.

Die optionale Eigenschaft bridge bezeichnet den Bridge-Key aus der zentralen Hue-Konfiguration, z. B. PENTHAUS. Kommandos, die keine Bridge benötigen, können diesen Parameter weglassen.

**Wichtig:** update_inventory ist kein rein lesender Test. Der Aufruf speichert das normalisierte HueInventory und startet anschließend die Provisionierung der betroffenen Bridges. Vor einem solchen Lauf muss die Symbox-Sicherung und die gewünschte Auswahl vorhandener Symcon-Kategorien geklärt sein.

## 2. Unterstützte Kommandos

Die Kommandos werden im aktuellen Code in einer festgelegten Priorität erkannt. Pro JSON-Auftrag sollte deshalb genau ein Kommando verwendet werden.

### 2.1 Hue-Umgebung prüfen

Prüft die zentrale Bridge-Konfiguration und schreibt Diagnosemeldungen in den Modul-Debug. Die Aktion TestHueEnvironment ist ein separater RequestAction-Zweig und kein JSON-Kommando.

### 2.2 test_fetch_inventory – Hue-Rohdaten lesen

~~~json
{
  "bridge": "PENTHAUS",
  "test_fetch_inventory": true
}
~~~

Liest die Hue-Ressourcen device, room und zone direkt von der Bridge. Keine Speicherung und keine Änderung von Symcon-Objekten.

### 2.3 test_normalize_inventory – Inventory-Aufbereitung prüfen

~~~json
{
  "bridge": "PENTHAUS",
  "test_normalize_inventory": true
}
~~~

Liest die Hue-Rohdaten und führt die produktive Normalisierung aus. Gibt das normalisierte Ergebnis unter data zurück. Speichert weder HueInventory noch Symcon-Objekte und provisioniert nicht.

### 2.4 update_inventory – Inventory speichern und provisionieren

~~~json
{
  "bridge": "PENTHAUS",
  "update_inventory": true
}
~~~

Liest und normalisiert die Hue-Daten, speichert das Multi-Bridge-HueInventory in der Instanzvariable HueInventory und startet danach die Provisionierung. Wird bridge angegeben, wird nur diese Bridge aktualisiert; ohne bridge werden die in der Konfiguration vorhandenen Bridges berücksichtigt.

Wichtige Antwortfelder:
- ok: Inventory-Verarbeitung erfolgreich.
- saved: HueInventory wurde gespeichert.
- provisioning_ok: alle Provisionierungen erfolgreich.
- provisioning[BRIDGE].devices_updated / devices_skipped: Device-Ergebnis.
- provisioning[BRIDGE].zones_updated / zones_skipped: Zone-Ergebnis.
- provisioning[BRIDGE].inventory: vollständige Liste der Devices und Zones mit name, resource_type, vollständiger hue_id, erwarteter ident, category_exists und action.

Das Speichern des HueInventory wird bei einem nachfolgenden Provisionierungsfehler nicht zurückgerollt. Deshalb sind saved und provisioning_ok getrennt zu bewerten.

### 2.5 resources – mehrere Hue-Ressourcen lesen

~~~json
{
  "bridge": "PENTHAUS",
  "method": "GET",
  "resources": ["device", "room", "zone"]
}
~~~

Sammelabfrage mehrerer Hue-Ressourcen. Aktuell ausschließlich GET.

### 2.6 Allgemeine Einzelabfrage

~~~json
{
  "bridge": "PENTHAUS",
  "method": "GET",
  "resource": "light"
}
~~~

Unterstützt GET, PUT, POST und DELETE. Für schreibende Hue-Aufrufe muss payload passend zur Hue-API angegeben werden. Diese allgemeine Schnittstelle kann direkt Änderungen an der Hue-Bridge auslösen.

### 2.7 Teach-Kommandos

| Kommando | Eingabe | Zweck |
|---|---|---|
| teach_groups | Array von HW20-Gruppen-IDs | Gruppen und Teilnehmer lesend auflösen |
| prepare_teach_participants | Array von Gruppen-IDs | Teilnehmer-Stammdaten anhand der HueData aufbereiten |
| read_teach_states | Array von Gruppen-IDs | aktuelle Zustände für Teach lesen |
| teach_hue_scene | Objekt mit scene_variable_id, group_ids, optional scene_name, slot | Hue-Szene in der Szenenvariable teachen |

Beispiel:
~~~json
{
  "teach_groups": [58879]
}
~~~

Beispiel für teach_hue_scene:
~~~json
{
  "teach_hue_scene": {
    "scene_variable_id": 25905,
    "group_ids": [58879],
    "scene_name": "WohnzimmerEin",
    "slot": 1
  }
}
~~~

### 2.8 Szenen anwenden

~~~json
{
  "apply_scene": {
    "scene_variable_id": 25905,
    "scene_name": "WohnzimmerEin",
    "mode": "dry_run"
  }
}
~~~

mode ist dry_run oder execute. Mindestens scene_name oder slot muss angegeben werden. dry_run erstellt einen Apply-Plan; execute führt die geplante Szenenaktion aus.

### 2.9 Sichere Power-Steuerung

Einheitlicher Einstieg:
~~~json
{
  "set_power_safe": {
    "object_id": 30578,
    "settings": {
      "on": true
    }
  }
}
~~~

Spezialisierte Einstiege:
- set_light_safe: light_object_id und settings.
- set_zone_safe: zone_object_id und settings.

Diese Kommandos verwenden die HueData des Symcon-Objekts zur Auflösung der Hue-Ressource. Die konkreten unterstützten Felder in settings richten sich nach HW20_HueControlManager; vor dem Einsatz die dortige Validierung beachten.

## 3. Manuelle Auswahl und Neuanlage von Device-/Zone-Kategorien

Die Provisionierung legt keine Device- oder Zone-Kategorien automatisch an. Die manuelle Kategorieanlage ist die bewusste Auswahl, welche Hue-Ressourcen in Symcon verwaltet werden sollen.

### 3.1 Gewünschte Hue-Ressource in der APIResponse finden

Nach update_inventory in:
APIResponse → provisioning → PENTHAUS → inventory

Den Eintrag anhand des Hue-Namens suchen. Relevante Felder:

- name: Name für die Symcon-Kategorie.
- resource_type: device oder zone.
- hue_id: vollständige Hue-Ressourcen-ID.
- ident: bereits vollständig und korrekt nach HW20-Konvention gebildeter Symcon-Ident.
- category_exists: ob die Kategorie unter dem Bridge-Elternobjekt gefunden wurde.
- action: updated oder skipped.

Für die Neuanlage ist insbesondere das Feld ident maßgeblich. Es soll nicht selbst aus dem Namen abgeleitet oder verkürzt werden.

### 3.2 Kategorie manuell anlegen

1. In IP-Symcon unter der richtigen Bridge-Kategorie (z. B. PENTHAUS) eine neue Kategorie anlegen.
2. Als Kategorienamen den Wert aus name übernehmen.
3. Als Ident exakt den Wert aus ident der APIResponse übernehmen.
4. Keine Variablen und keine HueData manuell anlegen.
5. Danach update_inventory für dieselbe Bridge erneut ausführen.

Die Bridge-Kategorie muss bereits vorhanden sein. Die neue Device-/Zone-Kategorie muss direkt darunter liegen. Ein falscher Elternknoten oder ein abweichender Ident führt dazu, dass die Provisionierung die Kategorie nicht als ausgewählt erkennt.

### 3.3 Erwartetes Ergebnis nach dem nächsten Lauf

Vorher:
~~~json
{
  "name": "O-LS-Außen",
  "resource_type": "device",
  "ident": "HUE_PENTHAUS_788174F7_9393_499E_9A22_6DFC166BB70B",
  "category_exists": false,
  "action": "skipped"
}
~~~

Nach manueller Anlage der leeren Kategorie und erneutem update_inventory:
~~~json
{
  "name": "O-LS-Außen",
  "resource_type": "device",
  "ident": "HUE_PENTHAUS_788174F7_9393_499E_9A22_6DFC166BB70B",
  "category_exists": true,
  "action": "updated"
}
~~~

Die Provisionierung legt dann die erforderlichen Variablen und die HueData selbst an bzw. aktualisiert sie. Bei einer Zone werden auch die benötigten Gruppendaten und die Referenzbehandlung ausgeführt.

### 3.4 Verbindliche Ident-Konventionen

- Bridge: HW20_HueBridge_<BRIDGEKEY>
- Device: HUE_<BRIDGEKEY>_<DEVICE_ID>
- Zone: HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>

Die vollständigen Hue-IDs sind Bestandteil der technischen Identität. Die bestehende Normalisierung für IP-Symcon-Idents (Großschreibung und Ersetzen unzulässiger Zeichen) ist verbindlich. Keine Kürzung, keine alternative Ableitung und keine Umbenennung des Idents.

### 3.5 Löschen und Wiederherstellen

- Wird eine Device-/Zone-Kategorie gelöscht, bleibt die Hue-Ressource im HueInventory erhalten. Beim nächsten Provisionierungslauf wird sie mit category_exists: false und action: skipped ausgegeben.
- Bei einer Zone, deren einzelne gespeicherte Referenz auf das gelöschte Device zeigt, bleibt die Hue-Light-ID und der Name erhalten; device_object_id wird auf null gesetzt.
- Wird die Kategorie später mit identischem Namen, korrektem Elternobjekt und exakt gleichem Ident leer neu angelegt, wird sie beim nächsten Lauf wieder erkannt. Die Provisionierung erstellt die erforderlichen Variablen und HueData neu. Die Zonenreferenz erhält die neue Symcon-Objekt-ID.

## 4. Anlage und Verwaltung einer HW20-Gruppe

Eine HW20-Gruppe ist eine frei im Symcon-Objektbaum platzierbare Funktionsgruppe. Sie fasst Symcon-Objekte unterschiedlicher HW20-Bereiche zusammen. Die Gruppenmitglieder werden ausschließlich über ihre Symcon-ObjectIDs und einen HW20-Mitgliedertyp referenziert; Geräte- oder Hue-Daten werden nicht in die Gruppe kopiert.

Die Anlage und Verwaltung erfolgt über die Klasse `HW20_GroupManager` aus `libs/HW20_GroupManager.php`. Dafür gibt es derzeit kein APIRequest-Kommando.

### 4.1 Aufbau einer Gruppe

`CreateGroup($ParentID, $GroupName, $Members = [])` erstellt:

- ein Kategorieobjekt unterhalb von `$ParentID`,
- eine String-Variable `GroupData` mit dem festen Ident `HW20_GroupData`,
- die JSON-Gruppendaten in dieser Variablen.

Die Position im Symcon-Objektbaum wird ausschließlich durch `$ParentID` bestimmt. Als Elternobjekt muss eine vorhandene Symcon-Kategorie angegeben werden. Der Gruppenname darf nicht leer sein.

Die gespeicherten Gruppendaten haben diese Struktur:

~~~json
{
  "group_name": "Wohnbereich",
  "members": [
    {
      "object_id": 12345,
      "type": "HUE_LIGHT"
    }
  ]
}
~~~

### 4.2 Unterstützte Mitgliedertypen

Die Typen sind zentral in `libs/HW20_Definitions.php` festgelegt:

| HW20-Typ | Erwarteter Symcon-Objekttyp |
|---|---|
| `HUE_LIGHT` | Kategorie |
| `HUE_SENSOR` | Kategorie |
| `KNX_SWITCH` | Variable |

Beim Hinzufügen eines Mitglieds prüft der Manager, ob die ObjectID existiert und zum angegebenen Typ passt. Dieselbe ObjectID darf innerhalb einer Gruppe nicht mehrfach vorkommen.

### 4.3 Gruppe über ein Symcon-Skript anlegen

**Wichtiger Hinweis zum Ausführungskontext:** Die Klasse `HW20_GroupManager` liegt im Repository unter `libs/HW20_GroupManager.php`. Dass `HW20_Core/module.php` diese Datei per `require_once` einbindet, macht die Klasse nicht automatisch in einem eigenständigen Symcon-Skript verfügbar. Der Include gilt zunächst im Modul-Ladekontext. Ein Skript, das die Klasse direkt instanziiert, muss sie selbst explizit laden; andernfalls entsteht der Fehler „Class HW20_GroupManager not found“.

Die bevorzugte, noch nicht implementierte Lösung ist eine öffentliche Core-Fassade: `HW20_Core/module.json` besitzt bereits den Prefix `HWCORE`; öffentliche Wrapper-Methoden in `HW20_Core/module.php` könnten intern an den GroupManager delegieren. Diese Wrapper und die zugehörigen Aufrufe sind derzeit **noch nicht vorhanden**. Bis zur Implementierung darf kein `HWCORE_CreateGroup()`- oder `HWCORE_AddMembers()`-Aufruf als bereits verfügbar vorausgesetzt werden.

Das folgende Beispiel funktioniert nur in einem PHP-Kontext, in dem `HW20_GroupManager` bereits geladen wurde:

~~~php
$GroupManager = new HW20_GroupManager();

$ParentID = 12345; // Vorhandene Symcon-Kategorie
$GroupName = 'Wohnbereich';

$GroupID = $GroupManager->CreateGroup(
    $ParentID,
    $GroupName
);

echo 'HW20-Gruppe angelegt. ObjectID: ' . $GroupID;
~~~
### 4.4 Mitglieder beim Anlegen mitgeben oder später ergänzen

Mitglieder können bereits bei `CreateGroup()` als Array aus Datensätzen mit `object_id` und `type` übergeben werden:

~~~php
$Members = [
    [
        'object_id' => 23456,
        'type' => 'HUE_LIGHT'
    ],
    [
        'object_id' => 34567,
        'type' => 'KNX_SWITCH'
    ]
];

$GroupID = $GroupManager->CreateGroup(
    $ParentID,
    'Wohnbereich',
    $Members
);
~~~

Alternativ werden Mitglieder nachträglich hinzugefügt:

~~~php
$GroupManager->AddMember($GroupID, 23456, 'HUE_LIGHT');
$GroupManager->AddMember($GroupID, 34567, 'KNX_SWITCH');
~~~

Ein bereits vorhandenes Mitglied gleichen Typs wird nicht doppelt eingetragen; `AddMember()` liefert dann `false`. Ist dieselbe ObjectID bereits mit einem anderen Typ eingetragen, wird ein Fehler ausgelöst.

### 4.5 Weitere Verwaltungsfunktionen

- `GetGroupData($GroupID)`: Gruppendaten lesen und validieren.
- `SetGroupName($GroupID, $Name)`: Gruppenname ändern; Mitglieder bleiben erhalten.
- `RemoveMember($GroupID, $ObjectID)`: Mitglied entfernen.
- `SetMembers($GroupID, $Members)`: Mitgliederliste vollständig ersetzen.
- `GroupExists($GroupID)`: prüfen, ob eine gültige HW20-Gruppe existiert.
- `GroupNameExists($ParentID, $Name)`: gleichnamige HW20-Gruppe unter demselben Elternobjekt suchen.
- `GetAllGroups()`: alle HW20-Gruppen im Symcon-Objektbaum ermitteln.
- `DeleteGroup($GroupID)`: Gruppe löschen. Das ist nur möglich, wenn die Kategorie ausschließlich die zugehörige `GroupData`-Variable enthält; zusätzliche Unterobjekte verhindern das Löschen.

## 5. Ergebnis der Symbox-Verifikation am 20.12.2026

Die folgenden Abläufe wurden auf der Symbox mit PENTHAUS praktisch getestet:

1. Auswahl vorhandener Kategorien: 35 Devices und 3 Zones aktualisiert; 6 Devices und 17 Zones übersprungen; keine Kategorien automatisch angelegt.
2. Löschen von O-LS-Außen: 34 Devices aktualisiert und 7 übersprungen. Die Zone z-schwimmbadterrasse behielt light_rid und name, während device_object_id korrekt auf null gesetzt wurde.
3. Wiederanlage einer leeren Kategorie O-LS-Außen mit dem ursprünglichen Ident: 35 Devices aktualisiert und 6 übersprungen. Die Provisionierung erzeugte die Device-HueData neu. Die Zone z-schwimmbadterrasse erhielt die neue Objekt-ID 30578 als device_object_id.

Damit sind Auswahl, Überspringen, Löschen, Wiederherstellen und die Aktualisierung der einzelnen Zonenreferenz auf der Symbox nachgewiesen.

## 6. Pflegehinweis

Diese Anleitung bildet die im Quellcode vorhandenen Kommandos ab. Vor jeder Erweiterung oder Änderung von ProcessAPIRequest() muss diese Datei mitgeprüft und aktualisiert werden. Nicht dokumentierte oder nur temporär verwendete Testzweige dürfen nicht als dauerhaft unterstützte API-Kommandos dargestellt werden.

## 2.10 Native Hue-Bedienaktionen – Ein/Aus, Helligkeit und Farbe

Die nativen Bedienvariablen eines provisionierten Hue-Geräteobjekts erhalten ihre Custom Action durch die Provisionierung. Das gemeinsame Aktionsskript wird aus der Quelldatei `HW20_HueBridge/HW20_globalHueActionScript.php` in das bereits vorhandene Symcon-Script `HW20_globalHueActionScript` übertragen.

Folgende Variablen werden unterstützt:

| Variable | Bedienung | Verhalten |
|---|---|---|
| `Hue_On` | Boolean | Sichere Ein-/Ausschaltung über `set_power_safe` |
| `Hue_Brightness` | 0 bis 100 | Sichere Helligkeitsänderung |
| `Hue_Color_X` | Float 0 bis 1 | Lokale XY-Einstellung; kein Hue-Schreibzugriff |
| `Hue_Color_Y` | Float 0 bis 1 | Lokale XY-Einstellung; kein Hue-Schreibzugriff |
| `Hue_Color_RGB` | Commit-Wert `1` | Überträgt die gespeicherten X/Y-Werte gemeinsam als neue Farbe |
| `Hue_Mirek` | Gerätespezifischer Mirek-Bereich | Sichere Farbtemperaturänderung |
| `Hue_MirekValid` | Statusvariable | Zeigt an, ob ein gültiger Mirek-Zustand vorliegt; keine Custom Action |

**Farbwahl und Übernahme**

1. X und Y als lokale Einstellwerte ändern.
2. Die RGB-Variable dient als Vorschau der aus den aktuellen X/Y-Werten berechneten Farbe.
3. Erst durch Auslösen der RGB-Aktion mit dem reservierten Wert `1` wird die Farbe an Hue übertragen.

Die RGB-Vorschau ist keine Bestätigung eines Hue-Schreibzugriffs. Erst das Ergebnis der RGB-Commit-Aktion bestätigt die Übertragung.

**Farbtemperatur**

Der Mirek-Wert wird gegen die Fähigkeiten und den individuellen Wertebereich der jeweiligen Leuchte geprüft. Ein vorhandenes `mirek_schema` mit Mindest- und Höchstwert ist der Nachweis der grundsätzlichen Unterstützung. `mirek = null` oder `mirek_valid = false` beschreibt dagegen nur den aktuellen Zustand.

**Verifikation auf der Symbox am 22.12.2026**

Am Gerät `wzi-film` (Symcon-Objekt-ID 35301) wurden Ein/Aus, Helligkeit, Mirek 300, die XY/RGB-Vorschau und der RGB-Commit erfolgreich getestet. Für die Light-Ressource wurde zuvor ein Mirek-Bereich von 153 bis 500 ausgelesen. Der Test bestätigt den Ablauf an diesem Gerät; er ersetzt keine Prüfung weiterer Leuchtenmodelle oder der vollständigen Zonenpfade.

