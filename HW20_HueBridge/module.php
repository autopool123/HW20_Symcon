<?php
/**
 * HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----
 *
 * Verwaltet die Verbindung zu einer Hue Bridge.
 * 
 *
 * @version 1.0
 */

declare(strict_types=1);
//einbinden weiterer Modulklassen
require_once __DIR__ . '/HW20_HueDeviceManager.php';
require_once __DIR__ . '/HW20_HueEventProcessor.php';
//require_once __DIR__ . '/HW20_GroupManager.php';

class HW20_HueBridge extends IPSModule 
// Die Klasse HW20_HueBridge erbt von der IP-Symcon-Basisklasse IPSModule.
{
    // Referenz auf den Hue DeviceManager
    private ?HW20_HueDeviceManager $DeviceManager = null;

    // Referenz auf den Hue EventProcessor
    private ?HW20_HueEventProcessor $EventProcessor = null;
    
    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('BridgeKey', 'PENTHAUS');
        $this->RegisterPropertyBoolean('BridgeEnabled', false);

        $this->RegisterVariableString(
            'APIRequest',
            'Hue API Request',
            '~TextBox',
            90
        );

        $this->RegisterVariableString(
            'APIResponse',
            'Hue API Response',
            '~TextBox',
            91
        );
    }

    public function Destroy()
    {
        parent::Destroy();
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->EnableAction('APIRequest');

        $bridgeKey = $this->ReadPropertyString('BridgeKey');
        $bridgeEnabled = $this->ReadPropertyBoolean('BridgeEnabled');

        if (!$this->LoadHW20Definitions()) {
            $this->SendDebug(
                'ApplyChanges',
                'HW20_Definitions konnten nicht geladen werden.',
                0
            );
            return;
        }

        if (!isset(HW20_HUE_BRIDGES[$bridgeKey])) {
            $this->SendDebug(
                'ApplyChanges',
                'Ungültiger BridgeKey: ' . $bridgeKey,
                0
            );
            return;
        }

        $bridgeName = HW20_HUE_BRIDGES[$bridgeKey]['name'] ?? $bridgeKey;

        $this->SendDebug(
            'ApplyChanges',
            'Hue Bridge: ' . $bridgeName . ' (' . $bridgeKey . ')',
            0
        );

        if (!$bridgeEnabled) {
            $this->SendDebug(
                'ApplyChanges',
                'Hue Bridge ist deaktiviert.',
                0
            );
            return;
        }


    }

    private function LoadHW20Definitions(): bool
    {
        if (defined('HW20_HUE_BRIDGES')) {
            return true;
        }

        $categoryID = 32396;

        $scriptID = @IPS_GetObjectIDByIdent(
            'HW20_Definitions',
            $categoryID
        );

        if ($scriptID === false) {
            return false;
        }

        $scriptFile = IPS_GetScriptFile($scriptID);

        if (!is_string($scriptFile) || $scriptFile === '') {
            return false;
        }

        include_once $scriptFile;

        return defined('HW20_HUE_BRIDGES');
    }


    /**
     * Ermittelt die Konfiguration einer Hue-Bridge
     * anhand des ausdrücklich angegebenen BridgeKey.
     *
     * @param string $BridgeKey
     * @return array|null
     */
    public function ResolveBridgeConfig(
        string $BridgeKey
    ): ?array {

        if (!$this->LoadHW20Definitions()) {
            return null;
        }

        $BridgeKey = strtoupper(trim($BridgeKey));

        if ($BridgeKey === '') {
            return null;
        }

        if (
            !defined('HW20_HUE_BRIDGES')
            || !is_array(HW20_HUE_BRIDGES)
        ) {
            return null;
        }

        if (
            !isset(HW20_HUE_BRIDGES[$BridgeKey])
            || !is_array(HW20_HUE_BRIDGES[$BridgeKey])
        ) {
            return null;
        }

        $Config = HW20_HUE_BRIDGES[$BridgeKey];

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
     * Allgemeiner Hue API V2 Aufruf.
     *
     * Unterstützte Methoden:
     * GET, PUT, POST, DELETE
     *
     * @param string $BridgeKey
     * @param string $Method
     * @param string $ResourcePath
     * @param array|null $Payload
     *
     * @return array
     */
    public function HueRequest(
        string $BridgeKey,
        string $Method,
        string $ResourcePath,
        ?array $Payload = null
    ): array {

        $BridgeKey = strtoupper(trim($BridgeKey));
        $Method = strtoupper(trim($Method));

        $Failure = [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => '',
            'raw' => ''
        ];

        if ($BridgeKey === '') {
            $Failure['error'] = 'BridgeKey darf nicht leer sein.';
            return $Failure;
        }

        if (!in_array($Method, ['GET', 'PUT', 'POST', 'DELETE'], true)) {
            $Failure['error'] = 'Nicht unterstützte HTTP-Methode: ' . $Method;
            return $Failure;
        }

        $ResourcePath = trim(
            $ResourcePath,
            " \t\n\r\0\x0B/"
        );

        if ($ResourcePath === '') {
            $Failure['error'] = 'Hue-Resource-Pfad ist leer.';
            return $Failure;
        }

        // Nur den eigentlichen Resource-Pfad akzeptieren.
        if (strpos($ResourcePath, 'clip/v2/resource/') === 0) {
            $ApiPath = '/' . $ResourcePath;
        } else {
            $ApiPath = '/clip/v2/resource/' . $ResourcePath;
        }

        // Bridge-Konfiguration auflösen.
        $Bridge = $this->ResolveBridgeConfig($BridgeKey);

        if ($Bridge === null) {
            $Failure['error'] =
                'Hue-Bridge-Konfiguration fehlt oder ist ungültig: '
                . $BridgeKey;

            return $Failure;
        }

        // HTTPS-Verbindung aufbauen.
        $URL = 'https://' . $Bridge['ip'] . $ApiPath;

        $Curl = curl_init($URL);

        if ($Curl === false) {
            $Failure['error'] = 'cURL konnte nicht initialisiert werden.';
            return $Failure;
        }

        $Headers = [
            'hue-application-key: ' . $Bridge['api_user'],
            'Accept: application/json'
        ];

        $Options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $Method,
            CURLOPT_HTTPHEADER => $Headers,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,

            // Lokale Hue Bridge mit selbstsigniertem Zertifikat.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0
        ];

        // JSON-Payload für Schreibzugriffe.
        if (
            $Payload !== null
            && in_array($Method, ['PUT', 'POST'], true)
        ) {

            $JSON = json_encode(
                $Payload,
                JSON_UNESCAPED_SLASHES
            );

            if ($JSON === false) {
                unset($Curl);

                $Failure['error'] =
                    'Payload konnte nicht als JSON kodiert werden.';

                return $Failure;
            }

            $Headers[] = 'Content-Type: application/json';

            $Options[CURLOPT_HTTPHEADER] = $Headers;
            $Options[CURLOPT_POSTFIELDS] = $JSON;
        }

        curl_setopt_array($Curl, $Options);

        $Raw = curl_exec($Curl);
        $CurlError = curl_error($Curl);

        $HttpCode = (int)curl_getinfo(
            $Curl,
            CURLINFO_HTTP_CODE
        );

        unset($Curl);

        // Transportfehler.
        if ($Raw === false) {
            $Failure['http_code'] = $HttpCode;
            $Failure['error'] = 'cURL-Fehler: ' . $CurlError;

            return $Failure;
        }

        // JSON-Antwort dekodieren.
        $Decoded = json_decode($Raw, true);

        if (!is_array($Decoded)) {
            $Failure['http_code'] = $HttpCode;
            $Failure['error'] =
                'Hue Bridge lieferte keine gültige JSON-Antwort.';
            $Failure['raw'] = (string)$Raw;

            return $Failure;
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

        $ApiOK = count($Errors) === 0;

        $ErrorText = '';

        if (!$HttpOK) {
            $ErrorText = 'HTTP-Fehler ' . $HttpCode;
        }

        if (!$ApiOK) {
            $ErrorJSON = json_encode(
                $Errors,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
            );

            $ErrorText .= (
                $ErrorText !== '' ? '; ' : ''
            ) . 'Hue-API meldet Fehler: '
                . ($ErrorJSON !== false
                    ? $ErrorJSON
                    : 'unbekannter API-Fehler');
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
     * Ruft mehrere Hue-API-Ressourcen einer Bridge nacheinander ab.
     * Die Einzelantworten bleiben unter ihrem jeweiligen Resource-Namen erhalten.
     *
     * @param string $BridgeKey
     * @param array $ResourcePaths
     * @return array
     */
    public function HueRequestMultiple(
        string $BridgeKey,
        array $ResourcePaths
    ): array {

        $BridgeKey = strtoupper(trim($BridgeKey));

        if ($BridgeKey === '') {
            return [
                'ok' => false,
                'bridge' => '',
                'resources' => [],
                'errors' => ['BridgeKey darf nicht leer sein.']
            ];
        }

        if ($ResourcePaths === []) {
            return [
                'ok' => false,
                'bridge' => $BridgeKey,
                'resources' => [],
                'errors' => ['Es wurden keine Ressourcen angegeben.']
            ];
        }

        $Results = [];
        $Errors = [];

        foreach ($ResourcePaths as $ResourcePath) {

            if (!is_string($ResourcePath) || trim($ResourcePath) === '') {
                $Errors[] = 'Ungültiger Resource-Pfad in der Sammelabfrage.';
                continue;
            }

            $ResourcePath = trim($ResourcePath);

            if (array_key_exists($ResourcePath, $Results)) {
                $Errors[] = 'Ressource mehrfach angegeben: ' . $ResourcePath;
                continue;
            }

            $Result = $this->HueRequest(
                $BridgeKey,
                'GET',
                $ResourcePath
            );

            $Results[$ResourcePath] = $Result;

            if (empty($Result['ok'])) {
                $Errors[] = $ResourcePath . ': ' . (
                    (string)($Result['error'] ?? 'Unbekannter API-Fehler')
                );
            }
        }

        return [
            'ok' => count($Errors) === 0
                && count($Results) === count($ResourcePaths),
            'bridge' => $BridgeKey,
            'resources' => $Results,
            'errors' => $Errors
        ];
    }


    public function RequestAction($Ident, $Value)
    {
        if ($Ident !== 'APIRequest' || !is_string($Value)) {
            return;
        }

        $Request = json_decode($Value, true);

        if (!is_array($Request)) {
            $Result = [
                'ok' => false,
                'error' => 'Ungültiges JSON im API-Auftrag.'
            ];
        } else {
            $BridgeKey = (string)($Request['bridge'] ?? '');

            // Sammelabfrage: mehrere GET-Ressourcen in einem Modulaufruf.
            if (array_key_exists('resources', $Request)) {
                $ResourcePaths = $Request['resources'];
                $Method = strtoupper(trim((string)($Request['method'] ?? 'GET')));

                if ($Method !== 'GET') {
                    $Result = [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'resources' => [],
                        'errors' => ['Sammelabfragen unterstützen ausschließlich GET.']
                    ];
                } elseif (!is_array($ResourcePaths)) {
                    $Result = [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'resources' => [],
                        'errors' => ['resources muss ein Array von Resource-Pfaden sein.']
                    ];
                } else {
                    $Result = $this->HueRequestMultiple(
                        $BridgeKey,
                        $ResourcePaths
                    );
                }
            } else {
                // Bisherige Einzelabfrage bleibt vollständig kompatibel.
                $Method = (string)($Request['method'] ?? 'GET');
                $ResourcePath = (string)($Request['resource'] ?? '');
                $Payload = $Request['payload'] ?? null;

                if ($Payload !== null && !is_array($Payload)) {
                    $Result = [
                        'ok' => false,
                        'error' => 'Payload muss ein Array oder null sein.'
                    ];
                } else {
                    $Result = $this->HueRequest(
                        $BridgeKey,
                        $Method,
                        $ResourcePath,
                        $Payload
                    );
                }
            }
        }

        $JSON = json_encode(
            $Result,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );

        SetValueString(
            $this->GetIDForIdent('APIResponse'),
            $JSON !== false ? $JSON : '{}'
        );
    }

    
    /**
     * Empfängt und dekodiert SSE-Ereignisse der Hue Bridge.
     * Zur Info:
     * Der genaue Ablauf bei uns ist:
     *   1. Der SSE Client (I/O) empfängt ein Hue-Ereignis.
     *   2. Der SSE Client übergibt die Daten mit SendDataToChildren() an seine verbundenen Kindinstanzen.
     *   3. IP-Symcon erkennt anhand der Modulverbindungen, dass unsere HW20_HueBridge der zuständige Splitter ist.
     *   4. IP-Symcon ruft daraufhin automatisch deren ReceiveData($JSONString) auf.
     *   5. Unsere Methode startet die weitere Verarbeitung.
     *  Der SSE Client löst durch SendDataToChildren(), Bestandteil von IPSModule, die Weitergabe aus. IP-Symcon ruft daraufhin ReceiveData() in unserer HW20_HueBridge auf.
     *  Das ist der automatische Übergang zwischen IO und Splitter.
     *  Der IO sendet, IP-Symcon vermittelt, der Splitter empfängt, weshalb wir ReceiveData() nicht selbst aufrufen müssen
     */


    public function ReceiveData($JSONString)
    {
        // Keine Events verarbeiten, wenn die Bridge deaktiviert ist
        if (!$this->ReadPropertyBoolean('BridgeEnabled')) {
            return;
        }

        // HW20-Definitionen sicherstellen
        if (!$this->LoadHW20Definitions()) {
            $this->SendDebug(
                'ReceiveData',
                'HW20-Definitionen konnten nicht geladen werden.',
                0
            );
            return;
        }

        // Äußere Symcon-Nachricht dekodieren
        $message = json_decode($JSONString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'Äußerer JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        // Data muss ein JSON-String sein
        if (!isset($message['Data']) || !is_string($message['Data'])) {
            $this->SendDebug(
                'ReceiveData',
                'Data fehlt oder ist kein String.',
                0
            );
            return;
        }

        // Inhalt von Data nochmals dekodieren
        $events = json_decode($message['Data'], true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'Data-JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        if (!is_array($events)) {
            return;
        }

        // EventProcessor-Objekt bei Bedarf erzeugen
        if ($this->EventProcessor === null) {
            $this->EventProcessor = new HW20_HueEventProcessor();
        }

        // Einzelne SSE-Ereignisse verarbeiten
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $creationTime = $event['creationtime'] ?? '';
            $resources = $event['data'] ?? [];

            if (!is_array($resources)) {
                continue;
            }

            foreach ($resources as $resource) {
                if (!is_array($resource)) {
                    continue;
                }

                // Vollständiges Ressourcen-Event protokollieren
                $this->SendDebug(
                    'Hue Resource Event',
                    'CreationTime: ' . $creationTime .
                    "\n" . print_r($resource, true),
                    0
                );

                // Hue-Ereignis normalisieren
                $NormalizedEvent = $this->EventProcessor->NormalizeEvent(
                    $this->ReadPropertyString('BridgeKey'),
                    $resource
                );

                // Ergebnis prüfen
                if (empty($NormalizedEvent['ok'])) {
                    $this->SendDebug(
                        'Hue Event Normalisierung',
                        $NormalizedEvent['error'] ?? 'Unbekannter Normalisierungsfehler.',
                        0
                    );
                    continue;
                }

                // Bewusst ignorierte Ereignisse überspringen
                if (!empty($NormalizedEvent['ignored'])) {
                    continue;
                }



                // ------------------------------------------
                // 0. Geräteverfügbarkeit
                // ------------------------------------------

                if (
                    $NormalizedEvent['resource_type']
                    === 'zigbee_connectivity'
                ) {

                    $target = $this->FindHueDeviceByDeviceID(
                        $NormalizedEvent['bridge'],
                        $NormalizedEvent['device_id']
                    );

                    if ($target === null) {
                        $this->SendDebug(
                            'Hue Presence Zuordnung',
                            'Kein Symcon-Gerät gefunden für DeviceID: '
                                . $NormalizedEvent['device_id'],
                            0
                        );
                        continue;
                    }

                    if ($this->DeviceManager === null) {
                        $this->DeviceManager =
                            new HW20_HueDeviceManager();
                    }

                    try {
                        $this->DeviceManager->ApplyPresence(
                            (int)$target['symcon_id'],
                            $NormalizedEvent['presence_status'],
                            'Hue SSE'
                        );

                        $this->SendDebug(
                            'Hue Presence Update',
                            'DeviceID: '
                                . $NormalizedEvent['device_id']
                                . "\nStatus: "
                                . $NormalizedEvent['presence_status']
                                . "\nSymcon-ID: "
                                . $target['symcon_id']
                                . "\nName: "
                                . $target['name'],
                            0
                        );

                    } catch (Throwable $e) {
                        $this->SendDebug(
                            'Hue Presence Update',
                            'Fehler bei der Verfügbarkeitsaktualisierung: '
                                . $e->getMessage(),
                            0
                        );
                    }

                    continue;
                }

                // ------------------------------------------
                // 1. Einzellicht
                // ------------------------------------------

                if ($NormalizedEvent['resource_type'] === 'light') {

                    // Passendes Symcon-Objekt suchen
                    $target = $this->FindHueSymconObject(
                        'light',
                        $resource
                    );

                    if ($target === null) {
                        $this->SendDebug(
                            'Hue Event Zuordnung',
                            'Kein Ziel gefunden für Light: '
                                . $NormalizedEvent['resource_id'],
                            0
                        );
                        continue;
                    }

                    // DeviceManager-Objekt bei Bedarf erzeugen
                    if ($this->DeviceManager === null) {
                        $this->DeviceManager = new HW20_HueDeviceManager();
                    }

                    // Normalisierten Zustand in das Symcon-Gerät übernehmen
                    try {
                        $this->DeviceManager->ApplyDeviceState(
                            (int)$target['symcon_id'],
                            $NormalizedEvent['bridge'],
                            $NormalizedEvent['light_rid'],
                            $NormalizedEvent['state'],
                            'Hue SSE'
                        );

                        $this->SendDebug(
                            'Hue Event Zuordnung',
                            'Typ: light' .
                            "\nResourceID: " . $NormalizedEvent['resource_id'] .
                            "\nSymcon-ID: " . $target['symcon_id'] .
                            "\nName: " . $target['name'],
                            0
                        );

                    } catch (Throwable $e) {
                        $this->SendDebug(
                            'Hue Device Update',
                            'Fehler bei der Geräteaktualisierung: '
                                . $e->getMessage(),
                            0
                        );
                    }

                    continue;
                }

                // ------------------------------------------
                // 2. Gruppen / Zonen
                // ------------------------------------------

                if (
                    in_array(
                        $NormalizedEvent['resource_type'],
                        ['room', 'zone'],
                        true
                    )
                ) {

                    // Passendes Symcon-Gruppenobjekt suchen
                    $target = $this->FindHueSymconObject(
                        'grouped_light',
                        $resource
                    );

                    if ($target === null) {
                        $this->SendDebug(
                            'Hue Gruppen-Zuordnung',
                            'Kein Ziel gefunden für ' .
                            $NormalizedEvent['resource_type'] .
                            ': ' . $NormalizedEvent['resource_id'],
                            0
                        );
                        continue;
                    }

                    // DeviceManager-Objekt bei Bedarf erzeugen
                    if ($this->DeviceManager === null) {
                        $this->DeviceManager = new HW20_HueDeviceManager();
                    }

                    // Gruppenstatus aktualisieren
                    try {
                        $Result = $this->DeviceManager->ApplyGroupState(
                            (int)$target['symcon_id'],
                            $NormalizedEvent['bridge'],
                            $NormalizedEvent['resource_type'],
                            $NormalizedEvent['resource_id'],
                            $NormalizedEvent['grouped_light_id'],
                            $NormalizedEvent['state'],
                            'Hue SSE'
                        );

                        $this->SendDebug(
                            'Hue Gruppen-Update',
                            'Typ: ' . $target['resource_type'] .
                            "\nResourceID: " . $target['resource_id'] .
                            "\nGroupedLightID: " . $NormalizedEvent['grouped_light_id'] .
                            "\nSymcon-ID: " . $target['symcon_id'] .
                            "\nName: " . $target['name'] .
                            "\nErgebnis: " . ($Result ? 'OK' : 'Fehler'),
                            0
                        );

                    } catch (Throwable $e) {
                        $this->SendDebug(
                            'Hue Gruppen-Update',
                            'Fehler bei der Gruppenaktualisierung: '
                                . $e->getMessage(),
                            0
                        );
                    }

                    continue;
                }

                // ------------------------------------------
                // 3. Nicht unterstützte Ressourcen
                // ------------------------------------------

                $this->SendDebug(
                    'Hue Event',
                    'Nicht unterstützter Ressourcentyp: '
                        . $NormalizedEvent['resource_type'],
                    0
                );
            }
        }
    }



    /**
     * Sucht ein Hue-Gerät anhand seiner technischen Device-ID.
     *
     * Die Suche berücksichtigt alle Bridge-Kategorien.
     *
     * @param string $BridgeKey
     * @param string $DeviceID
     * @return array|null
     */
    private function FindHueDeviceByDeviceID(
        string $BridgeKey,
        string $DeviceID
    ): ?array {

        $BridgeKey = strtoupper(trim($BridgeKey));
        $DeviceID = trim($DeviceID);

        if ($BridgeKey === '' || $DeviceID === '') {
            return null;
        }

        $HueDataCategoryID = @IPS_GetObjectIDByIdent(
            HW20_HUE_DATA_IDENT,
            HW20_FRAMEWORK_CATEGORY_ID
        );

        if ($HueDataCategoryID === false) {
            return null;
        }

        $HueDevicesID = @IPS_GetObjectIDByIdent(
            HW20_HUE_DEVICES_IDENT,
            $HueDataCategoryID
        );

        if ($HueDevicesID === false) {
            return null;
        }

        // Alle Bridge-Kategorien durchsuchen.
        foreach (IPS_GetChildrenIDs($HueDevicesID) as $BridgeID) {

            if (
                IPS_GetObject($BridgeID)['ObjectType']
                !== OBJECTTYPE_CATEGORY
            ) {
                continue;
            }

            // Geräte unterhalb dieser Bridge durchsuchen.
            foreach (IPS_GetChildrenIDs($BridgeID) as $ChildID) {

                if (
                    IPS_GetObject($ChildID)['ObjectType']
                    !== OBJECTTYPE_CATEGORY
                ) {
                    continue;
                }

                $HueDataID = @IPS_GetObjectIDByIdent(
                    'HueData',
                    $ChildID
                );

                if ($HueDataID === false) {
                    continue;
                }

                $HueData = json_decode(
                    GetValueString($HueDataID),
                    true
                );

                if (!is_array($HueData)) {
                    continue;
                }

                // Bridge-Zuordnung prüfen.
                if (
                    strtoupper((string)($HueData['bridge'] ?? ''))
                    !== $BridgeKey
                ) {
                    continue;
                }

                // Technische Geräte-ID vergleichen.
                if (
                    (string)($HueData['device_id'] ?? '')
                    !== $DeviceID
                ) {
                    continue;
                }

                return [
                    'symcon_id' => (int)(
                        $HueData['symcon_id'] ?? $ChildID
                    ),
                    'name' => $HueData['name']
                        ?? IPS_GetName($ChildID),
                    'device_id' => $DeviceID
                ];
            }
        }

        return null;
    }





    private function FindHueSymconObject(
        string $ResourceType,
        array $Resource
    ): ?array {

        $BridgeKey = strtoupper(
            trim($this->ReadPropertyString('BridgeKey'))
        );

        if ($BridgeKey === '') {
            return null;
        }

        $HueDataCategoryID = @IPS_GetObjectIDByIdent(
            HW20_HUE_DATA_IDENT,
            HW20_FRAMEWORK_CATEGORY_ID
        );

        if ($HueDataCategoryID === false) {
            $this->SendDebug(
                __FUNCTION__,
                'HW20_HueData-Kategorie nicht gefunden.',
                0
            );
            return null;
        }

        $HueDevicesID = @IPS_GetObjectIDByIdent(
            HW20_HUE_DEVICES_IDENT,
            $HueDataCategoryID
        );

        if ($HueDevicesID === false) {
            $this->SendDebug(
                __FUNCTION__,
                'HW20_HueDevices-Kategorie nicht gefunden.',
                0
            );
            return null;
        }

        $ResourceID = '';
        $GroupedLightID = '';

        if ($ResourceType === 'light') {

            $ResourceID = trim(
                (string)($Resource['id'] ?? '')
            );

        } elseif ($ResourceType === 'grouped_light') {

            $GroupedLightID = trim(
                (string)($Resource['id'] ?? '')
            );

            $ResourceID = trim(
                (string)($Resource['owner']['rid'] ?? '')
            );

            $ResourceType = strtolower(
                trim((string)($Resource['owner']['rtype'] ?? ''))
            );

            if (!in_array($ResourceType, ['room', 'zone'], true)) {
                return null;
            }

        } else {
            return null;
        }

        if (
            $ResourceID === ''
            || (
                $ResourceType !== 'light'
                && $GroupedLightID === ''
            )
        ) {
            return null;
        }

        // Alle Bridge-Kategorien durchsuchen.
        foreach (IPS_GetChildrenIDs($HueDevicesID) as $BridgeID) {

            if (
                IPS_GetObject($BridgeID)['ObjectType']
                !== OBJECTTYPE_CATEGORY
            ) {
                continue;
            }

            // Geräte und Gruppen unterhalb der Bridge durchsuchen.
            foreach (IPS_GetChildrenIDs($BridgeID) as $ChildID) {

                if (
                    IPS_GetObject($ChildID)['ObjectType']
                    !== OBJECTTYPE_CATEGORY
                ) {
                    continue;
                }

                $HueDataID = @IPS_GetObjectIDByIdent(
                    'HueData',
                    $ChildID
                );

                if ($HueDataID === false) {
                    continue;
                }

                $HueData = json_decode(
                    GetValueString($HueDataID),
                    true
                );

                if (!is_array($HueData)) {
                    continue;
                }

                // Bridge-Zuordnung prüfen.
                if (
                    strtoupper((string)($HueData['bridge'] ?? ''))
                    !== $BridgeKey
                ) {
                    continue;
                }

                // Licht oder Gruppe zuordnen.
                if ($ResourceType === 'light') {

                    $Match = (
                        (string)($HueData['light_rid'] ?? '')
                        === $ResourceID
                    );

                } else {

                    $Match = (
                        strtolower((string)($HueData['resource_type'] ?? ''))
                        === $ResourceType
                        &&
                        (string)($HueData['resource_id'] ?? '')
                        === $ResourceID
                        &&
                        (string)($HueData['grouped_light_id'] ?? '')
                        === $GroupedLightID
                    );
                }

                if ($Match) {
                    return [
                        'symcon_id' => (int)(
                            $HueData['symcon_id'] ?? $ChildID
                        ),
                        'name' => $HueData['name']
                            ?? IPS_GetName($ChildID),
                        'resource_id' => $ResourceID,
                        'resource_type' => $ResourceType
                    ];
                }
            }
        }

        return null;
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(
            file_get_contents(__DIR__ . '/form.json'),
            true
        );

        if (!is_array($form)) {
            return '{}';
        }

        $options = [];

        if ($this->LoadHW20Definitions()) {
            foreach (HW20_HUE_BRIDGES as $key => $bridge) {
                $options[] = [
                    'label' => $bridge['name'] ?? $key,
                    'value' => $key
                ];
            }
        }

        $form['elements'][0]['options'] = $options;

        return json_encode($form);
    }
}
