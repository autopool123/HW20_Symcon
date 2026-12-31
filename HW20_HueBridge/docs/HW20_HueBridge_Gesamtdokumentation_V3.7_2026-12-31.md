# HW20_HueBridge – Gesamtdokumentation

**Version:** 3.7  
**Stand:** 31.12.2026 – ergänzt um die Apply-Neuversorgungslogik für Einzellichter

Diese Datei ist die gemeinsame technische Masterdokumentation für das GitHub-Repository. Die V3.6 baut auf V3.5 auf; die frühere Fassung bleibt unverändert erhalten.
Sie führt das technische Handbuch und die Moduldokumentation zusammen.
Aus dieser Markdown-Datei kann bei Bedarf eine Word-Fassung für das HW20-Visu-Handbuch erzeugt werden.

**Dokumentationsstruktur:** Diese Gesamtdokumentation beschreibt die technische Architektur und den tatsächlich vorhandenen Funktionsumfang. Der separate `HW20_PROJEKTSTATUS.md` dokumentiert Entscheidungen, Entwicklungsfortschritt, Tests und offene Arbeitsschritte. Die früheren Architektur- und Ergänzungsdokumente werden nicht parallel gepflegt.

**Wichtige Einordnung:** Teile der nachfolgenden Abschnitte 18.1 bis 18.22 stammen aus der früheren skriptbasierten HueAPI-/DeviceManager-Architektur. Sie bleiben als technische und historische Funktionsreferenz erhalten, beschreiben aber nicht durchgehend den aktuellen Klassenquellcode. Für den aktuellen Implementierungsstand ist Abschnitt 18.25 maßgeblich. Beschlossene, aber noch nicht programmierte Architekturziele sind dort ausdrücklich als geplant gekennzeichnet.

---

# Teil I – Technisches Handbuch HW20 Hue-Integration

Arbeitsstand 3.0 \| Stand: 26.11.2026 \| System: IP-Symcon 9.0

Zweck: Konsolidierte technische Dokumentation der direkten Hue-Bridge-Anbindung, der Mehrbridge-API, der HW20-Geräteverwaltung und des aktuellen Projekt- und Teststands. Arbeitsstand 3.1 führt die Dokumentation bis einschließlich 08.12.2026 fort. Neu dokumentiert sind die Auslagerung des HTTP-Transports in die eigenständige Klasse HW20_HueApi, die Integration in HW20_HueBridge und der erfolgreiche Laufzeittest.

# 18.1 Ziel und Architektur

HW20_HueAPI stellt die technische Schnittstelle zwischen IP-Symcon und den konfigurierten Philips-Hue-Bridges bereit. Sie ermöglicht das Lesen und Steuern einzelner Lampen sowie das Lesen und Steuern von Räumen und Zonen. Geräte, Raumzuordnungen, Hue-Szenen, Lampenfähigkeiten und lokale Inventory-Daten werden über ergänzende Funktionen bereitgestellt.

Die Beleuchtungslogik und die spätere HW20-Szenensteuerung verbleiben in IP-Symcon. Hue-Szenen sind eine optionale Funktion der Bridge und nicht die maßgebliche HW20-Szenenverwaltung.

  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Ebene**                            **Aufgabe**
  ------------------------------------ -------------------------------------------------------------------------------------------------------------------------------------
  Bridge-Konfiguration                 HW20_Definitions verwaltet die Zuordnung von BridgeKey, IP-Adresse und API-Zugangsschlüssel.

  Kommunikation                        HW20_HueRequest() übernimmt den HTTP-Transport zur ausdrücklich angegebenen Hue-Bridge.

  Fachfunktionen                       Spezialisierte Funktionen lesen und schreiben Lampen, Räume, Zonen, Geräte und Hue-Szenen.

  Komfort- und Sicherheitsfunktionen   Einheitliche Settings werden in Hue-Payloads umgewandelt. Safe-Funktionen prüfen vor dem Schreiben die bekannten Gerätefähigkeiten.

  Geräteverwaltung                     HW20_HueDeviceManager bildet Hue-Ressourcen auf IP-Symcon-Kategorien, JSON-Daten und optionale native Variablen ab.
  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.1.1 Datenfluss

Hue Bridge → HW20_HueAPI → normalisierte Zustandsdaten → HW20_HueDeviceManager → HueData-JSON und optionale native Symcon-Variablen.

## 18.1.2 Unterstützte Bridges und Konfiguration

Die Bridge-Auswahl erfolgt ausschließlich über einen BridgeKey. Die Konfiguration liegt zentral in HW20_Definitions unter HW20_HUE_BRIDGES. Die im Projekt verwendeten Schlüssel sind SPA und PENTHAUS; weitere Bridges können nach demselben Schema ergänzt werden.

  -----------------------------------------------------------------------------------------------------
  **Konfigurationselement**           **Bedeutung**
  ----------------------------------- -----------------------------------------------------------------
  HW20_HUE_BRIDGES                    Zentrale Zuordnung aller Bridges, indiziert über den BridgeKey.

  name                                Lesbarer Name der Bridge; optional.

  ip                                  IP-Adresse bzw. Hostname der Hue-Bridge.

  api_user                            Hue-API-Anwendungsschlüssel für diese Bridge.
  -----------------------------------------------------------------------------------------------------

Es gibt keine Standardbridge und keinen automatischen Rückfall auf SPA. Jede bridge-abhängige Funktion verlangt den BridgeKey ausdrücklich als ersten Parameter. Die API-Zugangsschlüssel werden ausschließlich in HW20_Definitions verwaltet und sind nicht Bestandteil dieser Dokumentation.

# 18.2 Einbindung in ein Testskript

Die Includes werden am Anfang des jeweiligen Testskripts einmalig eingebunden. Die Objekt-IDs entsprechen dem bisherigen Projektaufbau und sind bei abweichender Installation anzupassen.

\<?php

\$HW20GlobalID = 32396;

\$HW20FrameWorkScriptsID = 15084;

\$DefinitionsID = IPS_GetObjectIDByIdent(

\"HW20_Definitions\",

\$HW20GlobalID

);

include_once IPS_GetScriptFile(\$DefinitionsID);

\$HueAPIID = IPS_GetObjectIDByIdent(

\"HW20_HueAPI\",

\$HW20FrameWorkScriptsID

);

include_once IPS_GetScriptFile(\$HueAPIID);

\$DeviceManagerID = IPS_GetObjectIDByIdent(\
\"HW20_HueDeviceManager\",\
\$HW20FrameWorkScriptsID\
);\
include_once IPS_GetScriptFile(\$DeviceManagerID);

Die HueAPI erwartet, dass HW20_HUE_BRIDGES und HW20_FRAMEWORK_CATEGORY_ID aus HW20_Definitions verfügbar sind. Die API lädt die Definitionsdatei bei Bedarf über den vorgesehenen Ident selbst nach.

# 18.3 HW20_HueAPI -- Funktionsübersicht

Der aktuelle geordnete API-Quelltext enthält 29 Funktionsdefinitionen. Teach-Funktionen sind nicht Bestandteil dieser Fassung. Die Funktionsgruppen und ihre Reihenfolge entsprechen der Gliederung im API-Skript.

## 18.3.1 Bridge-Konfiguration und Kommunikation

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                                                       **Aufgabe**
  ------------------------------------------------------------------------------------------------------------- -----------------------------------------------------------------------------------------
  HW20_HueResolveBridgeConfig(string \$BridgeKey): ?array                                                       Löst die Konfiguration der ausdrücklich ausgewählten Bridge auf.

  HW20_HueRequest(string \$BridgeKey, string \$Method, string \$ResourcePath, ?array \$Payload = null): array   Zentraler HTTP-Transport zur angegebenen Bridge; unterstützt GET, PUT, POST und DELETE.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.2 Einzelne Lampen

  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                                  **Aufgabe**
  ---------------------------------------------------------------------------------------- ------------------------------------------------------------------------------
  HW20_HueReadLight(string \$BridgeKey, string \$ResourceID): array                        Liest eine einzelne Lampenressource; ergänzt das Ergebnis um light.

  HW20_HueWriteLight(string \$BridgeKey, string \$ResourceID, array \$Changes): array      Schreibt das übergebene Hue-Changes-Payload.

  HW20_HueReadLights(string \$BridgeKey): array                                            Liest die Lampenressourcen; ergänzt das Ergebnis um lights.

  HW20_HueSetLight(string \$BridgeKey, string \$ResourceID, array \$Settings): array       Komfortsteuerung einer Lampe über HW20-Settings.

  HW20_HueSetLightSafe(string \$BridgeKey, string \$ResourceID, array \$Settings): array   Komfortsteuerung mit vorheriger Prüfung der Lampenfähigkeiten aus dem Cache.
  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.3 Räume und Zonen

  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                                                              **Aufgabe**
  -------------------------------------------------------------------------------------------------------------------- -----------------------------------------------------------------------------
  HW20_HueReadRooms(string \$BridgeKey): array                                                                         Liest die Räume der angegebenen Bridge; ergänzt rooms.

  HW20_HueReadZones(string \$BridgeKey): array                                                                         Liest die Zonen der angegebenen Bridge; ergänzt zones.

  HW20_HueReadRoomOrZone(string \$BridgeKey, string \$ResourceType, string \$ResourceID): array                        Liest eine einzelne room- oder zone-Ressource.

  HW20_HueReadRoomOrZoneState(string \$BridgeKey, string \$ResourceType, string \$ResourceID): array                   Ermittelt die zugehörige grouped_light-Ressource und liest deren Status.

  HW20_HueWriteRoomOrZone(string \$BridgeKey, string \$ResourceType, string \$ResourceID, array \$Changes): array      Schreibt ein Hue-Payload an die Gruppensteuerung.

  HW20_HueResolveRoomOrZoneState(string \$BridgeKey, string \$ResourceType, string \$ResourceID): array                Liefert einen vereinfachten Gruppenstatus.

  HW20_HueSetRoomOrZone(string \$BridgeKey, string \$ResourceType, string \$ResourceID, array \$Settings): array       Komfortsteuerung eines Raums oder einer Zone.

  HW20_HueSetRoomOrZoneSafe(string \$BridgeKey, string \$ResourceType, string \$ResourceID, array \$Settings): array   Gruppensteuerung mit vorheriger Prüfung der zugeordneten Lampenfähigkeiten.
  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.4 Geräte, Raumdetails und Hue-Szenen

  ------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                              **Aufgabe**
  -------------------------------------------------------------------- ---------------------------------------------------------------------------
  HW20_HueReadDevices(string \$BridgeKey): array                       Liest die Geräte der angegebenen Bridge; ergänzt devices.

  HW20_HueReadRoomDetails(string \$BridgeKey): array                   Liefert aufbereitete Räume mit zugeordneten Geräten und Lampenreferenzen.

  HW20_HueReadScenes(string \$BridgeKey): array                        Liest die verfügbaren Hue-Szenen; ergänzt scenes.

  HW20_HueActivateScene(string \$BridgeKey, string \$SceneID): array   Aktiviert eine Hue-Szene anhand ihrer Resource-ID.
  ------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.5 Fähigkeiten und Cache

  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                                                                               **Aufgabe**
  ------------------------------------------------------------------------------------------------------------------------------------- ------------------------------------------------------------------------------------
  HW20_HueReadLightCapabilities(string \$BridgeKey, string \$ResourceID): array                                                         Ermittelt die erkennbaren Fähigkeiten einer Lampe.

  HW20_HueRefreshCapabilitiesCache(string \$BridgeKey, int \$HW20GlobalID = HW20_FRAMEWORK_CATEGORY_ID): array                          Aktualisiert den Fähigkeiten-Cache für genau eine Bridge.

  HW20_HueGetCachedLightCapabilities(string \$BridgeKey, string \$ResourceID, int \$HW20GlobalID = HW20_FRAMEWORK_CATEGORY_ID): array   Liest die gespeicherten Fähigkeiten einer Lampe aus dem Bridge-spezifischen Cache.
  --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.6 Inventory und Ressourcenauflösung

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                                     **Aufgabe**
  ------------------------------------------------------------------------------------------- -----------------------------------------------------------------------
  HW20_HueInventoryLoad(): array                                                              Lädt und validiert das lokale, bridgeübergreifende Hue-Inventory.

  HW20_HueFindDevice(string \$BridgeKey, string \$DeviceID): ?array                           Sucht ein Gerät im Inventory der angegebenen Bridge.

  HW20_HueFindService(string \$BridgeKey, string \$DeviceID, string \$ServiceType): ?string   Löst einen Service-Typ eines Geräts auf eine Service-Resource-ID auf.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.7 Zustandszugriff und Farbkonvertierung

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Funktion / Signatur**                                                         **Aufgabe**
  ------------------------------------------------------------------------------- -----------------------------------------------------------------------------------
  HW20_HueBuildChanges(array \$Settings): array                                   Validiert HW20-Settings und erstellt das Hue-Changes-Payload; bridge-unabhängig.

  HW20_HueGetLightState(string \$BridgeKey, string \$LightRID): ?array            Liest den rohen Zustand einer Lampe von der angegebenen Bridge.

  HW20_HueGetLightStateNormalized(string \$BridgeKey, string \$LightRID): array   Liefert den normalisierten Lampenzustand einschließlich raw.

  HW20_HueXYToRGBV2(float \$x, float \$y, float \$brightness): ?int               Wandelt XY-Koordinaten und Helligkeit in einen RGB-Integer um; bridge-unabhängig.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------

## 18.3.8 Teach-/Test-Hilfsfunktionen

Teach-Funktionen sind in der aktuellen HueAPI bewusst zurückgestellt und nicht im Quelltext enthalten. Testabläufe werden als eigenständige IP-Symcon-Skripte geführt. Die fachliche Zuständigkeit und Schnittstelle einer späteren Teach-Funktion werden im Zusammenhang mit der Szenenapplikation festgelegt.

# 18.4 Bridge-Konfiguration und zentrale Kommunikation

## 18.4.1 HW20_HueResolveBridgeConfig()

Die Funktion löst den übergebenen BridgeKey über HW20_HUE_BRIDGES auf. Der Schlüssel wird getrimmt und in Großbuchstaben normalisiert. Bei unbekanntem Schlüssel oder unvollständiger Konfiguration liefert die Funktion null. Es wird keine Ersatzbridge gewählt.

## 18.4.2 HW20_HueRequest()

HW20_HueRequest() ist der zentrale Transport zur Hue API V2. Der ResourcePath wird relativ zu /clip/v2/resource/ angegeben. Der BridgeKey ist verpflichtend und steht an erster Stelle. Unterstützte HTTP-Methoden sind GET, PUT, POST und DELETE.

\$Result = HW20_HueRequest(

\'SPA\',

\'GET\',

\'light/\' . \$LightRID

);

if (empty(\$Result\[\'ok\'\])) {

// Fehler aus \$Result\[\'error\'\] und \$Result\[\'errors\'\] auswerten.

}

Das strukturierte Ergebnis enthält die Felder ok, http_code, data, errors, error und raw. ok ist maßgeblich für die Erfolgsprüfung. data enthält die dekodierten Nutzdaten; errors enthält von der Hue API gemeldete Fehler; raw bewahrt die rohe Antwort für Diagnosezwecke auf.

Ein BridgeKey wird niemals weggelassen oder automatisch durch SPA ersetzt. Damit bleibt jeder Aufruf eindeutig einer Bridge zugeordnet.

# 18.5 Einzelne Lampen steuern

## 18.5.1 Direkte Lese- und Schreibfunktionen

HW20_HueReadLight() liest eine einzelne Lampe und ergänzt das API-Ergebnis um das Feld light. HW20_HueReadLights() liest alle Lampen und ergänzt das Ergebnis um lights. HW20_HueWriteLight() schreibt ausschließlich das übergebene Changes-Payload; nicht übergebene Eigenschaften werden nicht absichtlich verändert.

// Ein-/Ausschalten

\$Result = HW20_HueWriteLight(\'SPA\', \$LightRID, \[

\'on\' =\> \[\'on\' =\> true\]

\]);

// Helligkeit

\$Result = HW20_HueWriteLight(\'SPA\', \$LightRID, \[

\'dimming\' =\> \[\'brightness\' =\> 65.0\]

\]);

// XY-Farbe

\$Result = HW20_HueWriteLight(\'SPA\', \$LightRID, \[

\'color\' =\> \[\'xy\' =\> \[\'x\' =\> 0.675, \'y\' =\> 0.322\]\]

\]);

// Farbtemperatur

\$Result = HW20_HueWriteLight(\'SPA\', \$LightRID, \[

\'color_temperature\' =\> \[\'mirek\' =\> 300\]

\]);

Welche Eigenschaften tatsächlich unterstützt werden, hängt vom jeweiligen Leuchtmittel ab. Resource-IDs sind bridge-spezifisch und dürfen nicht ungeprüft zwischen Bridges ausgetauscht werden.

## 18.5.2 Komfortsteuerung und HW20-Settings

HW20_HueBuildChanges() verarbeitet die Settings-Schlüssel on, brightness, xy und mirek. Die Funktion ist bridge-unabhängig. Sie validiert die Eingaben und liefert bei Erfolg ein Array mit ok=true und changes; bei ungültigen Eingaben wird ok=false und eine Fehlermeldung zurückgegeben.

  ---------------------------------------------------------------------------------------------
  **Setting**             **Erwarteter Wert / Bereich**               **Hue-Payload**
  ----------------------- ------------------------------------------- -------------------------
  on                      Boolean true oder false                     on.on

  brightness              Numerisch, 0 bis 100                        dimming.brightness

  xy                      Array mit x und y, jeweils 0 bis 1          color.xy

  mirek                   Ganzzahliger/numerischer Wert 153 bis 500   color_temperature.mirek
  ---------------------------------------------------------------------------------------------

\$Result = HW20_HueSetLight(\'SPA\', \$LightRID, \[

\'on\' =\> true,

\'brightness\' =\> 30,

\'xy\' =\> \[\'x\' =\> 0.675, \'y\' =\> 0.322\]

\]);

\$SafeResult = HW20_HueSetLightSafe(\'SPA\', \$LightRID, \[

\'mirek\' =\> 300

\]);

HW20_HueSetLight() erstellt das Payload und schreibt es an die angegebene Bridge. HW20_HueSetLightSafe() validiert zuerst die Settings und prüft anschließend die gespeicherten Fähigkeiten der Lampe: Ein/Aus, Dimmen, XY-Farbe sowie Farbtemperatur einschließlich des individuellen Mirek-Bereichs. Bei fehlendem Cache oder nicht unterstützten Eigenschaften wird vor dem Schreibaufruf abgebrochen.

Die Safe-Funktion aktualisiert den Fähigkeiten-Cache nicht selbst. Der Cache muss zuvor für die betreffende Bridge aufgebaut bzw. aktualisiert worden sein.

# 18.6 Räume, Zonen und Gruppensteuerung

Für Raum- und Zonenfunktionen wird ResourceType als room oder zone übergeben. Die Resource-ID bezeichnet den Raum bzw. die Zone auf der angegebenen Bridge. Die eigentliche Gruppensteuerung erfolgt über die zugehörige grouped_light-Resource.

\$Result = HW20_HueSetRoomOrZone(

\'SPA\',

\'room\',

\$RoomRID,

\[

\'on\' =\> true,

\'brightness\' =\> 40

\]

);

\$SafeResult = HW20_HueSetRoomOrZoneSafe(

\'PENTHAUS\',

\'zone\',

\$ZoneRID,

\[\'on\' =\> false\]

);

HW20_HueReadRooms() und HW20_HueReadZones() liefern die jeweiligen Listen unter rooms bzw. zones. HW20_HueReadRoomOrZone() liest eine einzelne Ressource und ergänzt resources. HW20_HueWriteRoomOrZone() ermittelt die zugehörige grouped_light-ID und schreibt das übergebene Changes-Payload.

## 18.6.1 Gruppenstatus

HW20_HueReadRoomOrZoneState() liest zunächst die Raum- oder Zonenressource, ermittelt den Service vom Typ grouped_light und liest dessen Zustand. Das Ergebnis enthält ok, bridge_key, resource_type, resource_id, grouped_light_id und state.

HW20_HueResolveRoomOrZoneState() stellt daraus eine vereinfachte Struktur bereit: ok, bridge_key, resource_type, resource_id, grouped_light_id, on, brightness und raw. raw enthält den von der Bridge gelieferten grouped_light-Zustand.

Der Gruppenstatus muss nicht in jedem Fall den Zustand jeder einzelnen Lampe vollständig abbilden. Für Einzelzustände ist die jeweilige Lampenressource maßgeblich.

## 18.6.2 Safe-Gruppensteuerung

HW20_HueSetRoomOrZoneSafe() validiert die Settings, liest den Raum bzw. die Zone und löst die zugeordneten Geräte und deren Lampenservices auf. Anschließend werden die Fähigkeiten aller ermittelten Lampen aus dem Cache derselben Bridge geprüft. Bei fehlendem Cache, nicht unterstützten Eigenschaften oder einem außerhalb des individuellen Mirek-Bereichs liegenden Wert wird der Gruppenbefehl vor dem Schreiben abgebrochen. Erst wenn alle Prüfungen erfolgreich sind, wird die Gruppensteuerung ausgeführt.

Die Prüfung ist bewusst konservativ: Ein einzelnes Problem verhindert den Schreibbefehl an die Gruppe. Die Mitgliederauflösung berücksichtigt sowohl direkte Light-Referenzen (rtype=light) als auch Device-Referenzen (rtype=device) mit auflösbarem Light-Service. Geräte ohne Light-Service werden für die Lampensteuerung übersprungen.

# 18.7 Geräte, Raumdetails und Hue-Szenen

HW20_HueReadDevices() liest die Geräte der angegebenen Bridge und ergänzt das Ergebnis um devices. HW20_HueReadRoomDetails() liest Räume und Geräte derselben Bridge und stellt eine aufbereitete Zuordnung bereit. Bei Erfolg enthält das Ergebnis bridge_key und rooms_details; jeder Raumeintrag enthält name, room_id und devices. Die Geräte enthalten name, device_id und light_ids.

HW20_HueReadScenes() liest die Hue-Szenen einer Bridge und ergänzt das Ergebnis um scenes. HW20_HueActivateScene() aktiviert eine Szene über ihre eindeutige Resource-ID. Die Funktion sendet an scene/{SceneID} den Recall-Befehl mit action=active.

\$Scenes = HW20_HueReadScenes(\'SPA\');

\$Activation = HW20_HueActivateScene(

\'SPA\',

\$SceneRID

);

Hue-Szenen bleiben eine optionale Funktion der Bridge. Die HW20-Szenenlogik soll unabhängig davon in IP-Symcon umgesetzt werden. Szenennamen können mehrfach vorkommen; deshalb ist die Resource-ID der eindeutige Bezug. Die Aktivierung einer Hue-Szene verändert die Beleuchtung.

# 18.8 Lampenfähigkeiten und Cache

HW20_HueReadLightCapabilities() liest die Lampenressource über die angegebene Bridge und ermittelt aus den vorhandenen Hue-Feldern die erkennbaren Fähigkeiten. Dazu gehören Ein/Aus, Dimmen, XY-Farbe sowie Farbtemperatur und der erkennbare Mirek-Bereich.

  -----------------------------------------------------------------------------------------------------------------------------------------
  **Feld**                                           **Bedeutung**
  -------------------------------------------------- --------------------------------------------------------------------------------------
  on_off                                             Ob ein Ein/Aus-Feld in der Lampenressource vorhanden ist.

  dimming                                            Ob ein Helligkeitsfeld vorhanden ist.

  min_dim_level                                      Von der Bridge gelieferter minimaler Dimmwert, sofern vorhanden.

  xy_color                                           Ob eine XY-Farbstruktur vorhanden ist.

  gamut_type / gamut                                 Von der Bridge gelieferte Farbraumangaben, sofern vorhanden.

  color_temperature                                  Ob ein vollständiges Mirek-Schema mit Minimum und Maximum ermittelt wurde.

  mirek_minimum / mirek_maximum                      Ermittelter individueller Farbtemperaturbereich.

  mirek_valid                                        Von der Bridge gelieferter Gültigkeitswert, sofern vorhanden.

  mirek_range_plausible / color_temperature_usable   Kennzeichen, ob der ermittelte Mirek-Bereich innerhalb der plausiblen Grenzen liegt.
  -----------------------------------------------------------------------------------------------------------------------------------------

## 18.8.1 Cache-Aufbau und Bridge-Trennung

HW20_HueRefreshCapabilitiesCache() aktualisiert den Cache ausschließlich für den übergebenen BridgeKey. Die Cache-Struktur ist nach BridgeKey und darunter nach ResourceID gegliedert. Die Aktualisierung wird nur gespeichert, wenn die Lampenliste und die Fähigkeiten aller enthaltenen Lampen vollständig ausgewertet werden konnten. Bei unvollständiger Ermittlung bleibt der bisherige Cache unverändert. Ein Update einer Bridge verändert die gespeicherten Daten anderer Bridges nicht.

Der Cache wird als JSON in der Variable HW20_HueCapabilitiesJSON unter der Kategorie HW20_HueData gespeichert. Der übergebene HW20GlobalID bestimmt den übergeordneten Framework-Bereich; standardmäßig wird HW20_FRAMEWORK_CATEGORY_ID verwendet.

\$Refresh = HW20_HueRefreshCapabilitiesCache(\'SPA\');

\$Capabilities = HW20_HueGetCachedLightCapabilities(

\'SPA\',

\$LightRID

);

HW20_HueGetCachedLightCapabilities() führt keine Abfrage an die Bridge aus. Die Funktion liest ausschließlich den gespeicherten Eintrag für die Kombination aus BridgeKey und ResourceID. Fehlt der Cache oder der konkrete Lampeneintrag, wird ein Fehlerergebnis zurückgegeben.

Ein vollständiger systematischer Laufzeittest aller Lampentypen und Fehlerfälle ist durch die statische Quelltextprüfung nicht belegt. Die Safe-Funktionen sind deshalb vor produktiver Nutzung mit den tatsächlich vorhandenen Lampentypen zu testen.

# 18.9 Inventory und Ressourcenauflösung

HW20_HueInventoryLoad() lädt das lokale, bridgeübergreifende Hue-Inventar aus einer zentralen IPS-Stringvariable. Die Variablen-ID wird über HW20_HUE_INVENTORY_VARIABLE_ID in HW20_Definitions festgelegt (aktuell: 38491 unter HW20_HueData). Die Funktion führt keine Hue-API-Abfrage aus. Sie prüft, ob die Inventarvariable existiert, eine Stringvariable ist und ein gültiges JSON mit einer bridges-Struktur enthält. Bei fehlender oder ungültiger Variable bzw. Inventarstruktur wird eine RuntimeException ausgelöst.

HW20_Hue_Inventory_Save erstellt bzw. aktualisiert das vollständige Inventar für alle konfigurierten Bridges und schreibt das JSON in dieselbe IPS-Stringvariable. Die Variable ist damit die maßgebliche lokale Inventarquelle; eine separate JSON-Inventardatei wird nicht mehr verwendet. Die Aktualisierung erfolgt bridgeübergreifend und kann bei Bedarf erneut ausgeführt werden.

Das Inventory ist nach BridgeKey organisiert. HW20_HueFindDevice() sucht innerhalb der angegebenen Bridge nach einer Device-ID. HW20_HueFindService() sucht anschließend im Gerät nach einem Service-Typ, beispielsweise light, motion oder temperature, und liefert dessen Resource-ID.

\$Inventory = HW20_HueInventoryLoad();

\$Device = HW20_HueFindDevice(

\'SPA\',

\$DeviceID

);

\$LightRID = HW20_HueFindService(

\'SPA\',

\$DeviceID,

\'light\'

);

Die Inventory-Ladefunktion bleibt bridge-unabhängig, weil sie das vollständige Inventory aller Bridges liefert. Die beiden Suchfunktionen sind bridge-spezifisch, damit gleichartige IDs bzw. Gerätebezeichnungen verschiedener Bridges nicht vermischt werden.

Der DeviceManager verwendet das geladene Inventory unter anderem zur Ermittlung von Raum- und Zonenzugehörigkeiten.

# 18.10 Zustandszugriff und Farbkonvertierung

## 18.10.1 HW20_HueGetLightState()

HW20_HueGetLightState() liest eine Lampenressource direkt von der angegebenen Bridge und liefert die rohe Ressourcenstruktur zurück. Bei einem fehlgeschlagenen API-Aufruf oder einer ungültigen Antwort wird eine RuntimeException ausgelöst.

## 18.10.2 HW20_HueGetLightStateNormalized()

Die normalisierte Funktion ergänzt den Rohzustand um eine einheitliche Struktur. Die Rückgabe enthält ok, bridge, light_rid, name, state und raw. Im state-Bereich werden on, brightness, color.xy und color_temperature.mirek zusammengeführt. Nicht vorhandene Werte werden als null ausgegeben.

\$Data = HW20_HueGetLightStateNormalized(

\'SPA\',

\$LightRID

);

// Beispiele für normalisierte Werte:

\$IsOn = \$Data\[\'state\'\]\[\'on\'\];

\$Brightness = \$Data\[\'state\'\]\[\'brightness\'\];

\$XY = \$Data\[\'state\'\]\[\'color\'\]\[\'xy\'\];

\$Mirek = \$Data\[\'state\'\]\[\'color_temperature\'\]\[\'mirek\'\];

## 18.10.3 HW20_HueXYToRGBV2()

Die Funktion wandelt XY-Farbkoordinaten und Helligkeit in einen gepackten RGB-Integer im Format 0xRRGGBB um. Sie ist bridge-unabhängig. Bei nicht plausiblen XY-Koordinaten wird null geliefert. Die Funktion ist insbesondere für die spätere Szenenaufzeichnung und -wiedergabe vorgesehen.

# 18.11 Fehlerbehandlung und Rückgabeverhalten

Bei Lese- und Schreiboperationen ist grundsätzlich das ok-Feld des jeweiligen strukturierten Ergebnisses zu prüfen. error enthält eine zusammengefasste Fehlermeldung; errors enthält gegebenenfalls Details aus der Hue-API. http_code ist ein Diagnosewert und ersetzt nicht die Prüfung von ok.

\$Result = HW20_HueSetLight(\'SPA\', \$LightRID, \[

\'on\' =\> true,

\'brightness\' =\> 30

\]);

if (empty(\$Result\[\'ok\'\])) {

echo \"Hue-Fehler: \"

. (\$Result\[\'error\'\] ?? \'Unbekannter Fehler\');

if (!empty(\$Result\[\'errors\'\])) {

echo json_encode(

\$Result\[\'errors\'\],

JSON_PRETTY_PRINT \| JSON_UNESCAPED_UNICODE

);

}

}

HW20_HueInventoryLoad(), HW20_HueGetLightState() und darauf aufbauend HW20_HueGetLightStateNormalized() können RuntimeExceptions auslösen. Aufrufende Skripte sollten diese Funktionen bei Bedarf in try/catch einschließen.

Ein erfolgreicher Schreibaufruf bestätigt die Annahme des Befehls durch die API, nicht zwingend den dauerhaft erreichten physischen Zustand. Wenn der tatsächlich erreichte Zustand benötigt wird, ist er anschließend erneut von der Bridge zu lesen.

# 18.12 HW20_HueDeviceManager -- Geräteverwaltung

Der DeviceManager bildet Hue-Geräte sowie Hue-Räume und -Zonen in der IP-Symcon-Objektstruktur ab. Er verwendet die HueAPI für Bridge-Zustände und Ressourcenauflösung, das lokale Inventory für Geräte- und Gruppenzuordnungen sowie die Definitionsbibliothek für Idents, Variablenmasken und die zentrale Funktion HW20_CreateVariable(). Eigene HTTP- oder Authentifizierungslogik enthält er nicht.

Die nachfolgend beschriebenen Funktionen bilden den dokumentierten Funktionsumfang des DeviceManagers. Der bereitgestellte aktuelle Quelltext enthält 15 Funktionsdefinitionen. Die explizite Neuanlage aus dem Inventory wurde mit zwei unterschiedlichen Hue-Leuchtentypen praktisch getestet: Hue Color Lamp (LCA004) und Hue Color Spot (LCG002).

HW20_CreateHueDeviceObject() ist bei Einzelgeräten die interne Detailfunktion und normalerweise nicht der Einstiegspunkt für Anwendungsskripte. Für Räume und Zonen ist HW20_CreateHueGroupObject() der direkte Einstiegspunkt. Der automatische Inventory-Sync legt keine neuen Objekte an; er synchronisiert nur vorhandene Einzelgeräteobjekte. Eine automatische Gruppen-Synchronisation ist nicht implementiert.

Die Anlage eines Einzelgeräts ist zweistufig: HW20_CreateHueDeviceFromInventory() bereitet die Daten vor und delegiert an HW20_CreateHueDeviceObject(). Die Gruppenanlage ist einstufig: HW20_CreateHueGroupObject() beschafft die benötigten Daten und erstellt das Objekt selbst. Eine separate Funktion HW20_CreateHueGroupFromInventory() existiert im dokumentierten Quelltext nicht.

### Aufrufstruktur und Abgrenzung

ResourceID und Name stammen aus der Raum- bzw. Zonenressource der betreffenden Bridge, beispielsweise aus HW20_HueReadRooms() oder HW20_HueReadZones(). ResourceType muss zum gewählten Ressourcentyp passen.

\$GroupObjectID = HW20_CreateHueGroupObject(\
\$ParentID,\
\'Wohnzimmer\',\
\'PENTHAUS\',\
\'room\',\
\'\<Hue-Room-UUID\>\'\
);

Parameter: ParentID ist die Zielkategorie; GroupName ist der gewünschte Anzeigename; BridgeKey bezeichnet die Hue-Bridge; ResourceType muss room oder zone sein; ResourceID ist die UUID der Raum- bzw. Zonenressource. VariablenSelectMask ist optional. Wird der Parameter ausgelassen bzw. null übergeben, verwendet die Gruppenfunktion ihre festgelegte Standardmaske. Diese ist nicht capability-basiert; XY- und Mirek-Variablen werden angelegt, bei der Gruppenanlage aber zunächst nicht mit Referenzlampenwerten befüllt.

Für Räume und Zonen wird direkt HW20_CreateHueGroupObject() aufgerufen. Die Funktion übernimmt Datenbeschaffung und Objekterstellung. Sie liest den Gruppenstatus über HW20_HueResolveRoomOrZoneState(), lädt das Inventory und ermittelt über HW20_HueGetGroupReferenceLight() eine geeignete Referenzlampe. Danach legt sie das Symcon-Gruppenobjekt und dessen Variablen an.

### Raum oder Zone anlegen

\$DeviceObjectID = HW20_CreateHueDeviceFromInventory(\
\$ParentID,\
\'PENTHAUS\',\
\'\<Hue-Device-UUID\>\'\
);

Parameter: ParentID ist die Symcon-Zielkategorie; BridgeKey bezeichnet die konfigurierte Hue-Bridge; DeviceID ist die Hue-Device-UUID. Der optionale Parameter VariablenSelectMask steuert die nativen Variablen. Bei Auslassung bzw. null werden die Lampenfähigkeiten ermittelt und daraus die Variablenauswahl abgeleitet.

Der empfohlene Einstiegspunkt ist HW20_CreateHueDeviceFromInventory(). Er benötigt die Zielkategorie (ParentID), den BridgeKey und die Hue Device UUID (DeviceID). Die DeviceID ist die UUID der Device-Ressource aus dem Inventory, nicht die Light-Resource-ID. Gerätename, Light-RID, Raum- und Zonenzugehörigkeiten sowie der normalisierte Lampenzustand werden intern ermittelt. Anschließend ruft die Funktion HW20_CreateHueDeviceObject() für die eigentliche Symcon-Objekterstellung auf.

### Einzelgerät anlegen

\$BridgeParents = HW20_HueDeviceManagerInit();\
\$ParentID = \$BridgeParents\[\'PENTHAUS\'\];

Vor der Anlage kann HW20_HueDeviceManagerInit() aufgerufen werden. Die Funktion prüft die vorhandenen Wurzelkategorien und legt fehlende Bridge-Unterkategorien an. Die Rückgabe ist ein Array BridgeKey =\> Kategorie-ID. Die jeweilige Kategorie-ID wird als ParentID für Einzelgeräte und Gruppenobjekte verwendet.

### Bridge-Unterkategorie initialisieren

Die Includes werden in dieser Reihenfolge eingebunden: HW20_Definitions, HW20_HueAPI, anschließend HW20_HueDeviceManager. Bereits eingebundene Dateien sollten im Anwendungsskript nur einmal eingebunden werden (include_once).

\$DeviceManagerID = IPS_GetObjectIDByIdent(\
\"HW20_HueDeviceManager\",\
\$HW20FrameWorkScriptsID\
);\
include_once IPS_GetScriptFile(\$DeviceManagerID);

Das DeviceManager-Skript liegt im Script-Framework (Kategorie-ID 15084). Der Screenshot des Symcon-Objektbaums bestätigt die Objekt-ID 13278, den Namen HW20_HueDeviceManager und das Ident HW20_HueDeviceManager. Die Einbindung erfolgt deshalb analog zur HueAPI über das Ident innerhalb von \$HW20FrameWorkScriptsID; eine Platzhalter-ID ist nicht mehr erforderlich.

Ein Anwendungsskript benötigt die Definitionsbibliothek, die HueAPI und das DeviceManager-Skript. Die Definitionsbibliothek stellt unter anderem Bridge-Konfiguration, Objekt-Idents, Variablenmasken und Standarddaten bereit. Die HueAPI stellt Inventory-, Zustands- und Ressourcenfunktionen bereit. Das DeviceManager-Skript enthält die Anlage- und Updatefunktionen.

### Voraussetzungen und Includes

Der DeviceManager stellt für die gezielte Anlage zwei Einstiegspunkte bereit. Einzelgeräte werden über HW20_CreateHueDeviceFromInventory() angelegt. Räume und Zonen werden direkt über HW20_CreateHueGroupObject() angelegt. Die internen Detailfunktionen müssen aus einem Anwendungsskript normalerweise nicht einzeln aufgerufen werden.

## 18.12.1 Anwendung und Aufrufstruktur

## 18.12.2 Gruppenreferenzen ermitteln und aktualisieren

HW20_HueGetDeviceGroupRefs(array \$Inventory, string \$BridgeKey, string \$DeviceID, string \$LightRID): array

Ermittelt die Raum- und Zonenzugehörigkeiten aus dem Inventory. Räume werden über children mit rtype=device und DeviceID zugeordnet; Zonen über children mit rtype=light und LightRID. Rückgabe: rooms und zones; die Einträge enthalten rid und name.

HW20_UpdateHueDeviceGroupRefs(int \$DeviceObjectID, array \$Inventory, string \$BridgeKey, string \$DeviceID, string \$LightRID): bool

Ermittelt die Gruppenreferenzen und schreibt sie als JSON in die native Variable mit Ident HW20_HUE_IDENT_GROUP_REFS. Fehlt die Variable oder scheitert die JSON-Kodierung, wird eine RuntimeException ausgelöst.

## 18.12.3 Geräteobjekt anlegen

HW20_CreateHueDeviceObject(int \$ParentID, string \$DeviceName, string \$BridgeKey, string \$DeviceID, string \$LightRID, array \$GroupRefs, array \$State = \[\], ?int \$VariablenSelectMask = null): int

Sucht unter ParentID nach der Geräte-Kategorie anhand des gebildeten Idents oder legt sie neu an. Anschließend werden die ausgewählten Variablen angelegt und HueData sowie vorhandene native Einzelvariablen mit den übergebenen Metadaten und Zustandswerten befüllt. Zusätzlich wird die Bridge-interne Legacy-Kennung aus id_v1 des Inventory übernommen: Bei einem Pfad wie \"/lights/3\" wird legacy_id als numerischer Wert 3 und legacy_id_v1 unverändert als \"/lights/3\" gespeichert. Die UUID bleibt die maßgebliche Kennung für API-v2-Zugriffe. State wird als normalisierte Zustandsstruktur mit Unterelement state erwartet.

## 18.12.4 Geräteobjekt direkt aus dem Inventory anlegen

HW20_CreateHueDeviceFromInventory(int \$ParentID, string \$BridgeKey, string \$DeviceID, ?int \$VariablenSelectMask = null): int

Erstellt ein Hue-Geräteobjekt anhand einer Geräte-ID aus dem geladenen Inventory. Die Funktion ermittelt den Gerätenamen und die zugehörige Light-Resource-ID aus dem Inventory, bestimmt mit HW20_HueGetDeviceGroupRefs() die Raum- und Zonenzugehörigkeiten und liest den aktuellen Lampenzustand über HW20_HueGetLightStateNormalized(). Anschließend übergibt sie die vorbereiteten Daten an HW20_CreateHueDeviceObject() und liefert dessen Symcon-Objekt-ID zurück. Wird keine Variablenmaske angegeben (null), bestimmt HW20_CreateHueDeviceObject() die Variablenausstattung anhand der Hue-Capabilities.

Die Funktion dient der expliziten, gezielten Neuanlage eines einzelnen Geräteobjekts. Sie ist nicht Bestandteil des automatischen Inventory-Sync; der DeviceManager-Sync legt weiterhin nicht selbstständig neue Symcon-Geräteobjekte an. Existiert unter der angegebenen ParentID bereits ein passendes Geräteobjekt, greift die Identitäts- und Wiederverwendungslogik von HW20_CreateHueDeviceObject().

Beispielaufruf:

\$DeviceObjectID = HW20_CreateHueDeviceFromInventory(\
35328,\
\'PENTHAUS\',\
\'ed4cf059-0d29-4138-8ad4-e64c33edf27c\'\
);

Der Aufruf verwendet ParentID 35328 (PENTHAUS), den BridgeKey PENTHAUS und die DeviceID des Hue-Geräts. Gerätename, LightRID, Gruppenreferenzen und Zustand werden intern ermittelt. Der optionale Parameter VariablenSelectMask kann verwendet werden, wenn eine ausdrücklich vorgegebene Variablenauswahl gewünscht ist.

Prüfstatus: Die Funktion wurde erfolgreich mit zwei Geräten auf der Bridge PENTHAUS getestet: wzi-film (Hue Color Lamp, Modell LCA004) und O-Bachlauf Mitte (Hue Color Spot, Modell LCG002). In beiden Fällen wurden die Gerätekategorie, die ausgewählten Variablen und der HueData-Steckbrief angelegt. Beim Spot wurden zusätzlich die Raumzuordnung +Ga sowie die Zonenzuordnungen z-see und +z-gart im Steckbrief bestätigt.

## 18.12.5 Variablendefinitionen und Variablenanlage

HW20_GetHueDeviceVariableDefinitions(): array

Liefert die Definitionen der 15 auswählbaren Variablen einschließlich Ident, Name, Typ, Profil und DefaultValue.

HW20_CreateHueDeviceVariables(int \$DeviceObjectID, int \$VariablenSelectMask = HW20_HUE_VAR_DEFAULT): array

Legt nur die Variablen an, deren Bit in der Variablenmaske gesetzt ist. Rückgabe ist ein Array mit Ident als Schlüssel und Variablen-ID als Wert.

## 18.12.6 Geräteobjekt aktualisieren

HW20_UpdateHueDeviceObject(int \$DeviceObjectID, string \$BridgeKey, string \$LightRID): bool

Ruft den aktuellen Zustand mit HW20_HueGetLightStateNormalized() direkt von der angegebenen Bridge ab und aktualisiert HueData sowie vorhandene native Variablen. Nicht vorhandene optionale Variablen werden übersprungen. API-Fehler oder ungültiges bestehendes HueData-JSON führen nach bisheriger Dokumentation zu einer RuntimeException.

Die Update-Funktion aktualisiert -- soweit die jeweiligen Variablen vorhanden sind -- Bridge, Light RID, Device ID (aus dem vorhandenen HueData), legacy_id und legacy_id_v1 aus dem Inventory, Ein/Aus, Helligkeit, XY-Koordinaten, Mirek und Gültigkeitskennzeichen, Gruppenreferenzen, letzten Aktualisierungszeitpunkt sowie Datenquelle. Information und Szenenreferenzen werden nicht als Lampenzustand überschrieben.

## 18.12.7 Aufbau des Geräteobjekts und HueData-JSON

HW20_CreateHueDeviceObject() erzeugt bzw. verwendet eine IP-Symcon-Kategorie als Geräteobjekt. Der Ident wird aus Bridge-Key und bereinigtem Gerätenamen gebildet. Die Funktion legt die ausgewählten Variablen anhand der Bitmaske an.

{

\"bridge\": \"SPA\",

\"device_id\": \"\<Hue Device ID\>\",

\"light_rid\": \"\<Hue Light RID\>\",\
\"legacy_id\": 3,\
\"legacy_id_v1\": \"/lights/3\",

\"groups\": {

\"rooms\": \[{\"rid\": \"\<room-rid\>\", \"name\": \"\<room-name\>\"}\],

\"zones\": \[{\"rid\": \"\<zone-rid\>\", \"name\": \"\<zone-name\>\"}\]

},

\"state\": {

\"on\": true,

\"brightness\": 75.0,

\"xy\": {\"x\": 0.31, \"y\": 0.33},

\"mirek\": null

},

\"last_update\": {

\"unix\": 1793450000,

\"datetime\": \"31.10.2026 14:00:00\"

},

\"last_source\": \"Hue API\"

}

Dies ist ein schematisches Beispiel. legacy_id wird aus id_v1 abgeleitet, wenn id_v1 dem Muster \"/lights/{Nummer}\" entspricht; legacy_id_v1 enthält den unveränderten Bridge-Pfad. Beide Angaben sind optionale Metadaten und werden nicht für API-v2-Aufrufe verwendet. Je nach Leuchtmittel und gelieferter Bridge-Antwort können einzelne Zustandswerte null oder nicht vorhanden sein.

## 18.12.8 Initialisierung der Objektstruktur

HW20_HueDeviceManagerInit(): array

Prüft die zentrale Bridge-Konfiguration und sucht die bereits vorhandenen Wurzelkategorien HW20 Hue-Daten und darunter HW20 Hue-Devices anhand ihrer Idents. Beide Wurzelkategorien müssen vorhanden und vom Typ Kategorie sein; zusätzlich wird die Eltern-Kind-Beziehung geprüft. Für jeden in HW20_HUE_BRIDGES konfigurierten BridgeKey wird unter HW20 Hue-Devices eine Bridge-Unterkategorie gesucht und bei Bedarf angelegt. Die beiden Wurzelkategorien werden ausdrücklich nicht automatisch erzeugt. Rückgabe: ein Array mit BridgeKey als Schlüssel und Kategorie-ID als Wert.

## 18.12.9 Inventory-Synchronisation und Geräteverfügbarkeit

HW20_HueDeviceManagerSync(array \$Inventory): array

Synchronisiert ausschließlich bereits verwaltete Einzelgeräteobjekte mit einem zuvor vollständig und erfolgreich geladenen Inventory. Vor der Verarbeitung prüft die Funktion, ob für alle konfigurierten Bridges Geräte-, Raum- und Zonendaten vorhanden sind. Das Inventory wird bridgebezogen nach DeviceID indiziert. Die Zuordnung eines vorhandenen Symcon-Geräteobjekts erfolgt anhand seiner HueData-Variable; DeviceID und BridgeKey müssen gültig sein und zur jeweiligen Bridge-Unterkategorie passen. Neue Symcon-Geräteobjekte werden durch den Sync nicht angelegt.

Bei vorhandenen Geräten aktualisiert der Sync Namen, Light-RID, Gruppenreferenzen und Verfügbarkeitsinformationen. Nicht mehr im Inventory vorhandene Geräte werden als missing gekennzeichnet; ihr bisheriger last_seen-Wert bleibt erhalten. Die HueData-Daten werden anschließend über HW20_HueCreateDeviceData() auf die zentrale Standardstruktur gebracht. Die Rückgabe enthält die Zähler checked, present, missing und updated.

## 18.12.10 Standardisierte HueData-Daten und Capability-basierte Variablenauswahl

HW20_HueCreateDeviceData(array \$Data): array

Erstellt eine standardisierte HueData-Struktur auf Grundlage von HW20_HUE_DEVICE_DATA_DEFAULT aus HW20_Definitions. Übergebene Werte ergänzen bzw. überschreiben die Standardwerte. Die verschachtelten Bereiche groups, state, presence und last_update werden jeweils mit ihren Standardwerten zusammengeführt. Die Pflichtfelder bridge, device_id und light_rid werden auf vorhandene, nicht leere Zeichenketten geprüft. Ungültige Definitions- oder Eingabestrukturen führen zu einer Exception.

HW20_GetHueDeviceVariableMaskFromCapabilities(array \$Capabilities): int

Leitet aus erfolgreich ermittelten Lampenfähigkeiten die Bitmaske für native Variablen ab. HueData ist immer enthalten. Ein/Aus, Helligkeit und XY-Koordinaten werden nur bei entsprechender Fähigkeit aufgenommen. Farbtemperaturvariablen werden nur bei nutzbarem Mirek-Bereich berücksichtigt; dazu gehören Mirek und MirekValid. Bei nicht erfolgreich ermittelten Capabilities wird abgebrochen.

HW20_HueGetLegacyLightID(string \$BridgeKey, string \$DeviceID): array

Liest die zusätzliche Legacy-Kennung aus dem Inventory über HW20_HueFindDevice(). Bei id_v1 im Format \"/lights/3\" liefert die Funktion legacy_id als Integer 3 und legacy_id_v1 unverändert als \"/lights/3\". Bei fehlendem Gerät oder fehlendem id_v1 werden null-Werte geliefert. Bei einem anderen id_v1-Format bleibt der Pfad erhalten, während legacy_id null ist. Die API-v2-UUID bleibt stets die kanonische Kennung.

## 18.12.11 Raum- und Zonenobjekte anlegen

HW20_HueGetGroupReferenceLight(array \$Inventory, string \$BridgeKey, string \$ResourceType, string \$ResourceID): array

Ermittelt für eine Hue-Zone die erste geeignete Referenzlampe ausschließlich aus dem Inventory. ResourceType muss zone sein. Die Funktion sucht die Zone in zones und wertet deren children aus: direkte Light-Referenzen werden übernommen; bei Device-Referenzen wird der Light-Service des zugehörigen Geräts aufgelöst. Anschließend wird anhand der Light-RID der Gerätename ermittelt. Rückgabe: light_rid und name. Fehlt die Zone oder eine geeignete Referenzlampe, wird eine RuntimeException ausgelöst. Für Hue-Räume wird diese Funktion nicht aufgerufen.

HW20_CreateHueGroupObject(int \$ParentID, string \$GroupName, string \$BridgeKey, string \$ResourceType, string \$ResourceID, ?int \$VariablenSelectMask = null): int

Erstellt ein Symcon-Objekt für einen nativen Hue-Raum oder eine native Hue-Zone. Die Funktion prüft ResourceType, BridgeKey und ResourceID und liest den Gruppenstatus über HW20_HueResolveRoomOrZoneState(). Eine Referenzlampe wird ausschließlich für ResourceType zone aus dem zentralen Inventory ermittelt. Für ResourceType room wird keine Referenzlampe benötigt oder gesucht. Ohne ausdrücklich übergebene Variablenmaske verwendet die Funktion standardmäßig HueData, Ein/Aus, Helligkeit, XY, Mirek und MirekValid. Der technische Ident enthält BridgeKey, Ressourcentyp und die stabile Ressourcenidentität; der sichtbare Objektname entspricht dem Hue-Namen. Die Variablen werden über HW20_CreateHueDeviceVariables() angelegt.

Das HueData eines Room-Objekts enthält name, symcon_id, bridge, resource_type, resource_id, grouped_light_id, state, last_update und last_source; ein reference-Schlüssel ist nicht enthalten. Das HueData einer Zone enthält zusätzlich reference mit light_rid, device_object_id und name der Referenzlampe. symcon_id bezeichnet die IP-Symcon-Kategorie-/Objekt-ID. Der Gruppenstatus liefert on und brightness. XY und Mirek werden zunächst mit null belegt; sie werden nicht aus der Referenzlampe übernommen.

## 18.12.12 Raum- und Zonenobjekte aktualisieren

HW20_UpdateHueGroupObject(int \$DeviceObjectID, string \$BridgeKey, string \$ResourceType, string \$ResourceID): bool

Liest den aktuellen Gruppenstatus erneut über HW20_HueResolveRoomOrZoneState() und aktualisiert das vorhandene Room- oder Zone-Objekt. Voraussetzung ist eine vorhandene HueData-Variable mit gültigem JSON. Aktualisiert werden bridge, resource_type, resource_id, grouped_light_id, symcon_id, state.on, state.brightness, last_update und last_source sowie die vorhandenen nativen Variablen Ein/Aus, Helligkeit, letzte Aktualisierung und Datenquelle. Bei Rooms wird ein eventuell vorhandener reference-Schlüssel entfernt. Bei Zones werden Referenzlampe und zugehörige IPS-Geräteobjekt-ID erneut ermittelt und aktualisiert. XY und Mirek bleiben ausdrücklich unverändert. Die Funktion legt kein neues Objekt an.

## 18.12.13 Funktionsbestand des DeviceManagers

Der bereitgestellte aktuelle Quelltext enthält 15 Funktionsdefinitionen: HW20_HueGetDeviceGroupRefs(), HW20_UpdateHueDeviceGroupRefs(), HW20_HueGetLegacyLightID(), HW20_GetHueDeviceVariableMaskFromCapabilities(), HW20_HueDeviceManagerInit(), HW20_HueCreateDeviceData(), HW20_CreateHueDeviceFromInventory(), HW20_CreateHueDeviceObject(), HW20_GetHueDeviceVariableDefinitions(), HW20_HueDeviceManagerSync(), HW20_CreateHueDeviceVariables(), HW20_UpdateHueDeviceObject(), HW20_HueGetGroupReferenceLight(), HW20_CreateHueGroupObject() und HW20_UpdateHueGroupObject().

Abgrenzung: Der automatische Inventory-Sync synchronisiert bestehende Einzelgeräteobjekte. Die explizite Anlage von Einzelgeräten erfolgt über HW20_CreateHueDeviceFromInventory(); Raum- und Zonenobjekte werden gezielt über HW20_CreateHueGroupObject() angelegt und über HW20_UpdateHueGroupObject() aktualisiert. Eine automatische Neuanlage oder automatische Synchronisation von Gruppenobjekten ist im hier vorliegenden Quelltext nicht enthalten.

# 18.13 Gerätevariablen und Bitmasken

  -----------------------------------------------------------------------------------------------
  **Bit**        **Konstante**              **Variable**            **Typ**        **Default**
  -------------- -------------------------- ----------------------- -------------- --------------
  0              HW20_HUE_VAR_JSON          HueData                 String         {}

  1              HW20_HUE_VAR_BRIDGE        Hue Bridge              String         

  2              HW20_HUE_VAR_DEVICE_ID     Hue Device ID           String         

  3              HW20_HUE_VAR_LIGHT_RID     Hue Light RID           String         

  4              HW20_HUE_VAR_GROUP_REFS    Hue Group References    String         {}

  5              HW20_HUE_VAR_ON            Ein/Aus                 Boolean        false

  6              HW20_HUE_VAR_BRIGHTNESS    Helligkeit              Float          0.0

  7              HW20_HUE_VAR_COLOR_X       Farbwert X              Float          0.0

  8              HW20_HUE_VAR_COLOR_Y       Farbwert Y              Float          0.0

  9              HW20_HUE_VAR_MIREK         Farbtemperatur Mirek    Integer        0

  10             HW20_HUE_VAR_MIREK_VALID   Farbtemperatur gültig   Boolean        false

  11             HW20_HUE_VAR_LAST_UPDATE   Letzte Aktualisierung   Integer        0

  12             HW20_HUE_VAR_LAST_SOURCE   Letzte Datenquelle      String         

  13             HW20_HUE_VAR_INFO          Information             String         

  14             HW20_HUE_VAR_SCENE_REFS    Szenenreferenzen        String         \[\]
  -----------------------------------------------------------------------------------------------

Die Auswahl wird bitweise geprüft: (VariablenSelectMask & Bit) !== 0. HW20_HUE_VAR_DEFAULT entspricht nach dem bisherigen Projektstand 417 (HueData, Ein/Aus, X und Y). HW20_HUE_VAR_ALL entspricht 0x7FFF bzw. 32767 und wählt alle 15 Variablen.

HueData ist die zentrale strukturierte JSON-Datenhaltung. Native Einzelvariablen sind optionale, direkt in IP-Symcon nutzbare Werte. Gruppenreferenzen können sowohl im HueData-JSON als auch zusätzlich in der nativen Variable Hue Group References abgelegt werden.

# 18.14 Typische Abläufe

## 18.14.1 Zustand einer Lampe bridge-spezifisch lesen

\$Data = HW20_HueGetLightStateNormalized(

\'SPA\',

\$LightRID

);

## 18.14.2 Geräteobjekt anlegen

Für die gezielte Neuanlage wird die übergeordnete Funktion HW20_CreateHueDeviceFromInventory() verwendet. Sie ermittelt die benötigten Gerätedaten aus dem Inventory und ruft intern HW20_CreateHueDeviceObject() auf.

\$DeviceObjectID = HW20_CreateHueDeviceFromInventory(\
\$ParentID,\
\'PENTHAUS\',\
\'\<Hue-Device-UUID\>\'\
);

## 18.14.3 Raum oder Zone anlegen

Die Gruppenfunktion erhält Zielkategorie, Anzeigename, BridgeKey, Ressourcentyp und ResourceID. Die ResourceID ist die UUID der room- bzw. zone-Ressource.

\$GroupObjectID = HW20_CreateHueGroupObject(\
\$ParentID,\
\'Wohnzimmer\',\
\'PENTHAUS\',\
\'room\',\
\'\<Hue-Room-UUID\>\'\
);

## 18.14.4 Geräteobjekt aktualisieren

\$OK = HW20_UpdateHueDeviceObject(

\$DeviceObjectID,

\'SPA\',

\$LightRID

);

## 18.14.5 Gruppenreferenzen aktualisieren

\$Inventory = HW20_HueInventoryLoad();

\$OK = HW20_UpdateHueDeviceGroupRefs(

\$DeviceObjectID,

\$Inventory,

\$BridgeKey,

\$DeviceID,

\$LightRID

);

# 18.15 Entwicklungs- und Prüfstatus

  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Bereich**                                    **Dokumentierter Stand**
  ---------------------------------------------- ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  HueAPI -- Funktionsstruktur und Signaturen     Mehrbridge-Signaturen sind im geordneten Quelltext umgesetzt. PHP-Syntaxprüfung des bereitgestellten Quelltexts war erfolgreich.

  HueAPI -- Laufzeit und beide Bridges           Systematischer Laufzeittest der neuen Signaturen mit beiden Bridges steht noch aus.

  Lampen, Räume, Zonen und Szenen                Funktionen sind im Quelltext vorhanden. Die neue BridgeKey-Übergabe muss im Testbetrieb bestätigt werden.

  Safe-Funktionen und Fähigkeiten-Cache          Fähigkeitsprüfung und bridge-getrennter Cache sind implementiert. Tests mit den tatsächlich vorhandenen Lampentypen und Fehlerfällen stehen noch aus.

  Inventory                                      Bridge-unabhängiges Laden aus der zentralen IPS-Stringvariable HW20_HUE_INVENTORY_VARIABLE_ID sowie bridge-spezifische Device-/Service-Auflösung sind implementiert und erfolgreich getestet. Schreib- und Leseweg wurden für SPA und PENTHAUS geprüft; Geräte- und Light-Service-Auflösung waren erfolgreich.

  DeviceManager -- Variablen- und Geräteanlage   Einzelgeräteanlage aus Inventory, Variablenanlage, standardisierte HueData, Legacy-Kennungen, Capability-basierte Variablenmaske, Initialisierung und Inventory-Sync sind im bereitgestellten Quelltext enthalten. Die explizite Einzelgeräteanlage wurde mit LCA004 und LCG002 auf PENTHAUS erfolgreich getestet. Gruppenobjekt-Anlage und -Update sind implementiert; ein separater Laufzeittest dieser Gruppenfunktionen ist im vorliegenden Quelltextstand nicht dokumentiert.

  DeviceManager -- Update-Funktion               Im bisherigen Projektstand vom Nutzer erfolgreich getestet; nach API-Signaturänderungen erneut integrieren und prüfen.

  Teach-/Test-Funktion                           Aus der aktuellen HueAPI entfernt bzw. zurückgestellt. Fachliche Rolle und Schnittstelle werden später festgelegt.
  -----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

# 18.16 Offene Punkte und Abgrenzung zur Szenenapplikation

Vor der Entwicklung der Teach-Funktion wird die aktualisierte HueAPI in IP-Symcon gegen beide Bridges geprüft. Dazu gehören insbesondere: Lesen und Schreiben einzelner Lampen, Raum- und Zonensteuerung, Szenenlesen und -aktivierung, Aufbau und Abruf des Fähigkeiten-Caches, Safe-Funktionen sowie die Rückgabe- und Fehlerbehandlung.

Anschließend wird die Kompatibilität des DeviceManagers mit den verpflichtenden BridgeKey-Parametern kontrolliert. Der DeviceManager bleibt von der API-Kommunikation getrennt und soll keine eigene HTTP- oder Authentifizierungslogik erhalten.

Die Teach-Funktion wird erst danach anhand der Anforderungen der Szenenaufzeichnung entworfen. Sie wird nicht als ungeprüfter Altbestand in die aktuelle API übernommen. Die eigentliche Szenenapplikation erhält ein eigenes neues Kapitel. Bis dahin bleiben HueAPI und HueDeviceManager gemeinsam in Kapitel 18 dokumentiert.

# 18.17 Verbindliche Terminologie: Room, Zone, Device und HW20-Group

Für die weitere Entwicklung gelten die folgenden Bezeichnungen verbindlich. Sie trennen native Hue-Ressourcen von HW20-eigenen Gruppierungen.

  ------------------------------------------------------------------------------------------------------------------------------------------------
  Bezeichnung                         Bedeutung im HW20-Projekt
  ----------------------------------- ------------------------------------------------------------------------------------------------------------
  Room / Raum                         Ein nativer Hue-Raum, der in einer Hue-Bridge als Room erscheint.

  Zone                                Eine native Hue-Zone, die in einer Hue-Bridge als Zone erscheint.

  Device / Einzelobjekt               Ein einzelnes Hue-Gerät bzw. das zugehörige HW20-Einzelobjekt.

  HW20-Group                          Eine frei definierte HW20-Gruppe. Sie ist keine native Hue-Zone und wird nicht in der Hue-Bridge angelegt.
  ------------------------------------------------------------------------------------------------------------------------------------------------

Die Bezeichnung Zone bleibt ausschließlich der nativen Hue-Zone vorbehalten. Für die selbst definierte Gruppierung wird HW20-Group verwendet.

# 18.18 Referenzbehandlung von Hue-Räumen und Hue-Zonen

Die unterschiedliche Behandlung ist fachlich erforderlich, weil Hue-Räume und Hue-Zonen unterschiedliche Mitgliedschaften besitzen. Room-children verweisen im Inventory auf Devices (rtype=device); Zone-children verweisen auf Lights (rtype=light). Ein Room kann deshalb auch Geräte ohne Lampe enthalten, beispielsweise Sensoren oder Schalter.

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Ressourcentyp           Referenzbehandlung                                                                                  HueData
  ----------------------- --------------------------------------------------------------------------------------------------- -----------------------------------------------------
  Room                    Keine Referenzlampe ermitteln und kein Referenzgerät suchen.                                        Kein reference-Eintrag.

  Zone                    Erste geeignete Referenzlampe aus dem Inventory ermitteln; zugehöriges IPS-Geräteobjekt auflösen.   reference mit light_rid, device_object_id und name.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

Die Referenz ist damit ausschließlich Bestandteil einer nativen Hue-Zone. Sie dient als Referenz auf eine zugehörige Lampe und ersetzt nicht die Identität der Zone. Die stabile Identität bleibt BridgeKey plus ResourceType plus ResourceID.

# 18.19 Laufzeitprüfung am 23.11.2026

Die geänderten Create- und Update-Funktionen wurden auf der Hue-Bridge PENTHAUS mit einem Room und einer Zone geprüft. Die im Dialog gezeigten HueData-Ergebnisse bestätigen die erwartete Referenztrennung.

  ---------------------------------------------------------------------------------------------------------------------
  Test              Objekt                                     Erwartung                              Ergebnis
  ----------------- ------------------------------------------ -------------------------------------- -----------------
  Create            Room Küche (Symcon-ID 38350)               HueData ohne reference                 Bestanden

  Create            Zone Z-WziDeckeQLights (Symcon-ID 20904)   Referenzdaten vorhanden                Bestanden

  Update            Room Küche (Symcon-ID 38350)               HueData ohne reference                 Bestanden

  Update            Zone Z-WziDeckeQLights (Symcon-ID 20904)   Referenzdaten vorhanden/aktualisiert   Bestanden
  ---------------------------------------------------------------------------------------------------------------------

Bestätigter Room: Küche; Bridge PENTHAUS; Resource-ID 11258164-c7eb-4778-8ed6-3d12460dee9e; grouped_light-ID 7f783c76-49c6-4439-b8cd-632ff88867a9.

Bestätigte Zone: Z-WziDeckeQLights; Bridge PENTHAUS; Resource-ID d48835aa-435e-495e-af5c-aa482549c895; grouped_light-ID ac2f86b5-7630-492f-a2ad-cfd9c6659884. Referenzlampe: Wzi-Lichtband Ost Nemo 01; Light-RID 3fab7114-5cf4-4748-9ae9-7bfe6d15a35e; Symcon-Geräteobjekt-ID 55412.

Prüfumfang: vier erfolgreiche Einzeltests (Create und Update jeweils für Room und Zone). Das Ergebnis bestätigt diese konkreten Ressourcen auf PENTHAUS; es ist kein vollständiger Regressionstest aller Ressourcen oder beider Bridges.

# 18.20 Zielarchitektur für HW20-Groups

Zusätzlich zu den nativen Hue-Räumen und Hue-Zonen wird eine eigenständige HW20-Group-Verwaltung vorgesehen. Eine HW20-Group ist eine HW20-eigene Zusammenstellung und keine native Hue-Ressource.

-   Eine HW20-Group kann einzelne Lampen/Devices aus mehreren Hue-Bridges enthalten.

-   Ein konkreter Anwendungsfall ist eine Außenbeleuchtung, deren Lampen auf mehreren Bridges, beispielsweise PENTHAUS und SPA, verteilt sind.

-   Jedes Mitglied wird stabil über BridgeKey plus Light-RID identifiziert.

-   Eine HW20-Group erhält eine eigene HW20-ID und ein eigenes IP-Symcon-Objekt; sie ist keiner einzelnen Bridge zugeordnet.

-   Eine Lampe kann Mitglied mehrerer HW20-Groups sein.

-   Eine HW20-Group kann raumübergreifend zusammengestellt werden.

-   Ein Room kann einzelne Devices und/oder HW20-Groups zugeordnet bekommen.

-   Eine HW20-Group ist nicht fest einem Room zugeordnet und kann in mehreren Rooms verwendet werden.

-   Die erste Ausbaustufe sieht direkte Lampenmitglieder vor. Verschachtelte HW20-Groups sind zunächst nicht Bestandteil des Umfangs.

Die Steuerung einer bridgeübergreifenden HW20-Group muss die Mitglieder nach BridgeKey bündeln und die jeweiligen Befehle an die zuständige Bridge verteilen. Die genaue Fehlerbehandlung bei nicht erreichbaren Bridges und teilweise fehlgeschlagenen Befehlen ist vor der Implementierung festzulegen.

# 18.21 Noch offene Umsetzungsschritte für HW20-Groups

1.  Datenmodell festlegen: HW20-Group-ID, Name, Mitgliederliste und Metadaten.

2.  Zentrale IP-Symcon-Objektstruktur und Objekt-Ident festlegen.

3.  Datenmodell für die Zuordnung von einzelnen Devices und HW20-Groups zu Rooms festlegen, ohne native Hue-Room-Daten zu verändern.

4.  Create-, Update- und Delete-Funktionen spezifizieren.

5.  Bridgeübergreifende Steuerung und Teilfehlerbehandlung implementieren und mit mindestens zwei Bridges testen.

Status: Die Architekturentscheidung HW20-Group ist getroffen. Datenmodell, Objektstruktur und Funktionen sind noch nicht implementiert oder praktisch getestet. Die vorstehenden Punkte sind daher als nächste Entwicklungsaufgaben und nicht als vorhandener Funktionsumfang zu verstehen.

Kapitel 18 -- HW20_HueAPI -- Projektstatus und Arbeitsplan

*Arbeitsstand 3.1 \| Stand: 08.12.2026 \| IP-Symcon 9.0*

# 18.22 Ergänzungen und Prüfungen vom 26.11.2026

Dieser Abschnitt hält die am 26.11.2026 vorgenommenen Änderungen und Laufzeitprüfungen fest und ist Bestandteil der konsolidierten Gesamtfassung 3.0.

## 18.22.1 Korrektur des Ladens von HW20_Secrets

Bei ereignisgesteuerten Aufrufen von HW20_Definitions (Script-ID 15622) trat „Datei von HW20_Secrets nicht gefunden" auf. IPS_GetScriptFile() lieferte für HW20_Secrets (Objekt-ID 42671, Ident secrets) den relativen Dateinamen „42671.ips.php". Im Ereigniskontext wurde dieser relativ zu /mnt/symcon/scripts aufgelöst. Die Datei liegt tatsächlich unter /var/lib/symcon/scripts/.

Die relative is_file()-Prüfung schlug deshalb fehl, obwohl die Datei vorhanden war. Die Prüfung des absoluten Pfads ergab true. Ursache war die relative Pfadauflösung abhängig vom Ausführungskontext, nicht ein fehlendes Secrets-Script oder ein nachgewiesener Fehler der Hue-Autorisierung.

\$SecretsFile = IPS_GetScriptFile(\$SecretsID);\
\$SecretsFilePath =\
rtrim(IPS_GetKernelDir(), \'/\\\\\') .\
DIRECTORY_SEPARATOR . \'scripts\' .\
DIRECTORY_SEPARATOR . \$SecretsFile;\
\
if (!is_string(\$SecretsFilePath) \|\| !is_file(\$SecretsFilePath)) {\
throw new RuntimeException(\
\'Datei von HW20_Secrets nicht gefunden. Pfad: \' . \$SecretsFilePath\
);\
}\
\
include_once \$SecretsFilePath;

Die Prüfung ist bridge-neutral. Eine Prüfung auf eine einzelne Bridge-Konstante gehört nicht an diese Stelle. Bridge-spezifische Konfiguration wird über HW20_HUE_BRIDGES und die jeweilige Bridge-Auflösung geprüft.

Prüfstatus: Der Fehler wurde über eine Testvariable reproduziert. Nach Einbau des absoluten Pfads und Entfernung der temporären Diagnoseausgaben traten bei den anschließenden Aufrufen keine weiteren Fehlermeldungen auf.

## 18.22.2 Zuständigkeitstrennung: HueAPI und DeviceManager

-   HueAPI: Kommunikation mit der ausdrücklich angegebenen Bridge, Aufbau und Validierung des Hue-Payloads, Capability-Prüfung und Schreiboperation.

-   DeviceManager: Auflösung der Symcon-Objektidentität aus HueData, Orchestrierung des Schreibvorgangs und anschließende Aktualisierung des Symcon-Objekts.

-   Update-Funktionen: erneutes Lesen des tatsächlichen Bridge-Zustands und Aktualisierung von HueData sowie der vorhandenen nativen Symcon-Variablen.

Die Safe-Funktionen schreiben nach erfolgreicher Prüfung, aktualisieren aber nicht selbst die Symcon-Variablen. Die Rücklesung erfolgt anschließend über die jeweilige DeviceManager-Updatefunktion.

## 18.22.3 Direkte Power-Funktionen

HW20_HueSetDevicePower(int \$DeviceObjectID, bool \$On): array

Liest Bridge-Key und Light-RID aus dem HueData des Einzelgeräteobjekts, ruft HW20_HueSetLightSafe() mit der Einstellung on auf und aktualisiert nach erfolgreichem Schreibvorgang über HW20_UpdateHueDeviceObject().

HW20_HueSetZonePower(int \$ZoneObjectID, bool \$On): array

Liest Bridge-Key und Resource-ID aus dem HueData des Zonenobjekts, prüft resource_type auf zone, steuert über HW20_HueSetRoomOrZoneSafe() und aktualisiert nach erfolgreichem Schreibvorgang über HW20_UpdateHueGroupObject().

## 18.22.4 Erweiterung der Safe-Gruppenauflösung

Die bisherige Auflösung berücksichtigte nur children mit rtype=device. Hue-Zonen können children jedoch direkt als rtype=light referenzieren. HW20_HueSetRoomOrZoneSafe() berücksichtigt jetzt beide Formen:

-   rtype=light: Die referenzierte Light-Ressource wird direkt aufgenommen.

-   rtype=device: Das Device wird gelesen und sein Light-Service aufgelöst.

-   Geräte ohne Light-Service (zum Beispiel Sensoren) werden für die Lampensteuerung übersprungen.

-   Doppelte Light-Resource-IDs werden durch Schlüsselung nach Light-RID vermieden.

-   Die Capability-Prüfung erfolgt für alle aufgelösten Lampen vor dem Gruppen-Schreibvorgang.

Die Prüfung bleibt konservativ: Wenn eine angeforderte Eigenschaft von einer aufgelösten Lampe nicht unterstützt wird oder erforderliche Capability-Daten fehlen, wird der Gruppenbefehl vor dem Schreiben abgebrochen.

## 18.22.5 Laufzeitprüfungen am 26.11.2026

  ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Prüfung**          **Ressource / Objekt**                             **Ergebnis**                                                                               **Status**
  -------------------- -------------------------------------------------- ------------------------------------------------------------------------------------------ -----------------
  HW20_Secrets-Pfad    Script-ID 42671; /var/lib/symcon/scripts/          Absoluter Pfad vorhanden; nach Korrektur keine weiteren Fehlermeldungen                    Bestanden

  Zonensteuerung       PENTHAUS; Z-WziDeckeQLights; Symcon-Objekt 20904   Safe-Gruppenbefehl erfolgreich; HTTP 200; 0 Device-Children und 4 direkte Light-Children   Bestanden

  Zonenstatus-Update   Zone Z-WziDeckeQLights; Objekt 20904               Statusvariable wurde nach dem Schaltvorgang korrekt aktualisiert                           Bestanden

  Einzelgeräte-Power   HW20_HueSetDevicePower()                           Einzelgeräte-Steuerpfad im praktischen Test funktionsfähig                                 Bestanden
  ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

Für die Zonenprüfung wurde die Resource-ID d48835aa-435e-495e-af5c-aa482549c895 verwendet. Die erfolgreiche Rückgabe enthielt ok=true, step=write_group, device_count=0, light_count=4 und write_result.http_code=200.

Der Test bestätigt den konkreten Schalt- und Rückleseweg der genannten Zone. Er ist kein vollständiger Regressionstest sämtlicher Hue-Räume, Zonen, Lampentypen oder beider Bridges.

## 18.22.6 Aktualisierter Entwicklungsstand und verbleibende Prüfungen

-   HW20_Secrets wird über einen absoluten Kernel-Scriptpfad geladen; der reproduzierte Dateifehler trat nach der Korrektur nicht mehr auf.

-   Die direkte Ein-/Ausschaltung eines Einzelgeräts und einer Hue-Zone sind als Steuerungsabläufe vorhanden.

-   Die Safe-Gruppenfunktion unterstützt direkte Light-Children von Hue-Zonen und Device-Children mit auflösbarem Light-Service.

-   Die Rücklesung und Aktualisierung des Zonenobjekts wurde für die konkret getestete PENTHAUS-Zone bestätigt.

-   Ein vollständiger Regressionstest beider Bridges und aller relevanten Lampenfähigkeiten bleibt offen.

-   Die Integration der Power-Funktionen in die spätere KNX-/Visu-Auslösung bleibt ein nachfolgender Entwicklungsschritt.

Dokumentationshinweis: Arbeitsstand 3.0 ist die konsolidierte Gesamtfassung zum 26.11.2026. Testergebnisse gelten nur für die ausdrücklich genannten Ressourcen und Testfälle.

# 18.23 Projektstatus und Arbeitsplan -- verbindlicher Überblick

Dieser Abschnitt ist der zentrale Synchronisationspunkt für die weitere HW20-Entwicklung. Er unterscheidet zwischen implementiertem Funktionsumfang, nachgewiesenen Tests und noch offenen Arbeiten. Ein Status „implementiert" bedeutet nicht automatisch, dass alle Geräte, Bridges und Fehlerfälle vollständig regressionsgetestet sind.

## 18.23 Dokumentationsabgrenzung und maßgebliche Statusquelle

Die frühere Fassung dieses Abschnitts enthielt einen kombinierten Projektstatus mit Komponentenübersicht, Testmatrix und nächster Arbeitsschrittfolge. Diese Angaben wurden durch die fortlaufende Entwicklung überholt und werden nicht parallel zum zentralen Projektstatus gepflegt.

Es gilt folgende Trennung:

- Diese Gesamtdokumentation beschreibt die technische Architektur, die aktuellen Klassen und Schnittstellen sowie den nachgewiesenen Funktionsumfang.
- `HW20_PROJEKTSTATUS.md` ist die maßgebliche Quelle für Beschlüsse, Entwicklungsstand, Testergebnisse, offene Prüfungen und die nächsten Arbeitsschritte.
- Die ältere skriptbasierte Funktionsbeschreibung in den Abschnitten 18.1 bis 18.22 ist als historische Referenz zu lesen, soweit Abschnitt 18.25 keinen aktuellen Stand ausdrücklich beschreibt.

Projektstatus und technische Dokumentation werden nach jedem relevanten Entwicklungsschritt gemeinsam abgeglichen. Der Projektstatus ersetzt dabei keine technische API- oder Klassenbeschreibung.

# 18.24 Auslagerung der Hue-HTTP-Kommunikation in HW20_HueApi

Stand 08.12.2026. In diesem Entwicklungsschritt wurde die bisher direkt in HW20_HueBridge (module.php) enthaltene HTTP-Kommunikation schrittweise in eine eigenständige PHP-Klasse HW20_HueApi ausgelagert. Ziel ist die Trennung zwischen IP-Symcon-Modulsteuerung und technischer Hue-API-Kommunikation. Die bestehende öffentliche Modul-Schnittstelle bleibt erhalten.

## 18.24.1 Verantwortlichkeiten und Aufbau

HW20_HueApi ist eine eigenständige PHP-Klasse und erbt nicht von IPSModule. Sie kapselt die HTTP-Kommunikation mit der Hue API V2. Die Klasse erhält die Bridge-Konfiguration nicht selbst aus IP-Symcon, sondern über einen beim Konstruktor übergebenen aufrufbaren BridgeConfig-Resolver.

HW20_HueBridge bleibt die IP-Symcon-seitige Orchestrierungsschicht. Das Modul lädt die zentralen Definitionen, liest den BridgeKey aus seinen Eigenschaften, stellt ResolveBridgeConfig() bereit und übergibt diese Methode über einen Callback an HW20_HueApi. Die bisherigen Modulmethoden HueRequest() und HueRequestMultiple() bleiben als öffentliche Kompatibilitätsschnittstellen erhalten und delegieren die eigentliche Kommunikation an das Klassenobjekt.

Der Konstruktoraufruf im Modul lautet:

> \$this-\>HueApi = new HW20_HueApi(\
> fn(string \$Key): ?array =\> \$this-\>ResolveBridgeConfig(\$Key)\
> );

ResolveBridgeConfig() lädt bei Bedarf HW20_Definitions, normalisiert den BridgeKey (trimmen und Großschreibung), prüft HW20_HUE_BRIDGES und liefert bei gültiger Konfiguration ein Array mit key, name, ip und api_user. Bei leerem oder unbekanntem BridgeKey bzw. unvollständiger Konfiguration wird null zurückgegeben. Die Zugangsdaten verbleiben damit zentral in HW20_Definitions.

## 18.24.2 Stand der ausgelagerten Methoden

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Methode / Bestandteil   Zuständigkeit                                                                                                             Stand am 08.12.2026
  ----------------------- ------------------------------------------------------------------------------------------------------------------------- -------------------------------------------------------------------------------------------------------------
  Konstruktor             Übernimmt den BridgeConfig-Resolver als callable.                                                                         Implementiert; Initialisierung im Modul integriert.

  ResolveBridgeConfig()   Ruft den übergebenen Resolver auf und liefert die Bridge-Konfiguration.                                                   Implementiert.

  HueRequest()            Führt einen Hue-API-V2-HTTP-Aufruf aus; unterstützt GET, PUT, POST und DELETE; verarbeitet HTTP- und Hue-API-Antworten.   In HW20_HueApi implementiert und über den Modul-Wrapper erreichbar; GET / light erfolgreich getestet.

  HueRequestMultiple()    Führt mehrere GET-Ressourcenabfragen derselben Bridge nacheinander aus und sammelt die Ergebnisse.                        In HW20_HueApi implementiert; Sammelabfrage für device, room und zone wurde erfolgreich gegen die Bridge ausgeführt.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

Der bisherige HTTP-Transport wurde aus module.php in HW20_HueApi verschoben. Die Methoden HueRequest() und HueRequestMultiple() in HW20_HueBridge dienen weiterhin als Modul-Schnittstelle. Aufrufende Skripte und RequestAction() müssen daher nicht auf die neue Klassenstruktur umgestellt werden.

## 18.24.3 Initialisierung im IP-Symcon-Lebenszyklus

Die erste Integration initialisierte das Objekt in ApplyChanges(), nachdem HW20_Definitions geladen und der BridgeKey geprüft worden war. Im praktischen Test wurde anschließend beim Aufruf über APIRequest in HueRequest() jedoch die Diagnose HueApi-Objekt: NULL ausgegeben. Damit war nachgewiesen, dass das in ApplyChanges() erzeugte PHP-Objekt beim späteren Aktionsaufruf in dieser IP-Symcon-Ausführung nicht verfügbar war.

Als Korrektur wurde HueRequest() um eine bedarfsgesteuerte Initialisierung ergänzt: Wenn \$this-\>HueApi null ist, wird HW20_HueApi unmittelbar vor dem Klassenaufruf erneut erzeugt. Der Callback verwendet weiterhin die originale ResolveBridgeConfig()-Methode des Moduls. Die Initialisierung in ApplyChanges() bleibt bestehen; die zusätzliche Initialisierung im Request-Pfad stellt sicher, dass das Objekt beim tatsächlichen API-Aufruf vorhanden ist.

> if (\$this-\>HueApi === null) {\
> \$this-\>HueApi = new HW20_HueApi(\
> fn(string \$Key): ?array =\> \$this-\>ResolveBridgeConfig(\$Key)\
> );\
> }\
> \
> return \$this-\>HueApi-\>HueRequest(\
> \$BridgeKey,\
> \$Method,\
> \$ResourcePath,\
> \$Payload\
> );

Für die Diagnose wurden vorübergehend Debug-Ausgaben in HueRequest() ergänzt. Sie protokollierten den eingehenden BridgeKey, die HTTP-Methode und den Resource-Pfad sowie den Zustand des HueApi-Objekts. Nach Bestätigung der Initialisierungsursache dient die bedarfsgesteuerte Initialisierung als maßgeblicher Lösungsweg.

## 18.24.4 Testweg über die vorhandene Modulinstanz

Der Laufzeittest wurde nicht über ein separates PHP-Testobjekt durchgeführt, sondern über die vorhandene Instanz HW20_HueBridge. Damit wurde der produktive Aufrufpfad einschließlich RequestAction(), Modul-Wrapper, Klasseninitialisierung und Hue-HTTP-Kommunikation geprüft.

  ---------------------------------------------------------------------------------------------------------------------------
  Element                             Symcon-ID / Funktion
  ----------------------------------- ---------------------------------------------------------------------------------------
  HW20_HueBridge-Instanz              51040

  APIRequest -- Hue API Request       49405

  APIResponse -- Hue API Response     27235

  Aufrufweg                           APIRequest → RequestAction() → HueRequest() → HW20_HueApi::HueRequest() → APIResponse
  ---------------------------------------------------------------------------------------------------------------------------

Verwendeter, ausschließlich lesender Testauftrag:

> {\
> \"bridge\": \"PENTHAUS\",\
> \"method\": \"GET\",\
> \"resource\": \"light\"\
> }

Ergebnis des erfolgreichen Laufzeittests:

> {\
> \"ok\": true,\
> \"http_code\": 200,\
> \"data\": \[ \... \],\
> \"errors\": \[\],\
> \"error\": \"\",\
> \"raw\": \"\...\"\
> }

Die vollständige Antwort enthielt Hue-Lichtressourcen. In dem übermittelten Ausschnitt war unter anderem eine Ressource mit dem Namen „Testlampe" sichtbar. Der Test bestätigt damit den erfolgreichen GET-Aufruf der Ressource light auf der Bridge PENTHAUS mit HTTP 200.

## 18.24.5 Bewertung des Testumfangs

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Prüfpunkt                                   Ergebnis                                Aussage
  ------------------------------------------- --------------------------------------- ---------------------------------------------------------------------------------------------
  Laden der neuen Klasse                      Bestanden                               Die Klasse konnte im Modulkontext verwendet werden.

  Konstruktor / Callback                      Bestanden                               Die Bridge-Konfiguration wurde über ResolveBridgeConfig() bereitgestellt.

  Einzelabfrage GET light                     Bestanden                               PENTHAUS antwortete mit ok=true und HTTP 200.

  Rückgabe an APIResponse                     Bestanden                               Das strukturierte JSON-Ergebnis wurde in der Instanzvariable ausgegeben.

  HueRequestMultiple()                        Erfolgreich getestet                     Sammelabfrage device, room und zone; für alle drei Ressourcen wurde HTTP 200 bestätigt.

  PUT / POST / DELETE                         Noch nicht in diesem Schritt getestet   Der erfolgreiche Test war bewusst ein reiner Lesezugriff.

  Weitere Bridges / vollständige Regression   Offen                                   Der dokumentierte Test bezieht sich ausschließlich auf PENTHAUS und GET light.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

Der erfolgreiche GET-Test ist ein Integrationsnachweis für den neuen Klassenaufruf und den lesenden HTTP-Pfad. Er ist ausdrücklich kein vollständiger Regressionstest aller HTTP-Methoden, aller Hue-Ressourcen oder beider konfigurierten Bridges.

## 18.24.6 Einordnung des damaligen Arbeitsplans

Die in der ursprünglichen Fassung aufgeführten nächsten Schritte waren der Arbeitsplan unmittelbar nach der Auslagerung des HTTP-Transports am 08.12.2026. Sie sind inzwischen teilweise erledigt und dürfen nicht mehr als aktuelle Aufgabenliste gelesen werden.

- `HueRequestMultiple()` wurde anschließend implementiert und die Sammelabfrage der Ressourcen `device`, `room` und `zone` erfolgreich ausgeführt; für alle drei Ressourcen wurde HTTP 200 bestätigt.
- Die Übernahme weiterer fachlicher Funktionen in die neue Klassenarchitektur ist nicht pauschal erfolgt. Die aktuelle Aufteilung ist in Abschnitt 18.25 beschrieben.
- Der aktuelle nächste Arbeitsschritt und die noch offenen Prüfungen stehen ausschließlich im `HW20_PROJEKTSTATUS.md`.

---


# 18.25 Aktuelle Klassenarchitektur und Implementierungsstand

**Geprüfter Repository-Stand:** Branch `feature/dev-environment`, Stand 21.12.2026.  
**Maßgebliche Statusquelle:** `HW20_HueBridge/docs/HW20_PROJEKTSTATUS.md`, insbesondere Abschnitte 57–59.

Dieser Abschnitt beschreibt den tatsächlich vorhandenen aktiven PHP-Code. Ältere Abschnitte dieses Handbuchs bleiben als technische und historische Funktionsreferenz erhalten. Wo sie von der aktuellen Klassenarchitektur abweichen, ist dieser Abschnitt maßgeblich. Beschlossene, aber noch nicht implementierte oder noch nicht getestete Funktionen werden ausdrücklich als solche gekennzeichnet.

## 18.25.1 Aktive Komponenten und Zuständigkeiten

| Komponente | Aktuelle Zuständigkeit |
|---|---|
| `HW20_HueBridge/module.php` | IP-Symcon-Modul, Laden der Secrets und Initialisierung der Bridge-Konfiguration, API-Auftragsschnittstelle, Orchestrierung der Inventory-Aktualisierung und REST-Aufrufe sowie Eingangspunkt für SSE |
| `HW20_HueApi.php` | Generischer HTTP-Transport zur Hue API V2; Bridge-Auflösung, Einzelabfrage und GET-Sammelabfrage |
| `HW20_HueEventProcessor.php` | Normalisierung eingehender Hue-Events in ein HW20-internes Ereignisformat |
| `HW20_HueDeviceManager.php` | Übernahme normalisierter Licht-, Gruppen- und Connectivity-Ereignisse in vorhandene Symcon-Objekte und native Variablen; HueData-Normalisierung; read-only Symcon-Inventarscan |
| `HW20_HueProvisioningManager.php` | Vorprüfung und Provisionierung ausgewählter Hue-Devices und Hue-Zones in bereits vorhandene Symcon-Kategorien; Anlage bzw. Prüfung der zugehörigen Variablen und Aktualisierung der HueData |
| `HW20_HueControlManager.php` | Abgesicherte Steuerung von Hue-Einzellichtern, Räumen und Zonen einschließlich Capability-Prüfung, gemeinsamer Limits und Versorgungsschaltlogik |
| `HW20_TeachManager.php` | Auflösung von HW20-Funktionsgruppen und Teilnehmern, frische Hue-Zustandsabfragen, Teach-Szenenverarbeitung sowie Scene Apply mit dry_run und execute |
| `libs/HW20_Definitions.php` | Gemeinsame Definitionen, Hue-Identifikatoren, Variablenmasken, Variablendefinitionen und Standardstrukturen für HueData |
| `libs/HW20_GroupManager.php` | Herstellerneutrale Verwaltung der HW20-Funktionsgruppen |

Die frühere monolithische Funktionssammlung `HW20_HueAPI` ist nicht mehr die aktive HTTP-Implementierung. Die aktuelle Klasse `HW20_HueApi` enthält bewusst den generischen Transport; fachliche Aufgaben liegen in den jeweils zuständigen Managern.

Die Gruppenverwaltung wird als Klassenobjekt direkt verwendet. Eine zusätzliche öffentliche Core-Wrapper-Schnittstelle ist nicht vorgesehen. `AddMembers()` existiert nicht; mehrere Mitglieder werden bei Bedarf durch den Aufrufer einzeln mit `AddMember()` hinzugefügt. `SetMembers()` ersetzt die vollständige Mitgliederliste.

## 18.25.2 REST-Kommunikation und API-Auftragsschnittstelle

`HW20_HueApi` stellt aktuell folgende öffentliche Methoden bereit:

- `ResolveBridgeConfig(string $BridgeKey): ?array`
- `HueRequest(string $BridgeKey, string $Method, string $ResourcePath, ?array $Payload = null): array`
- `HueRequestMultiple(string $BridgeKey, array $ResourcePaths): array`

`HueRequest()` unterstützt GET, PUT, POST und DELETE. Das Ergebnis enthält unter anderem `ok`, `http_code`, `data`, `errors`, `error` und `raw`. `HueRequestMultiple()` führt mehrere GET-Abfragen derselben Bridge aus und erhält die Einzelergebnisse unter den jeweiligen Resource-Pfaden.

Die Modulaktion `APIRequest` wird über `RequestAction()` verarbeitet. Der aktuelle Dispatcher in `ProcessAPIRequest()` enthält folgende Kommandogruppen:

- allgemeine Einzelabfrage und GET-Sammelabfrage (`resources`)
- `test_fetch_inventory` und `test_normalize_inventory`
- `update_inventory`
- `set_power_safe`, `set_light_safe` und `set_zone_safe`
- `teach_groups`, `prepare_teach_participants`, `read_teach_states` und `teach_hue_scene`
- `apply_scene)

Die vollständigen Eingabeformate und Beispiele sind in `HW20_HueBridge/docs/HW20_API_BEDIENUNG.md` dokumentiert. Pro JSON-Auftrag sollte genau ein Kommando verwendet werden. Das Ergebnis wird als JSON in `APIResponse` abgelegt.

Die allgemeine Einzelabfrage kann mit schreibenden HTTP-Methoden direkt Änderungen an der Hue-Bridge auslösen. Sie ist daher nicht mit einem rein lesenden Diagnoseaufruf gleichzusetzen.

## 18.25.3 SSE-Ereignisweg

Der aktive Ereignisweg verläuft über `ReceiveData()`:

1. Die Symcon-Nachricht und der enthaltene EventStream-Inhalt werden dekodiert.
2. Die Hue-Ressourcenereignisse werden an `HW20_HueEventProcessor::NormalizeEvent()` übergeben.
3. Der normalisierte Ereignistyp bestimmt die weitere Zuordnung.
4. Connectivity-Ereignisse werden anhand der Hue Device-ID einem bestehenden Symcon-Gerät zugeordnet und an `HW20_HueDeviceManager::ApplyConnectivity()` übergeben.
5. Light-Ereignisse werden anhand der Light-Resource-ID einem bestehenden Symcon-Gerät zugeordnet und an `ApplyDeviceState()` übergeben.
6. Room- und Zone-Ereignisse werden anhand der Gruppenressource bzw. der zugehörigen `grouped_light`-ID einem vorhandenen Symcon-Gruppenobjekt zugeordnet und an `ApplyGroupState()` übergeben.
7. Nicht unterstützte oder nicht zuordenbare Ressourcen werden protokolliert und nicht als Gerätezustand übernommen.

Der SSE-Weg aktualisiert vorhandene Symcon-Objekte. Er ersetzt nicht den expliziten Inventory-/Provisionierungsablauf und legt nicht automatisch neue Device- oder Zone-Kategorien an.

## 18.25.4 Aktuelle HueData-Strukturen und Datenhoheit

HueData ist die technische Objektbeschreibung und Stammdatenhaltung. Laufende Licht- und Gruppenzustände werden nicht als `state`-Bereich in HueData gespeichert, sondern in den nativen Symcon-Variablen geführt.

Die Standardstruktur für Geräte enthält unter anderem:

- `name`, `symcon_id`, `bridge`, `device_id`
- `light_rid` (darf bei einem Hue-Device ohne Light-Service `null` sein)
- `legacy_id` und `legacy_id_v1`
- `groups.rooms` und `groups.zones`
- `power_supplies`
- `last_update` und `last_source`

Die Standardstruktur für Raum- und Zonenobjekte enthält unter anderem:

- `symcon_id`, `name`, `bridge`
- `resource_type`, `resource_id`, `grouped_light_id`
- `last_update` und `last_source`
- `power_supplies`
- `InhibitLimits` und `reference` als optionale Zonen-Stammdaten

`InhibitLimits` und `reference` sind zonenspezifisch. Hue-Räume und Hue-Zonen bleiben unterschiedliche native Hue-Ressourcentypen. HW20-Funktionsgruppen sind davon getrennte, herstellerneutrale Teilnehmergruppen.

Die Zuständigkeiten für laufende Daten sind getrennt:

- ProvisioningManager übernimmt den initialen Inventory-Takeover in vorhandene Symcon-Objekte.
- DeviceManager übernimmt laufende Zustands- und Connectivity-Updates.
- GroupManager verwaltet die herstellerneutralen HW20-Funktionsgruppen.

## 18.25.5 Native Variablen und Connectivity

Laufende Licht- und Gruppenzustände werden – abhängig von der vorhandenen Variablenausstattung – in nativen Symcon-Variablen geführt. Dazu gehören Ein/Aus, Helligkeit, XY-Koordinaten, Mirek-Farbtemperatur sowie Aktualisierungszeitpunkt und Datenquelle.

Die Umstellung von Presence auf Connectivity ist im aktuellen DeviceManager umgesetzt:

- `ApplyConnectivity()` verarbeitet die Statuswerte `connected`, `disconnected` und `connectivity_issue`.
- Die Integer-Variable `Hue_Connectivity` erhält die Werte 1 = Connected, 2 = Disconnected und 3 = Connectivity Issue.
- Der Initialwert 0 steht für Unknown.
- `Hue_LastSeen` wird nur bei einer bestätigten Verbindung (`connected`) aktualisiert.
- Connectivity wird nicht in HueData gespeichert.
- Bei einer tatsächlichen Änderung werden zusätzlich `Hue_LastUpdate` und `Hue_LastSource` aktualisiert.

Die frühere Beschreibung mit HueData-Bereich `presence`, Boolean `Hue_Present` und `ApplyPresence()` entspricht nicht mehr dem aktuellen Definitions- und DeviceManager-Stand.

## 18.25.6 HueControlManager – abgesicherte Steuerung

`HW20_HueControlManager` stellt aktuell folgende öffentliche Steuerungseinstiege bereit:

- `SetPowerSafe(int $ObjectID, array $Settings): array` als einheitlicher Einstieg anhand des HueData-Objekttyps
- `SetLightSafe(int $LightObjectID, array $Settings): array`
- `SetRoomOrZoneSafe(int $GroupObjectID, array $Settings): array`
- `SetZonePowerSafe()` und `SetLightPowerSafe()` als spezialisierte Kompatibilitäts-/Einstiegsmethoden

Die Steuerung liest die technische Zuordnung aus der HueData des Symcon-Objekts, prüft die verfügbaren Fähigkeiten und wendet die vorgesehenen Limits an. Bei Ein-/Aus-Aktionen wird – sofern entsprechende Versorgungsobjekte konfiguriert sind – die Versorgungsschaltlogik berücksichtigt.

Der Settings-Aufbau unterstützt im aktuellen Code unter anderem:

- `on` als Boolean
- `brightness` im Bereich 0 bis 100
- `xy` mit numerischen x-/y-Koordinaten im Bereich 0 bis 1
- `mirek` im Bereich 153 bis 500

Die interne Payload-Erzeugung erfolgt über `BuildChanges()`. Die konkreten Prüfungen und Fehlerantworten sind im ControlManager implementiert; für API-Aufträge sind zusätzlich die Beispiele in der API-Bedienungsanleitung maßgeblich.

## 18.25.7 TeachManager und Scene Apply

`HW20_TeachManager` ist eine eigenständige Klasse und verwendet den vorhandenen `HW20_GroupManager` sowie bei Bedarf `HW20_HueApi`. Der aktuelle Quellcode enthält unter anderem:

- `TeachGroups()` zur Validierung und Auflösung ausgewählter HW20-Funktionsgruppen
- `PrepareTeachParticipants()` zur Aufbereitung der Teilnehmer anhand ihrer Symcon-Objekte und HueData
- `ReadTeachStates()` für frische Zustandsabfragen der relevanten Hue-Ressourcen
- `PrepareTeachScene()` zur Vorbereitung der Teach-Szenendaten
- `TeachHueScene()` als Teach-Einstieg für die Szenenverarbeitung
- `ApplyScene()` zur Auswahl einer gespeicherten Szene und Erstellung eines strukturierten Apply-Plans

Die HW20-Funktionsgruppen sind die Teilnehmerquelle. Sie sind von nativen Hue-Räumen und Hue-Zonen zu unterscheiden. Im Teach-Pfad werden einzelne Hue-Leuchten und Hue-Zonen unterstützt; Hue-Räume werden ausdrücklich nicht als Szenenteilnehmer übernommen. Sensor-Teilnehmer sind zurückgestellt. KNX-Schaltvariablen werden als OtherObject-Teilnehmer aufbereitet.

ApplyScene() unterstützt die Modi dry_run und execute. dry_run validiert die ausgewählte Szene, erstellt den strukturierten Apply-Plan und speichert ihn in InstructionJson; es werden keine Schaltbefehle ausgelöst. execute validiert den vollständigen Plan vor der ersten Aktion. Hue-Einzellichter und Hue-Zonen werden ausschließlich über HW20_HueControlManager::SetPowerSafe() ausgeführt. KNX- und sonstige otherObjects werden ausschließlich über RequestAction($VariableID, $DesiredState) angesteuert. Ein Fehler bei einem Teilnehmer stoppt die nachfolgenden Teilnehmer nicht; Einzelergebnisse werden in InstructionJson dokumentiert. Der Plan wird vor Beginn und nach jedem Teilnehmer fortgeschrieben. Ein reiner KNX-/OtherObject-Plan benötigt keine initialisierte Hue API; bei Hue-Anweisungen ist sie erforderlich. Gespeicherte transition-Werte werden weiterhin als nicht unterstützte Einstellung gewarnt. Die Ausführung ist implementiert, aber der praktische End-to-End-Test mit realen Hue- und KNX-Teilnehmern steht noch aus.

Die Auswahlregeln für Szenen, die Struktur des Plans und die Symbox-Nachweise vom 18.12.2026 sind in Abschnitt 20 beschrieben. Die Teach-Persistenz, Backup-Regeln und die chronologische Testhistorie bleiben im Projektstatus dokumentiert.

## 18.25.8 Inventory, Capability-Aufbau und ProvisioningManager

Der Inventory- und Provisionierungsablauf wird durch das Modul orchestriert. Der HW20_HueProvisioningManager übernimmt Vorprüfung und Aktualisierung ausgewählter Symcon-Objekte. HueInventory und HueCapabilities sind getrennte Symcon-Stringvariablen.

Die API-Kommandos sind voneinander abzugrenzen:

- test_fetch_inventory liest Hue-Rohdaten, ohne sie zu speichern oder Symcon-Objekte zu verändern.
- test_normalize_inventory prüft die produktive Normalisierung und gibt das normalisierte Ergebnis zurück, ohne HueInventory zu speichern oder zu provisionieren.
- update_inventory liest und normalisiert die Bridge-Daten, baut den Capability-Bestand auf, speichert HueCapabilities und HueInventory und startet anschließend die Provisionierung.

### Capability-Aufbau vor dem Speichern

HW20_HueCapabilityManager::BuildBridgeCapabilities() ermittelt die vollständigen Light-Resource-IDs aus den Device-Services des normalisierten Inventory (rtype = light). Bereits vorhandene Capability-Datensätze derselben vollständigen Resource-ID werden wiederverwendet. Nur bislang unbekannte Light-IDs werden über HueRequest() einzeln von der Hue Bridge gelesen und mit ExtractCapabilities() normalisiert.

Laufzeitstatus – beispielsweise aktueller Mirek-Wert, Helligkeit, Farbmodus oder mirek_valid – gehört nicht in den statischen Capability-Datensatz. Capability-Daten beschreiben grundsätzlich unterstützte Eigenschaften und stabile Grenzen. Die aktuelle Gerätezustandsführung bleibt Aufgabe der nativen Symcon-Variablen und des DeviceManagers.

Schlägt eine benötigte Light-Abfrage oder die Capability-Ermittlung fehl, wird der neue Bestand nicht als vollständig erfolgreich übernommen. Vor dem Schreiben werden die neuen Daten im Arbeitsspeicher aufgebaut. Das Capability-JSON wird vor dem Inventory geschrieben. Schlägt das anschließende Inventory-Schreiben fehl, versucht das Modul, den vorherigen Capability-Inhalt wiederherzustellen. Ein fehlgeschlagener Rollback wird protokolliert.

Ein Fehler vor dem Speichern liefert ok = false und saved = false. Ein Fehler bei der nachgelagerten Provisionierung ist davon zu unterscheiden: Das Inventory wurde dann bereits gespeichert; ein Provisionierungsfehler macht das gespeicherte Inventory nicht rückgängig. Deshalb sind ok, saved und provisioning_ok getrennt zu bewerten.

### ProvisionBridge() und PrepareBridgeProvisioning()

ProvisionBridge() ist die zentrale Orchestrierung für eine Bridge. PrepareBridgeProvisioning() übernimmt Vorprüfungen, validiert Device- und Zone-Datensätze, ermittelt vorhandene Symcon-Kategorien, prüft Identitäten und Kollisionen und fragt die für ausgewählte Objekte benötigten Hue-Ressourcen ab.

Einzelobjekte können über ProvisionObject() gezielt aktualisiert werden. Die vollständige Bridge-Vorbereitung bleibt auch diesem Pfad vorgeschaltet, damit dieselben Inventory-, Identitäts-, Kollisions- und API-Prüfungen gelten.

### Manuelle Kategorieauswahl und verbindliche Identitäten

Die Provisionierung legt keine Device- oder Zone-Kategorien automatisch an. Sie aktualisiert ausschließlich solche Hue-Objekte, für die eine passende Kategorie mit dem erwarteten vollständigen Ident unter der vorhandenen Bridge-Kategorie existiert. Nicht ausgewählte Hue-Ressourcen bleiben Bestandteil des vollständigen HueInventory und werden als übersprungen ausgewiesen.

Die verbindlichen Ident-Konventionen bleiben unverändert:

- Bridge: HW20_HueBridge_<BRIDGEKEY>
- Device: HUE_<BRIDGEKEY>_<DEVICE_ID>
- Zone: HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>

Die vollständigen Hue-IDs bleiben Bestandteil der technischen Identität. Die bestehende Normalisierung (Großschreibung und Ersetzen unzulässiger Zeichen) wird beibehalten. Doppelte IDs und erkannte Ident-Kollisionen führen in der Vorprüfung zum Abbruch. IDs werden weder gekürzt noch durch alternative Ident-Konventionen ersetzt.

### Capability-basierte Variablenmasken

Der ProvisioningManager verwendet für Einzelgeräte und Zonen die zentrale Auswertung HW20_HueCapabilityManager::GetCommonFeatures():

- Einzelgeräte erhalten Bedienvariablen anhand der Capability ihrer vollständigen Light-Resource-ID.
- Für Zonen werden die zugehörigen Light-Ressourcen der Zone aufgelöst. Eine gemeinsame Funktion gilt nur dann als verfügbar, wenn alle ermittelten Light-Teilnehmer sie unterstützen.
- Geräte ohne Light-Service werden bei der Ermittlung der Light-Fähigkeiten nicht als Lichtteilnehmer berücksichtigt.
- Farbtemperatur wird nur angeboten, wenn für alle relevanten Teilnehmer ein plausibler, nutzbarer Mirek-Bereich vorliegt.
- Die Fähigkeiten werden nicht aus Properties des grouped_light-Objekts abgeleitet.

Die Live-Abfragen und Safe-Prüfungen des HW20_HueControlManager vor Hue-Schreibzugriffen bleiben davon unabhängig. Die Capability-Auswertung steuert die Variablenausstattung; sie ersetzt nicht die unmittelbare Sicherheitsprüfung bei einer späteren Steueraktion.

### Variablen und Custom Actions

CreateVariables() iteriert über HW20_HUE_VARIABLE_DEFINITIONS und legt die durch die Capability-Maske benötigten Variablen an bzw. aktualisiert kompatible vorhandene Variablen. Inkompatible vorhandene Variablen führen zu einem Fehler.

Nach der Variablenanlage ruft der ProvisioningManager ConfigureVariableActions() auf. Die vorhandenen Bedienvariablen werden an das gemeinsame Script HW20_globalHueActionScript gebunden. Das Scriptobjekt muss bereits unter der zentralen HW20-Scriptkategorie existieren; der ProvisioningManager legt weder eine neue Scriptkategorie noch ein neues Scriptobjekt an. Ein nicht leerer Scriptinhalt ohne den Marker HW20_GLOBAL_HUE_ACTION_V1 wird aus Sicherheitsgründen nicht überschrieben.

Die Custom Actions für Ein/Aus, Helligkeit, X, Y, RGB-Commit und Mirek werden zugewiesen, sofern die jeweilige Variable vorhanden ist. Hue_MirekValid bleibt eine reine Statusvariable. X und Y ändern zunächst lokale Einstellwerte und die RGB-Vorschau; erst die RGB-Aktion überträgt die XY-Koordinaten an Hue.

### Native Hue-Mitgliedschaften und read-only Scanner

Die Zuordnung von Devices zu nativen Hue-Rooms und Hue-Zones gehört zum Device Provisioning. Sie wird als Teil der nativen Hue-Struktur übernommen und ist von den herstellerneutralen HW20-Funktionsgruppen zu unterscheiden.

Der HW20_HueDeviceManager enthält zusätzlich ScanSymconInventory(): array. Dieser Scanner bleibt read-only und gibt ausschließlich ein Array zurück. Er legt keine eigene Symcon-Variable an und speichert nicht automatisch eine JSON-Datei. Der aufrufende Code entscheidet selbst, ob und wo ein Ergebnis abgelegt wird.

### Verifikation und Grenzen

Die lokale Prüfung und die Symbox-Provisionierung eines einzelnen Geräts (WZI-Film) sowie der Zone Z-WziDeckeQLights wurden im Projektstatus dokumentiert. Die Capability-basierte Variablenmaskierung ist implementiert und wurde in diesen Provisionierungsfällen praktisch verwendet. Ein kontrollierter Fehlerfall mit nicht erreichbarer Bridge und vorher/nachher Vergleich von HueInventory und HueCapabilities ist weiterhin offen. Siehe Projektstatus Abschnitte 63–66.

## 18.25.9 Definitions- und Bridge-Konfiguration

Die gemeinsamen Definitionen liegen schrittweise migriert in `libs/HW20_Definitions.php`. Es erfolgt keine historische 1:1-Übernahme des alten Symcon-Definitionsskripts. Nur Definitionen, die das aktuelle Framework tatsächlich benötigt, werden in die gemeinsame Bibliothek übernommen.

`HW20_Secrets` bleibt separat und enthält weiterhin die Bridge-Verbindungsdaten und API-Zugangsdaten. Die Funktion `HW20_InitializeHueBridgeDefinitions(): bool` baut die zentrale Konfiguration `HW20_HUE_BRIDGES` erst auf, nachdem die benötigten Konstanten aus `HW20_Secrets` geladen wurden. In `HW20_HueBridge/module.php` wird diese Funktion nach erfolgreichem Laden der Secrets aufgerufen. Die bestehende Absicherung gegen eine doppelte Definition bleibt erhalten.

Zum dokumentierten Stand enthält die Konfiguration die Bridges `SPA` und `PENTHAUS`. Weitere Bridges dürfen erst ergänzt werden, wenn ihre konkreten Verbindungsdaten und Zugangsdaten vorliegen.

Die aktuelle Definitionsdatei enthält unter anderem die Hue-Variablenmasken und `HW20_HUE_VARIABLE_DEFINITIONS`. Der RGB-Definitionsbaustein ist vorhanden. Ob eine Capability-Maske eine Variable tatsächlich anlegt, richtet sich nach der jeweiligen Maske und den zentralen Variablendefinitionen.

Die ursprüngliche Symcon-Definitionsdatei bleibt während der Migration eingebunden. Die Legacy-Kopie unter `HW20_HueBridge/docs/legacy/` ist ausschließlich Referenz. Der alte Include wird erst entfernt, wenn die benötigten Definitionen vollständig migriert und ihre Abhängigkeiten geprüft sind.

## 18.25.10 Abgrenzung zum Projektstatus und Testnachweis

Diese Gesamtdokumentation beschreibt die technische Architektur und den im Branch feature/dev-environment vorhandenen Funktionsumfang zum 23.12.2026. Sie ersetzt nicht die detaillierte Entwicklungshistorie und die einzelnen Testprotokolle.

Für Entscheidungen, konkrete Testdaten, Laufzeitnachweise und offene Arbeitsschritte ist HW20_HueBridge/docs/HW20_PROJEKTSTATUS.md maßgeblich. Der aktuelle Stand ist dort bis Abschnitt 66 fortgeschrieben. Besonders relevant sind:

- Abschnitt 63: zentrale Hue-Capabilities, Inventory-Aufbau und erste Symbox-Nachweise.
- Abschnitt 64: Capability-basierte Variablenmasken im ProvisioningManager.
- Abschnitt 65: externe Script-API und verifizierte Praxisbausteine.
- Abschnitt 66: Implementierung von Scene Apply mit execute.

Ein im Quellcode vorhandener Funktionsbaustein gilt nicht allein deshalb als auf der Symbox erfolgreich getestet. Implementierung, statische Analyse, automatisierte Tests, gezielte Laufzeittests und vollständiger End-to-End-Test werden getrennt bewertet.

## 18.25.11 Zentrale Capability-Verwaltung

Die statischen Fähigkeiten von Hue-Leuchten werden durch die eigenständige Klasse `HW20_HueCapabilityManager` beschrieben. Die Klasse ist in `HW20_HueBridge/module.php` eingebunden und besitzt aktuell `SCHEMA_VERSION = 1`.

Eine Capability beschreibt die grundsätzlich unterstützten Eigenschaften einer Light-Ressource. Sie ist ausdrücklich vom aktuellen Laufzeitzustand getrennt. Werte wie aktueller Ein/Aus-Zustand, Helligkeit, aktueller Mirek-Wert, `mirek_valid` und Farbmodus gehören nicht in den statischen Capability-Datensatz.

### Capability-Datensatz

`ExtractCapabilities(string $BridgeKey, string $ResourceID, array $Light): array` extrahiert aus einer Hue-Light-Ressource unter anderem:

| Feld | Bedeutung |
|---|---|
| `bridge_key` | Normalisierter Bridge-Key |
| `resource_id` | Vollständige Hue-Light-Resource-ID |
| `name` | Anzeigename der Leuchte |
| `on_off` | Unterstützung der Ein-/Aus-Steuerung |
| `dimming` | Vorhandensein der Dimming-Helligkeit |
| `min_dim_level` | Erkannte Mindesthelligkeit, sofern vorhanden |
| `xy_color` | Vorhandensein gültiger XY-Koordinaten |
| `gamut_type` | Hue-Gamut-Typ, sofern vorhanden |
| `gamut` | Validierte RGB-Eckpunkte des Gamuts, sofern vollständig und plausibel |
| `color_temperature` | Vorhandensein eines numerischen Mirek-Minimums und -Maximums |
| `mirek_minimum`, `mirek_maximum` | Individuelle Farbtemperaturgrenzen |
| `mirek_range_plausible` | Plausibilitätsprüfung des Mirek-Bereichs |
| `color_temperature_usable` | Kennzeichen für einen verwendbaren Mirek-Bereich |

Die Extraktion prüft außerdem, ob die angeforderte Resource-ID mit der ID der gelieferten Light-Ressource übereinstimmt. Ein unpassender Datensatz wird nicht stillschweigend übernommen.

### Persistenz in HueCapabilities

Das HueBridge-Modul registriert neben `HueInventory` eine Stringvariable `HueCapabilities` (Position 93). Sie enthält ein JSON-Dokument der Schema-Version 1. Die Struktur ist bridgebezogen:

```json
{
  "schema_version": 1,
  "generated_at": "<ISO-8601-Zeitstempel>",
  "bridges": {
    "PENTHAUS": {
      "generated_at": "<ISO-8601-Zeitstempel>",
      "light_count": 40,
      "lights": {
        "<vollständige Hue-Light-Resource-ID>": {
          "bridge_key": "PENTHAUS",
          "resource_id": "<vollständige Hue-Light-Resource-ID>"
        }
      }
    }
  }
}
```

Das Beispiel zeigt die Struktur; die tatsächlichen Capability-Datensätze enthalten die oben beschriebenen Felder. `HueCapabilities` ist eine IP-Symcon-Stringvariable und keine separate JSON-Datei im Dateisystem. Die bisherige Legacy-JSON-Datei wird durch diese Implementierung nicht verändert.

### Aufbau und Wiederverwendung

`BuildBridgeCapabilities()` ermittelt die Light-Resource-IDs aus den Device-Services des normalisierten Inventory (`rtype = light`). Bereits vorhandene Datensätze derselben vollständigen Resource-ID werden unverändert übernommen. Nur bislang unbekannte Light-IDs werden über den vom Modul bereitgestellten Callback einzeln live von der Hue-Bridge gelesen und anschließend durch `ExtractCapabilities()` normalisiert.

Nicht mehr im aktuellen Inventory enthaltene Light-IDs werden beim Neuaufbau des jeweiligen Bridge-Datensatzes nicht weitergeführt. Ein fehlgeschlagener oder unvollständiger Abruf einer neu benötigten Light-Ressource führt zum Abbruch des Capability-Aufbaus; ein unvollständiger neuer Capability-Bestand wird nicht als erfolgreich zurückgegeben.

Beim gezielten Update einer Bridge bleiben die Capability-Datensätze anderer Bridges erhalten. Bei einem vollständigen Update werden die Datensätze der konfigurierten Bridges neu zusammengesetzt.

### Speicherreihenfolge und Fehlerverhalten

Die Aktualisierung erzeugt zunächst das neue normalisierte Inventory im Arbeitsspeicher und baut anschließend den zugehörigen Capability-Bestand auf. Erst nach erfolgreicher Ermittlung werden die JSON-Daten geschrieben. Das Capability-JSON wird vor dem Inventory gespeichert. Schlägt das anschließende Schreiben des Inventory fehl, versucht das Modul, den vorherigen Capability-Inhalt wiederherzustellen. Ein fehlgeschlagener Rollback wird als Warnung protokolliert.

Ein Fehler bei der Inventory-Abfrage, Normalisierung oder Capability-Ermittlung führt vor dem Speichern zu `ok = false` und `saved = false`. Die konkreten Rückgabefelder und Testfälle sind im Projektstatus dokumentiert.

## 18.25.12 Capability-Prüfung in der sicheren Steuerung

Die Capability-Logik ist in zwei Aufgaben getrennt:

1. Der Bestand in HueCapabilities beschreibt die statischen Fähigkeiten der Light-Ressourcen und dient insbesondere dem Inventory- und Provisionierungsablauf.
2. Der HW20_HueControlManager führt vor einem Hue-Schreibzugriff weiterhin unmittelbare Live-Prüfungen durch. Gespeicherte statische Capability-Daten ersetzen diese Live-Sicherheitsprüfung nicht.

Der zentrale HW20_HueCapabilityManager stellt mit GetCommonFeatures() die gemeinsame Auswertung mehrerer Capability-Datensätze bereit. Für eine Gruppe oder Zone gilt eine Bedienfunktion nur dann als gemeinsam verfügbar, wenn jeder relevante Light-Teilnehmer diese Funktion unterstützt.

Die Grenzwertlogik berücksichtigt insbesondere:

- Helligkeit: Als gemeinsame Untergrenze gilt die höchste Mindesthelligkeit der Teilnehmer.
- Farbtemperatur: Verwendet wird die Schnittmenge der individuellen Mirek-Bereiche, also das größte Minimum und das kleinste Maximum.
- Fehlt eine notwendige Capability oder existiert keine gültige gemeinsame Schnittmenge, wird die betreffende Funktion nicht freigegeben bzw. die sichere Steuerung abgebrochen.
- Tatsächliche Begrenzungen werden im Ergebnis als Anpassungen ausgewiesen.

Die Variablenmasken des ProvisioningManagers sind inzwischen ebenfalls auf das zentrale Capability-Modell umgestellt. GetDeviceMask() und GetZoneMask() verwenden GetCommonFeatures(); die frühere Property-Prüfung ist nicht mehr der maßgebliche Weg. Bei Zonen werden die Fähigkeiten aus den zugehörigen Light-Ressourcen aggregiert. Die Zonenfähigkeit wird nicht aus dem grouped_light-Objekt abgeleitet.

Die Capability-basierte Variablenauswahl und die Live-Sicherheitsprüfung bleiben bewusst getrennt: Die erste bestimmt, welche Bedienvariablen provisioniert werden; die zweite prüft die konkrete Steueraktion unmittelbar vor dem Schreiben.

## 18.25.13 Verifikation und nachgewiesene Grenzen

Der aktuelle Projektstatus ist in HW20_PROJEKTSTATUS.md, Abschnitte 63–66, chronologisch dokumentiert. Die folgenden Punkte fassen den für die technische Dokumentation relevanten Stand zusammen.

### Capability-Aufbau und Inventory

- Für PENTHAUS wurden 41 Devices, 8 Rooms und 20 Zones im Inventory ausgewiesen.
- Der gespeicherte Capability-Bestand enthielt 40 Light-Datensätze. Die Differenz ist plausibel, da nicht jedes Hue-Device einen Light-Service besitzt.
- Die Implementierung übernimmt bereits vorhandene Capability-Datensätze anhand der vollständigen Light-Resource-ID. Nur neue Light-IDs werden einzeln über HueRequest() abgefragt.
- Ein kontrollierter Fehlerfall einer nicht erreichbaren Bridge mit Vergleich der vorherigen und nachherigen Inhalte von HueInventory und HueCapabilities ist noch nicht dokumentiert und bleibt offen.

### Provisionierung und Bedienung

- Die Capability-basierte Provisionierung eines einzelnen Geräts (WZI-Film) und einer Zone (Z-WziDeckeQLights) wurde auf der Symbox erfolgreich durchgeführt.
- Die gemeinsame Capability-Auswertung für Einzelgeräte und Zonen ist in GetDeviceMask() und GetZoneMask() integriert.
- Die zentrale Variablen-Custom-Action HW20_globalHueActionScript wurde an provisionierten Bedienvariablen getestet. Einzellicht-Steuerung über die Safe-Logik wurde für Ein/Aus, Helligkeit, Mirek und XY/RGB praktisch geprüft.
- Der vollständige praktische Teach-/Apply-End-to-End-Lauf mit einer realen Kombination aus Hue- und KNX-Teilnehmern steht noch aus.

### Lokale Qualitätsprüfungen

Die vor der Apply-Execute-Erweiterung dokumentierten Syntax-, PHPStan- und PHPUnit-Prüfungen waren erfolgreich. Für die in Projektstatus Abschnitt 66 dokumentierte Apply-Execute-Implementierung waren die anschließenden lokalen Syntaxprüfungen, PHPStan und PHPUnit zum dortigen Dokumentationsstand noch als ausstehend markiert. Frühere erfolgreiche Prüfungen sind kein Nachweis für eine nachfolgende Codeänderung.

### Einordnung

Implementierung, lokale Qualitätsprüfung, Symbox-Provisionierung, gezielter Funktionslauf und vollständiger End-to-End-Test sind unterschiedliche Nachweisstufen. Ein vorhandener Codepfad oder ein erfolgreicher Teiltest belegt nicht automatisch den vollständigen Szenenlebenszyklus.

---

# Teil II – Moduldokumentation HW20_HueBridge

**Stand:** 10.12.2026\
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

# Ergänzung – Herstellerneutrale Gruppenverwaltung in der gemeinsamen Bibliothek

**Aktualisiert am:** 10.12.2026

Die Gruppenverwaltung ist herstellerneutral und liegt als gemeinsame Klasse
unter `libs/HW20_GroupManager.php`. Die gemeinsamen Definitionen liegen
in `libs/HW20_Definitions.php`. Sowohl `HW20_Core` als auch
`HW20_HueBridge` binden die Klasse aus `libs/` ein.

Im aktuellen `HW20_HueBridge/module.php` stehen die Includes im
Modul-Header:

```php
require_once __DIR__ . '/HW20_TeachManager.php';
require_once __DIR__ . '/../libs/HW20_GroupManager.php';
```

Der `HW20_TeachManager` liegt unter
`HW20_HueBridge/HW20_TeachManager.php` und verwendet den GroupManager
zum Lesen der allgemeinen HW20-Gruppendaten. Hue-spezifische Zustände und
Bridge-Informationen bleiben davon getrennt.

Die Verlagerung der Includes aus `LoadSecrets()` in den Modul-Header ist
im GitHub-Quellcode bestätigt (Commit
`e7ba9051f4f5969edfb7686330b67db0a275870d`). Sie ändert weder die
SSE-Ereignisverarbeitung noch implementiert sie den vollständigen
Teach-Ablauf.

**Testabgrenzung:** Die Include-Zeilen sind im Quellcode vorhanden.
Ein Symbox-Laufzeittest des TeachManagers nach dieser Änderung ist noch
nicht dokumentiert. Die Gruppenverwaltung selbst wurde zuvor lesend im
Symcon- und HueBridge-Modulkontext getestet.

---

# Ergänzung – TeachManager und Modul-Includes

**Aktualisiert am:** 10.12.2026  
**GitHub-Commit:** `e7ba9051f4f5969edfb7686330b67db0a275870d`

## 1. Einbindung der Klassen

Im aktuellen `HW20_HueBridge/module.php` werden im Modul-Header
`HW20_HueDeviceManager.php`, `HW20_HueEventProcessor.php`,
`HW20_HueApi.php`, `HW20_TeachManager.php` und
`../libs/HW20_GroupManager.php` eingebunden. Die Klassen-Includes sind
damit nicht mehr an `LoadSecrets()` gekoppelt.

## 2. Aktueller Stand von TeachManager

`HW20_TeachManager.php` enthält den ersten Baustein
`TeachGroups(array $GroupIDs): array`. Dieser weist eine leere
Gruppenliste zurück, verlangt positive Integer-IDs ohne Duplikate, liest
die Gruppen über `HW20_GroupManager::GetGroupData()` und erstellt eine
nach Symcon-Objekt-ID eindeutige Teilnehmerliste. Bei mehrfach
vorkommenden Teilnehmern werden die `group_ids` gesammelt;
widersprüchliche Mitgliedertypen führen zu einem Fehler. Bei Fehlern
werden keine Teilergebnisse als erfolgreich zurückgegeben.

Die Methode führt noch keine Hue-API-Abfragen aus und ändert keine
Szenendaten.

## 3. Teststatus und nächste Schritte

Die Include-Verlagerung ist im GitHub-Quellcode bestätigt. Ein lokaler
Syntaxcheck und ein Symbox-Laufzeittest von `TeachGroups()` nach der
Einbindung sind noch nicht als erledigt dokumentiert.

1. Lokalen PHP-Syntaxcheck ausführen.
2. `TeachGroups()` im laufenden HueBridge-Modul rein lesend testen.
3. Eingabe- und Fehlerfälle prüfen.
4. Legacy-Funktionen und Schnittstellen zwischen den Managern abgleichen.
5. Erst danach Hue-Zustände lesen und Szenendaten-/Backup-Strategie
   implementieren.

Die Include-Verlagerung ändert den SSE-Ereignisweg nicht.


---

# Ergänzung – TeachManager: Live-Zustandsabfrage und Symbox-Test

**Aktualisiert am:** 10.12.2026  
**Zugehöriger Projektstatus:** `HW20_PROJEKTSTATUS.md`, Abschnitt 14

Diese Ergänzung dokumentiert den inzwischen erreichten Stand nach den
zuvor beschriebenen ersten TeachManager-Bausteinen. Ältere Abschnitte
dieser Dokumentation halten den damaligen Zwischenstand fest; soweit
sie einen noch ausstehenden TeachGroups- oder TeachManager-Test nennen,
werden sie durch die nachfolgenden tatsächlichen Testergebnisse
aktualisiert.

## 1. Aktueller Funktionsumfang

`HW20_TeachManager.php` enthält inzwischen diese drei aufeinander
aufbauenden Schritte:

1. `TeachGroups(array $GroupIDs)`: HW20-Funktionsgruppen lesen und
   Teilnehmer nach Symcon-Objekt-ID eindeutig zusammenführen.
2. `PrepareTeachParticipants(array $GroupIDs)`: Teilnehmer anhand ihrer
   Symcon-Objekte und der vorhandenen HueData technisch aufbereiten.
3. `ReadTeachStates(array $GroupIDs)`: Live-Zustände der unterstützten
   Hue-Teilnehmer per GET von der Hue Bridge lesen.

Die allgemeine Gruppenverwaltung bleibt in
`libs/HW20_GroupManager.php` herstellerneutral. Bridge-Zuordnungen,
Hue-Ressourcen und Referenzlampen werden aus der Hue-spezifischen
`HueData` des jeweiligen Hue-Objekts bezogen. Die HW20-Funktionsgruppe
wird nicht mit einer Hue-Bridge-Gruppe oder Hue-Zone gleichgesetzt.

## 2. Zustandsquellen

### Einzelne Hue-Leuchte

Für eine einzelne Leuchte werden die unterstützten Werte aus ihrer
eigenen Hue-Ressource `light/{rid}` gelesen:

- Ein/Aus
- Helligkeit
- XY-Farbe, sofern vorhanden
- Farbtemperatur (Mirek), sofern numerisch vorhanden

Ein nicht vorhandener Mirek-Wert wird nicht als gültiger Farbtemperaturwert
in den Zustand übernommen.

### Hue-Zone

Für eine Hue-Zone gilt verbindlich folgende Aufteilung:

| Zustandswert | Datenquelle |
|---|---|
| Ein/Aus | `grouped_light` der Zone |
| Helligkeit | `grouped_light` der Zone |
| XY-Farbe | Referenzleuchte der Zone |
| Farbtemperatur (Mirek) | Referenzleuchte der Zone |

Die Referenzleuchte darf bei einer Zone ausdrücklich nicht die Werte
Ein/Aus oder Helligkeit liefern. Die Zonenhelligkeit wird auf den
gültigen Bereich von 0 bis 100 geprüft.

### Hue-Raum

Räume werden derzeit über ihre `grouped_light`-Ressource adressiert.
Ausgelesen werden vorerst Ein/Aus und Helligkeit. Eine belastbare
Farbquelle für Räume ist noch nicht ergänzt und muss gesondert festgelegt
werden.

### Noch zurückgestellte Teilnehmer

`HUE_SENSOR` und `KNX_SWITCH` werden noch nicht in Hue-Lichtzustände
umgewandelt. Sie bleiben typisiert unter `deferred_participants`, bis
ihre jeweilige Rolle in der HW20-Szenenstruktur umgesetzt ist.

## 3. Modulinitialisierung und Fehlerkorrekturen

Die API-Instanz wird im normalen Modul-Lebenszyklus initialisiert.
Da sie im Kontext eines `RequestAction()`-Aufrufs dennoch fehlen kann,
stellt `EnsureHueApi()` eine bedarfsgesteuerte Initialisierung sicher.
Diese wird von den Routen `prepare_teach_participants`,
`read_teach_states` und `resources` verwendet.

Während des Tests wurde außerdem ein Fehler in der Extraktion einzelner
Leuchten korrigiert: `ReadResource()` liefert die eigentliche Hue-Ressource
als Element `resource`. `ExtractLightState()` muss dieses Element und
nicht den umgebenden Ergebnis-Wrapper erhalten.

## 4. Erfolgreicher Symbox-Test einer einzelnen Leuchte

Getestet wurde die HW20-Funktionsgruppe:

- Gruppen-ID: `58879`
- Gruppenname: `HW20_Testgruppe2`
- Teilnehmer `33841`: `KNX_SWITCH`, noch zurückgestellt
- Teilnehmer `35301`: `HUE_LIGHT`, Name `wzi-film`
- Bridge-Key: `PENTHAUS`

Die direkte GET-Abfrage der Leuchtenressource
`light/6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37` lieferte HTTP 200.
Die für den Test relevanten Werte waren:

```json
{
  "on": false,
  "brightness": 31.62,
  "color": {
    "xy": {
      "x": 0.4608,
      "y": 0.4139
    }
  }
}
```

Die Bridge lieferte für `color_temperature.mirek` den Wert `null`.
Deshalb enthält die Teach-Rückgabe in diesem Test kein
`color_temperature`-Feld.

Der anschließende Aufruf

```json
{
  "read_teach_states": [58879]
}
```

lieferte erfolgreich `ok: true`, den oben aufgeführten Zustand für
Teilnehmer `35301` und `state_errors: []`. Teilnehmer `33841`
wurde erwartungsgemäß als zurückgestellt gemeldet. Die Gesamtrückgabe
enthielt daher `partial: true`; dies ist wegen des noch nicht
implementierten KNX-Teilnehmers erwartetes Verhalten.

**Testergebnis:** Die Live-Zustandsabfrage einer einzelnen Hue-Leuchte
ist auf der Symbox erfolgreich nachgewiesen.

## 5. Grenzen des Testergebnisses

Der erfolgreiche Test deckt eine einzelne Hue-Leuchte ab. Er bestätigt
noch nicht:

- die Live-Zustandsabfrage einer Hue-Zone einschließlich der getrennten
  Quellen für Gruppenzustand und Referenzfarbe;
- die Zustands- und Farbquellen eines Hue-Raums;
- einen numerischen Mirek-Wert;
- die Übernahme von Sensoren und KNX-Teilnehmern in Szenendaten;
- den vollständigen Teach-Ablauf oder das Schreiben einer Szene.

Es wurden bei den beschriebenen Tests keine Szenendaten geschrieben
oder verändert. Ein lokaler PHP-Syntaxcheck wurde in dieser Sitzung
nicht durchgeführt.

## 6. Nächste Schritte

1. Eine HW20-Funktionsgruppe mit einer Hue-Zone als Teilnehmer testen.
2. In der Rückgabe prüfen, dass Ein/Aus und Helligkeit aus dem
   `grouped_light` der Zone stammen und XY/Mirek ausschließlich aus
   der Referenzleuchte.
3. Die Raum-Farbquelle anhand der vorhandenen Legacy-Implementierung
   untersuchen und festlegen.
4. Die bisherige Legacy-Szenenlogik und das aktuelle Szenen-Zielschema
   abgleichen.
5. Vor jeglicher Änderung am Szenen-JSON das vereinbarte Backup
   erstellen und prüfen.

**Wiedereinstieg:** Der nächste konkrete Test ist die Live-Abfrage einer
Hue-Zone. Bis dahin bleibt die Szenen-JSON unverändert.
---

# Ergänzung – APIRequest-Befehlsreferenz

**Aktualisiert am:** 11.12.2026  
**Quelle:** HW20_HueBridge/module.php, Methode RequestAction();  
HW20_HueBridge/HW20_HueApi.php, Methode HueRequest().

Diese Referenz beschreibt die JSON-Aufträge, die über die String-Statusvariable
APIRequest der Instanz HW20_HueBridge eingegeben werden können.
Die Antwort wird als formatiertes JSON in der Statusvariable APIResponse
abgelegt.

## 1. Aufrufweg

1. Den JSON-Auftrag als Text in APIRequest schreiben.
2. EnableAction('APIRequest') sorgt dafür, dass die Änderung über
   RequestAction() verarbeitet wird.
3. RequestAction() dekodiert das JSON und wählt anhand der enthaltenen
   Schlüssel den passenden Ausführungszweig.
4. Das Ergebnis wird JSON-formatiert in APIResponse geschrieben.

Pro Auftrag sollte genau eine der nachfolgend beschriebenen Aktionen
verwendet werden. Enthält ein JSON mehrere Aktionsschlüssel, greift der
erste passende Zweig in der Reihenfolge des Quellcodes:
teach_groups, prepare_teach_participants, read_teach_states, resources,
andernfalls Einzelabfrage.

## 2. HW20-Gruppen und Teach-Test

Alle drei Teach-Aufträge erwarten ein Array von positiven Symcon-Gruppen-IDs.
Die Gruppen-ID ist die Objekt-ID der HW20-Funktionsgruppe in IP-Symcon.

### 2.1 Gruppen und Teilnehmer lesen – teach_groups

    {
      "teach_groups": [58879]
    }

Ruft HW20_TeachManager::TeachGroups() auf. Die Methode liest die
ausgewählten HW20-Gruppen über den GroupManager und führt deren Teilnehmer
zu einer nach Symcon-Objekt-ID eindeutigen Liste zusammen.

Die Aktion liest HW20-Gruppendaten. Sie führt keine Hue-API-Abfrage aus
und verändert keine Szenendaten.

### 2.2 Teach-Teilnehmer vorbereiten – prepare_teach_participants

    {
      "prepare_teach_participants": [58879]
    }

Ruft HW20_TeachManager::PrepareTeachParticipants() auf. Die Methode
ergänzt die Gruppen-/Teilnehmerdaten um die technischen Hue-Zuordnungen
aus den Symcon-Objekten und deren HueData, beispielsweise Bridge-Key,
Ressourcentyp und Resource-ID.

Diese Aktion dient der Vorbereitung. Sie liest keine Live-Zustände von der
Hue Bridge und schreibt keine Szenendaten.

### 2.3 Live-Zustände lesen – read_teach_states

    {
      "read_teach_states": [58879]
    }

Ruft HW20_TeachManager::ReadTeachStates() auf. Die Methode bereitet
zunächst die Teilnehmer auf und liest anschließend die unterstützten
Hue-Zustände per GET von der jeweiligen Bridge.

Aktuelle Zustandsquellen:

- Einzelne Leuchte: Ein/Aus, Helligkeit, XY-Farbe und – sofern vorhanden –
  Farbtemperatur aus der eigenen light-Ressource.
- Zone: Ein/Aus und Helligkeit aus grouped_light der Zone; XY-Farbe
  und Farbtemperatur aus der hinterlegten Referenzleuchte.
- Raum: derzeit Ein/Aus und Helligkeit aus seiner grouped_light-Ressource.
- KNX_SWITCH und HUE_SENSOR: bleiben bis zur Umsetzung ihrer jeweiligen
  Szenenrolle zurückgestellt.

Die Aktion ist lesend. Sie schreibt keine Szenendaten.

## 3. Mehrere Hue-Ressourcen lesen – resources

    {
      "bridge": "PENTHAUS",
      "resources": [
        "light/6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37"
      ]
    }

Führt eine Sammelabfrage mehrerer Hue-Ressourcen über einen einzigen
Modulauftrag aus.

Parameter:

| Feld | Bedeutung |
|---|---|
| bridge | Bridge-Key der zu verwendenden Hue Bridge |
| resources | Array von Hue-Resource-Pfaden, z. B. light/{rid} |
| method | Optional; muss GET sein. Ohne Angabe wird GET verwendet. |

Sammelabfragen unterstützen ausschließlich GET. Ein anderer Wert für
method wird mit einem Fehler zurückgewiesen.

Beispiel mit mehreren Ressourcen:

    {
      "bridge": "PENTHAUS",
      "resources": [
        "light/6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37",
        "grouped_light/RESOURCE-ID"
      ]
    }

Die Resource-Pfade werden relativ zu /clip/v2/resource/ angegeben.
Die Platzhalter-ID im zweiten Eintrag ist vor einem tatsächlichen Aufruf
durch eine gültige Resource-ID der gewählten Bridge zu ersetzen.

## 4. Einzelne Hue-API-Anfrage

Wenn keiner der speziellen Schlüssel teach_groups,
prepare_teach_participants, read_teach_states oder resources vorhanden ist,
behandelt RequestAction() den Auftrag als einzelne Hue-API-Anfrage.

### 4.1 GET-Beispiel – alle Lampen lesen

    {
      "bridge": "PENTHAUS",
      "method": "GET",
      "resource": "light"
    }

### 4.2 GET-Beispiel – eine Lampe lesen

    {
      "bridge": "PENTHAUS",
      "method": "GET",
      "resource": "light/6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37"
    }

### 4.3 PUT-Beispiel – Lampe ausschalten

    {
      "bridge": "PENTHAUS",
      "method": "PUT",
      "resource": "light/RESOURCE-ID",
      "payload": {
        "on": {
          "on": false
        }
      }
    }

Die Resource-ID ist vor dem Aufruf durch die tatsächliche Lampen-ID
zu ersetzen. Dieser Auftrag verändert den Zustand der Lampe.

### 4.4 Parameter der Einzelabfrage

| Feld | Bedeutung |
|---|---|
| bridge | Erforderlicher Bridge-Key |
| method | HTTP-Methode; unterstützt werden GET, PUT, POST und DELETE. Standard ist GET. |
| resource | Hue-Resource-Pfad, z. B. light oder light/{rid} |
| payload | Optionales JSON-Objekt als Array; wird bei PUT/POST als JSON übertragen |

Der Resource-Pfad wird relativ zu /clip/v2/resource/ angegeben.
Die zentrale HueApi prüft Bridge-Key, HTTP-Methode und Resource-Pfad.
Ein Payload muss ein JSON-Objekt sein, das nach dem Dekodieren als PHP-Array
vorliegt; null ist zulässig.

## 5. Antwort und Fehler

Das Ergebnis des jeweiligen Auftrags wird mit
JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE formatiert und in
APIResponse gespeichert.

Bei einer normalen Hue-Einzelabfrage enthält das Ergebnis unter anderem:

- ok: Erfolgsstatus
- http_code: HTTP-Statuscode
- data: dekodierte Hue-Antwortdaten
- errors: von der Hue API gemeldete Fehler
- error: übergeordnete Fehlermeldung
- raw: rohe Antwort zur Diagnose

Die genaue Ergebnisstruktur der drei Teach-Aktionen und der Sammelabfrage
ist jeweils fachlich spezifisch. Maßgeblich ist die tatsächliche JSON-
Antwort in APIResponse.

## 6. Abgrenzung: TestHueEnvironment

TestHueEnvironment ist kein JSON-Befehl für APIRequest.
Es handelt sich um einen eigenen Action-Ident, der in RequestAction()
separat behandelt wird und den Umgebungs-/Konfigurationstest startet.

## 7. Implementierungs- und Teststatus

Die oben aufgeführten Befehle und ihre Verzweigungen sind im aktuellen
Quellcode von module.php vorhanden. Die unterstützten HTTP-Methoden
GET, PUT, POST und DELETE sind in HW20_HueApi::HueRequest() implementiert;
die Sammelabfrage ist im Modul ausdrücklich auf GET begrenzt.

Dokumentierte praktische Tests aus dem bisherigen Projektverlauf:

- Einzelabfrage GET auf light für Bridge PENTHAUS: erfolgreich.
- teach_groups mit Gruppen-ID 58879: Gruppen- und Teilnehmerauflösung
  wurde getestet.
- read_teach_states mit Gruppen-ID 58879: erfolgreiche Live-Abfrage
  einer einzelnen Hue-Leuchte wurde auf der Symbox bestätigt.
- Ein erfolgreicher Zonentest, ein vollständiger Teach-Ablauf und
  Schreib-/Löschtests über die Einzelabfrage sind mit diesen Angaben
  noch nicht nachgewiesen.

Die Referenz beschreibt den implementierten Stand und nimmt keine
zusätzlichen Befehle oder Funktionen vorweg.



---

# Ergänzung – TeachHueScene: erfolgreicher Hue-Zonen- und Szenenaufbau-Test

**Testdatum:** 11.12.2026  
**Zugehöriger Projektstatus:** `HW20_PROJEKTSTATUS.md`, Abschnitt 20

## 1. Testaufbau

Der APIRequest-Zweig `teach_hue_scene` wurde mit der HW20-Testgruppe

- Gruppen-ID: `58879`
- Gruppenname: `HW20_Testgruppe2`

aufgerufen. Die Gruppe enthielt als Hue-Teilnehmer die Zone:

- Symcon-Objekt-ID: `20904`
- Name: `Z-WziDeckeQLights`
- Bridge-Key: `PENTHAUS`
- Hue-Ressourcentyp: `zone`
- Resource-ID / `uniqueid`: `d48835aa-435e-495e-af5c-aa482549c895`
- `uniqueRefId`: `3fab7114-5cf4-4748-9ae9-7bfe6d15a35e`

## 2. Ergebnis der Teach-Rückgabe

Der Teach-Aufruf erzeugte für Slot 1 (`WohnzimmerEin`) einen Teilnehmerdatensatz mit:

| Feld | Rückgabewert |
|---|---|
| `id_Symcon` | `20904` |
| `resource_type` | `zone` |
| `status` | `1` |
| `brightness` | `25` |
| `color_mode` | `xy` |
| `xy.x` | `0.4278` |
| `xy.y` | `0.4011` |
| `color` | `10191957` |
| `colortemp` | `0` |

Die Rückgabe enthielt außerdem die Gruppenmetadaten:

```json
"hw20_groups": [
    {
        "group_id": 58879,
        "group_name": "HW20_Testgruppe2"
    }
]
```

Der Zeitstempel der getesteten Rückgabe war `2026-12-11 10:47:16`.

## 3. Bewertung

- Die Hue-Zone wurde als Teilnehmer erkannt und mit ihrem Namen übernommen.
- Die Zonen-Zustandswerte wurden in den Szenen-Teilnehmerdatensatz übernommen.
- Die ausgewählte HW20-Gruppe wurde im SzenenSlot unter `hw20_groups` dokumentiert.
- Der Test bestätigt damit den Teach-Aufbau für eine Hue-Zone über den APIRequest-Weg.

## 4. JSON-Ausgabe in VS Code

Die zurückgegebene Szenen-JSON ließ sich nach erneutem Laden der Originalausgabe und erneutem Einfügen in `lastOutputScene.json` fehlerfrei darstellen. VS Code meldete anschließend keine JSON-Probleme. Eine stark eingeklappte Darstellung wie `{ ... 31 lines ... }` ist lediglich die Code-Faltung und kein JSON-Fehler.

## 5. Abgrenzung

Der Test bestätigt die erzeugte JSON-Rückgabe. Er bestätigt **keine dauerhafte Speicherung** in einer produktiven Szenendatei: Der aktuelle Test-API-Zweig verarbeitet die übergebenen Daten als Arbeitskopie und gibt das Ergebnis zurück. Es wurden durch diesen Test keine Original-Szenendaten persistiert.

Ebenfalls noch nicht durch diesen Test bestätigt sind:
- die Neuanlage einer Szene aus einer leeren JSON-Liste `[]`;
- die vollständige Initialisierung aller optionalen bzw. legacy-seitigen Szenenfelder bei einer solchen Neuanlage;
- die produktive Speicher- und Backup-Routine;
- Hue-Raum-Farbquellen sowie Sensor- und KNX-Teilnehmer.

**Ergebnis:** Hue-Zonen-Teach über die ausgewählte HW20-Gruppe ist im rückgabebasierten Symbox-Test erfolgreich. Persistenz und vollständige Szenen-Neuanlage bleiben getrennte Folgeschritte.


---

# Ergänzung – Teach-Szenenaufbau und Vorbereitung des Scene-Playbacks

**Stand:** 11.12.2026  
**Zugehöriger Projektstatus:** `HW20_PROJEKTSTATUS.md`, Abschnitte 20 und 21

## 1. Teach-Szenenaufbau – bestätigter Testausschnitt

Der rückgabebasierte APIRequest-Test `teach_hue_scene` wurde mit der
HW20-Gruppe `58879` (`HW20_Testgruppe2`) und der Hue-Zone
`20904` (`Z-WziDeckeQLights`) durchgeführt.

Der zuletzt vorliegende Szenenausschnitt enthält neben dem Hue-Teilnehmer
auch ein OtherObject:

| Feld | Wert |
|---|---|
| Szenenslot | 1 |
| Szenenname | `WohnzimmerEin` |
| Hue-Zone | `Z-WziDeckeQLights`, Symcon-ID 20904 |
| HW20-Gruppe | `HW20_Testgruppe2`, ID 58879 |
| OtherObject | `Wert`, Variablen-ID 16972 |
| OtherObject-Status | Boolean `true` |

Die Hue-Zonenwerte entsprechen dem zuvor dokumentierten erfolgreichen
Zonen-Teach-Test. Der OtherObject-Eintrag verwendet die direkte Symcon-
Variablen-ID. Für die spätere Ausführung ist der native Variablentyp
maßgeblich; Boolean-, Integer- und Float-Werte dürfen nicht pauschal
ineinander umgewandelt werden.

## 2. Legacy-Playback – übernommene fachliche Erkenntnisse

Die Legacy-Datei
`HW20_HueBridge/docs/legacy/scenenScriptsActuell.php` wurde als
Verhaltensreferenz betrachtet. Sie wird nicht als Codevorlage für eine
Übernahme der alten Modulstruktur verwendet.

Für den aktuellen Playback-Umfang sind folgende Eigenschaften relevant:

- Transition-Werte werden vor den eigentlichen Zielwerten gesetzt.
- Anschließend werden Ein/Aus und – sofern eingeschaltet – die weiteren
  Hue-Zielwerte verarbeitet.
- Bei Status AUS werden Helligkeit und Farbe für diesen Teilnehmer
  übersprungen.
- OtherObjects werden über ihre direkte Symcon-Variablen-ID mit
  `RequestAction()` angesprochen.
- Das Legacy-Skript schrieb zusätzlich zuletzt gesetzte Werte und
  Szenenmetadaten in ein separates Hue-Objekt-JSON. Diese Datenstruktur
  gehörte zum damals verwendeten Hue-Modul und ist nicht mit der aktuellen
  HW20-HueData-Struktur gleichzusetzen.

Musik und `notTeachable` sind ausdrücklich nicht Teil des derzeitigen
Playback-Umfangs.

## 3. HW20-SSE als Zustandsrückmeldung

Der aktuelle Quellcode enthält bereits einen vollständigen Pfad zur
Übernahme eingehender Hue-Zustandsereignisse:

1. `HW20_HueBridge::ReceiveData()` empfängt die SSE-Nachrichten.
2. `HW20_HueEventProcessor` normalisiert die Hue-Ressourcenereignisse.
3. Einzellicht-Ereignisse werden an
   `HW20_HueDeviceManager::ApplyDeviceState()` übergeben.
4. Raum-/Zonen-Gruppenereignisse werden an
   `HW20_HueDeviceManager::ApplyGroupState()` übergeben.
5. Die DeviceManager-Methoden aktualisieren die jeweilige HueData-JSON
   sowie vorhandene native Symcon-Variablen und Aktualisierungsmetadaten.

Die beiden Apply-Methoden führen selbst keinen Hue-HTTP-Aufruf aus.
Sie übernehmen bereits gelieferte Zustandsdaten und arbeiten partiell:
Nicht im Ereignis enthaltene Zustandsfelder bleiben erhalten.

### Architekturregel für Playback

Playback sendet Sollwerte an die Hue Bridge. Die Rückmeldung des
tatsächlichen Zustands erfolgt weiterhin über SSE und den vorhandenen
DeviceManager-Pfad.

Playback soll deshalb nicht parallel die HueData mit den bloßen
Szenen-Sollwerten überschreiben. Soll- und Ist-Zustand bleiben getrennt.
SSE ist ereignisgesteuert und stellt keine synchrone Bestätigung jedes
einzelnen Playback-Befehls dar.

## 4. Vorhandene Funktionen und Abgrenzung

| Komponente / Methode | Aktuelle Aufgabe | Playback-Verwendung |
|---|---|---|
| `HW20_HueApi::HueRequest()` | Allgemeiner Hue-HTTP-Transport (GET, PUT, POST, DELETE) | Vorhandene Transportbasis für Hue-Schreibbefehle |
| `HW20_HueDeviceManager::ApplyDeviceState()` | Übernahme eines normalisierten Einzellichtzustands | SSE-Rückmeldung; nicht als zweiter Schreibpfad verwenden |
| `HW20_HueDeviceManager::ApplyGroupState()` | Übernahme eines normalisierten Gruppen-/Zonenzustands | SSE-Rückmeldung; nicht als zweiter Schreibpfad verwenden |
| `HW20_TeachManager::ReadTeachStates()` | Frisches Auslesen der Zustände für Teach | Keine Playback-Funktion |
| `HW20_HueBridge::ReceiveData()` | SSE-Empfang und Weiterleitung | Rückmeldung nach Hue-Befehlen |

In den geprüften Dateien wurde keine fertige szenenspezifische
Playback-Funktion gefunden. Ein eigener Playback-Ablauf ist daher noch
zu konzipieren. Vorhandene Transport- und Zustandsfunktionen sollen
wiederverwendet werden; sie dürfen nicht ohne Prüfung dupliziert werden.

## 5. Vereinbarter nächster Entwicklungsschritt

Die Entwicklung erfolgt bewusst in kleinen, einzeln abgestimmten Schritten.
Der erste Schritt ist ausschließlich:

1. Szenendaten einlesen.
2. Gewünschten Szenenslot eindeutig finden.
3. Eingelesene Datenstruktur und erforderliche Felder prüfen.

Erst danach werden die Ausführungsphasen und Hue-Payloads festgelegt.
Anschließend folgen die Hue-Befehle in der Reihenfolge Transition vor
Zielwerten und die generische Ausführung der OtherObjects.

Bis zu einer gesonderten Entscheidung bleiben Musik und
`notTeachable` ausgeklammert.

## 6. Implementierungs- und Testgrenze

Zum Stand dieser Ergänzung gilt:

- Der Teach-Aufbau für eine Hue-Zone wurde im rückgabebasierten
  Symbox-Test bestätigt.
- Ein Szenenausschnitt mit einem OtherObject wurde vom Nutzer
  bereitgestellt.
- Die aktuelle SSE-/DeviceManager-Zustandsübernahme wurde im Quellcode
  geprüft.
- Ein PlaybackManager ist noch nicht angelegt.
- Szenenladen, Slot-Suche und Szenenausführung sind noch nicht
  implementiert.
- Es wurde noch kein Playback-Befehl aus einer Szenen-JSON gesendet.
- Ein Playback-Symbox-Test liegt nicht vor.


---

# Ergänzung – Teach-Persistenz als Meilenstein (11.12.2026)

Die Teach-Schnittstelle arbeitet inzwischen mit einer vorhandenen Symcon-String-Variable als Szenenquelle. Der API-Aufruf `teach_hue_scene` verwendet dafür `scene_variable_id`, `group_ids`, `scene_name` und `slot`. Eine leere Szenenvariable wird als `[]` interpretiert; ungültiges JSON wird abgewiesen.

Ein erfolgreicher Symbox-Test wurde mit der Szenenvariable `HW20_Szenen_Test` (ID 25905), der Gruppe `HW20_Testgruppe2` (ID 58879), dem Slot 1 und dem Szenennamen `WohnzimmerEin` gemeldet. Zwei Teilnehmer wurden aktualisiert: die Hue-Zone `Z-WziDeckeQLights` (ID 20904) und das OtherObject `Wert` (ID 16972). Damit ist der Teach-Aufbau aus einer realen Symcon-Szenenvariable bestätigt.

## Dateipersistenz und Backups – Code-Stand

Commit `b1a39014e9437a5e6a053372c7805118b4ddde6d` ergänzt in `HW20_TeachManager.php` die dateibasierte Spiegelung der Szenenvariable:

- Szenendateien: `/var/lib/symcon/user/MyScenes/<Variablenname>_<VariablenID>.json`
- Backups: `/var/lib/symcon/user/backups/`
- Datei-Metadaten: Formatversion, Symcon-Variablen-ID und -Name, Erstellungs- und Änderungszeitpunkt.
- Vorhandene gültige Dateien werden vor dem Ersetzen gesichert.
- Maximal fünf Backups je Szenenvariable.
- Temporäres Schreiben mit anschließendem Umbenennen.
- Die Symcon-Variable wird erst nach erfolgreichem Dateischreiben aktualisiert; bei einem Fehler der Variablenaktualisierung wird die Dateiseite zurückgesetzt.

Die Symcon-Variable enthält weiterhin direkt das Szenenarray. Nur die Datei verwendet den äußeren `meta`-/`scene`-Wrapper.

Die Dateipersistenz wurde zum Zeitpunkt dieser Dokumentation noch nicht auf der Symbox getestet. Der zuvor erfolgreiche Teach-Test bestätigte den Variablen-Teach, nicht die neue Datei- und Backup-Routine. Erstanlage, Metadaten, Backup und Aufbewahrungsgrenze sind daher die nächsten gezielten Symbox-Prüfungen.

## Architekturentscheidung

Eine zusätzliche `HW20_SceneManager`-Klasse wird vorerst nicht angelegt. Die Szenenfunktionen bleiben zunächst im `HW20_TeachManager`; eine spätere Umbenennung wird erst nach Fertigstellung des Funktionsumfangs geprüft.


# Ergänzung – Funktionsabgleich Legacy-HueApi und aktuelle Klassen (11.12.2026)

Der vollständige Methodenvergleich ist im zentralen Projektstatus in Abschnitt 24 dokumentiert. Maßgebliche Aussage: `HW20_HueApi::HueRequest()` ersetzt den generischen HTTP-Transport, nicht die 30 fachlichen Funktionen der früheren `docs/legacy/HW20_HueApi.php`.

Die Gegenüberstellung umfasst jede Legacy-Methode und weist aus, ob sie in einer aktuellen Klasse übernommen, teilweise abgedeckt, funktional verlagert oder in der aktiven Architektur nicht gleichwertig vorhanden ist. Besonders nicht als erledigt zu betrachten sind die sicheren Schreibfunktionen (`HW20_HueSetLightSafe()`, `HW20_HueSetRoomOrZoneSafe()`), die Capability-Ermittlung und ihr Cache, `HW20_HueBuildChanges()`, die Room-/Zone-Schreiblogik, der Legacy-Inventar-/Servicezugriff sowie die Hue-Szenenaktivierung.

Bereits funktional verlagert sind insbesondere die Event-Normalisierung in `HW20_HueEventProcessor::NormalizeEvent()`, die Zustandsnormalisierung/-übernahme in `HW20_HueDeviceManager` und die XY-zu-RGB-Umrechnung in `HW20_TeachManager::XYToRGB()`. Teach-spezifische Leseoperationen verwenden `ReadResource()` und die Extraktionsmethoden, sind aber kein vollständiger Ersatz der allgemeinen Legacy-Read-Wrapper.

Der Vergleich ist eine Prüfung des aktuellen Quellcodes und kein Symbox-Laufzeittest. Es wurde kein PHP-Code verändert; die Legacy-Datei bleibt als Referenz unverändert. Für die vollständige Tabelle, die genaue Einstufung jeder der 30 Methoden und die Architekturfolgen siehe `HW20_PROJEKTSTATUS.md`, Abschnitt 24.


# Ergänzung – Funktionsabgleich Legacy-HueApi und aktuelle Klassen (11.12.2026)

Der vollständige Methodenvergleich ist im zentralen Projektstatus in Abschnitt 24 dokumentiert. Maßgebliche Aussage: `HW20_HueApi::HueRequest()` ersetzt den generischen HTTP-Transport, nicht die 30 fachlichen Funktionen der früheren `docs/legacy/HW20_HueApi.php`.

Die Gegenüberstellung umfasst jede Legacy-Methode und weist aus, ob sie in einer aktuellen Klasse übernommen, teilweise abgedeckt, funktional verlagert oder in der aktiven Architektur nicht gleichwertig vorhanden ist. Besonders nicht als erledigt zu betrachten sind die sicheren Schreibfunktionen (`HW20_HueSetLightSafe()`, `HW20_HueSetRoomOrZoneSafe()`), die Capability-Ermittlung und ihr Cache, `HW20_HueBuildChanges()`, die Room-/Zone-Schreiblogik, der Legacy-Inventar-/Servicezugriff sowie die Hue-Szenenaktivierung.

Bereits funktional verlagert sind insbesondere die Event-Normalisierung in `HW20_HueEventProcessor::NormalizeEvent()`, die Zustandsnormalisierung/-übernahme in `HW20_HueDeviceManager` und die XY-zu-RGB-Umrechnung in `HW20_TeachManager::XYToRGB()`. Teach-spezifische Leseoperationen verwenden `ReadResource()` und die Extraktionsmethoden, sind aber kein vollständiger Ersatz der allgemeinen Legacy-Read-Wrapper.

Der Vergleich ist eine Prüfung des aktuellen Quellcodes und kein Symbox-Laufzeittest. Es wurde kein PHP-Code verändert; die Legacy-Datei bleibt als Referenz unverändert. Für die vollständige Tabelle, die genaue Einstufung jeder der 30 Methoden und die Architekturfolgen siehe `HW20_PROJEKTSTATUS.md`, Abschnitt 24.


---

# 19. Lokale PHP-Entwicklungsumgebung für HW20

**Stand: 15.12.2026**

## 19.1 Ziel und Zweck

Für die Weiterentwicklung des HW20-Projekts wurde eine lokale PHP-Entwicklungsumgebung eingerichtet. Ziel ist es, PHP-Code bereits auf dem Entwicklungsrechner systematisch prüfen zu können, bevor Änderungen auf eine IP-Symcon-Installation übertragen und dort getestet werden.

Die Umgebung unterstützt insbesondere:

- Syntaxprüfung des PHP-Codes.
- Statische Codeanalyse.
- Erkennung unbekannter Funktionen, Konstanten und fehlerhafter Typverwendungen.
- Codevervollständigung und kontextbezogene Hilfe im Editor.
- Vorbereitung und Durchführung automatisierter Unit-Tests.
- Einheitliche und nachvollziehbare Abhängigkeiten über Composer.

Die lokale Entwicklungsumgebung ergänzt die Tests auf der Symbox. Sie ersetzt diese ausdrücklich nicht.

## 19.2 Bestandteile der Entwicklungsumgebung

### 19.2.1 PHP 8.5.12

PHP ist die Programmiersprache des HW20-Projekts. Installiert ist PHP 8.5.12 als lokale Kommandozeilen-Version unter:

`C:\PHP`

Die Konfigurationsdatei befindet sich unter `C:\PHP\php.ini`. Der Speicherbereich `memory_limit` wurde auf 512 MB eingestellt.

PHP wird unter anderem für Syntaxprüfungen, PHPUnit und PHPStan verwendet.

### 19.2.2 Visual Studio Code

Visual Studio Code dient als zentrale Entwicklungsumgebung. Der vollständige HW20-Projektordner wird als Workspace geöffnet. Dadurch können alle Klassen, Bibliotheken, Konfigurationsdateien und Abhängigkeiten gemeinsam analysiert werden.

### 19.2.3 DEVSENSE PHP Tools

Als PHP-Erweiterung wird DEVSENSE PHP Tools verwendet. Die Erweiterung stellt unter anderem bereit:

- PHP-Codevervollständigung.
- Erkennung von Klassen, Methoden und Konstanten.
- Parameterinformationen und Funktionssignaturen.
- Navigation zwischen Definitionen und Verwendungen.
- Statische Hinweise und Fehlererkennung während der Entwicklung.

Die Erweiterung wurde so konfiguriert, dass sie die lokale PHP-Installation und die für HW20 benötigten Bibliothekspfade berücksichtigt.

Relevante VS-Code-Einstellungen sind:

- `php.validate.executablePath`
- `php.executablePath`
- `php.workspace.includePath`

Der Include-Pfad enthält `tools/SymconStubs;libs`.

### 19.2.4 IP-Symcon Stubs

Für die Entwicklungsumgebung wurden die offiziellen IP-Symcon-Stubs eingebunden.

Repository: `https://github.com/symcon/SymconStubs`

Lokaler Pfad: `tools/SymconStubs`

Die Stubs stellen PHP-Definitionen der IP-Symcon-Funktionen und -Klassen bereit. Damit können Editor und statische Analyse beispielsweise Funktionen wie `IPS_GetObjectIDByIdent()` erkennen, obwohl die lokale PHP-Umgebung nicht innerhalb einer laufenden IP-Symcon-Installation ausgeführt wird.

Die Stubs sind als Git-Submodul eingebunden. Sie werden deshalb nicht unabhängig vom Projekt verwaltet, sondern über die Git-Submodul-Konfiguration referenziert.

### 19.2.5 HW20-Definitionen

Zusätzlich werden die projektspezifischen Definitionen aus `libs/HW20_Definitions.php` berücksichtigt. Die Datei enthält die gemeinsamen HW20-Konstanten, Hue-Identifikatoren, Variablenmasken, Variablendefinitionen und Standardstrukturen für HueData. Die Bridge-Konfiguration `HW20_HUE_BRIDGES` wird über `HW20_InitializeHueBridgeDefinitions()` erst nach dem Laden von `HW20_Secrets` aufgebaut. Zugangsdaten bleiben in `HW20_Secrets`; sie werden nicht in die gemeinsame Definitionsdatei verschoben.

Die Symcon-Stubs und die HW20-Definitions erfüllen unterschiedliche Aufgaben:

- Symcon-Stubs: Definitionen der IP-Symcon-Umgebung.
- HW20-Definitions: projektspezifische Konstanten und Definitionen.

### 19.2.6 Composer

Composer verwaltet die PHP-Abhängigkeiten des Projekts. Installierte Version: **2.11.4**.

Die Projektabhängigkeiten werden über folgende Dateien festgelegt:

- `composer.json`: Definition der benötigten Pakete.
- `composer.lock`: konkrete, reproduzierbare Paketversionen.

Die Entwicklungswerkzeuge PHPUnit und PHPStan sind als Entwicklungsabhängigkeiten eingebunden.

### 19.2.7 PHPUnit

Installierte Version: **PHPUnit 13.5.2**.

PHPUnit dient der automatisierten Prüfung einzelner Klassen und Funktionen. Damit können insbesondere unabhängige Komponenten getestet werden, ohne jedes Mal eine vollständige IP-Symcon-Installation zu benötigen.

Zum dokumentierten Stand 21.12.2026 wurden 9 Tests mit 32 Assertions erfolgreich ausgeführt. Dieses Ergebnis ist ein Testnachweis für die vorhandenen Tests, aber kein vollständiger Laufzeittest der IP-Symcon-Module oder der Hue-Bridge-Kommunikation.

### 19.2.8 PHPStan

Installierte Version: **PHPStan 2.4.0**.

PHPStan untersucht PHP-Code statisch, ohne ihn tatsächlich auszuführen. Erkannt werden können beispielsweise mögliche Typfehler, nicht passende Parameter, unbekannte Methoden oder Funktionen, problematische Rückgabewerte und bestimmte logische Fehler.

Die Konfiguration erfolgt über `phpstan.neon`. Der aktuelle Analyseumfang umfasst:

- `HW20_HueBridge/HW20_HueApi.php`
- `HW20_HueBridge/HW20_HueDeviceManager.php`

Die Analyse verwendet die Symcon-Stubs und die HW20-Definitionen als Bootstrap-Dateien. Die Analyseebene ist derzeit auf Level 5 eingestellt.

Ein gezielter Analyseaufruf wurde bereits erfolgreich abgeschlossen:

`vendor\bin\phpstan analyse`

Ergebnis: `[OK] No errors`

Dieses Ergebnis gilt ausschließlich für die aktuell konfigurierten Dateien und Einstellungen. Es ist keine vollständige Prüfung des gesamten HW20-Projekts.

## 19.3 Zusammenspiel der Komponenten

| Komponente | Aufgabe |
|---|---|
| PHP | Lokale PHP-Ausführung und Syntaxprüfung |
| VS Code | Zentrale Entwicklungsoberfläche |
| DEVSENSE | Editorunterstützung und Codeerkennung |
| Symcon-Stubs | Definitionen der IP-Symcon-Funktionen |
| HW20-Definitions | Projektspezifische Konstanten |
| Composer | Verwaltung der PHP-Abhängigkeiten |
| PHPUnit | Automatisierte Funktionstests |
| PHPStan | Statische Codeanalyse |
| Git | Versionsverwaltung und Zusammenarbeit |

Die Werkzeuge ergänzen sich. Insbesondere sind Editorprüfung, statische Analyse, automatisierte Tests und Laufzeittests unterschiedliche Prüfverfahren.

## 19.4 Einrichtung auf einem neuen Entwicklungsrechner

Die Einrichtung erfolgt grundsätzlich in folgenden Schritten.

### Schritt 1 – PHP installieren

PHP in einer zum Projekt passenden Version installieren. Die Kommandozeile muss auf die gewünschte PHP-Version zeigen.

Prüfung: `php -v`

### Schritt 2 – Composer installieren

Composer installieren und die Erreichbarkeit prüfen:

`composer --version`

### Schritt 3 – Repository klonen

Das Repository einschließlich seiner Submodule klonen:

`git clone --recurse-submodules https://github.com/autopool123/HW20_Symcon.git`

Bei einem bereits vorhandenen Repository können die Submodule nachträglich initialisiert werden:

`git submodule update --init --recursive`

### Schritt 4 – Projekt in VS Code öffnen

Den vollständigen Repository-Ordner als Workspace öffnen. Nicht nur einzelne Unterordner oder PHP-Dateien öffnen, da sonst die projektweite Erkennung eingeschränkt sein kann.

### Schritt 5 – DEVSENSE installieren und konfigurieren

PHP Tools installieren und den PHP-Interpreter auf die lokale PHP-Installation einstellen. Die Workspace-Einstellungen müssen insbesondere den PHP-Interpreter und die Include-Pfade berücksichtigen.

### Schritt 6 – Composer-Abhängigkeiten installieren

Im Projektverzeichnis ausführen:

`composer install`

Composer installiert die in `composer.lock` festgelegten Abhängigkeiten.

### Schritt 7 – Prüfwerkzeuge kontrollieren

PHPStan und PHPUnit müssen über die lokalen Projektdateien verfügbar sein.

PHPStan kann beispielsweise mit folgendem Befehl gestartet werden:

`vendor\bin\phpstan analyse`

PHP-Syntaxprüfung einer einzelnen Datei:

`php -l Pfad\zur\Datei.php`

## 19.5 Wichtige Konfigurationsdateien

| Datei / Verzeichnis | Bedeutung |
|---|---|
| `composer.json` | Definition der PHP-Abhängigkeiten |
| `composer.lock` | Festgelegte Paketversionen |
| `phpstan.neon` | Konfiguration der statischen Analyse |
| `.vscode/settings.json` | Workspace-Einstellungen für VS Code |
| `.gitmodules` | Konfiguration der Git-Submodule |
| `.gitignore` | Ausschluss lokaler und generierter Dateien |
| `tools/SymconStubs` | IP-Symcon-Stubs |
| `vendor/` | Lokal installierte Composer-Pakete |

Die lokal erzeugten Composer-Pakete im Verzeichnis `vendor/` werden nicht als Bestandteil des Quellcodes versioniert. Sie können über `composer install` wiederhergestellt werden.

## 19.6 Empfohlener Entwicklungsablauf

Für die weitere HW20-Entwicklung wird folgender Ablauf empfohlen:

1. Aktuellen Projekt- und Git-Stand prüfen.
2. Änderungen zunächst lokal im vorgesehenen Feature-Branch durchführen.
3. PHP-Syntaxprüfung der geänderten Dateien durchführen.
4. PHPStan für den konfigurierten Analyseumfang ausführen.
5. Geeignete PHPUnit-Tests erstellen und ausführen.
6. Ergebnisse prüfen und Fehler korrigieren.
7. Änderungen auf der IP-Symcon-Installation bzw. Symbox testen.
8. Erst nach erfolgreicher Prüfung Änderungen committen und nach ausdrücklicher Freigabe pushen.

Die lokalen Prüfungen reduzieren Fehler bereits vor dem Laufzeittest. Die abschließende Prüfung in der tatsächlichen IP-Symcon-Umgebung bleibt jedoch notwendig.

## 19.7 Grenzen und wichtige Hinweise

### Lokales PHP ist nicht IP-Symcon

Die lokale PHP-Installation stellt keine vollständige IP-Symcon-Laufzeitumgebung bereit. Die Symcon-Stubs liefern lediglich Funktions- und Klassendefinitionen. Sie simulieren weder die Symcon-Objektverwaltung noch die tatsächliche Ausführung von Modulen.

### Statische Analyse ist kein Laufzeittest

Ein fehlerfreies PHPStan-Ergebnis bedeutet nicht automatisch, dass der Code auf der Symbox fehlerfrei funktioniert. Insbesondere Netzwerkkommunikation, API-Antworten, Variablenverwaltung, Ereignisverarbeitung und Symcon-spezifische Abläufe müssen weiterhin in der Zielumgebung geprüft werden.

### Analyseumfang beachten

PHPStan untersucht nur die in `phpstan.neon` konfigurierten Dateien und deren analysierbare Abhängigkeiten. Eine Erweiterung des Analyseumfangs muss bewusst und schrittweise erfolgen.

### PHPUnit-Testbestand schrittweise erweitern

PHPUnit ist installiert und ein erster HW20-Testbestand ist vorhanden. Zum dokumentierten Stand 21.12.2026 liefen 9 Tests mit 32 Assertions erfolgreich. Der Testbestand ist weiter auszubauen. Nach jeder neuen Implementierung ist zu unterscheiden, ob die Tests nur den vorherigen Stand oder bereits die jüngste Änderung abdecken.

### Git-Submodule beachten

Bei einem neuen Clone müssen die Submodule mit initialisiert werden. Andernfalls fehlen die Symcon-Stubs und damit wichtige Definitionen für Editor und Analyse.

### Lokale Pfade sind nicht übertragbar

Pfade wie `C:\PHP` sind an den jeweiligen Entwicklungsrechner gebunden. Bei einer anderen Installation müssen die entsprechenden VS-Code-Einstellungen angepasst werden.

## 19.8 Aktueller Einrichtungs- und Entwicklungsstand

| Bestandteil | Status |
|---|---|
| PHP 8.5.12 | Eingerichtet |
| Composer 2.11.4 | Eingerichtet |
| VS Code | Eingerichtet |
| DEVSENSE PHP Tools | Eingerichtet und geprüft |
| IP-Symcon-Stubs | Als Git-Submodul eingebunden |
| HW20-Definitionen | Eingebunden |
| PHPUnit 13.5.2 | Installiert; 9 Tests / 32 Assertions erfolgreich (21.12.2026) |
| PHPStan 2.4.0 | Installiert und erfolgreich im konfigurierten Umfang geprüft |
| Composer-Abhängigkeiten | Eingerichtet |
| Automatisierte HW20-Testfälle | Vorhanden; Umfang weiterhin schrittweise auszubauen |

## 19.9 Zusammenfassung

Mit der lokalen Entwicklungsumgebung steht eine solide Grundlage für die strukturierte Weiterentwicklung von HW20 zur Verfügung.

Besonders wichtig ist die Kombination aus DEVSENSE, den offiziellen Symcon-Stubs, den HW20-Definitionen und PHPStan. Sie ermöglicht eine wesentlich bessere Codeerkennung und Fehlerprüfung bereits während der Entwicklung.

Composer sorgt für reproduzierbare Abhängigkeiten. PHPUnit bildet die Grundlage für künftig automatisierte Funktionstests.

Die lokale Umgebung und die Tests auf der Symbox bilden gemeinsam den vorgesehenen Entwicklungs- und Prüfprozess.


# 20. Scene Apply – Planer, API-Einstieg und Ausführung

**Dokumentationsstand:** 23.12.2026  
**Maßgeblicher Projektstatus:** HW20_PROJEKTSTATUS.md, insbesondere Abschnitte 65 und 66.  
**Implementierungsbranch:** feature/dev-environment

## 20.1 Architektur und Zuständigkeiten

Scene Apply ist als zweistufiger Ablauf aufgebaut:

1. Der API-Einstieg in HW20_HueBridge/module.php erkennt den Befehl apply_scene, prüft die Eingabeparameter und delegiert an den TeachManager.
2. HW20_TeachManager::ApplyScene() liest die ausgewählte gespeicherte Szene, löst die technischen Zuordnungen anhand der aktuellen HueData-Daten auf, erstellt einen strukturierten Anweisungsplan und speichert diesen in InstructionJson.

Der Dry Run benötigt keine aktive Hue-Verbindung. Für execute wird die initialisierte Hue API nur benötigt, wenn der Plan tatsächlich Hue-Einzellichter oder Hue-Zonen enthält. Ein reiner KNX-/OtherObject-Plan kann ohne Hue API ausgeführt werden.

## 20.2 API-Vertrag

Beispiel eines Dry-Run-Auftrags:

~~~json
{
    "apply_scene": {
        "scene_variable_id": 25905,
        "scene_name": "WohnzimmerEin",
        "slot": 1,
        "mode": "dry_run"
    }
}
~~~

Beispiel für die Ausführung:

~~~json
{
    "apply_scene": {
        "scene_variable_id": 25905,
        "scene_name": "WohnzimmerEin",
        "slot": 1,
        "mode": "execute"
    }
}
~~~

Parameter:

| Feld | Bedeutung |
|---|---|
| scene_variable_id | Pflichtfeld: positive Symcon-ID einer Szenen-Stringvariable |
| scene_name | Optionaler, exakt zu vergleichender Szenenname |
| slot | Optionaler positiver Szenen-Slot |
| mode | dry_run erstellt und speichert nur den Plan; execute führt einen vollständig validierten Plan aus |

Mindestens eines der Auswahlfelder scene_name oder slot muss angegeben werden. Sind beide vorhanden, hat scene_name Vorrang. Der Name wird exakt verglichen. Ein nicht gefundener oder mehrfach vorkommender Name führt zum Abbruch; es erfolgt kein Rückfall auf den zusätzlich angegebenen Slot. Der Slot wird nur ausgewertet, wenn kein Szenenname übergeben wurde.

## 20.3 InstructionJson und Planstruktur

Unterhalb der Szenen-Stringvariable wird bei Bedarf eine Stringvariable mit Ident InstructionJson angelegt:

- Anzeigename: Last Scene Apply Instructions
- Variablenprofil: ~TextBox

Der gespeicherte Plan enthält:

| Bereich | Inhalt |
|---|---|
| meta | Szenenvariablen-ID, ausgewählter Slot und Name, scene_last_save, plan_created_at, Modus |
| hue_instructions | Geplante Sollzustände und technische Hue-Zuordnungen |
| other_instructions | Ein-/Aus-Anweisungen für otherObjects |
| validation | Gesamtstatus, Fehler und Warnungen |
| execution | Ausführungsstatus und Ergebnisfelder |

Die Sollzustände stammen aus dem ausgewählten Szenen-Slot. Technische Hue-Adressen und Versorgungszuordnungen werden aus der aktuellen HueData des jeweiligen Symcon-Objekts bezogen. Bei Zonen werden die Zonen-resource_id und die grouped_light_id als unterschiedliche Ressourcenrollen geführt. Hue-Räume sind von Teach und Apply ausgeschlossen; unterstützt werden Einzellichter und Zonen. otherObjects werden als Ein-/Aus-Anweisungen behandelt.

Im Dry Run bleibt der Ausführungsstatus auf executed=false und executed_at=null. Es werden keine Schaltbefehle ausgelöst.

## 20.4 Ausführungsablauf von execute

Vor der ersten Schaltaktion wird der vollständige Plan validiert. Bei Validierungsfehlern wird kein Teilnehmer ausgeführt.

Nach erfolgreicher Gesamtvalidierung gelten folgende Ausführungswege:

1. Hue-Einzellichter und Hue-Zonen: Ausführung über die phasenorientierte Orchestrierung in HW20_TeachManager::ApplyScene() und getrennte Methoden des HW20_HueControlManager. Versorgungen der ON-Ziele werden zuerst eingeschaltet, OFF-Ziele anschließend ausgeschaltet, danach erfolgt bei Neuversorgung eine gemeinsame Stabilisierung und zuletzt werden ON-Ziele mit ihren Szenenparametern angesteuert.
2. KNX und sonstige OtherObjects: Ausführung ausschließlich über RequestAction($VariableID, $DesiredState). SetValue() wird nicht als Schaltbefehl verwendet.

Ein Fehler bei einem Teilnehmer stoppt die Verarbeitung der nachfolgenden Teilnehmer nicht. Das Ergebnis jedes Teilnehmers wird in InstructionJson protokolliert. Der Plan wird vor Beginn der Ausführung und nach jedem Teilnehmer fortgeschrieben, damit der zuletzt erreichte Ausführungsstand nachvollziehbar bleibt.

Gespeicherte transition-Werte werden als nicht unterstützte Einstellung gewarnt und nicht an den ControlManager übergeben.

Ein Plan ohne Hue-Anweisungen benötigt keine initialisierte Hue API. Enthält der Plan Hue-Anweisungen, wird vor der Ausführung geprüft, ob die Hue API initialisiert ist. Fehlt sie, wird kein Teilnehmer geschaltet.

## 20.5 Vorhandene Symbox-Testnachweise

### Dry-Run-Positivtest

Am 18.12.2026 wurde der API-Auftrag mit Szenenvariable 25905, Szenenname WohnzimmerEin, Slot 1 und Modus dry_run auf der Symbox ausgeführt.

Der Plan wurde in InstructionJson gespeichert. Die Gesamtvalidierung war valid=true. Der Plan enthielt die Hue-Zonenanweisung für Symcon-Objekt 20904, die aktuelle Versorgungszuordnung 39812 sowie die Ein-/Aus-Anweisung für das OtherObject 16972. Die getrennte Zuordnung von Zonen-resource_id und grouped_light_id war im erzeugten Plan sichtbar. Es wurden keine Schaltaktionen ausgeführt.

### Dry-Run-Negativtest – exakter Szenenname vor Slot

Am 18.12.2026 wurde absichtlich ein nicht existierender Name zusammen mit dem gültigen Slot 1 übergeben. Die Symbox antwortete mit ok=false, saved=false, valid=false und der Meldung, dass der Szenenname nicht gefunden wurde. Es wurde kein Plan erzeugt und nichts gespeichert. Damit ist bestätigt, dass bei einem ausdrücklich angegebenen, nicht vorhandenen Namen kein Rückfall auf den gültigen Slot erfolgt.

## 20.6 Implementierungsstatus und offene Verifikation

Die Execute-Funktion wurde am 23.12.2026 implementiert. Die Änderungen betreffen:

- HW20_TeachManager.php: Ausführung über HueControlManager bzw. RequestAction; Commit 1e22b7c76d20028e10c3b4ec94c8efe89a14bee4.
- module.php: Übergabe der initialisierten Hue API an den TeachManager; Commit 927955aae244e8b45e168cafb3c06565968a13ec.
- HW20_HueBridge_SCRIPT_API.md: Aktualisierung der externen API-Beschreibung; Commit a06a474a2ae1ab3b9023cc9d57d7d20a3e997c72.

**Nachtrag 25.12.2026: Apply Execute ist inzwischen auf der Symbox praktisch erfolgreich getestet.** Der ursprüngliche offene Verifikationshinweis vom 23.12. ist damit überholt. Die Testergebnisse sind in Abschnitt 20.7 sowie chronologisch in `HW20_PROJEKTSTATUS.md`, Abschnitt 74, dokumentiert.

Die damals aufgeführten Prüfziele sind nicht pauschal alle als erledigt anzusehen: Der erfolgreiche Execute-Test bestätigt den konkreten Hue-/KNX-Ausführungsfall; Fehlerfortsetzung und reine KNX-Pläne ohne Hue API bleiben gesonderte Testfälle.


## 20.7 Symbox-Verifikation von Apply Execute – 25.12.2026

Der zunächst fehlgeschlagene Execute-Aufruf hatte die fehlende Initialisierung der Hue API im Dispatcher als Ursache. Die Korrektur initialisiert die Hue API im Modus `execute` vor der Übergabe an den TeachManager; der Dry-Run bleibt davon unberührt. Änderung in `HW20_HueBridge/module.php`, Commit `ff18a0e6cbd088e8365ad2ce018b7620f3a7c74e`.

Nach Übernahme auf die Symbox wurde der Auftrag für Szenenvariable `25905`, Szene `WohnzimmerEin`, Slot `1`, Modus `execute` erfolgreich ausgeführt:

- `ok=true`, `saved=true`, `valid=true`
- `execution.executed=true`
- 2 Teilnehmer ausgeführt, `success_count=2`, `failure_count=0`
- keine Fehler und keine Warnungen
- Hue-Zonen-Schreibzugriff von der Bridge mit HTTP 200 angenommen
- KNX-Teilnehmer erfolgreich über `RequestAction()` angefordert
- `InstructionJson` aktualisiert

Der Nachweis bestätigt die erfolgreiche Ausführung bzw. Annahme der Befehle durch die jeweiligen Schnittstellen. Er ersetzt keine separate optische Kontrolle jedes einzelnen Leuchtmittels.

## 21. End-to-End-Workflow mit neu angelegter HW20-Gruppe – 25.12.2026

### 21.1 Gruppenanlage und Teilnehmer

Im praktischen Symbox-Test wurde die neue HW20-Gruppe `HW20_PH-Wohnzimmer` (Symcon-Objekt-ID `22130`) angelegt und verwendet. Sie umfasst 14 Teilnehmer:

- 11 Hue-Teilnehmer (Leuchten und eine Hue-Zone)
- 3 KNX-Schaltvariablen

Die Gruppenverwaltung lieferte die Gruppe und ihre Mitglieder korrekt zurück. Die Aufrufe `teach_groups`, `prepare_teach_participants` und `read_teach_states` liefen erfolgreich; es wurden keine Teilnehmerfehler und keine zurückgestellten Teilnehmer gemeldet.

### 21.2 Teach und gespeicherte Szene

Der Szenen-Teach für die Gruppe war erfolgreich. Gespeichert wurde in Szenenvariable `59210`, Szenenname `HW20_PH-Wzi-complete`, Slot `1`. Das Ergebnis meldete 14 aktualisierte und 0 übersprungene Teilnehmer.

### 21.3 Apply Dry-Run

Der Apply-Dry-Run für die gespeicherte Szene wurde erfolgreich validiert und gespeichert: `ok=true`, `saved=true`, `valid=true`. Wie vorgesehen wurden dabei keine Schaltbefehle ausgelöst.

### 21.4 Gesamtbewertung und Abgrenzung

Der Nutzer hat den vollständigen Workflow einschließlich Apply und der neu angelegten HW20-Gruppe am 25.12.2026 als funktionierend bestätigt. Zusammen mit dem separaten erfolgreichen Execute-Test aus Abschnitt 20.7 ist damit der praktische Gruppen-/Teach-/Apply-Lebenszyklus bestätigt.

Nicht Bestandteil dieses Tests waren die noch geplanten IPSView-Detailseiten und eine weitergehende Detail-/Aggregator-Schnittstelle. Fehlerfortsetzung bei einem Teilnehmerfehler sowie reine KNX-Pläne ohne Hue API bleiben separate Testfälle.

**Maßgebliche chronologische Quelle:** `HW20_PROJEKTSTATUS.md`, Abschnitte 74 und 75. Die API-Einzelheiten stehen in `HW20_HueBridge_SCRIPT_API.md`; der manuelle Ablauf ist in `HW20_Workflow_Groups_Teach.php` dokumentiert.
---

# Nachtrag zur Gesamtdokumentation – 31.12.2026 (Version 3.7)

Dieser Nachtrag aktualisiert die Apply-Architektur auf den Stand vom 31.12.2026. Er hat Vorrang vor älteren Aussagen in dieser Gesamtdokumentation, nach denen der aktuelle ControlManager bei jedem Apply zwingend Live-Abfragen der Light-Ressourcen durchführt oder bei `InhibitLimits = true` weiterhin individuelle Lampenlimits prüft.

## A. Einzellichtsteuerung

`HW20_HueControlManager::SetLightSafe()` verwendet die individuellen statischen Fähigkeiten aus dem zentralen `HueCapabilities`-Bestand. Der Datensatz wird anhand von Bridge-Key und vollständiger Light-Resource-ID aufgelöst:

`bridges[BridgeKey].lights[ResourceID]`

Der Apply-Pfad führt keinen Live-GET der Light-Ressource aus. Die gespeicherten Fähigkeiten werden weiterhin mit `ValidateSettings()` geprüft und die individuellen Grenzwerte mit `ApplyLimits()` angewendet. Fehlt der gespeicherte Datensatz oder ist er ungültig, wird der Schreibvorgang kontrolliert abgebrochen. Es gibt keinen stillen Live-Fallback.

Die Modulinstanz stellt den Capability-Bestand über `GetBridgeCapabilities()` bereit und übergibt den Provider an den ControlManager. Der eigentliche Hue-Schreibzugriff erfolgt weiterhin über `HueRequest()`.

## B. Zonensteuerung

Für Zonen bleibt `HueData.InhibitLimits` vorerst als Schalter erhalten:

- **true bzw. fehlend/null:** `BuildChanges()` prüft die technischen Wertebereiche. Danach erfolgt der direkte PUT an `grouped_light/{GroupedLightID}`. Vor dem Schreiben werden weder Zone noch Device-Liste noch einzelne Lampen gelesen. Die Sollwerte werden unverändert an die Hue Bridge übergeben.
- **false:** Der bisherige Live-Prüfpfad bleibt vorerst aktiv. Er liest die Zone und die beteiligten Light-Ressourcen, prüft Fähigkeiten und wendet gemeinsame Grenzwerte an.

Die spätere Entfernung von `InhibitLimits` erfolgt erst nach erfolgreicher Prüfung des neuen Ablaufs.

## C. Symbox-Nachweis für den Zonen-Fast-Path

Am 31.12.2026 wurde `Z-WziDeckeQLights` (Symcon-Objekt-ID 20904) mit `InhibitLimits = true` in einem Szenenlauf erfolgreich angesteuert:

| Messwert | Ergebnis |
|---|---:|
| Gruppendaten lesen | 0 ms |
| Device-Liste lesen | 0 ms |
| Light-Capability-Reads | 0 |
| Zonen-Apply | ca. 434,95 ms |
| Hue-API-Antwort | HTTP 200 |

Der vorherige Lauf mit `InhibitLimits = false` brach nach den bisherigen Live-Prüfungen wegen einer fehlenden/ungültigen Mindesthelligkeit ab. Die beiden verbleibenden Szenenfehler im erfolgreichen Lauf waren separate HTTP-207-`communication_error`-Antworten einzelner Leuchten.

## D. Noch offene Arbeiten

- Einzellicht-Apply mit gespeicherten individuellen Capabilities auf der Symbox testen.
- Fehlenden/ungültigen Capability-Datensatz prüfen; erwartet wird ein kontrollierter Abbruch ohne Live-Fallback.
- PHP-Syntax, PHPStan und PHPUnit nach den Änderungen ausführen.
- Persistierte aggregierte Zone-Capabilities für den späteren `InhibitLimits = false`-Pfad separat entwerfen und implementieren. Die Aggregation muss die vollständige Hue-Zonenmitgliedschaft berücksichtigen und darf Grenzwerte nicht arithmetisch mitteln.

Die zentrale Projektstatusdokumentation enthält die detaillierte technische Beschreibung und Testauswertung in Abschnitt 80.

## E. Korrektur des Capability-Provider-Pfads im Scene Apply (31.12.2026)

Bei der Analyse des Einzellichtfehlers im Szenenlauf wurde festgestellt, dass `HW20_TeachManager::ApplyScene()` den `HW20_HueControlManager` ohne Capability-Provider erzeugte. Der Modulbefehl `apply_scene` übergibt jetzt den zentralen Provider über `GetBridgeCapabilities()` an den TeachManager; dieser reicht ihn an den ControlManager weiter.

Der TeachManager-Konstruktor hat dafür einen optionalen, rückwärtskompatiblen zweiten Parameter `?callable $CapabilityProvider = null`. Andere Teach- und Leseaufrufe bleiben unverändert. Dry-Run, Szenenvalidierung und Zonen-Fast-Path werden nicht verändert. Die Korrektur beseitigt die bekannte Ursache für den Provider-`null`-Fehler im ApplyScene-Ausführungspfad; der erfolgreiche Symbox-Retest steht noch aus. Siehe Projektstatus Abschnitt 81.


## Nachtrag F – Vorab-OFF bei neu versorgten Einzellichtern (31.12.2026)

Beim Einschalten eines Einzellichts wird geprüft, ob eine zugeordnete Versorgung tatsächlich von AUS auf EIN geschaltet wurde. Nur in diesem Fall wird nach der bestehenden zweisekündigen Stabilisierungszeit ein separater Hue-OFF-Befehl an genau dieses Einzellicht gesendet. Anschließend folgt der reguläre Hue-ON-Befehl zusammen mit Helligkeits- und Farbparametern.

Bei bereits eingeschalteter Versorgung erfolgt kein zusätzlicher OFF-Aufruf. Bei Hue-Zonen wird der Vorab-OFF nicht verwendet, weil ein Gruppenbefehl auch bereits versorgte Mitglieder ausschalten könnte. Die Ausschaltreihenfolge bleibt unverändert: erst Hue-OFF, danach – bei erfolgreichem Hue-Aufruf – Versorgung AUS.

Das Apply-Ergebnis dokumentiert den zusätzlichen Schritt mit `pre_power_on_off_attempted` und `pre_power_on_off`. Die Implementierung ist auf `feature/dev-environment` eingecheckt; PHP-Syntaxprüfung, PHPStan/PHPUnit und Symbox-Laufzeittest stehen noch aus.


## Nachtrag G – Phasenorientierte Scene-Apply-Ausführung (31.12.2026)

Die Hue-Ausführung von `ApplyScene()` wurde von einer Teilnehmer-für-Teilnehmer-Abfolge auf gemeinsame Phasen umgestellt:

1. Versorgungen aller ON-Ziele einschalten. Gemeinsame Versorgungs-IDs werden innerhalb der Szene dedupliziert; es wird in dieser Phase noch nicht gewartet.
2. Alle OFF-Ziele sofort per Hue ausschalten. Nach erfolgreichem Hue-OFF werden deren Versorgungen ausgeschaltet, soweit sie nicht zugleich von einem ON-Ziel benötigt werden. Für OFF ist keine eigene Wartezeit vorgesehen.
3. Wenn mindestens eine Versorgung neu eingeschaltet wurde, folgt genau eine gemeinsame zweisekündige Stabilisierungszeit.
4. Danach werden alle ON-Ziele mit den vollständigen Szenenparametern eingeschaltet. Neu versorgte Einzellichter erhalten unmittelbar davor einen gezielten Hue-OFF; für Zonen wird kein Vorab-Gruppen-OFF gesendet.

Ein OFF-Ziel, dessen Versorgung durch ein anderes ON-Ziel neu eingeschaltet wurde, erhält nach der gemeinsamen Stabilisierung einen zweiten OFF-Befehl. So wird sichergestellt, dass auch eine beim Einschalten der gemeinsamen Versorgung zunächst noch nicht erreichbare OFF-Lampe dunkel bleibt. Gemeinsam benötigte Versorgungen bleiben eingeschaltet.

Die bestehende Methode `SetPowerSafe()` bleibt für direkte Aufrufer erhalten. Die phasenorientierte Scene-Apply-Orchestrierung verwendet `PreparePowerOn()`, `SetHueOnly()`, `PowerOffAfterHue()`, `WaitForPowerStabilization()` und `SetPrePowerOnOffIfSingleLight()`. Die KNX-/OtherObject-Ausführung über `RequestAction()` bleibt nach den Hue-Phasen bestehen.

Der technische Stand und die gezielten Prüffälle sind in `HW20_PROJEKTSTATUS.md`, Abschnitt 83, dokumentiert. Die Änderung ist eingecheckt; PHP-Syntax, PHPStan/PHPUnit und Symbox-Laufzeitverhalten sind noch zu verifizieren.


## Nachtrag H – Symbox-Test der phasenorientierten Apply-Ausführung und PowerSupply-Berechtigungen (31.12.2026)

Der vollständige Symbox-Apply-Lauf vom 31.12.2026 um 17:53 Uhr bestätigte die phasenorientierte Hue-Ausführung in der Praxis. Die Gesamtvalidierung war gültig und enthielt keine Fehler oder Warnungen. Von 14 Teilnehmern wurden 13 erfolgreich ausgeführt; ein Teilnehmer schlug fehl.

**Messwerte des Laufs:**

- Ausführungszeitraum: 17:53:37 bis 17:53:44
- duration_ms: 7.220,31 ms
- participant_execution_ms: 5.175,94 ms
- progress_save_ms: 38,49 ms
- eine gemeinsame Versorgungsstabilisierung: ca. 2.000,12 ms

Die Versorgung mit Symcon-ID 39812 wurde für das neu zu versorgende Einzellicht Wzi-Lichtband Ost Nemo 01 eingeschaltet. Das Einzellicht erhielt nach der Stabilisierung einen gezielten Hue-OFF (HTTP 200) und anschließend den regulären Hue-ON-Befehl mit Szenenparametern. Die von derselben Versorgung abhängige Zone Z-WziDeckeQLights erkannte die Versorgung als bereits für einen anderen Szenenteilnehmer bearbeitet; es erfolgte keine doppelte Schaltanforderung. Für die Zone wurde kein Vorab-Gruppen-OFF gesendet. Der abschließende Gruppenbefehl war erfolgreich (HTTP 200).

Der einzige fehlgeschlagene Teilnehmer war Bankamp neu: Hue-OFF erhielt HTTP 207 mit communication_error. Die Versorgung wurde deshalb nicht ausgeschaltet. Der Nutzer bestätigte, dass diese Leuchte bereits wiederholt Kommunikationsprobleme aufweist; der Fehler wird als bekannter gerätespezifischer Kommunikationsfehler eingeordnet.

### PowerSupply-Berechtigung switch_allowed

Die Berechtigung in HueData.power_supplies[].switch_allowed bleibt in der phasenorientierten Orchestrierung verbindlich und wird zentral in ProcessPowerSupplies() geprüft:

| Wert | Versorgung EIN | Versorgung AUS |
|---:|---|---|
| 0 | nicht erlaubt | nicht erlaubt |
| 1 | erlaubt | nicht erlaubt |
| 2 | nicht erlaubt | erlaubt |
| 3 | erlaubt | erlaubt |

Die Prüfung erfolgt nur, wenn ein tatsächlicher Zustandswechsel der Versorgung erforderlich ist. Vor RequestAction() wird das passende Berechtigungsbit geprüft. Eine bereits im Sollzustand befindliche Versorgung benötigt keine Schaltberechtigung, weil kein Schaltbefehl ausgeführt wird. Gemeinsam von ON- und OFF-Zielen benötigte Versorgungen werden für das OFF-Ziel ausgeschlossen und bleiben eingeschaltet.

Die Berechtigung steuert ausschließlich die physische Symcon-Versorgung. Sie blockiert nicht den Hue-Befehl an das Leuchtmittel bzw. die Zone. Ist beispielsweise das Einschalten der Versorgung nicht erlaubt, wird kein PowerSupply-ON angefordert; der Hue-ON-Befehl wird nach dem derzeitigen Implementierungsvertrag dennoch ausgeführt. Entsprechendes gilt für OFF. Die phasenorientierten Methoden PreparePowerOn() und PowerOffAfterHue() verwenden dieselbe zentrale Prüfung und umgehen switch_allowed nicht.

### Performance-Einordnung

Im Vergleich zum Lauf um 15:55 Uhr desselben Tages (10.171,27 ms Gesamtdauer; 10.130,49 ms Teilnehmerausführung) war der 17:53-Uhr-Lauf rund 29 % kürzer in der Gesamtdauer und rund 49 % kürzer in der Teilnehmerausführungszeit. Das ist ein positiver Einzelvergleich, aber noch kein belastbarer Benchmark, da Hue-Antwortzeiten und Gerätezustände schwanken.

Die vollständige chronologische Auswertung einschließlich verbleibender Prüfungen steht in HW20_PROJEKTSTATUS.md, Abschnitt 84. Der API-Vertrag zu switch_allowed ist in HW20_HueBridge_SCRIPT_API.md, Abschnitt 2.4, ergänzt.
