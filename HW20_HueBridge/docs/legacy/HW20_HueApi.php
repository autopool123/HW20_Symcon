<?php
// Datei = legacy/HW20_HueAPI.php
// Symcon = 27977, HW20_HueAPI
/**
 * ============================================================================
 * HW20_HueAPI.php
 *
 * Allgemeine Schnittstelle zur Philips Hue Bridge API V2
 * ============================================================================
 *
 * ZWECK UND GRUNDIDEE
 * -------------------
 * Diese Datei stellt dem HW20-System eine zentrale, vom IP-Symcon-Hue-Modul
 * unabhängige Schnittstelle zur Kommunikation mit der Philips Hue Bridge
 * bereit.
 *
 * Ziel ist es, Hue-Ressourcen direkt über die offizielle lokale Hue API V2
 * auszulesen und zu steuern. Dadurch sollen Zustände und Änderungen möglichst
 * unmittelbar von der Bridge bezogen und unabhängig von der Verarbeitung durch
 * das Symcon-Hue-Modul ausgewertet werden können.
 *
 * Die Datei bildet die technische Grundlage für zukünftige HW20-Funktionen,
 * insbesondere:
 *
 *   - Lesen und Schreiben einzelner Hue-Lampen
 *   - Ermitteln von Ein/Aus-Zustand, Helligkeit und Farbe
 *   - Ermitteln und Steuern von Hue-Szenen
 *   - Ermitteln und Aktualisieren von Gruppen und Zonen
 *   - Auslesen und Steuern weiterer unterstützter Hue-Ressourcen
 *   - Beobachten von Zustandsänderungen über die Hue API
 *
 *
 * ARCHITEKTUR UND AUFGABENTRENNUNG
 * --------------------------------
 * HW20_HueAPI.php ist eine eigenständige Funktionsbibliothek.
 *
 * Die zentralen HW20-Definitionen, insbesondere die Zuordnung der Bridges
 * (BridgeKey, IP-Adresse und API-Zugangsschlüssel), verbleiben in
 * HW20_Definitions. Jede bridge-abhängige Funktion erhält den BridgeKey
 * ausdrücklich als ersten Parameter. Es gibt keine Standardbridge.
 *
 * Die Hue-Kommunikation wird in dieser Datei gekapselt. Aufrufende Skripte
 * sollen die bereitgestellten Funktionen verwenden, anstatt eigene HTTP-
 * Aufrufe, URLs oder Authentifizierungslogik zu implementieren.
 *
 * Die API-Funktionen arbeiten zunächst unabhängig von der Visu, den
 * Symcon-Hue-Instanzen und den HW20-Szenenvariablen.
 *
 * Sie verändern keine IP-Symcon-Variablen automatisch. Die Übertragung
 * gelesener Werte in Variablen, JSON-Konfigurationen oder Visu-Elemente
 * erfolgt durch die jeweils aufrufende HW20-Funktion.
 *
 *
 * FUNKTIONSGRUPPEN
 * ----------------
 * 1. Bridge-Konfiguration und Kommunikation
 *    HW20_HueResolveBridgeConfig(), HW20_HueRequest()
 *
 * 2. Einzelne Lampen
 *    HW20_HueReadLight(), HW20_HueWriteLight(), HW20_HueReadLights(),
 *    HW20_HueSetLight(), HW20_HueSetLightSafe()
 *
 * 3. Räume und Zonen
 *    HW20_HueReadRooms(), HW20_HueReadZones(),
 *    HW20_HueReadRoomOrZone(), HW20_HueReadRoomOrZoneState(),
 *    HW20_HueWriteRoomOrZone(), HW20_HueResolveRoomOrZoneState(),
 *    HW20_HueSetRoomOrZone(), HW20_HueSetRoomOrZoneSafe()
 *
 * 4. Geräte, Raumdetails und Hue-Szenen
 *    HW20_HueReadDevices(), HW20_HueReadRoomDetails(),
 *    HW20_HueReadScenes(), HW20_HueActivateScene()
 *
 * 5. Fähigkeiten und Cache
 *    HW20_HueReadLightCapabilities(),
 *    HW20_HueRefreshCapabilitiesCache(),
 *    HW20_HueGetCachedLightCapabilities()
 *
 * 6. Inventory und Ressourcenauflösung
 *    HW20_HueInventoryLoad(), HW20_HueFindDevice(),
 *    HW20_HueFindService()
 *
 * 7. Zustandszugriff und Farbkonvertierung
 *    HW20_HueBuildChanges(), HW20_HueGetLightState(),
 *    HW20_HueGetLightStateNormalized(), HW20_HueXYToRGBV2()
 *
 * 8. Teach-/Test-Hilfsfunktionen
 *    Teach-Funktionen sind derzeit zurückgestellt. Tests werden als
 *    eigenständige Skripte geführt und gehören nicht zur API-Bibliothek.
 *
 * Die Funktionen sind nach diesen Gruppen in derselben Reihenfolge
 * angeordnet.
 *
 *
 * RÜCKGABEN UND FEHLERBEHANDLUNG
 * ------------------------------
 * API-Aufrufe liefern strukturierte Ergebnisse zurück. Dazu gehören
 * insbesondere:
 *
 *   - ok:        Ergebnis des Aufrufs einschließlich API-Fehlerprüfung
 *   - http_code: HTTP-Statuscode
 *   - data:      Von der Bridge gelieferte Nutzdaten
 *   - errors:    Von der Hue API gemeldete Fehler
 *   - error:     Zusammengefasste Fehlermeldung
 *   - raw:       Originalantwort der Bridge
 *
 * Ein erfolgreicher HTTP-Status allein gilt nicht als ausreichender
 * Erfolgsnachweis. Auch Fehler innerhalb der Hue-API-Antwort müssen
 * berücksichtigt werden.
 *
 * Ein erfolgreicher Schreibaufruf bestätigt die Annahme des Befehls durch
 * die API, nicht zwingend den dauerhaft erreichten physischen Zustand der
 * Lampe. Bei Bedarf muss der Zustand anschließend erneut gelesen werden.
 *
 *
 * GRUNDSÄTZE FÜR ERWEITERUNGEN
 * ----------------------------
 * 1. Zentrale Definitionen bleiben in HW20_Definitions.
 *
 * 2. Die gemeinsame HTTP- und Fehlerbehandlung wird wiederverwendet.
 *
 * 3. Ressourcen werden über ihre Hue-Resource-ID angesprochen.
 *
 * 4. Es werden nur ausdrücklich übergebene Eigenschaften verändert.
 *    Nicht angegebene Eigenschaften dürfen nicht unbeabsichtigt
 *    überschrieben werden.
 *
 * 5. Lesen, Schreiben, Szenenlogik und Visu-Aktualisierung bleiben getrennt.
 *
 * 6. Fehler und Teilerfolge müssen nachvollziehbar zurückgegeben werden.
 *
 * 7. Neue Funktionen sollen möglichst auf der bestehenden Schnittstelle
 *    aufbauen und keine parallele Kommunikationslogik erzeugen.
 *
 * 8. Vor der Integration in produktive HW20-Abläufe werden neue Funktionen
 *    mit einzelnen Ressourcen unabhängig getestet.
 *
 *
 * SICHERHEIT UND BETRIEB
 * ----------------------
 * Die Kommunikation erfolgt über HTTPS zur lokalen Hue Bridge.
 *
 * Der API-Zugangsschlüssel wird zentral aus HW20_Definitions verwendet und
 * darf weder in aufrufenden Skripten dupliziert noch in Diagnoseausgaben
 * offengelegt werden.
 *
 * Die aktuelle Implementierung deaktiviert die TLS-Zertifikatsprüfung,
 * weil die lokale Hue Bridge üblicherweise ein selbstsigniertes Zertifikat
 * verwendet. Diese Einstellung ist auf die bekannte, vertrauenswürdige
 * Bridge im lokalen Netzwerk zu beschränken. Für andere Ziele ist sie
 * nicht ohne erneute Sicherheitsprüfung zu übernehmen.
 *
 * Netzwerkfehler, nicht erreichbare Lampen und von der Bridge gemeldete
 * Kommunikationsprobleme müssen als mögliche Betriebszustände berücksichtigt
 * werden.
 *
 *
 * WEITERENTWICKLUNG
 * -----------------
 * Diese Dokumentation beschreibt die grundlegende Zielsetzung und die
 * Architekturprinzipien der Schnittstelle. Bei Erweiterungen werden der
 * konkrete Funktionsumfang, neue Funktionen, Rückgabeformate und besondere
 * Betriebsbedingungen entsprechend aktualisiert.
 *
 * ============================================================================
 */
/*
HW20
├── HW20_Definitions
│   └── HW20_HUE_BRIDGES (BridgeKey, IP, API-User)
│
├── HW20_HueAPI
│   ├── Bridge-Kommunikation
│   ├── Lampen / Räume / Zonen / Szenen
│   ├── Fähigkeiten und Cache
│   ├── Inventory und Ressourcenauflösung
│   └── Zustandszugriff / Farbkonvertierung
│
├── Hue
│   ├── Inventory-Erstellung und -Pflege
│   └── eigenständige API- und Lookup-Tests
│
└── Daten
    └── IPS-Stringvariable: Hue-Inventar (HW20_HUE_INVENTORY_VARIABLE_ID)
*/
/**
 * HW20_HueAPI.php – Multi-Bridge-Schnittstelle zur Hue API V2
 *
 * Benötigt in HW20_Definitions:
 *   HW20_HUE_BRIDGES
 *   HW20_FRAMEWORK_CATEGORY_ID
 */

if (!defined('HW20_HUE_BRIDGES')) {
    $HW20GlobalID = 32396;
    $DefinitionsID = @IPS_GetObjectIDByIdent('HW20_Definitions', $HW20GlobalID);
    if ($DefinitionsID === false) {
        throw new RuntimeException('HW20_HueAPI: HW20_Definitions wurde unter ID 32396 nicht gefunden.');
    }
    $DefinitionsFile = IPS_GetScriptFile($DefinitionsID);
    if (!is_string($DefinitionsFile) || $DefinitionsFile === '') {
        throw new RuntimeException('HW20_HueAPI: Dateipfad von HW20_Definitions nicht verfügbar.');
    }
    include_once $DefinitionsFile;
}


/**
 * Ermittelt die Konfiguration einer Hue-Bridge anhand ihres BridgeKey.
 *
 * Die Zuordnung erfolgt ausschließlich über HW20_HUE_BRIDGES
 * in HW20_Definitions.
 *
 * Es gibt keine Standardbridge und keinen automatischen Rückfall.
 *
 * @param string $BridgeKey Eindeutiger Schlüssel der Bridge
 *
 * @return array|null Aufgelöste Bridge-Konfiguration oder null
 */
function HW20_HueResolveBridgeConfig(
    string $BridgeKey
): ?array {

    $BridgeKey = strtoupper(trim($BridgeKey));

    if ($BridgeKey === '') {
        return null;
    }

    if (!defined('HW20_HUE_BRIDGES')) {
        return null;
    }

    $Bridges = HW20_HUE_BRIDGES;

    if (
        !is_array($Bridges)
        || !isset($Bridges[$BridgeKey])
        || !is_array($Bridges[$BridgeKey])
    ) {
        return null;
    }

    $Config = $Bridges[$BridgeKey];

    $IP = trim((string)($Config['ip'] ?? ''));
    $APIUser = trim((string)($Config['api_user'] ?? ''));

    if ($IP === '' || $APIUser === '') {
        return null;
    }

    return [
        'key'      => $BridgeKey,
        'name'     => trim((string)($Config['name'] ?? $BridgeKey)),
        'ip'       => $IP,
        'api_user' => $APIUser
    ];
}










/**
 * Allgemeiner Hue-API-V2-Aufruf.
 *
 * Der BridgeKey ist verpflichtend und bestimmt ausschließlich
 * die zu verwendende Hue-Bridge.
 *
 * ResourcePath z. B.:
 *   light/RESOURCE-ID
 *   zone
 *   grouped_light/RESOURCE-ID
 *
 * Unterstützte HTTP-Methoden:
 *   GET, PUT, POST, DELETE
 *
 * Rückgabe:
 *   ok, http_code, data, errors, error, raw
 *
 * @param string $BridgeKey
 * @param string $Method
 * @param string $ResourcePath
 * @param array|null $Payload
 *
 * @return array
 */
function HW20_HueRequest(
    string $BridgeKey,
    string $Method,
    string $ResourcePath,
    ?array $Payload = null
): array {

    $BridgeKey = strtoupper(trim($BridgeKey));
    $Method = strtoupper(trim($Method));

    if ($BridgeKey === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'BridgeKey darf nicht leer sein.',
            'raw' => ''
        ];
    }

    if (!in_array($Method, ['GET', 'PUT', 'POST', 'DELETE'], true)) {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Nicht unterstützte HTTP-Methode: '.$Method,
            'raw' => ''
        ];
    }

    $ResourcePath = trim(
        $ResourcePath,
        " \t\n\r\0\x0B/"
    );

    if ($ResourcePath === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Hue-Resource-Pfad ist leer.',
            'raw' => ''
        ];
    }

    $ApiPath = (
        strpos($ResourcePath, 'clip/v2/resource/') === 0
    )
        ? '/'.$ResourcePath
        : '/clip/v2/resource/'.$ResourcePath;

    // Ausschließlich die ausdrücklich angegebene Bridge verwenden.
    $Bridge = HW20_HueResolveBridgeConfig($BridgeKey);

    if ($Bridge === null) {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Hue-Bridge-Konfiguration fehlt oder ist ungültig: '
                .$BridgeKey,
            'raw' => ''
        ];
    }

    $BridgeIP = $Bridge['ip'];
    $ApiUser = $Bridge['api_user'];

    $Curl = curl_init(
        'https://'.$BridgeIP.$ApiPath
    );

    if ($Curl === false) {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'cURL konnte nicht initialisiert werden.',
            'raw' => ''
        ];
    }

    $Headers = [
        'hue-application-key: '.$ApiUser,
        'Accept: application/json'
    ];

    $Options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $Method,
        CURLOPT_HTTPHEADER => $Headers,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,

        // Lokale Hue-Bridge mit selbstsigniertem Zertifikat.
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0
    ];

    if (
        $Payload !== null
        && in_array($Method, ['PUT', 'POST'], true)
    ) {
        $Json = json_encode(
            $Payload,
            JSON_UNESCAPED_SLASHES
        );

        if ($Json === false) {
            curl_close($Curl);

            return [
                'ok' => false,
                'http_code' => 0,
                'data' => [],
                'errors' => [],
                'error' => 'Payload konnte nicht als JSON kodiert werden.',
                'raw' => ''
            ];
        }

        $Headers[] = 'Content-Type: application/json';

        $Options[CURLOPT_HTTPHEADER] = $Headers;
        $Options[CURLOPT_POSTFIELDS] = $Json;
    }

    curl_setopt_array($Curl, $Options);

    $Raw = curl_exec($Curl);
    $CurlError = curl_error($Curl);
    $HttpCode = (int)curl_getinfo(
        $Curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($Curl);

    if ($Raw === false) {
        return [
            'ok' => false,
            'http_code' => $HttpCode,
            'data' => [],
            'errors' => [],
            'error' => 'cURL-Fehler: '.$CurlError,
            'raw' => ''
        ];
    }

    $Decoded = json_decode($Raw, true);

    if (!is_array($Decoded)) {
        return [
            'ok' => false,
            'http_code' => $HttpCode,
            'data' => [],
            'errors' => [],
            'error' => 'Hue Bridge lieferte keine gültige JSON-Antwort.',
            'raw' => (string)$Raw
        ];
    }

    $Errors = (
        isset($Decoded['errors'])
        && is_array($Decoded['errors'])
    )
        ? $Decoded['errors']
        : [];

    $HttpOK = (
        $HttpCode >= 200
        && $HttpCode < 300
    );

    $ApiOK = (count($Errors) === 0);

    $ErrorText = '';

    if (!$HttpOK) {
        $ErrorText = 'HTTP-Fehler '.$HttpCode;
    }

    if (!$ApiOK) {
        $ErrorJson = json_encode(
            $Errors,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );

        $ErrorText .= (
            $ErrorText !== '' ? '; ' : ''
        )
            .'Hue-API meldet Fehler: '
            .(
                $ErrorJson !== false
                    ? $ErrorJson
                    : 'unbekannter API-Fehler'
            );
    }

    return [
        'ok' => ($HttpOK && $ApiOK),
        'http_code' => $HttpCode,
        'data' => (
            isset($Decoded['data'])
            && is_array($Decoded['data'])
        )
            ? $Decoded['data']
            : [],
        'errors' => $Errors,
        'error' => $ErrorText,
        'raw' => (string)$Raw
    ];
}


/**
 * Liest eine einzelne Hue-Lampe anhand ihrer Resource-ID.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 * @param string $ResourceID Hue-Resource-ID der Lampe
 *
 * @return array Strukturiertes API-Ergebnis mit zusätzlichem Feld light
 */
function HW20_HueReadLight(
    string $BridgeKey,
    string $ResourceID
): array {

    $ResourceID = trim($ResourceID);

    if ($ResourceID === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Hue-Resource-ID der Lampe ist leer.',
            'raw' => '',
            'light' => null
        ];
    }

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'light/' . rawurlencode($ResourceID)
    );

    if (empty($Result['ok'])) {
        $Result['light'] = null;
        return $Result;
    }

    if (
        !isset($Result['data'][0])
        || !is_array($Result['data'][0])
    ) {
        $Result['ok'] = false;
        $Result['error'] =
            'Hue-API hat keine Lampenressource zurückgegeben.';
        $Result['light'] = null;

        return $Result;
    }

    $Result['light'] = $Result['data'][0];

    return $Result;
}


/**
 * Schreibt ausschließlich die übergebenen Eigenschaften
 * einer einzelnen Hue-Lampe.
 *
 * Beispiel:
 * ['color' => ['xy' => ['x' => 0.675, 'y' => 0.322]]]
 *
 * @param string $BridgeKey
 * @param string $ResourceID
 * @param array $Changes Hue-API-V2-Änderungen
 *
 * @return array Strukturiertes API-Ergebnis
 */
function HW20_HueWriteLight(
    string $BridgeKey,
    string $ResourceID,
    array $Changes
): array {

    $ResourceID = trim($ResourceID);

    if ($ResourceID === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Hue-Resource-ID der Lampe ist leer.',
            'raw' => ''
        ];
    }

    if ($Changes === []) {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Keine Änderungen zum Schreiben übergeben.',
            'raw' => ''
        ];
    }

    return HW20_HueRequest(
        $BridgeKey,
        'PUT',
        'light/' . rawurlencode($ResourceID),
        $Changes
    );
}



/**
 * Liest alle Lampen einer ausdrücklich angegebenen Hue-Bridge.
 *
 * @param string $BridgeKey
 *
 * @return array API-Ergebnis mit zusätzlichem Feld lights
 */
function HW20_HueReadLights(
    string $BridgeKey
): array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'light'
    );

    if (empty($Result['ok'])) {
        $Result['lights'] = [];
        return $Result;
    }

    $Result['lights'] = $Result['data'];

    return $Result;
}


/**
 * Komfortfunktion zum Steuern einer einzelnen Hue-Lampe.
 *
 * Die übergebenen HW20-Einstellungen werden zunächst
 * durch HW20_HueBuildChanges() in einen Hue-API-Payload
 * umgewandelt.
 *
 * @param string $BridgeKey
 * @param string $ResourceID
 * @param array $Settings HW20-Einstellungen
 *
 * @return array Strukturiertes API-Ergebnis
 */
function HW20_HueSetLight(
    string $BridgeKey,
    string $ResourceID,
    array $Settings
): array {

    $Build = HW20_HueBuildChanges($Settings);

    if (empty($Build['ok'])) {
        return $Build;
    }

    return HW20_HueWriteLight(
        $BridgeKey,
        $ResourceID,
        $Build['changes']
    );
}


/**
 * Setzt Lampeneinstellungen nach vorheriger Prüfung
 * der gespeicherten Lampenfähigkeiten.
 *
 * Prüft vor dem Schreiben die Unterstützung von Ein/Aus,
 * Dimmen, XY-Farbe und Farbtemperatur einschließlich
 * des lampenspezifischen Mirek-Bereichs.
 *
 * @param string $BridgeKey
 * @param string $ResourceID
 * @param array $Settings HW20-Einstellungen
 *
 * @return array Prüfergebnis und API-Ergebnis
 */
function HW20_HueSetLightSafe(
    string $BridgeKey,
    string $ResourceID,
    array $Settings
): array {

    // 1. Eingaben prüfen und normalisieren.
    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceID = trim($ResourceID);

    if ($BridgeKey === '' || $ResourceID === '') {
        return [
            'ok' => false,
            'step' => 'validate_input',
            'error' => 'BridgeKey und ResourceID dürfen nicht leer sein.'
        ];
    }

    // 2. Einstellungen vor jedem Zugriff validieren.
    $BuildResult = HW20_HueBuildChanges($Settings);

    if (empty($BuildResult['ok'])) {
        return [
            'ok' => false,
            'step' => 'validate_settings',
            'error' => $BuildResult['error'] ?? 'Ungültige Einstellungen.'
        ];
    }

    // 3. Fähigkeiten aus dem Cache genau dieser Bridge lesen.
    $Capabilities = HW20_HueGetCachedLightCapabilities(
        $BridgeKey,
        $ResourceID
    );

    if (!is_array($Capabilities) || empty($Capabilities['ok'])) {
        return [
            'ok' => false,
            'step' => 'read_capabilities',
            'error' => 'Lampeneinstellungen nicht geschrieben: Fähigkeiten fehlen im Bridge-Cache.',
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'details' => $Capabilities
        ];
    }

    // 4. Ein/Aus prüfen.
    if (array_key_exists('on', $Settings) && empty($Capabilities['on_off'])) {
        return [
            'ok' => false,
            'step' => 'validate_capabilities',
            'error' => 'Diese Lampe unterstützt kein Ein/Aus.',
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID
        ];
    }

    // 5. Dimmen prüfen.
    if (array_key_exists('brightness', $Settings) && empty($Capabilities['dimming'])) {
        return [
            'ok' => false,
            'step' => 'validate_capabilities',
            'error' => 'Diese Lampe unterstützt kein Dimmen.',
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID
        ];
    }

    // 6. XY-Farbe prüfen.
    if (array_key_exists('xy', $Settings) && empty($Capabilities['xy_color'])) {
        return [
            'ok' => false,
            'step' => 'validate_capabilities',
            'error' => 'Diese Lampe unterstützt keine XY-Farbe.',
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID
        ];
    }

    // 7. Farbtemperatur und individuellen Mirek-Bereich prüfen.
    if (array_key_exists('mirek', $Settings)) {
        if (
            empty($Capabilities['color_temperature'])
            || empty($Capabilities['color_temperature_usable'])
        ) {
            return [
                'ok' => false,
                'step' => 'validate_capabilities',
                'error' => 'Für diese Lampe ist kein zuverlässig nutzbarer Farbtemperaturbereich verfügbar.',
                'bridge_key' => $BridgeKey,
                'resource_id' => $ResourceID
            ];
        }

        if (
            !isset($Capabilities['mirek_minimum'], $Capabilities['mirek_maximum'])
            || !is_numeric($Capabilities['mirek_minimum'])
            || !is_numeric($Capabilities['mirek_maximum'])
        ) {
            return [
                'ok' => false,
                'step' => 'validate_capabilities',
                'error' => 'Der individuelle Mirek-Bereich ist unbekannt.',
                'bridge_key' => $BridgeKey,
                'resource_id' => $ResourceID
            ];
        }

        $Mirek = (float)$Settings['mirek'];
        $MirekMinimum = (float)$Capabilities['mirek_minimum'];
        $MirekMaximum = (float)$Capabilities['mirek_maximum'];

        if ($Mirek < $MirekMinimum || $Mirek > $MirekMaximum) {
            return [
                'ok' => false,
                'step' => 'validate_mirek',
                'error' => 'Mirek-Wert liegt außerhalb des zulässigen Lampenbereichs.',
                'bridge_key' => $BridgeKey,
                'resource_id' => $ResourceID,
                'requested_mirek' => $Mirek,
                'mirek_minimum' => $MirekMinimum,
                'mirek_maximum' => $MirekMaximum
            ];
        }
    }

// 8. Mindesthelligkeit berücksichtigen.

$RequestedBrightness = null;
$EffectiveBrightness = null;
$BrightnessAdjusted = false;

if (array_key_exists('brightness', $Settings)) {

    $RequestedBrightness = (float)$Settings['brightness'];
    $EffectiveBrightness = $RequestedBrightness;

    $MinimumBrightness = $Capabilities['min_dim_level'] ?? null;

    if (
        is_numeric($MinimumBrightness)
        && (float)$MinimumBrightness >= 0
        && (float)$MinimumBrightness <= 100
        && $EffectiveBrightness < (float)$MinimumBrightness
    ) {
        $EffectiveBrightness = (float)$MinimumBrightness;
        $BrightnessAdjusted = true;
    }

    // Den vorbereiteten Hue-Payload anpassen.
    $BuildResult['changes']['dimming']['brightness'] =
        $EffectiveBrightness;
}

// 9. Erst nach vollständiger Prüfung schreiben.

$WriteResult = HW20_HueWriteLight(
    $BridgeKey,
    $ResourceID,
    $BuildResult['changes']
);

// Ursprüngliche und tatsächlich verwendete Helligkeit zurückgeben.

if (array_key_exists('brightness', $Settings)) {
    $WriteResult['requested_brightness'] = $RequestedBrightness;
    $WriteResult['effective_brightness'] = $EffectiveBrightness;
    $WriteResult['brightness_adjusted'] = $BrightnessAdjusted;
}

return $WriteResult;
}




/**
 * Liest alle Räume einer Hue-Bridge.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 * @return array API-Ergebnis mit rooms
 */
function HW20_HueReadRooms(
    string $BridgeKey
): array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'room'
    );

    if (empty($Result['ok'])) {
        $Result['rooms'] = [];
        return $Result;
    }

    $Result['rooms'] = $Result['data'];

    return $Result;
}



/**
 * Liest alle Zonen einer Hue-Bridge.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 * @return array API-Ergebnis mit zones
 */
function HW20_HueReadZones(
    string $BridgeKey
): array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'zone'
    );

    if (empty($Result['ok'])) {
        $Result['zones'] = [];
        return $Result;
    }

    $Result['zones'] = $Result['data'];

    return $Result;
}




/**
 * Liest einen Raum oder eine Zone einschließlich
 * der enthaltenen Geräte- und Lampenreferenzen.
 *
 * ResourceType: room oder zone
 *
 * @param string $BridgeKey
 * @param string $ResourceType
 * @param string $ResourceID
 * @return array
 */
function HW20_HueReadRoomOrZone(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID
): array {

    $ResourceType = strtolower(trim($ResourceType));
    $ResourceID = trim($ResourceID);

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        return [
            'ok' => false,
            'error' => 'Ungültiger Ressourcentyp. Erlaubt: room, zone',
            'data' => [],
            'resources' => []
        ];
    }

    if ($ResourceID === '') {
        return [
            'ok' => false,
            'error' => 'Resource-ID darf nicht leer sein.',
            'data' => [],
            'resources' => []
        ];
    }

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        $ResourceType . '/' . rawurlencode($ResourceID)
    );

    if (empty($Result['ok'])) {
        $Result['resources'] = [];
        return $Result;
    }

    $Result['resources'] = $Result['data'];

    return $Result;
}




/**
 * Liest den aktuellen Zustand eines Hue-Raums
 * oder einer Hue-Zone.
 *
 * Ermittelt zunächst die zugehörige grouped_light-Resource
 * und liest anschließend deren aktuellen Zustand.
 *
 * @param string $BridgeKey
 * @param string $ResourceType room oder zone
 * @param string $ResourceID
 * @return array
 */
function HW20_HueReadRoomOrZoneState(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID
): array {

    $ResourceType = strtolower(trim($ResourceType));
    $ResourceID = trim($ResourceID);

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        return [
            'ok' => false,
            'error' => 'Ungültiger Typ. Erlaubt sind room und zone.'
        ];
    }

    if ($ResourceID === '') {
        return [
            'ok' => false,
            'error' => 'Keine Resource-ID angegeben.'
        ];
    }

    $Result = HW20_HueReadRoomOrZone(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($Result['ok'])) {
        return $Result;
    }

    $Resources = $Result['resources'] ?? [];

    if (isset($Resources['services'])) {
        $Resources = [$Resources];
    }

    $GroupedLightID = null;

    foreach ($Resources as $Resource) {
        foreach (($Resource['services'] ?? []) as $Service) {

            if (($Service['rtype'] ?? '') === 'grouped_light') {
                $GroupedLightID = $Service['rid'] ?? null;
                break 2;
            }
        }
    }

    if ($GroupedLightID === null) {
        return [
            'ok' => false,
            'error' => 'Keine grouped_light-Ressource gefunden.'
        ];
    }

    $StateResult = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'grouped_light/' . rawurlencode($GroupedLightID)
    );

    if (empty($StateResult['ok'])) {
        return $StateResult;
    }

    return [
        'ok' => true,
        'bridge_key' => $BridgeKey,
        'resource_type' => $ResourceType,
        'resource_id' => $ResourceID,
        'grouped_light_id' => $GroupedLightID,
        'state' => $StateResult['data']
    ];
}




/**
 * Schreibt Änderungen an die grouped_light-Resource
 * eines Hue-Raums oder einer Hue-Zone.
 *
 * @param string $BridgeKey
 * @param string $ResourceType room oder zone
 * @param string $ResourceID
 * @param array $Changes Hue-API-Payload
 * @return array
 */
function HW20_HueWriteRoomOrZone(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID,
    array $Changes
): array {

    $ResourceType = strtolower(trim($ResourceType));
    $ResourceID = trim($ResourceID);

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        return [
            'ok' => false,
            'error' => 'Ungültiger Typ. Erlaubt sind room und zone.'
        ];
    }

    if ($ResourceID === '' || empty($Changes)) {
        return [
            'ok' => false,
            'error' => 'Resource-ID oder Änderungen fehlen.'
        ];
    }

    $Result = HW20_HueReadRoomOrZone(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($Result['ok'])) {
        return $Result;
    }

    $Resources = $Result['resources'] ?? [];

    if (isset($Resources['services'])) {
        $Resources = [$Resources];
    }

    $GroupedLightID = null;

    foreach ($Resources as $Resource) {
        foreach (($Resource['services'] ?? []) as $Service) {

            if (($Service['rtype'] ?? '') === 'grouped_light') {
                $GroupedLightID = $Service['rid'] ?? null;
                break 2;
            }
        }
    }

    if ($GroupedLightID === null) {
        return [
            'ok' => false,
            'error' => 'Keine grouped_light-Ressource gefunden.'
        ];
    }

    return HW20_HueRequest(
        $BridgeKey,
        'PUT',
        'grouped_light/' . rawurlencode($GroupedLightID),
        $Changes
    );
}


/**
 * Liefert einen vereinheitlichten Zustand
 * eines Hue-Raums oder einer Hue-Zone.
 *
 * @param string $BridgeKey
 * @param string $ResourceType
 * @param string $ResourceID
 * @return array
 */
function HW20_HueResolveRoomOrZoneState(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID
): array {

    $Result = HW20_HueReadRoomOrZoneState(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($Result['ok'])) {
        return $Result;
    }

    $States = $Result['state'] ?? [];

    if (isset($States['type'])) {
        $States = [$States];
    }

    if (!isset($States[0]) || !is_array($States[0])) {
        return [
            'ok' => false,
            'error' => 'Kein gültiger Gruppenstatus vorhanden.',
            'raw' => $Result
        ];
    }

    $State = $States[0];

    return [
        'ok' => true,
        'bridge_key' => $BridgeKey,
        'resource_type' => $Result['resource_type'],
        'resource_id' => $Result['resource_id'],
        'grouped_light_id' => $Result['grouped_light_id'],
        'on' => $State['on']['on'] ?? null,
        'brightness' => $State['dimming']['brightness'] ?? null,
        'raw' => $State
    ];
}





/**
 * Komfortfunktion zur Steuerung eines Hue-Raums
 * oder einer Hue-Zone.
 *
 * @param string $BridgeKey
 * @param string $ResourceType room oder zone
 * @param string $ResourceID
 * @param array $Settings HW20-Einstellungen
 * @return array
 */
function HW20_HueSetRoomOrZone(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID,
    array $Settings
): array {

    $Build = HW20_HueBuildChanges($Settings);

    if (empty($Build['ok'])) {
        return $Build;
    }

    return HW20_HueWriteRoomOrZone(
        $BridgeKey,
        $ResourceType,
        $ResourceID,
        $Build['changes']
    );
}




/**
 * Steuert einen Hue-Raum oder eine Hue-Zone
 * nach vorheriger Prüfung aller zugehörigen Lampen.
 *
 * Room:
 *   children enthalten normalerweise Device-Referenzen.
 *
 * Zone:
 *   children enthalten normalerweise Light-Referenzen.
 *
 * Die Prüfung erfolgt vollständig, bevor ein Schreibbefehl
 * an die Hue Bridge gesendet wird.
 *
 * @param string $BridgeKey
 * @param string $ResourceType room oder zone
 * @param string $ResourceID
 * @param array  $Settings HW20-Einstellungen
 *
 * @return array Prüfergebnis und Schreibresultat
 */
function HW20_HueSetRoomOrZoneSafe(
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID,
    array $Settings
): array {

    // --------------------------------------------------
    // 1. Grundlegende Eingaben prüfen
    // --------------------------------------------------

    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceType = strtolower(trim($ResourceType));
    $ResourceID = trim($ResourceID);

    if ($BridgeKey === '') {
        return [
            'ok' => false,
            'step' => 'validate_bridge',
            'error' => 'BridgeKey darf nicht leer sein.'
        ];
    }

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        return [
            'ok' => false,
            'step' => 'validate_resource',
            'error' => 'ResourceType muss room oder zone sein.'
        ];
    }

    if ($ResourceID === '') {
        return [
            'ok' => false,
            'step' => 'validate_resource',
            'error' => 'ResourceID darf nicht leer sein.'
        ];
    }

    // Einstellungen validieren und Payload erzeugen.

    $BuildResult = HW20_HueBuildChanges($Settings);

    if (empty($BuildResult['ok'])) {
        return [
            'ok' => false,
            'step' => 'validate_settings',
            'error' => $BuildResult['error']
                ?? 'Ungültige Einstellungen.'
        ];
    }

    $Changes = $BuildResult['changes'];

    // --------------------------------------------------
    // 2. Raum oder Zone der angegebenen Bridge lesen
    // --------------------------------------------------

    $GroupResult = HW20_HueReadRoomOrZone(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($GroupResult['ok'])) {
        return [
            'ok' => false,
            'step' => 'read_group',
            'error' => 'Raum oder Zone konnte nicht gelesen werden.',
            'details' => $GroupResult
        ];
    }

    $Groups = $GroupResult['resources']
        ?? $GroupResult['data']
        ?? [];

    // Falls die Daten als einzelnes Objekt zurückkommen.

    if (isset($Groups['id'])) {
        $Groups = [$Groups];
    }

    $Group = null;

    foreach ($Groups as $Item) {

        if (($Item['id'] ?? '') === $ResourceID) {
            $Group = $Item;
            break;
        }
    }

    if ($Group === null) {
        return [
            'ok' => false,
            'step' => 'resolve_group',
            'error' => 'Raum oder Zone wurde nicht gefunden.'
        ];
    }

    // --------------------------------------------------
    // 3. Zugehörige Devices und direkte Lampen ermitteln
    // --------------------------------------------------

    $DeviceIDs = [];
    $Lights = [];

    foreach (($Group['children'] ?? []) as $Child) {

        $ChildType = strtolower(
            trim((string)($Child['rtype'] ?? ''))
        );

        $ChildRID = trim(
            (string)($Child['rid'] ?? '')
        );

        if ($ChildRID === '') {
            continue;
        }

        // Direkte Light-Referenzen, insbesondere bei Zonen.

        if ($ChildType === 'light') {

            $Lights[$ChildRID] = $ChildRID;

            continue;
        }

        // Device-Referenzen, insbesondere bei Räumen.

        if ($ChildType === 'device') {

            $DeviceIDs[] = $ChildRID;
        }
    }

    $DeviceIDs = array_values(
        array_unique($DeviceIDs)
    );

    // --------------------------------------------------
    // 4. Zugehörige Devices auflösen
    // --------------------------------------------------

    if (count($DeviceIDs) > 0) {

        $DevicesResult = HW20_HueReadDevices($BridgeKey);

        if (empty($DevicesResult['ok'])) {
            return [
                'ok' => false,
                'step' => 'read_devices',
                'error' => 'Devices konnten nicht gelesen werden.',
                'details' => $DevicesResult
            ];
        }

        $Devices = $DevicesResult['resources']
            ?? $DevicesResult['data']
            ?? $DevicesResult['devices']
            ?? [];

        // Falls ein einzelnes Device zurückkommt.

        if (isset($Devices['id'])) {
            $Devices = [$Devices];
        }

        $MissingDevices = [];

        foreach ($DeviceIDs as $DeviceID) {

            $DeviceFound = false;

            foreach ($Devices as $Device) {

                if (($Device['id'] ?? '') !== $DeviceID) {
                    continue;
                }

                $DeviceFound = true;

                $DeviceName = trim(
                    (string)(
                        $Device['metadata']['name']
                        ?? $DeviceID
                    )
                );

                // Alle Light-Services des Devices übernehmen.

                foreach (($Device['services'] ?? []) as $Service) {

                    if (
                        ($Service['rtype'] ?? '') === 'light'
                        && !empty($Service['rid'])
                    ) {

                        $LightID = trim(
                            (string)$Service['rid']
                        );

                        $Lights[$LightID] = $DeviceName;
                    }
                }

                break;
            }

            // Ein nicht auffindbares Device verhindert
            // eine vollständige Fähigkeitsprüfung.

            if (!$DeviceFound) {
                $MissingDevices[] = $DeviceID;
            }
        }

        if (count($MissingDevices) > 0) {
            return [
                'ok' => false,
                'step' => 'resolve_devices',
                'error' => 'Nicht alle zugehörigen Devices konnten aufgelöst werden.',
                'missing_devices' => $MissingDevices
            ];
        }
    }

    // --------------------------------------------------
    // 5. Ergebnis der Lampenermittlung prüfen
    // --------------------------------------------------

    if (count($Lights) === 0) {
        return [
            'ok' => false,
            'step' => 'resolve_lights',
            'error' =>
                'Der Raum oder die Zone enthält keine '
                . 'auflösbaren Lampen.',
            'device_count' => count($DeviceIDs),
            'light_count' => 0
        ];
    }

    // --------------------------------------------------
    // 6. Fähigkeiten jeder Lampe bridge-spezifisch prüfen
    // --------------------------------------------------

    $Problems = [];

    foreach ($Lights as $LightID => $LightName) {

        $Cap = HW20_HueGetCachedLightCapabilities(
            $BridgeKey,
            $LightID
        );

        if (
            !is_array($Cap)
            || empty($Cap['ok'])
        ) {
            $Problems[] = [
                'light' => $LightName,
                'resource_id' => $LightID,
                'reason' =>
                    'Fähigkeiten fehlen im Cache oder '
                    . 'konnten nicht gelesen werden.'
            ];

            continue;
        }

        // Ein/Aus

        if (
            array_key_exists('on', $Settings)
            && empty($Cap['on_off'])
        ) {
            $Problems[] = [
                'light' => $LightName,
                'resource_id' => $LightID,
                'reason' => 'Ein/Aus wird nicht unterstützt.'
            ];
        }

        // Helligkeit

        if (
            array_key_exists('brightness', $Settings)
            && empty($Cap['dimming'])
        ) {
            $Problems[] = [
                'light' => $LightName,
                'resource_id' => $LightID,
                'reason' => 'Dimmen wird nicht unterstützt.'
            ];
        }

        // XY-Farbe

        if (
            array_key_exists('xy', $Settings)
            && empty($Cap['xy_color'])
        ) {
            $Problems[] = [
                'light' => $LightName,
                'resource_id' => $LightID,
                'reason' => 'XY-Farbe wird nicht unterstützt.'
            ];
        }

        // Farbtemperatur und individueller Mirek-Bereich

        if (array_key_exists('mirek', $Settings)) {

            if (
                empty($Cap['color_temperature'])
                || empty($Cap['color_temperature_usable'])
            ) {
                $Problems[] = [
                    'light' => $LightName,
                    'resource_id' => $LightID,
                    'reason' =>
                        'Farbtemperatur ist nicht zuverlässig nutzbar.'
                ];

            } elseif (
                !isset(
                    $Cap['mirek_minimum'],
                    $Cap['mirek_maximum']
                )
                || !is_numeric($Cap['mirek_minimum'])
                || !is_numeric($Cap['mirek_maximum'])
            ) {
                $Problems[] = [
                    'light' => $LightName,
                    'resource_id' => $LightID,
                    'reason' =>
                        'Der individuelle Mirek-Bereich ist unbekannt.'
                ];

            } elseif (
                (float)$Settings['mirek']
                    < (float)$Cap['mirek_minimum']
                || (float)$Settings['mirek']
                    > (float)$Cap['mirek_maximum']
            ) {
                $Problems[] = [
                    'light' => $LightName,
                    'resource_id' => $LightID,
                    'reason' =>
                        'Mirek-Wert liegt außerhalb des Lampenbereichs.',
                    'requested' => $Settings['mirek'],
                    'minimum' => $Cap['mirek_minimum'],
                    'maximum' => $Cap['mirek_maximum']
                ];
            }
        }
    }

    // Bei irgendeinem Problem nicht schreiben.

    if (count($Problems) > 0) {
        return [
            'ok' => false,
            'step' => 'validate_capabilities',
            'error' =>
                'Gruppenbefehl wegen der Fähigkeitsprüfung abgebrochen.',
            'bridge_key' => $BridgeKey,
            'problems' => $Problems,
            'light_count' => count($Lights)
        ];
    }

    // --------------------------------------------------
    // 7. Erst nach erfolgreicher Prüfung schreiben
    // --------------------------------------------------

    $WriteResult = HW20_HueWriteRoomOrZone(
        $BridgeKey,
        $ResourceType,
        $ResourceID,
        $Changes
    );

    $WriteOK = !empty($WriteResult['ok']);

    return [
        'ok' => $WriteOK,
        'step' => 'write_group',
        'bridge_key' => $BridgeKey,
        'resource_type' => $ResourceType,
        'resource_id' => $ResourceID,
        'group_name' => $Group['metadata']['name'] ?? '',
        'device_count' => count($DeviceIDs),
        'light_count' => count($Lights),
        'write_result' => [
            'ok' => $WriteOK,
            'http_code' => $WriteResult['http_code'] ?? null,
            'error' => $WriteResult['error'] ?? '',
            'errors' => $WriteResult['errors'] ?? []
        ]
    ];
}




/**
 * Liest alle Geräte einer ausdrücklich angegebenen Hue-Bridge.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 *
 * @return array API-Ergebnis mit zusätzlichem Feld devices
 */
function HW20_HueReadDevices(
    string $BridgeKey
): array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'device'
    );

    if (empty($Result['ok'])) {
        $Result['devices'] = [];
        return $Result;
    }

    $Result['devices'] = $Result['data'];

    return $Result;
}



/**
 * Liest alle Hue-Räume und ordnet ihnen die enthaltenen
 * Geräte und Lampen zu.
 *
 * Die Raum- und Geräteinformationen werden ausschließlich
 * von der angegebenen Hue-Bridge bezogen.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 *
 * @return array
 *   ok            Erfolgsstatus
 *   rooms_details Aufbereitete Raum- und Geräteinformationen
 *   error         Fehlermeldung
 */
function HW20_HueReadRoomDetails(
    string $BridgeKey
): array {

    // --------------------------------------------------
    // 1. Räume der angegebenen Bridge lesen
    // --------------------------------------------------

    $RoomsResult = HW20_HueReadRooms($BridgeKey);

    if (empty($RoomsResult['ok'])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'rooms_details' => [],
            'error' => $RoomsResult['error']
                ?? 'Räume konnten nicht gelesen werden.'
        ];
    }

    // --------------------------------------------------
    // 2. Geräte derselben Bridge lesen
    // --------------------------------------------------

    $DevicesResult = HW20_HueReadDevices($BridgeKey);

    if (empty($DevicesResult['ok'])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'rooms_details' => [],
            'error' => $DevicesResult['error']
                ?? 'Geräte konnten nicht gelesen werden.'
        ];
    }

    // --------------------------------------------------
    // 3. Geräte anhand ihrer Resource-ID indizieren
    // --------------------------------------------------

    $DevicesByID = [];

    foreach ($DevicesResult['devices'] as $Device) {

        if (!empty($Device['id'])) {
            $DevicesByID[$Device['id']] = $Device;
        }
    }

    $RoomsDetails = [];

    // --------------------------------------------------
    // 4. Einzelne Räume mit ihren Details auflösen
    // --------------------------------------------------

    foreach ($RoomsResult['rooms'] as $Room) {

        $RoomID = $Room['id'] ?? '';

        if ($RoomID === '') {
            continue;
        }

        $DetailResult = HW20_HueReadRoomOrZone(
            $BridgeKey,
            'room',
            $RoomID
        );

        if (empty($DetailResult['ok'])) {
            return [
                'ok' => false,
                'bridge_key' => $BridgeKey,
                'error' =>
                    'Raum konnte nicht gelesen werden: '
                    . ($Room['metadata']['name'] ?? $RoomID)
                    . ' - '
                    . ($DetailResult['error'] ?? 'Unbekannter Fehler'),
                'rooms_details' => $RoomsDetails
            ];
        }

        $RoomResource = $DetailResult['resources'][0] ?? $Room;

        $RoomDevices = [];

        // --------------------------------------------------
        // 5. Zugehörige Geräte und Lampen zuordnen
        // --------------------------------------------------

        foreach ($RoomResource['children'] ?? [] as $Child) {

            if (($Child['rtype'] ?? '') !== 'device') {
                continue;
            }

            $DeviceID = $Child['rid'] ?? '';

            if (!isset($DevicesByID[$DeviceID])) {
                continue;
            }

            $Device = $DevicesByID[$DeviceID];
            $LightIDs = [];

            foreach ($Device['services'] ?? [] as $Service) {

                if (
                    ($Service['rtype'] ?? '') === 'light'
                    && !empty($Service['rid'])
                ) {
                    $LightIDs[] = $Service['rid'];
                }
            }

            $RoomDevices[] = [
                'name' => $Device['metadata']['name']
                    ?? 'Unbenannt',
                'device_id' => $DeviceID,
                'light_ids' => $LightIDs
            ];
        }

        // --------------------------------------------------
        // 6. Aufbereitete Raumdaten übernehmen
        // --------------------------------------------------

        $RoomsDetails[] = [
            'name' => $RoomResource['metadata']['name']
                ?? 'Unbenannt',
            'room_id' => $RoomID,
            'devices' => $RoomDevices
        ];
    }

    return [
        'ok' => true,
        'bridge_key' => $BridgeKey,
        'rooms_details' => $RoomsDetails,
        'error' => ''
    ];
}



/**
 * Liest alle Hue-Szenen einer angegebenen Bridge.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 *
 * @return array API-Ergebnis mit zusätzlichem Feld scenes
 */
function HW20_HueReadScenes(
    string $BridgeKey
): array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'scene'
    );

    if (empty($Result['ok'])) {
        $Result['scenes'] = [];
        return $Result;
    }

    $Result['scenes'] = $Result['data'];

    return $Result;
}


/**
 * Aktiviert eine Hue-Szene anhand ihrer Resource-ID.
 *
 * Der Aufruf verändert die Beleuchtung.
 *
 * @param string $BridgeKey Eindeutiger Bridge-Schlüssel
 * @param string $SceneID Hue-Resource-ID der Szene
 *
 * @return array Strukturiertes API-Ergebnis
 */
function HW20_HueActivateScene(
    string $BridgeKey,
    string $SceneID
): array {

    $SceneID = trim($SceneID);

    if ($SceneID === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => 'Keine Szenen-ID angegeben.',
            'raw' => ''
        ];
    }

    return HW20_HueRequest(
        $BridgeKey,
        'PUT',
        'scene/' . rawurlencode($SceneID),
        [
            'recall' => [
                'action' => 'active'
            ]
        ]
    );
}


/**
 * Ermittelt die aus der Hue-Ressource erkennbaren Fähigkeiten
 * einer einzelnen Lampe und prüft den Mirek-Wertebereich.
 *
 * Die Abfrage erfolgt ausschließlich über die angegebene Bridge.
 */
function HW20_HueReadLightCapabilities(
    string $BridgeKey,
    string $ResourceID
): array {
    $Result = HW20_HueReadLight($BridgeKey, $ResourceID);

    if (empty($Result['ok'])) {
        return $Result;
    }

    $Light = $Result['light'] ?? ($Result['data'][0] ?? null);

    if (!is_array($Light)) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Lampenressource konnte nicht ausgewertet werden.'
        ];
    }

    $ColorTemperature = $Light['color_temperature'] ?? [];
    $MirekSchema = $ColorTemperature['mirek_schema'] ?? [];

    $SupportsXY = isset($Light['color']['xy'])
        && is_array($Light['color']['xy']);

    $HasMirekSchema =
        isset($MirekSchema['mirek_minimum'])
        && isset($MirekSchema['mirek_maximum'])
        && is_numeric($MirekSchema['mirek_minimum'])
        && is_numeric($MirekSchema['mirek_maximum']);

    $MirekMinimum = $HasMirekSchema
        ? (float) $MirekSchema['mirek_minimum']
        : null;

    $MirekMaximum = $HasMirekSchema
        ? (float) $MirekSchema['mirek_maximum']
        : null;

    $MirekRangePlausible =
        $HasMirekSchema
        && $MirekMinimum >= 153
        && $MirekMaximum <= 500
        && $MirekMinimum <= $MirekMaximum;

    return [
        'ok' => true,
        'bridge_key' => $BridgeKey,
        'resource_id' => $Light['id'] ?? $ResourceID,
        'name' => $Light['metadata']['name'] ?? '',

        'on_off' => isset($Light['on']['on']),
        'dimming' => isset($Light['dimming']['brightness']),
        'min_dim_level' => $Light['dimming']['min_dim_level'] ?? null,

        'xy_color' => $SupportsXY,
        'gamut_type' => $Light['color']['gamut_type'] ?? null,
        'gamut' => $Light['color']['gamut'] ?? null,

        'color_temperature' => $HasMirekSchema,
        'mirek_minimum' => $MirekMinimum,
        'mirek_maximum' => $MirekMaximum,
        'mirek_valid' => $ColorTemperature['mirek_valid'] ?? null,

        'mirek_range_plausible' => $MirekRangePlausible,
        'color_temperature_usable' => $MirekRangePlausible
    ];
}

/**
 * Aktualisiert den zentralen Cache der Hue-Lampenfähigkeiten
 * für genau eine Bridge.
 *
 * Cache-Struktur:
 * bridges
 *   └── BridgeKey
 *       └── lights
 *           └── ResourceID
 *
 * Andere Bridges bleiben bei einer Aktualisierung unverändert.
 */
function HW20_HueRefreshCapabilitiesCache(
    string $BridgeKey,
    int $HW20GlobalID = HW20_FRAMEWORK_CATEGORY_ID
): array {

    // 1. BridgeKey normalisieren und prüfen.
    $BridgeKey = strtoupper(trim($BridgeKey));

    if ($BridgeKey === '') {
        return ['ok' => false, 'error' => 'BridgeKey darf nicht leer sein.'];
    }

    // 2. Lampen der angegebenen Bridge lesen.
    $LightsResult = HW20_HueReadLights($BridgeKey);

    if (empty($LightsResult['ok'])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'error' => 'Hue-Lampen konnten nicht gelesen werden.',
            'details' => $LightsResult
        ];
    }

    $Lights = $LightsResult['lights'] ?? ($LightsResult['data'] ?? null);

    if (!is_array($Lights)) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'error' => 'Die Lampenliste hat ein ungültiges Format.'
        ];
    }

    // 3. Fähigkeiten aller Lampen vollständig ermitteln.
    $CacheLights = [];
    $Errors = [];

    foreach ($Lights as $Light) {
        if (!is_array($Light)) {
            $Errors[] = [
                'resource_id' => '',
                'error' => 'Ein Lampeneintrag hat ein ungültiges Format.'
            ];
            continue;
        }

        $ResourceID = trim((string)($Light['id'] ?? ''));

        if ($ResourceID === '') {
            $Errors[] = [
                'resource_id' => '',
                'name' => $Light['metadata']['name'] ?? '',
                'error' => 'Lampeneintrag enthält keine Resource-ID.'
            ];
            continue;
        }

        $Capability = HW20_HueReadLightCapabilities($BridgeKey, $ResourceID);

        if (!is_array($Capability) || empty($Capability['ok'])) {
            $Errors[] = [
                'resource_id' => $ResourceID,
                'name' => $Light['metadata']['name'] ?? '',
                'error' => $Capability['error'] ?? 'Fähigkeiten konnten nicht gelesen werden.'
            ];
            continue;
        }

        $CacheLights[$ResourceID] = $Capability;
    }

    // 4. Bei unvollständiger Ermittlung keinen Teil-Cache speichern.
    if (count($Errors) > 0) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'error' => 'Der Cache wurde nicht aktualisiert, weil die Ermittlung unvollständig war.',
            'successful_lights' => count($CacheLights),
            'failed_lights' => count($Errors),
            'errors' => $Errors
        ];
    }

    // 5. Vorhandenen Cache einlesen, ohne andere Bridges zu verändern.
    $CategoryID = @IPS_GetObjectIDByIdent('HW20_HueData', $HW20GlobalID);
    $CacheID = false;

    if ($CategoryID !== false) {
        $CacheID = @IPS_GetObjectIDByIdent('HW20_HueCapabilitiesJSON', $CategoryID);
    }

    $ExistingCache = [];

    if ($CacheID !== false) {
        $ExistingJSON = GetValueString($CacheID);

        if (trim($ExistingJSON) !== '') {
            $ExistingCache = json_decode($ExistingJSON, true);

            if (
                !is_array($ExistingCache)
                || (isset($ExistingCache['bridges']) && !is_array($ExistingCache['bridges']))
            ) {
                return [
                    'ok' => false,
                    'bridge_key' => $BridgeKey,
                    'error' => 'Der vorhandene Cache ist ungültig und wurde nicht überschrieben.'
                ];
            }
        }
    }

    if (!isset($ExistingCache['bridges']) || !is_array($ExistingCache['bridges'])) {
        $ExistingCache['bridges'] = [];
    }

    // 6. Nur den Eintrag der aktuellen Bridge aktualisieren.
    $GeneratedAt = date('c');
    $ExistingCache['bridges'][$BridgeKey] = [
        'generated_at' => $GeneratedAt,
        'light_count' => count($CacheLights),
        'lights' => $CacheLights
    ];

    $Cache = [
        'schema_version' => 2,
        'generated_at' => $GeneratedAt,
        'bridges' => $ExistingCache['bridges']
    ];

    $JSON = json_encode(
        $Cache,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($JSON === false) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'error' => 'Der JSON-Cache konnte nicht erzeugt werden.'
        ];
    }

    // 7. Cache-Struktur erst nach erfolgreicher Ermittlung anlegen.
    if ($CategoryID === false) {
        $CategoryID = IPS_CreateCategory();
        IPS_SetParent($CategoryID, $HW20GlobalID);
        IPS_SetIdent($CategoryID, 'HW20_HueData');
        IPS_SetName($CategoryID, 'HW20 Hue-Daten');
    }

    if ($CacheID === false) {
        $CacheID = IPS_CreateVariable(3);
        IPS_SetParent($CacheID, $CategoryID);
        IPS_SetIdent($CacheID, 'HW20_HueCapabilitiesJSON');
        IPS_SetName($CacheID, 'Hue-Lampenfähigkeiten (JSON)');
    }

    // 8. Vollständigen JSON-Cache speichern.
    SetValueString($CacheID, $JSON);

    return [
        'ok' => true,
        'bridge_key' => $BridgeKey,
        'cache_variable_id' => $CacheID,
        'light_count' => count($CacheLights),
        'generated_at' => $GeneratedAt,
        'errors' => []
    ];
}

/**
 * Liest die gespeicherten Fähigkeiten einer einzelnen Lampe.
 *
 * Führt keine Abfrage an der Hue Bridge aus.
 * Der Zugriff erfolgt über BridgeKey und ResourceID.
 */
function HW20_HueGetCachedLightCapabilities(
    string $BridgeKey,
    string $ResourceID,
    int $HW20GlobalID = HW20_FRAMEWORK_CATEGORY_ID
): array {

    // 1. Eingaben normalisieren und prüfen.
    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceID = trim($ResourceID);

    if ($BridgeKey === '' || $ResourceID === '') {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'BridgeKey und ResourceID dürfen nicht leer sein.'
        ];
    }

    // 2. Hue-Datenkategorie suchen.
    $CategoryID = @IPS_GetObjectIDByIdent('HW20_HueData', $HW20GlobalID);

    if ($CategoryID === false) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Hue-Datenkategorie existiert noch nicht.'
        ];
    }

    // 3. Cache-Variable suchen.
    $CacheID = @IPS_GetObjectIDByIdent('HW20_HueCapabilitiesJSON', $CategoryID);

    if ($CacheID === false) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Hue-Fähigkeitsspeicher existiert noch nicht.'
        ];
    }

    // 4. JSON-Cache lesen und validieren.
    $Cache = json_decode(GetValueString($CacheID), true);

    if (!is_array($Cache) || !isset($Cache['bridges']) || !is_array($Cache['bridges'])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Der Hue-Fähigkeitsspeicher ist leer oder ungültig.'
        ];
    }

    // 5. Bridge-spezifischen Lampeneintrag suchen.
    if (!isset($Cache['bridges'][$BridgeKey]['lights']) || !is_array($Cache['bridges'][$BridgeKey]['lights'])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Für diese Bridge ist kein Lampen-Cache vorhanden.'
        ];
    }

    if (!isset($Cache['bridges'][$BridgeKey]['lights'][$ResourceID]) || !is_array($Cache['bridges'][$BridgeKey]['lights'][$ResourceID])) {
        return [
            'ok' => false,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'error' => 'Lampe ist nicht im Cache dieser Bridge enthalten.'
        ];
    }

    return $Cache['bridges'][$BridgeKey]['lights'][$ResourceID];
}



/**
 * HW20 Hue Inventory
 *
 * Lädt das Hue-Inventar aus der zentralen IPS-Stringvariable.
 * Keine API-Aufrufe und keine Geräteänderungen.
 */



/**
 * Inventar aus IPS-Variable laden und JSON validieren.
 */
function HW20_HueInventoryLoad(): array
{
    $VariableID = HW20_HUE_INVENTORY_VARIABLE_ID;

    if (
        !IPS_VariableExists($VariableID)
        || IPS_GetVariable($VariableID)['VariableType'] !== 3
    ) {
        throw new RuntimeException(
            'Hue-Inventarvariable fehlt oder ist keine Stringvariable: '
            . $VariableID
        );
    }

    $Json = GetValueString($VariableID);
    $Inventory = json_decode($Json, true);

    if (
        !is_array($Inventory)
        || !isset($Inventory['bridges'])
        || !is_array($Inventory['bridges'])
    ) {
        throw new RuntimeException(
            'Hue-Inventar enthält keine gültige Bridge-Struktur.'
        );
    }

    return $Inventory;
}


/**
 * Gerät anhand Bridge und Hue-Geräte-ID finden.
 */
function HW20_HueFindDevice(
    string $BridgeKey,
    string $DeviceID
): ?array {
    $BridgeKey = strtoupper(trim($BridgeKey));
    $DeviceID = trim($DeviceID);

    if ($BridgeKey === '' || $DeviceID === '') {
        return null;
    }

    $Inventory = HW20_HueInventoryLoad();
    $Devices = $Inventory['bridges'][$BridgeKey]['devices'] ?? [];

    foreach ($Devices as $Device) {
        if (($Device['id'] ?? '') === $DeviceID) {
            return $Device;
        }
    }

    return null;
}

/**
 * Dienst eines Geräts anhand des Diensttyps finden.
 * Beispiel: light, motion, temperature.
 */
function HW20_HueFindService(
    string $BridgeKey,
    string $DeviceID,
    string $ServiceType
): ?string {
    $Device = HW20_HueFindDevice($BridgeKey, $DeviceID);

    if ($Device === null) {
        return null;
    }

    $ServiceType = strtolower(trim($ServiceType));

    foreach (($Device['services'] ?? []) as $Service) {
        if (
            strtolower((string)($Service['rtype'] ?? ''))
            === $ServiceType
        ) {
            return $Service['rid'] ?? null;
        }
    }

    return null;
}

/**
 * Wandelt einfache HW20-Einstellungen in einen Hue-API-Payload um.
 *
 * Unterstützte Schlüssel:
 * on         => bool
 * brightness => 0 bis 100 Prozent
 * xy         => ['x' => 0..1, 'y' => 0..1]
 * mirek      => Farbtemperatur in Mirek, 153 bis 500
 */
function HW20_HueBuildChanges(array $Settings): array
{
    if ($Settings === []) {
        return [
            'ok' => false,
            'error' => 'Keine Einstellungen übergeben.'
        ];
    }

    $Changes = [];

    foreach ($Settings as $Key => $Value) {
        switch ($Key) {
            case 'on':
                if (!is_bool($Value)) {
                    return [
                        'ok' => false,
                        'error' => "'on' muss true oder false sein."
                    ];
                }

                $Changes['on'] = ['on' => $Value];
                break;

            case 'brightness':
                if (
                    !is_numeric($Value)
                    || !is_finite((float)$Value)
                    || (float)$Value < 0
                    || (float)$Value > 100
                ) {
                    return [
                        'ok' => false,
                        'error' => "'brightness' muss zwischen 0 und 100 liegen."
                    ];
                }

                $Changes['dimming'] = [
                    'brightness' => (float)$Value
                ];
                break;

            case 'xy':
                if (
                    !is_array($Value)
                    || !isset($Value['x'], $Value['y'])
                    || !is_numeric($Value['x'])
                    || !is_numeric($Value['y'])
                    || !is_finite((float)$Value['x'])
                    || !is_finite((float)$Value['y'])
                    || (float)$Value['x'] < 0
                    || (float)$Value['x'] > 1
                    || (float)$Value['y'] < 0
                    || (float)$Value['y'] > 1
                ) {
                    return [
                        'ok' => false,
                        'error' => "'xy' benötigt gültige x- und y-Werte zwischen 0 und 1."
                    ];
                }

                $Changes['color'] = [
                    'xy' => [
                        'x' => (float)$Value['x'],
                        'y' => (float)$Value['y']
                    ]
                ];
                break;

            case 'mirek':
                if (
                    !is_numeric($Value)
                    || !is_finite((float)$Value)
                    || (float)$Value < 153
                    || (float)$Value > 500
                ) {
                    return [
                        'ok' => false,
                        'error' => "'mirek' muss zwischen 153 und 500 liegen."
                    ];
                }

                $Changes['color_temperature'] = [
                    'mirek' => (int)$Value
                ];
                break;

            default:
                return [
                    'ok' => false,
                    'error' => "Unbekannte Einstellung: " . $Key
                ];
        }
    }

    return [
        'ok' => true,
        'changes' => $Changes
    ];
}

/**
 * Liest den aktuellen Zustand einer Hue-Leuchte.
 *
 * @param string $BridgeKey Bridge-Kennung, z. B. SPA oder PENTHAUS
 * @param string $LightRID  Hue API V2 Service-ID vom Typ light
 *
 * @return array|null
 */
function HW20_HueGetLightState(
    string $BridgeKey,
    string $LightRID
): ?array {

    $Result = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'light/' . rawurlencode($LightRID)
    );

    if (empty($Result['ok'])) {
        throw new RuntimeException(
            'Hue-Lesezugriff fehlgeschlagen: '
            . ($Result['error'] ?? 'Unbekannter Fehler')
        );
    }

    $Data = $Result['data'] ?? null;

    // Die Hue API kann eine Ressource als Liste zurückliefern.
    if (isset($Data[0]) && is_array($Data[0])) {
        $Data = $Data[0];
    }

    if (!is_array($Data)) {
        throw new RuntimeException(
            'Ungültige Antwort beim Lesen des Lampenzustands.'
        );
    }

    return $Data;
}

/**
 * Liest den Lampenzustand und liefert eine vereinheitlichte Struktur.
 *
 * Die Originalantwort bleibt zusätzlich unter "raw" erhalten.
 *
 * @param string $BridgeKey Bridge-Kennung
 * @param string $LightRID  Hue API V2 Service-ID vom Typ light
 *
 * @return array
 */
function HW20_HueGetLightStateNormalized(
    string $BridgeKey,
    string $LightRID
): array {

    $Raw = HW20_HueGetLightState(
        $BridgeKey,
        $LightRID
    );

    if (!is_array($Raw)) {
        throw new RuntimeException(
            'Ungültige Hue-Lichtzustandsantwort.'
        );
    }

    return [
        'ok' => true,
        'bridge' => strtoupper(trim($BridgeKey)),
        'light_rid' => $LightRID,
        'name' => $Raw['metadata']['name'] ?? null,

        'state' => [
            'on' => $Raw['on']['on'] ?? null,

            'brightness' =>
                isset($Raw['dimming']['brightness'])
                    ? (float)$Raw['dimming']['brightness']
                    : null,

            'color' => [
                'xy' => $Raw['color']['xy'] ?? null
            ],

            'color_temperature' => [
                'mirek' => $Raw['color_temperature']['mirek'] ?? null
            ]
        ],

        'raw' => $Raw
    ];
}
/**
 * Wandelt Hue-XY-Farbe in einen gepackten RGB-Integer um.
 * Rückgabeformat: 0xRRGGBB als Integer.
 */
function HW20_HueXYToRGBV2(float $x, float $y, float $brightness): ?int
{
    if ($x <= 0 || $y <= 0 || $x + $y > 1.0001) {
        return null;
    }

    $Y = max(0.0, min(1.0, $brightness / 100.0));
    $X = ($Y / $y) * $x;
    $Z = ($Y / $y) * (1.0 - $x - $y);

    // XYZ -> sRGB
    $r =  1.656492 * $X - 0.354851 * $Y - 0.255038 * $Z;
    $g = -0.707196 * $X + 1.655397 * $Y + 0.036152 * $Z;
    $b =  0.051713 * $X - 0.121364 * $Y + 1.011530 * $Z;

    $gamma = static function (float $v): int {
        $v = max(0.0, min(1.0, $v));
        $v = ($v <= 0.0031308)
            ? 12.92 * $v
            : 1.055 * pow($v, 1.0 / 2.4) - 0.055;

        return (int)round(max(0.0, min(1.0, $v)) * 255);
    };

    return ($gamma($r) << 16)
         | ($gamma($g) << 8)
         |  $gamma($b);
}


/**
 * Normalisiert ein einzelnes Hue-SSE-Ressourcenereignis.
 *
 * Die Rückgabestruktur entspricht grundsätzlich
 * HW20_HueGetLightStateNormalized().
 *
 * Anders als ein vollständiger API-Abruf enthält ein SSE-Ereignis
 * jedoch nur die tatsächlich geänderten Eigenschaften.
 * Nicht enthaltene Eigenschaften werden deshalb nicht ergänzt.
 *
 * @param string $BridgeKey Bridge-Kennung
 * @param array  $Event     Einzelne Hue-Ressource aus dem SSE-Event
 *
 * @return array Normalisierter Zustand oder Fehler
 */
function HW20_HueNormalizeEvent(
    string $BridgeKey,
    array $Event
): array {

    $BridgeKey = strtoupper(trim($BridgeKey));

    // --------------------------------------------------
    // 1. Ressource prüfen
    // --------------------------------------------------

    if ($BridgeKey === '') {
        return [
            'ok' => false,
            'error' => 'BridgeKey darf nicht leer sein.'
        ];
    }

    if (strtolower((string)($Event['type'] ?? '')) !== 'light') {
        return [
            'ok' => false,
            'error' => 'Das SSE-Ereignis ist keine Light-Ressource.'
        ];
    }

    $LightRID = trim((string)($Event['id'] ?? ''));

    if ($LightRID === '') {
        return [
            'ok' => false,
            'error' => 'Light-Resource-ID fehlt im SSE-Ereignis.'
        ];
    }

    // --------------------------------------------------
    // 2. Nur tatsächlich enthaltene Zustandsänderungen
    //    in die HW20-Struktur übernehmen
    // --------------------------------------------------

    $State = [];

    // Ein/Aus
    if (
        isset($Event['on'])
        && is_array($Event['on'])
        && array_key_exists('on', $Event['on'])
    ) {
        $State['on'] = $Event['on']['on'];
    }

    // Helligkeit
    if (
        isset($Event['dimming'])
        && is_array($Event['dimming'])
        && array_key_exists('brightness', $Event['dimming'])
    ) {
        $Brightness = $Event['dimming']['brightness'];

        $State['brightness'] = is_numeric($Brightness)
            ? (float)$Brightness
            : null;
    }

    // XY-Farbe
    if (
        isset($Event['color'])
        && is_array($Event['color'])
        && array_key_exists('xy', $Event['color'])
    ) {
        $State['color'] = [
            'xy' => $Event['color']['xy']
        ];
    }

    // Farbtemperatur
    if (
        isset($Event['color_temperature'])
        && is_array($Event['color_temperature'])
        && array_key_exists('mirek', $Event['color_temperature'])
    ) {
        $State['color_temperature'] = [
            'mirek' => $Event['color_temperature']['mirek']
        ];
    }

    // --------------------------------------------------
    // 3. Einheitliche Rückgabestruktur
    // --------------------------------------------------

    return [
        'ok' => true,
        'bridge' => $BridgeKey,
        'light_rid' => $LightRID,
        'name' => $Event['metadata']['name'] ?? null,
        'state' => $State,
        'raw' => $Event
    ];
}

