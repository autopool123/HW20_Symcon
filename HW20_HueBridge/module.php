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

// Zentrale HW20- und Hue-Definitionen ausdrücklich laden.
require_once __DIR__ . '/../libs/HW20_Definitions.php';
//einbinden weiterer Modulklassen
require_once __DIR__ . '/HW20_HueDeviceManager.php';
require_once __DIR__ . '/HW20_HueEventProcessor.php';
require_once __DIR__ . '/HW20_HueApi.php';
require_once __DIR__ . '/HW20_TeachManager.php';
require_once __DIR__ . '/HW20_HueControlManager.php';
require_once __DIR__ . '/../libs/HW20_GroupManager.php';

class HW20_HueBridge extends IPSModule 
// Die Klasse HW20_HueBridge erbt von der IP-Symcon-Basisklasse IPSModule.
{
    // Referenz auf den Hue DeviceManager
    private ?HW20_HueDeviceManager $DeviceManager = null;

    // Referenz auf den Hue EventProcessor
    private ?HW20_HueEventProcessor $EventProcessor = null;

    // Referenz auf die Hue-Api Klasse
    private ?HW20_HueApi $HueApi = null;
    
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

        $this->RegisterVariableString(
            'HueInventory',
            'Hue Inventory',
            '~TextBox',
            92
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

        if (!$this->LoadSecrets()) {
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

        // Hue API Objekt initialisieren
        $this->HueApi = new HW20_HueApi(
            fn(string $Key): ?array => $this->ResolveBridgeConfig($Key)
        );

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


    /**
     * Lädt die zentrale Hue-Konfiguration aus HW20_Secrets.
     *
     * @return bool TRUE bei erfolgreichem Laden
     */
    private function LoadSecrets(): bool
    {
        if (
            defined('HW20_HUE_BRIDGES')
            && is_array(HW20_HUE_BRIDGES)
            && count(HW20_HUE_BRIDGES) > 0
        ) {
            return true;
        }

        $categoryID = @IPS_GetObjectIDByIdent('globalObjects', 0);

        if ($categoryID === false) {
            $this->SendDebug('LoadSecrets', 'Kategorie globalObjects nicht gefunden.', 0);
            return false;
        }

        $scriptID = @IPS_GetObjectIDByIdent('HW20_Secrets', $categoryID);

        if ($scriptID === false) {
            $this->SendDebug('LoadSecrets', 'HW20_Secrets wurde nicht gefunden.', 0);
            return false;
        }

        $scriptFile = IPS_GetScriptFile($scriptID);

        if (!is_string($scriptFile) || $scriptFile === '') {
            $this->SendDebug('LoadSecrets', 'Dateiname von HW20_Secrets konnte nicht ermittelt werden.', 0);
            return false;
        }

        $scriptFilePath =
            rtrim(IPS_GetKernelDir(), '/\\')
            . DIRECTORY_SEPARATOR . 'scripts'
            . DIRECTORY_SEPARATOR . $scriptFile;

        if (!is_file($scriptFilePath)) {
            $this->SendDebug('LoadSecrets', 'Datei von HW20_Secrets nicht gefunden.', 0);
            return false;
        }

        try {
            include_once $scriptFilePath;
        } catch (Throwable $Exception) {
            $this->SendDebug(
                'LoadSecrets',
                'Fehler beim Laden von HW20_Secrets: ' . $Exception->getMessage(),
                0
            );
            return false;
        }

        $Loaded =
            defined('HW20_HUE_BRIDGES')
            && is_array(HW20_HUE_BRIDGES)
            && count(HW20_HUE_BRIDGES) > 0;

        $this->SendDebug(
            'LoadSecrets',
            $Loaded ? 'Hue-Konfiguration erfolgreich geladen.' : 'HW20_HUE_BRIDGES fehlt oder ist leer.',
            0
        );

        if (!$Loaded) {
            return false;
        }

        return true;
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

        if (!$this->LoadSecrets()) {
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
     * Stellt sicher, dass Definitionen und HueApi für den aktuellen
     * Modulaufruf initialisiert sind.
     *
     * @return bool
     */
    private function EnsureHueApi(): bool
    {
        if ($this->HueApi !== null) {
            return true;
        }

        if (!$this->LoadSecrets()) {
            $this->SendDebug(
                'EnsureHueApi',
                'HW20_Definitions konnten nicht geladen werden.',
                0
            );
            return false;
        }

        $this->HueApi = new HW20_HueApi(
            fn(string $Key): ?array => $this->ResolveBridgeConfig($Key)
        );

        return true;
    }


    /**
     * Führt eine Anfrage an die Hue Bridge API v2 aus.
     *
     * Die eigentliche Kommunikation übernimmt HW20_HueApi.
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


    // 1. Methode wurde aufgerufen
$this->SendDebug(
    'HueRequest',
    'Aufgerufen: ' . $BridgeKey . ' / ' . $Method . ' / ' . $ResourcePath,
    0
);

// 2. Zustand des Klassenobjekts prüfen
$this->SendDebug(
    'HueRequest',
    'HueApi-Objekt: ' . ($this->HueApi === null ? 'NULL' : 'INITIALISIERT'),
    0
);




        // Hue API Objekt bei Bedarf initialisieren
        if ($this->HueApi === null) {

            $this->HueApi = new HW20_HueApi(
                fn(string $Key): ?array => $this->ResolveBridgeConfig($Key)
            );

            $this->SendDebug(
                'HueRequest',
                'HW20_HueApi wurde neu initialisiert.',
                0
            );
        }

        return $this->HueApi->HueRequest(
            $BridgeKey,
            $Method,
            $ResourcePath,
            $Payload
        );
    }






    /**
     * Ruft mehrere Hue-API-Ressourcen einer Bridge nacheinander ab.
     *
     * Die eigentliche Verarbeitung übernimmt HW20_HueApi.
     *
     * @param string $BridgeKey
     * @param array $ResourcePaths
     * @return array
     */
    public function HueRequestMultiple(
        string $BridgeKey,
        array $ResourcePaths
    ): array {

        if ($this->HueApi === null) {
            return [
                'ok' => false,
                'bridge' => strtoupper(trim($BridgeKey)),
                'resources' => [],
                'errors' => [
                    'Hue API Objekt ist nicht initialisiert.'
                ]
            ];
        }

        return $this->HueApi->HueRequestMultiple(
            $BridgeKey,
            $ResourcePaths
        );
    }



    /**
     * Liest die drei Hue-Ressourcenbereiche einer Bridge für den
     * späteren Inventory-Aufbau aus.
     *
     * Diese Methode speichert keine Daten und verändert weder HueData
     * noch native Symcon-Variablen.
     *
     * @param string $BridgeKey
     * @return array
     */
    private function FetchBridgeInventory(string $BridgeKey): array
    {
        $BridgeKey = strtoupper(trim($BridgeKey));

        if ($BridgeKey === '') {
            return [
                'ok' => false,
                'bridge' => '',
                'devices' => [],
                'rooms' => [],
                'zones' => [],
                'errors' => ['BridgeKey darf nicht leer sein.']
            ];
        }

        if (!$this->EnsureHueApi()) {
            return [
                'ok' => false,
                'bridge' => $BridgeKey,
                'devices' => [],
                'rooms' => [],
                'zones' => [],
                'errors' => ['HueApi konnte nicht initialisiert werden.']
            ];
        }

        $Result = $this->HueRequestMultiple(
            $BridgeKey,
            ['device', 'room', 'zone']
        );

        if (empty($Result['ok'])) {
            return [
                'ok' => false,
                'bridge' => $BridgeKey,
                'devices' => [],
                'rooms' => [],
                'zones' => [],
                'errors' => is_array($Result['errors'] ?? null)
                    ? $Result['errors']
                    : ['Hue-Ressourcen konnten nicht vollständig abgerufen werden.']
            ];
        }

        $Resources = $Result['resources'] ?? [];

        foreach (['device', 'room', 'zone'] as $ResourceType) {
            if (
                !isset($Resources[$ResourceType])
                || !is_array($Resources[$ResourceType])
                || empty($Resources[$ResourceType]['ok'])
                || !isset($Resources[$ResourceType]['data'])
                || !is_array($Resources[$ResourceType]['data'])
            ) {
                return [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'devices' => [],
                    'rooms' => [],
                    'zones' => [],
                    'errors' => [
                        'Ungültige oder fehlende Antwort für Ressource: '
                        . $ResourceType
                    ]
                ];
            }
        }

        return [
            'ok' => true,
            'bridge' => $BridgeKey,
            'devices' => $Resources['device']['data'],
            'rooms' => $Resources['room']['data'],
            'zones' => $Resources['zone']['data'],
            'errors' => []
        ];
    }





    /**
     * Normalisiert und validiert die drei Hue-Ressourcenbereiche einer Bridge.
     *
     * @param array $Raw
     * @param array $BridgeConfig
     * @return array
     */
    private function NormalizeBridgeInventory(array $Raw, array $BridgeConfig): array
    {
        $BridgeKey = strtoupper(trim((string)($BridgeConfig['key'] ?? '')));

        if (
            empty($Raw['ok'])
            || !isset($Raw['devices'], $Raw['rooms'], $Raw['zones'])
            || !is_array($Raw['devices'])
            || !is_array($Raw['rooms'])
            || !is_array($Raw['zones'])
            || $BridgeKey === ''
        ) {
            return [
                'ok' => false,
                'errors' => ['Unvollständige Rohdaten oder Bridge-Konfiguration.']
            ];
        }

        $NormalizeReferences = static function (
            $References,
            string $FieldName
        ): array {
            if (!is_array($References)) {
                throw new InvalidArgumentException($FieldName . ' muss ein Array sein.');
            }

            $Normalized = [];

            foreach ($References as $Index => $Reference) {
                if (
                    !is_array($Reference)
                    || !is_string($Reference['rid'] ?? null)
                    || trim($Reference['rid']) === ''
                    || !is_string($Reference['rtype'] ?? null)
                    || trim($Reference['rtype']) === ''
                ) {
                    throw new InvalidArgumentException(
                        $FieldName . '[' . $Index . '] benötigt nichtleere rid- und rtype-Werte.'
                    );
                }

                $Normalized[] = [
                    'rid' => trim($Reference['rid']),
                    'rtype' => trim($Reference['rtype'])
                ];
            }

            return $Normalized;
        };

        try {
            $Devices = [];
            $DeviceIDs = [];

            foreach ($Raw['devices'] as $Index => $Device) {
                if (
                    !is_array($Device)
                    || !is_string($Device['id'] ?? null)
                    || trim($Device['id']) === ''
                ) {
                    throw new InvalidArgumentException(
                        'devices[' . $Index . '] besitzt keine gültige id.'
                    );
                }

                $ID = trim($Device['id']);
                if (isset($DeviceIDs[$ID])) {
                    throw new InvalidArgumentException('Doppelte Device-ID: ' . $ID);
                }
                $DeviceIDs[$ID] = true;

                $Metadata = $Device['metadata'] ?? [];
                $ProductData = $Device['product_data'] ?? [];

                if (!is_array($Metadata) || !is_array($ProductData)) {
                    throw new InvalidArgumentException(
                        'Ungültige metadata/product_data-Struktur bei Device ' . $ID
                    );
                }

                $Name = $Metadata['name'] ?? null;
                if (!is_string($Name) || trim($Name) === '') {
                    throw new InvalidArgumentException(
                        'Device ' . $ID . ' besitzt keinen gültigen Namen.'
                    );
                }

                $Entry = [
                    'id' => $ID,
                    'name' => trim($Name),
                    'services' => $NormalizeReferences(
                        $Device['services'] ?? null,
                        'Device ' . $ID . ' services'
                    )
                ];

                if (isset($Device['id_v1']) && is_string($Device['id_v1']) && trim($Device['id_v1']) !== '') {
                    $Entry['id_v1'] = trim($Device['id_v1']);
                }
                if (isset($Metadata['archetype']) && is_string($Metadata['archetype']) && trim($Metadata['archetype']) !== '') {
                    $Entry['archetype'] = trim($Metadata['archetype']);
                }

                $OptionalProductFields = [
                    'manufacturer_name' => 'manufacturer',
                    'product_name' => 'product_name',
                    'model_id' => 'model_id',
                    'product_archetype' => 'product_archetype',
                    'software_version' => 'software_version'
                ];

                foreach ($OptionalProductFields as $SourceField => $TargetField) {
                    if (
                        isset($ProductData[$SourceField])
                        && is_string($ProductData[$SourceField])
                        && trim($ProductData[$SourceField]) !== ''
                    ) {
                        $Entry[$TargetField] = trim($ProductData[$SourceField]);
                    }
                }

                $Devices[] = $Entry;
            }

            $NormalizeGroups = static function (
                array $Resources,
                string $ResourceName
            ) use ($NormalizeReferences): array {
                $Entries = [];
                $IDs = [];

                foreach ($Resources as $Index => $Resource) {
                    if (
                        !is_array($Resource)
                        || !is_string($Resource['id'] ?? null)
                        || trim($Resource['id']) === ''
                    ) {
                        throw new InvalidArgumentException(
                            $ResourceName . '[' . $Index . '] besitzt keine gültige id.'
                        );
                    }

                    $ID = trim($Resource['id']);
                    if (isset($IDs[$ID])) {
                        throw new InvalidArgumentException(
                            'Doppelte ' . $ResourceName . '-ID: ' . $ID
                        );
                    }
                    $IDs[$ID] = true;

                    $Metadata = $Resource['metadata'] ?? [];
                    if (!is_array($Metadata)) {
                        throw new InvalidArgumentException(
                            'Ungültige metadata-Struktur bei ' . $ResourceName . ' ' . $ID
                        );
                    }

                    $Name = $Metadata['name'] ?? null;
                    if (!is_string($Name) || trim($Name) === '') {
                        throw new InvalidArgumentException(
                            $ResourceName . ' ' . $ID . ' besitzt keinen gültigen Namen.'
                        );
                    }

                    $Entry = [
                        'id' => $ID,
                        'name' => trim($Name),
                        'children' => $NormalizeReferences(
                            $Resource['children'] ?? null,
                            $ResourceName . ' ' . $ID . ' children'
                        )
                    ];

                    if (isset($Resource['id_v1']) && is_string($Resource['id_v1']) && trim($Resource['id_v1']) !== '') {
                        $Entry['id_v1'] = trim($Resource['id_v1']);
                    }

                    $Entries[] = $Entry;
                }

                return $Entries;
            };

            return [
                'ok' => true,
                'data' => [
                    'name' => trim((string)($BridgeConfig['name'] ?? $BridgeKey)),
                    'ip' => trim((string)($BridgeConfig['ip'] ?? '')),
                    'devices' => $Devices,
                    'rooms' => $NormalizeGroups($Raw['rooms'], 'Room'),
                    'zones' => $NormalizeGroups($Raw['zones'], 'Zone')
                ],
                'errors' => []
            ];
        } catch (Throwable $Exception) {
            return [
                'ok' => false,
                'errors' => [$Exception->getMessage()]
            ];
        }
    }


    /**
     * Ruft alle ausgewählten Bridges ab, normalisiert und validiert das
     * vollständige Ergebnis und ersetzt HueInventory erst danach.
     *
     * Ohne Bridge-Key werden alle konfigurierten Bridges aktualisiert.
     * Mit Bridge-Key wird nur diese Bridge aktualisiert; andere Einträge
     * aus dem vorhandenen Inventory bleiben erhalten.
     *
     * @param string|null $SelectedBridge
     * @return array
     */
    private function UpdateHueInventory(?string $SelectedBridge = null): array
    {
        if (!$this->LoadSecrets()) {
            return [
                'ok' => false,
                'errors' => ['Hue-Bridge-Konfiguration konnte nicht geladen werden.']
            ];
        }

        if (!defined('HW20_HUE_BRIDGES') || !is_array(HW20_HUE_BRIDGES) || count(HW20_HUE_BRIDGES) === 0) {
            return [
                'ok' => false,
                'errors' => ['Es sind keine Hue-Bridges konfiguriert.']
            ];
        }

        $SelectedBridge = $SelectedBridge !== null
            ? strtoupper(trim($SelectedBridge))
            : null;

        if ($SelectedBridge !== null && $SelectedBridge === '') {
            return [
                'ok' => false,
                'errors' => ['Der angegebene Bridge-Key ist leer.']
            ];
        }

        $BridgeKeys = $SelectedBridge !== null
            ? [$SelectedBridge]
            : array_map('strval', array_keys(HW20_HUE_BRIDGES));

        foreach ($BridgeKeys as $BridgeKey) {
            if (!isset(HW20_HUE_BRIDGES[$BridgeKey])) {
                return [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'errors' => ['Unbekannter Bridge-Key.']
                ];
            }
        }

        $InventoryID = $this->GetIDForIdent('HueInventory');
        $ExistingJSON = GetValueString($InventoryID);
        $Existing = [];

        if (trim($ExistingJSON) !== '') {
            $Existing = json_decode($ExistingJSON, true);

            if (
                !is_array($Existing)
                || ($Existing['version'] ?? null) !== 1
                || !isset($Existing['bridges'])
                || !is_array($Existing['bridges'])
            ) {
                return [
                    'ok' => false,
                    'errors' => ['Vorhandenes HueInventory ist ungültig oder hat eine nicht unterstützte Version. Es wurde nichts überschrieben.']
                ];
            }
        }

        $NewBridges = $SelectedBridge === null
            ? []
            : ($Existing['bridges'] ?? []);

        $Counts = [];

        foreach ($BridgeKeys as $BridgeKey) {
            $Config = $this->ResolveBridgeConfig($BridgeKey);
            if ($Config === null) {
                return [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'errors' => ['Bridge-Konfiguration konnte nicht aufgelöst werden. Es wurde nichts gespeichert.']
                ];
            }

            $Raw = $this->FetchBridgeInventory($BridgeKey);
            if (empty($Raw['ok'])) {
                return [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'errors' => $Raw['errors'] ?? ['Hue-Ressourcen konnten nicht abgerufen werden.'],
                    'saved' => false
                ];
            }

            $Normalized = $this->NormalizeBridgeInventory($Raw, $Config);
            if (empty($Normalized['ok'])) {
                return [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'errors' => $Normalized['errors'] ?? ['Inventory-Validierung fehlgeschlagen.'],
                    'saved' => false
                ];
            }

            $NewBridges[$BridgeKey] = $Normalized['data'];
            $Counts[$BridgeKey] = [
                'devices' => count($Normalized['data']['devices']),
                'rooms' => count($Normalized['data']['rooms']),
                'zones' => count($Normalized['data']['zones'])
            ];
        }

        $Inventory = [
            'version' => 1,
            'updated' => date('c'),
            'definitions' => [
                'bridge_mapping_constant' => 'HW20_HUE_BRIDGES',
                'bridges' => array_values(array_keys($NewBridges))
            ],
            'bridges' => $NewBridges
        ];

        $JSON = json_encode(
            $Inventory,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );

        if ($JSON === false) {
            return [
                'ok' => false,
                'errors' => ['HueInventory konnte nicht als JSON kodiert werden: ' . json_last_error_msg()],
                'saved' => false
            ];
        }

        SetValueString($InventoryID, $JSON);

        return [
            'ok' => true,
            'saved' => true,
            'updated' => $Inventory['updated'],
            'bridges' => $Counts,
            'bridge_count' => count($NewBridges)
        ];
    }


    /**
     * Prüft die zentrale Hue-Konfiguration aller eingetragenen Bridges.
     */
    private function TestHueEnvironment(): void
    {
        $this->SendDebug('HueEnvironment', 'Hue Environment Test gestartet.', 0);

        if (!$this->LoadSecrets()) {
            $this->SendDebug('HueEnvironment', 'FEHLER: Hue Secrets konnten nicht geladen werden.', 0);
            return;
        }

        foreach (array_keys(HW20_HUE_BRIDGES) as $BridgeKey) {
            $Config = $this->ResolveBridgeConfig((string)$BridgeKey);

            if ($Config === null) {
                $this->SendDebug(
                    'HueEnvironment',
                    'FEHLER: Bridge ' . $BridgeKey . ' konnte nicht geladen werden.',
                    0
                );
                continue;
            }

            $this->SendDebug(
                'HueEnvironment',
                'Bridge ' . $BridgeKey . ' erfolgreich konfiguriert: '
                . $Config['name'] . ' (' . $Config['ip'] . ')',
                0
            );
        }

        $this->SendDebug('HueEnvironment', 'Hue Environment Test abgeschlossen.', 0);
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'TestHueEnvironment':
                $this->TestHueEnvironment();
                return;

            case 'APIRequest':
                if (!is_string($Value)) {
                    return;
                }

                $Request = json_decode($Value, true);

                if (!is_array($Request)) {
                    $Result = [
                        'ok' => false,
                        'error' => 'Ungültiges JSON im API-Auftrag.'
                    ];
                } else {
                    $Result = $this->ProcessAPIRequest($Request);
                }

                $JSON = json_encode(
                    $Result,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                );

                SetValueString(
                    $this->GetIDForIdent('APIResponse'),
                    $JSON !== false ? $JSON : '{}'
                );
                return;

            default:
                return;
        }
    }


    /**
     * Verarbeitet einen dekodierten API-Auftrag.
     *
     * Die Reihenfolge der unterstützten Kommandos bleibt bewusst erhalten:
     * teach_groups, prepare_teach_participants, read_teach_states,
     * resources und anschließend die allgemeine Einzelabfrage.
     *
     * @param array $Request
     * @return array
     */
    private function ProcessAPIRequest(array $Request): array
    {
        $BridgeKey = (string)($Request['bridge'] ?? '');

        // Das erste vorhandene Kommando gemäß der festgelegten Priorität ermitteln.
        $Command = null;

        foreach (
            [
                'teach_groups',
                'prepare_teach_participants',
                'read_teach_states',
                'teach_hue_scene',
                'set_zone_safe',
                'test_fetch_inventory',
                'update_inventory',
                'resources'
            ] as $Candidate
        ) {
            if (array_key_exists($Candidate, $Request)) {
                $Command = $Candidate;
                break;
            }
        }

        switch ($Command) {
            // Lesender Teach-Test: HW20-Gruppen und Teilnehmer auflösen.
            case 'teach_groups':
                $GroupIDs = $Request['teach_groups'];

                if (!is_array($GroupIDs)) {
                    return [
                        'ok' => false,
                        'error' => 'teach_groups muss ein Array von Gruppen-IDs sein.'
                    ];
                }

                $TeachManager = new HW20_TeachManager();
                return $TeachManager->TeachGroups($GroupIDs);


            // Lesender Teach-Test: Teilnehmer-Stammdaten aus HueData aufbereiten.
            case 'prepare_teach_participants':
                $GroupIDs = $Request['prepare_teach_participants'];

                if (!is_array($GroupIDs)) {
                    return [
                        'ok' => false,
                        'error' => 'prepare_teach_participants muss ein Array von Gruppen-IDs sein.'
                    ];
                }

                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'error' => 'HueApi konnte nicht initialisiert werden.'
                    ];
                }

                $TeachManager = new HW20_TeachManager($this->HueApi);
                return $TeachManager->PrepareTeachParticipants($GroupIDs);


            // Live-Zustände für Teach-Teilnehmer lesen (ausschließlich GET).
            case 'read_teach_states':
                $GroupIDs = $Request['read_teach_states'];

                if (!is_array($GroupIDs)) {
                    return [
                        'ok' => false,
                        'error' => 'read_teach_states muss ein Array von Gruppen-IDs sein.'
                    ];
                }

                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'error' => 'HueApi konnte nicht initialisiert werden.'
                    ];
                }

                $TeachManager = new HW20_TeachManager($this->HueApi);
                return $TeachManager->ReadTeachStates($GroupIDs);


            // Rückgabebasierter Hue-Szenen-Teach-Test ohne Dateipersistenz.
            case 'teach_hue_scene':
                $TeachRequest = $Request['teach_hue_scene'];

                if (!is_array($TeachRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'teach_hue_scene muss ein Objekt mit scene_variable_id, group_ids, scene_name und slot enthalten.'
                    ];
                }

                $SceneVariableID = $TeachRequest['scene_variable_id'] ?? null;
                $GroupIDs = $TeachRequest['group_ids'] ?? null;
                $SceneName = $TeachRequest['scene_name'] ?? null;
                $Slot = $TeachRequest['slot'] ?? null;

                if (!is_int($SceneVariableID) || $SceneVariableID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'scene_variable_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if (!is_array($GroupIDs)) {
                    return [
                        'ok' => false,
                        'error' => 'group_ids muss ein Array von HW20-Gruppen-IDs sein.'
                    ];
                }

                if ($SceneName !== null && !is_string($SceneName)) {
                    return [
                        'ok' => false,
                        'error' => 'scene_name muss ein String oder null sein.'
                    ];
                }

                if ($Slot !== null && (!is_int($Slot) || $Slot < 1)) {
                    return [
                        'ok' => false,
                        'error' => 'slot muss eine positive Integer-Zahl oder null sein.'
                    ];
                }

                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'error' => 'HueApi konnte nicht initialisiert werden.'
                    ];
                }

                $TeachManager = new HW20_TeachManager($this->HueApi);
                return $TeachManager->TeachHueScene(
                    $SceneVariableID,
                    $SceneName,
                    $Slot,
                    $GroupIDs
                );


            // Sichere Steuerung einer Hue-Zone über ihre Symcon-HueData.
            case 'set_zone_safe':
                $ZoneRequest = $Request['set_zone_safe'];

                if (!is_array($ZoneRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'set_zone_safe muss ein Objekt mit zone_object_id und settings enthalten.'
                    ];
                }

                $ZoneObjectID = $ZoneRequest['zone_object_id'] ?? null;
                $Settings = $ZoneRequest['settings'] ?? null;

                if (!is_int($ZoneObjectID) || $ZoneObjectID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'zone_object_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if (!is_array($Settings)) {
                    return [
                        'ok' => false,
                        'error' => 'settings muss ein Array sein.'
                    ];
                }

                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'error' => 'HueApi konnte nicht initialisiert werden.'
                    ];
                }

                $ControlManager = new HW20_HueControlManager($this->HueApi);
                return $ControlManager->SetZoneSafe($ZoneObjectID, $Settings);


            // Lesender Laufzeittest der Inventory-Ressourcen ohne Speicherung.
            case 'test_fetch_inventory':
                if (($Request['test_fetch_inventory'] ?? null) !== true) {
                    return [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'errors' => ['test_fetch_inventory muss true sein.']
                    ];
                }

                if (trim($BridgeKey) === '') {
                    return [
                        'ok' => false,
                        'bridge' => '',
                        'errors' => ['bridge muss einen gültigen BridgeKey enthalten.']
                    ];
                }

                return $this->FetchBridgeInventory($BridgeKey);


            // Normalisiert, validiert und speichert das Multi-Bridge-Inventory.
            case 'update_inventory':
                if (($Request['update_inventory'] ?? null) !== true) {
                    return [
                        'ok' => false,
                        'errors' => ['update_inventory muss true sein.'],
                        'saved' => false
                    ];
                }

                return $this->UpdateHueInventory(
                    array_key_exists('bridge', $Request)
                        ? (string)$Request['bridge']
                        : null
                );


            // Sammelabfrage: mehrere GET-Ressourcen in einem Modulaufruf.
            case 'resources':
                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'resources' => [],
                        'errors' => ['HueApi konnte nicht initialisiert werden.']
                    ];
                }

                $ResourcePaths = $Request['resources'];
                $Method = strtoupper(trim((string)($Request['method'] ?? 'GET')));

                if ($Method !== 'GET') {
                    return [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'resources' => [],
                        'errors' => ['Sammelabfragen unterstützen ausschließlich GET.']
                    ];
                }

                if (!is_array($ResourcePaths)) {
                    return [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'resources' => [],
                        'errors' => ['resources muss ein Array von Resource-Pfaden sein.']
                    ];
                }

                return $this->HueRequestMultiple(
                    $BridgeKey,
                    $ResourcePaths
                );


            // Bisherige allgemeine Einzelabfrage bleibt vollständig kompatibel.
            default:
                $Method = (string)($Request['method'] ?? 'GET');
                $ResourcePath = (string)($Request['resource'] ?? '');
                $Payload = $Request['payload'] ?? null;

                if ($Payload !== null && !is_array($Payload)) {
                    return [
                        'ok' => false,
                        'error' => 'Payload muss ein Array oder null sein.'
                    ];
                }

                return $this->HueRequest(
                    $BridgeKey,
                    $Method,
                    $ResourcePath,
                    $Payload
                );
        }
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
        if (!$this->LoadSecrets()) {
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

        if ($this->LoadSecrets()) {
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
