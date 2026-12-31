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
require_once __DIR__ . '/HW20_HueProvisioningManager.php';
require_once __DIR__ . '/HW20_HueEventProcessor.php';
require_once __DIR__ . '/HW20_HueApi.php';
require_once __DIR__ . '/HW20_TeachManager.php';
require_once __DIR__ . '/HW20_HueControlManager.php';
require_once __DIR__ . '/HW20_HueCapabilityManager.php';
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
        // HueInventory und HueCapabilities gehören zentral zu HW20_Core.
        // Diese Bridge-Instanz hält ausschließlich ihre API-Kommunikationsvariablen.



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

        // Bridge-Definitionen erst nach dem separaten Laden der Secrets initialisieren.
        if (!HW20_InitializeHueBridgeDefinitions()) {
            $this->SendDebug(
                'LoadSecrets',
                'Bridge-Konfiguration konnte nicht initialisiert werden. Prüfe die benötigten Konstanten in HW20_Secrets.',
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

                    // Hue liefert die Service-Referenzen von Rooms und Zones
                    // getrennt von den Child-Referenzen.
                    if (array_key_exists('services', $Resource)) {
                        $Entry['services'] = $NormalizeReferences(
                            $Resource['services'],
                            $ResourceName . ' ' . $ID . ' services'
                        );
                    }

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
     * Prüft die vollständige Struktur eines vorhandenen HueInventory.
     * Zusätzliche Felder bleiben erlaubt; Objekte und Listen werden anhand
     * des JSON-Typs unterschieden.
     */
    private function ValidateHueInventory($Inventory): array
    {
        try {
            if (!is_object($Inventory) || ($Inventory->version ?? null) !== 1) {
                throw new InvalidArgumentException('Inventory muss ein JSON-Objekt der Version 1 sein.');
            }

            if (!isset($Inventory->updated) || !is_string($Inventory->updated)) {
                throw new InvalidArgumentException('updated fehlt oder ist kein Zeitstempel.');
            }
            $Timestamp = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $Inventory->updated);
            $DateErrors = DateTimeImmutable::getLastErrors();
            if ($Timestamp === false || ($DateErrors !== false && (
                $DateErrors['warning_count'] > 0 || $DateErrors['error_count'] > 0
            ))) {
                throw new InvalidArgumentException('updated muss ein ISO-8601-Zeitstempel mit Zeitzone sein.');
            }

            if (
                !isset($Inventory->definitions)
                || !is_object($Inventory->definitions)
                || ($Inventory->definitions->bridge_mapping_constant ?? null) !== 'HW20_HUE_BRIDGES'
                || !isset($Inventory->definitions->bridges)
                || !is_array($Inventory->definitions->bridges)
            ) {
                throw new InvalidArgumentException('definitions ist unvollständig oder ungültig.');
            }

            $DefinedKeys = [];
            foreach ($Inventory->definitions->bridges as $Index => $Key) {
                if (!is_int($Index) || $Index !== count($DefinedKeys)
                    || !is_string($Key) || trim($Key) === ''
                    || in_array($Key, $DefinedKeys, true)) {
                    throw new InvalidArgumentException('definitions.bridges muss eine Liste eindeutiger Bridge-Keys sein.');
                }
                $DefinedKeys[] = $Key;
            }

            if (!isset($Inventory->bridges) || !is_object($Inventory->bridges)) {
                throw new InvalidArgumentException('bridges muss ein JSON-Objekt sein.');
            }
            $BridgeRecords = get_object_vars($Inventory->bridges);
            $ActualKeys = array_keys($BridgeRecords);
            $ExpectedKeys = $DefinedKeys;
            sort($ActualKeys);
            sort($ExpectedKeys);
            if ($ActualKeys !== $ExpectedKeys) {
                throw new InvalidArgumentException('definitions.bridges stimmt nicht mit den Bridge-Datensätzen überein.');
            }

            $ValidateRefs = static function ($Refs, string $Field): void {
                if (!is_array($Refs)) {
                    throw new InvalidArgumentException($Field . ' muss eine Liste sein.');
                }
                foreach ($Refs as $Index => $Ref) {
                    if (!is_object($Ref) || !isset($Ref->rid, $Ref->rtype)
                        || !is_string($Ref->rid) || trim($Ref->rid) === ''
                        || !is_string($Ref->rtype) || trim($Ref->rtype) === '') {
                        throw new InvalidArgumentException($Field . '[' . $Index . '] benötigt nichtleere rid- und rtype-Werte.');
                    }
                }
            };

            foreach ($BridgeRecords as $BridgeKey => $Bridge) {
                if (!is_object($Bridge)) {
                    throw new InvalidArgumentException('Bridge ' . $BridgeKey . ' muss ein JSON-Objekt sein.');
                }
                foreach (['name', 'ip'] as $Field) {
                    if (!isset($Bridge->$Field) || !is_string($Bridge->$Field) || trim($Bridge->$Field) === '') {
                        throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': ungültiges Feld ' . $Field . '.');
                    }
                }

                foreach (['devices', 'rooms', 'zones'] as $Type) {
                    if (!isset($Bridge->$Type) || !is_array($Bridge->$Type)) {
                        throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': ' . $Type . ' muss eine Liste sein.');
                    }
                    $IDs = [];
                    foreach ($Bridge->$Type as $Index => $Resource) {
                        if (!is_object($Resource) || !isset($Resource->id, $Resource->name)
                            || !is_string($Resource->id) || trim($Resource->id) === ''
                            || !is_string($Resource->name) || trim($Resource->name) === '') {
                            throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': ' . $Type . '[' . $Index . '] benötigt id und name.');
                        }
                        if (in_array($Resource->id, $IDs, true)) {
                            throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': doppelte ID in ' . $Type . ': ' . $Resource->id);
                        }
                        $IDs[] = $Resource->id;

                        $RefField = $Type === 'devices' ? 'services' : 'children';
                        if (!property_exists($Resource, $RefField)) {
                            throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': ' . $Type . '[' . $Index . '] benötigt ' . $RefField . '.');
                        }
                        $ValidateRefs($Resource->$RefField, 'Bridge ' . $BridgeKey . ' ' . $Type . '[' . $Index . '] ' . $RefField);

                        foreach (['id_v1', 'archetype', 'manufacturer', 'product_name', 'model_id', 'product_archetype', 'software_version'] as $Optional) {
                            if (property_exists($Resource, $Optional) && $Resource->$Optional !== null
                                && (!is_string($Resource->$Optional) || trim($Resource->$Optional) === '')) {
                                throw new InvalidArgumentException('Bridge ' . $BridgeKey . ': ungültiges optionales Feld ' . $Optional . '.');
                            }
                        }
                    }
                }
            }

            return ['ok' => true, 'errors' => []];
        } catch (Throwable $Exception) {
            return ['ok' => false, 'errors' => [$Exception->getMessage()]];
        }
    }


    /**
     * Ermittelt eine frameworkweite Datenvariable der zentralen HW20_Core-Instanz.
     * Es muss genau eine Core-Instanz vorhanden sein; eine mehrdeutige Zuordnung
     * wird bewusst nicht durch eine beliebige Instanz aufgelöst.
     *
     * @param string $Ident
     * @return int
     */
    private function GetCoreDataVariableID(string $Ident): int
    {
        $CoreInstances = IPS_GetInstanceListByModuleID('{9B403F7F-29CA-4EF8-263E-DD8F896F56E8}');

        if (count($CoreInstances) !== 1) {
            throw new RuntimeException(
                'Es muss genau eine HW20_Core-Instanz vorhanden sein. Gefunden: '
                . count($CoreInstances)
            );
        }

        $VariableID = @IPS_GetObjectIDByIdent($Ident, $CoreInstances[0]);
        if ($VariableID === false) {
            throw new RuntimeException(
                'Zentrale HW20_Core-Datenvariable nicht gefunden: ' . $Ident
            );
        }

        return $VariableID;
    }


    /**
     * Aktualisiert alle konfigurierten Bridges oder gezielt eine Bridge.
     * Bei einer Teilaktualisierung wird das vollständige vorhandene Inventory
     * geprüft, bevor unveränderte Bridge-Datensätze übernommen werden.
     * Ein vollständiger Neuaufbau benötigt den alten Inhalt nicht.
     */
    private function UpdateHueInventory(?string $SelectedBridge = null): array
    {
        $Failure = static function (array $Errors, ?string $Bridge = null): array {
            $Result = ['ok' => false, 'saved' => false, 'errors' => $Errors];
            if ($Bridge !== null) {
                $Result['bridge'] = $Bridge;
            }
            return $Result;
        };

        if (!$this->LoadSecrets()) {
            return $Failure(['Hue-Bridge-Konfiguration konnte nicht geladen werden.']);
        }
        if (!defined('HW20_HUE_BRIDGES') || !is_array(HW20_HUE_BRIDGES) || count(HW20_HUE_BRIDGES) === 0) {
            return $Failure(['Es sind keine Hue-Bridges konfiguriert.']);
        }

        $SelectedBridge = $SelectedBridge !== null ? strtoupper(trim($SelectedBridge)) : null;
        if ($SelectedBridge !== null && $SelectedBridge === '') {
            return $Failure(['Der angegebene Bridge-Key ist leer.']);
        }

        $BridgeKeys = $SelectedBridge !== null
            ? [$SelectedBridge]
            : array_map('strval', array_keys(HW20_HUE_BRIDGES));

        foreach ($BridgeKeys as $BridgeKey) {
            if (!isset(HW20_HUE_BRIDGES[$BridgeKey])) {
                return $Failure(['Unbekannter Bridge-Key.'], $BridgeKey);
            }
        }

        $InventoryID = $this->GetCoreDataVariableID('HueInventory');
        $ExistingJSON = GetValueString($InventoryID);
        $Existing = [];

        // Bei gezielten Updates werden bestehende Bridge-Datensätze erhalten.
        // Ein leeres Inventory ist für den initialen gezielten Aufbau zulässig.
        if ($SelectedBridge !== null && trim($ExistingJSON) !== '') {
            $ExistingObject = json_decode($ExistingJSON);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return $Failure(['Vorhandenes HueInventory enthält ungültiges JSON. Es wurde nichts überschrieben.']);
            }

            $Validation = $this->ValidateHueInventory($ExistingObject);
            if (empty($Validation['ok'])) {
                return $Failure(array_merge(
                    ['Vorhandenes HueInventory ist ungültig. Es wurde nichts überschrieben.'],
                    $Validation['errors'] ?? []
                ));
            }

            $Existing = json_decode($ExistingJSON, true);
            if (!is_array($Existing)) {
                return $Failure(['Vorhandenes HueInventory konnte nicht übernommen werden.']);
            }
        }

        $NewBridges = $SelectedBridge === null ? [] : ($Existing['bridges'] ?? []);
        $Counts = [];

        foreach ($BridgeKeys as $BridgeKey) {
            $Config = $this->ResolveBridgeConfig($BridgeKey);
            if ($Config === null) {
                return $Failure(['Bridge-Konfiguration konnte nicht aufgelöst werden.'], $BridgeKey);
            }

            $Raw = $this->FetchBridgeInventory($BridgeKey);
            if (empty($Raw['ok'])) {
                return $Failure($Raw['errors'] ?? ['Hue-Ressourcen konnten nicht abgerufen werden.'], $BridgeKey);
            }

            $Normalized = $this->NormalizeBridgeInventory($Raw, $Config);
            if (empty($Normalized['ok'])) {
                return $Failure($Normalized['errors'] ?? ['Inventory-Validierung fehlgeschlagen.'], $BridgeKey);
            }

            $NewBridges[$BridgeKey] = $Normalized['data'];
            $Counts[$BridgeKey] = [
                'devices' => count($Normalized['data']['devices']),
                'rooms' => count($Normalized['data']['rooms']),
                'zones' => count($Normalized['data']['zones'])
            ];
        }

        // Capability-Bestand getrennt vom Inventory laden. Vorhandene
        // Light-IDs werden wiederverwendet; nur neue Light-IDs werden abgefragt.
        $CapabilitiesID = $this->GetCoreDataVariableID('HueCapabilities');
        $ExistingCapabilitiesJSON = GetValueString($CapabilitiesID);
        $ExistingCapabilities = [];
        if (trim($ExistingCapabilitiesJSON) !== '') {
            $DecodedCapabilities = json_decode($ExistingCapabilitiesJSON, true);
            if (
                !is_array($DecodedCapabilities)
                || ($DecodedCapabilities['schema_version'] ?? null) !== HW20_HueCapabilityManager::SCHEMA_VERSION
                || !is_array($DecodedCapabilities['bridges'] ?? null)
            ) {
                return $Failure(['Vorhandene HueCapabilities sind ungültig. Es wurde nichts überschrieben.']);
            }
            $ExistingCapabilities = $DecodedCapabilities['bridges'];
        }

        $CapabilityManager = new HW20_HueCapabilityManager();
        foreach ($BridgeKeys as $BridgeKey) {
            $CapabilityResult = $CapabilityManager->BuildBridgeCapabilities(
                $BridgeKey,
                $NewBridges[$BridgeKey],
                $ExistingCapabilities[$BridgeKey] ?? [],
                fn(string $ResourceID): array => $this->HueRequest(
                    $BridgeKey,
                    'GET',
                    'light/' . $ResourceID
                )
            );

            if (empty($CapabilityResult['ok'])) {
                return $Failure(
                    $CapabilityResult['errors'] ?? ['HueCapabilities konnten nicht vollständig ermittelt werden.'],
                    $BridgeKey
                );
            }
            $ExistingCapabilities[$BridgeKey] = $CapabilityResult['bridge'];
        }

        $CapabilityBridges = [];
        foreach ($BridgeKeys as $BridgeKey) {
            $CapabilityBridges[$BridgeKey] = $ExistingCapabilities[$BridgeKey];
        }
        if ($SelectedBridge !== null) {
            foreach ($ExistingCapabilities as $BridgeKey => $BridgeCapabilities) {
                if (!isset($CapabilityBridges[$BridgeKey])) {
                    $CapabilityBridges[$BridgeKey] = $BridgeCapabilities;
                }
            }
        }

        $CapabilitiesDocument = [
            'schema_version' => HW20_HueCapabilityManager::SCHEMA_VERSION,
            'generated_at' => date('c'),
            'bridges' => $CapabilityBridges
        ];
        $CapabilitiesJSON = json_encode(
            $CapabilitiesDocument,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
        if ($CapabilitiesJSON === false) {
            return $Failure(['HueCapabilities konnten nicht als JSON kodiert werden: ' . json_last_error_msg()]);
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

        $JSON = json_encode($Inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($JSON === false) {
            return $Failure(['HueInventory konnte nicht als JSON kodiert werden: ' . json_last_error_msg()]);
        }
        // Capability-JSON zuerst schreiben. Bei einem Fehler bleibt das Inventory unangetastet.
        if (!SetValueString($CapabilitiesID, $CapabilitiesJSON)) {
            return $Failure(['HueCapabilities konnten nicht in die Symcon-Variable geschrieben werden.']);
        }
        if (!SetValueString($InventoryID, $JSON)) {
            // Bei fehlgeschlagenem Inventory-Schreiben den vorherigen
            // Capability-Bestand wiederherstellen.
            if (!SetValueString($CapabilitiesID, $ExistingCapabilitiesJSON)) {
                $this->SendDebug(
                    'HueCapabilities',
                    'WARNUNG: Capability-Rollback nach fehlgeschlagenem Inventory-Schreiben nicht erfolgreich.',
                    0
                );
            }
            return $Failure(['HueInventory konnte nicht in die Symcon-Variable geschrieben werden.']);
        }

        // Nach erfolgreichem Inventory-Speichern die betroffenen Bridges provisionieren.
        // Ein Provisionierungsfehler macht das gespeicherte Inventory nicht rückgängig.
        $ProvisioningResults = [];
        $ProvisioningManager = new HW20_HueProvisioningManager();

        foreach ($BridgeKeys as $BridgeKey) {
            try {
                $ProvisioningResults[$BridgeKey] = $ProvisioningManager->ProvisionBridge(
                    $BridgeKey,
                    $NewBridges[$BridgeKey],
                    fn(string $Key, array $Paths): array => $this->HueRequestMultiple($Key, $Paths),
                    $CapabilityBridges[$BridgeKey]
                );
            } catch (Throwable $Exception) {
                $ProvisioningResults[$BridgeKey] = [
                    'ok' => false,
                    'bridge' => $BridgeKey,
                    'errors' => [$Exception->getMessage()]
                ];
                $this->SendDebug('Hue Provisioning', $BridgeKey . ': ' . $Exception->getMessage(), 0);
            }
        }

        // Kompakte, requestunabhängige Übersicht aus dem gespeicherten Inventory
        // und der aktuellen Symcon-Objektstruktur erzeugen.
        $ProvisioningOverview = [];
        $OverviewErrors = [];
        $OverviewBridgeKeys = array_keys($NewBridges);
        sort($OverviewBridgeKeys, SORT_STRING);
        foreach ($OverviewBridgeKeys as $BridgeKey) {
            try {
                $ProvisioningOverview[$BridgeKey] = $ProvisioningManager->BuildProvisioningOverview(
                    $BridgeKey,
                    $NewBridges[$BridgeKey]
                );
            } catch (Throwable $Exception) {
                $OverviewErrors[] = $BridgeKey . ': ' . $Exception->getMessage();
                $this->SendDebug('Hue Provisioning Overview', $BridgeKey . ': ' . $Exception->getMessage(), 0);
            }
        }

        $OverviewSaved = false;
        if ($OverviewErrors === [] && count($ProvisioningOverview) === count($OverviewBridgeKeys)) {
            $OverviewJSON = json_encode(
                $ProvisioningOverview,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            if ($OverviewJSON !== false) {
                $OverviewID = $this->GetCoreDataVariableID('HueProvisioningOverview');
                $OverviewSaved = SetValueString($OverviewID, $OverviewJSON);
                if (!$OverviewSaved) {
                    $OverviewErrors[] = 'HueProvisioningOverview konnte nicht in die Symcon-Variable geschrieben werden.';
                }
            } else {
                $OverviewErrors[] = 'HueProvisioningOverview konnte nicht als JSON kodiert werden: ' . json_last_error_msg();
            }
        }

        $ProvisioningOK = count(array_filter(
            $ProvisioningResults,
            static fn(array $Result): bool => !empty($Result['ok'])
        )) === count($ProvisioningResults);

        return [
            'ok' => true,
            'saved' => true,
            'updated' => $Inventory['updated'],
            'bridges' => $Counts,
            'bridge_count' => count($NewBridges),
            'provisioning_ok' => $ProvisioningOK,
            'provisioning' => $ProvisioningResults,
            'overview_saved' => $OverviewSaved,
            'overview_errors' => $OverviewErrors
        ];
    }


    /**
     * Prüft die zentrale Hue-Konfiguration aller eingetragenen Bridges.
     */
    /**
     * Liest den gespeicherten Capability-Bestand einer Bridge.
     * Der ProvisioningManager erhält die Daten als Argument und greift nicht
     * selbst auf Symcon-Variablen zu.
     */
    private function GetBridgeCapabilities(string $BridgeKey): array
    {
        $VariableID = $this->GetCoreDataVariableID('HueCapabilities');
        $Document = json_decode(GetValueString($VariableID), true);
        if (
            !is_array($Document)
            || ($Document['schema_version'] ?? null) !== HW20_HueCapabilityManager::SCHEMA_VERSION
            || !is_array($Document['bridges'] ?? null)
            || !is_array($Document['bridges'][$BridgeKey] ?? null)
        ) {
            throw new RuntimeException('HueCapabilities für Bridge ' . $BridgeKey . ' fehlen oder sind ungültig.');
        }
        return $Document['bridges'][$BridgeKey];
    }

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
                'apply_scene',
                'set_power_supply_config',
                'set_zone_limit_config',
                'set_power_safe',
                'set_zone_safe',
                'set_light_safe',
                'test_fetch_inventory',
                'test_normalize_inventory',
                'update_inventory',
                'provision_object',
                'resources'
            ] as $Candidate
        ) {
            if (array_key_exists($Candidate, $Request)) {
                $Command = $Candidate;
                break;
            }
        }

        switch ($Command) {
            // Ändert ausschließlich die PowerSupply-Zuordnung in der HueData.
            case 'set_power_supply_config':
                $ConfigRequest = $Request['set_power_supply_config'];

                if (!is_array($ConfigRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'set_power_supply_config muss ein Objekt mit object_id und power_supplies enthalten.'
                    ];
                }

                $ObjectID = $ConfigRequest['object_id'] ?? null;
                $PowerSupplies = $ConfigRequest['power_supplies'] ?? null;

                if (!is_int($ObjectID) || $ObjectID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'object_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if (!is_array($PowerSupplies)) {
                    return [
                        'ok' => false,
                        'error' => 'power_supplies muss ein Array sein.'
                    ];
                }

                try {
                    $ProvisioningManager = new HW20_HueProvisioningManager();
                    return $ProvisioningManager->SetPowerSupplyConfig(
                        $ObjectID,
                        $PowerSupplies
                    );
                } catch (Throwable $Exception) {
                    $this->SendDebug(
                        'SetPowerSupplyConfig',
                        'Objekt ' . $ObjectID . ': ' . $Exception->getMessage(),
                        0
                    );

                    return [
                        'ok' => false,
                        'step' => 'set_power_supply_config',
                        'object_id' => $ObjectID,
                        'error' => $Exception->getMessage()
                    ];
                }


            // Ändert ausschließlich InhibitLimits in der HueData einer vorhandenen Hue-Zone.
            case 'set_zone_limit_config':
                $ConfigRequest = $Request['set_zone_limit_config'];

                if (!is_array($ConfigRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'set_zone_limit_config muss ein Objekt mit object_id und inhibit_limits enthalten.'
                    ];
                }

                $ObjectID = $ConfigRequest['object_id'] ?? null;
                if (!is_int($ObjectID) || $ObjectID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'object_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if (!array_key_exists('inhibit_limits', $ConfigRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'inhibit_limits muss vorhanden sein und true, false oder null enthalten.'
                    ];
                }

                $InhibitLimits = $ConfigRequest['inhibit_limits'];
                if ($InhibitLimits !== null && !is_bool($InhibitLimits)) {
                    return [
                        'ok' => false,
                        'error' => 'inhibit_limits muss true, false oder null sein.'
                    ];
                }

                try {
                    $ProvisioningManager = new HW20_HueProvisioningManager();
                    return $ProvisioningManager->SetZoneLimitConfig(
                        $ObjectID,
                        $InhibitLimits
                    );
                } catch (Throwable $Exception) {
                    $this->SendDebug(
                        'SetZoneLimitConfig',
                        'Objekt ' . $ObjectID . ': ' . $Exception->getMessage(),
                        0
                    );

                    return [
                        'ok' => false,
                        'step' => 'set_zone_limit_config',
                        'object_id' => $ObjectID,
                        'error' => $Exception->getMessage()
                    ];
                }


            // Einheitliche sichere Steuerung anhand des Ressourcentyps in HueData.
            case 'set_power_safe':
                $PowerRequest = $Request['set_power_safe'];

                if (!is_array($PowerRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'set_power_safe muss ein Objekt mit object_id und settings enthalten.'
                    ];
                }

                $ObjectID = $PowerRequest['object_id'] ?? null;
                $Settings = $PowerRequest['settings'] ?? null;

                if (!is_int($ObjectID) || $ObjectID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'object_id muss eine positive Integer-Objekt-ID sein.'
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

                $ControlManager = new HW20_HueControlManager(
                    $this->HueApi,
                    null,
                    fn(string $BridgeKey): array => $this->GetBridgeCapabilities($BridgeKey)
                );
                return $ControlManager->SetPowerSafe($ObjectID, $Settings);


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


            // Erstellt einen Apply-Plan für eine gespeicherte Hue-Szene.
            case 'apply_scene':
                $ApplyRequest = $Request['apply_scene'];

                if (!is_array($ApplyRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'apply_scene muss ein Objekt mit scene_variable_id, scene_name oder slot sowie mode enthalten.'
                    ];
                }

                $SceneVariableID = $ApplyRequest['scene_variable_id'] ?? null;
                $SceneName = $ApplyRequest['scene_name'] ?? null;
                $Slot = $ApplyRequest['slot'] ?? null;
                $Mode = $ApplyRequest['mode'] ?? null;

                if (!is_int($SceneVariableID) || $SceneVariableID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'scene_variable_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if ($SceneName !== null && (!is_string($SceneName) || trim($SceneName) === '')) {
                    return [
                        'ok' => false,
                        'error' => 'scene_name muss ein nichtleerer String sein.'
                    ];
                }

                if ($Slot !== null && (!is_int($Slot) || $Slot < 1)) {
                    return [
                        'ok' => false,
                        'error' => 'slot muss eine positive Integer-Zahl sein.'
                    ];
                }

                if ($SceneName === null && $Slot === null) {
                    return [
                        'ok' => false,
                        'error' => 'Mindestens scene_name oder slot muss angegeben werden.'
                    ];
                }

                if (!in_array($Mode, ['dry_run', 'execute'], true)) {
                    return [
                        'ok' => false,
                        'error' => 'mode muss dry_run oder execute sein.'
                    ];
                }

                // Im Execute-Modus muss die Hue API vor dem Apply initialisiert werden.
                // Dry-Run benötigt keine Hue API und bleibt unverändert.
                if ($Mode === 'execute') {
                    $this->EnsureHueApi();
                }

                $TeachManager = new HW20_TeachManager(
                    $this->HueApi,
                    fn(string $BridgeKey): array => $this->GetBridgeCapabilities($BridgeKey)
                );

                return $TeachManager->ApplyScene(
                    $SceneVariableID,
                    $SceneName,
                    $Slot,
                    $Mode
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

                $ControlManager = new HW20_HueControlManager(
                    $this->HueApi,
                    null,
                    fn(string $BridgeKey): array => $this->GetBridgeCapabilities($BridgeKey)
                );
                return $ControlManager->SetZonePowerSafe($ZoneObjectID, $Settings);


            // Sichere Steuerung einer einzelnen Hue-Lampe über ihre Symcon-HueData.
            case 'set_light_safe':
                $LightRequest = $Request['set_light_safe'];

                if (!is_array($LightRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'set_light_safe muss ein Objekt mit light_object_id und settings enthalten.'
                    ];
                }

                $LightObjectID = $LightRequest['light_object_id'] ?? null;
                $Settings = $LightRequest['settings'] ?? null;

                if (!is_int($LightObjectID) || $LightObjectID <= 0) {
                    return [
                        'ok' => false,
                        'error' => 'light_object_id muss eine positive Integer-Objekt-ID sein.'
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

                $ControlManager = new HW20_HueControlManager(
                    $this->HueApi,
                    null,
                    fn(string $BridgeKey): array => $this->GetBridgeCapabilities($BridgeKey)
                );
                return $ControlManager->SetLightPowerSafe($LightObjectID, $Settings);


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
            // Lesender Test: Rohdaten abrufen und mit der produktiven Normalisierung aufbereiten.
            // Es werden weder HueInventory noch Symcon-Objekte verändert oder provisioniert.
            case 'test_normalize_inventory':
                if (($Request['test_normalize_inventory'] ?? null) !== true) {
                    return [
                        'ok' => false,
                        'bridge' => strtoupper(trim($BridgeKey)),
                        'errors' => ['test_normalize_inventory muss true sein.']
                    ];
                }

                $BridgeKey = strtoupper(trim($BridgeKey));
                if ($BridgeKey === '') {
                    return [
                        'ok' => false,
                        'bridge' => '',
                        'errors' => ['bridge muss einen gültigen BridgeKey enthalten.']
                    ];
                }

                $BridgeConfig = $this->ResolveBridgeConfig($BridgeKey);
                if ($BridgeConfig === null) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'errors' => ['Bridge-Konfiguration konnte nicht aufgelöst werden.']
                    ];
                }

                $Raw = $this->FetchBridgeInventory($BridgeKey);
                if (empty($Raw['ok'])) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'errors' => $Raw['errors'] ?? ['Hue-Rohdaten konnten nicht abgerufen werden.']
                    ];
                }

                $Normalized = $this->NormalizeBridgeInventory($Raw, $BridgeConfig);
                if (empty($Normalized['ok'])) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'errors' => $Normalized['errors'] ?? ['Hue-Inventarisierung konnte nicht normalisiert werden.']
                    ];
                }

                return [
                    'ok' => true,
                    'bridge' => $BridgeKey,
                    'data' => $Normalized['data'],
                    'errors' => []
                ];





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


            // Aktualisiert gezielt ein vorhandenes Hue-Device oder eine Hue-Zone.
            case 'provision_object':
                $ProvisionRequest = $Request['provision_object'];

                if (!is_array($ProvisionRequest)) {
                    return [
                        'ok' => false,
                        'error' => 'provision_object muss ein Objekt mit object_id enthalten.'
                    ];
                }

                $ObjectID = $ProvisionRequest['object_id'] ?? null;
                $BridgeKey = strtoupper(trim($BridgeKey));

                if (!is_int($ObjectID) || $ObjectID <= 0) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'error' => 'object_id muss eine positive Integer-Objekt-ID sein.'
                    ];
                }

                if ($BridgeKey === '') {
                    return [
                        'ok' => false,
                        'object_id' => $ObjectID,
                        'error' => 'bridge muss einen gültigen BridgeKey enthalten.'
                    ];
                }

                $InventoryJSON = GetValueString($this->GetCoreDataVariableID('HueInventory'));
                $Inventory = json_decode($InventoryJSON, true);

                if (
                    !is_array($Inventory)
                    || !isset($Inventory['bridges'])
                    || !is_array($Inventory['bridges'])
                    || !isset($Inventory['bridges'][$BridgeKey])
                    || !is_array($Inventory['bridges'][$BridgeKey])
                ) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'object_id' => $ObjectID,
                        'error' => 'Keine gültigen normalisierten Bridge-Daten in HueInventory gefunden.'
                    ];
                }

                if (!$this->EnsureHueApi()) {
                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'object_id' => $ObjectID,
                        'error' => 'HueApi konnte nicht initialisiert werden.'
                    ];
                }

                try {
                    $ProvisioningManager = new HW20_HueProvisioningManager();

                    $BridgeCapabilities = $this->GetBridgeCapabilities($BridgeKey);
                    return $ProvisioningManager->ProvisionObject(
                        $ObjectID,
                        $Inventory['bridges'][$BridgeKey],
                        fn(string $Key, array $Paths): array => $this->HueRequestMultiple($Key, $Paths),
                        $BridgeCapabilities
                    );
                } catch (Throwable $Exception) {
                    $this->SendDebug(
                        'Hue ProvisionObject',
                        $BridgeKey . ' / Objekt ' . $ObjectID . ': ' . $Exception->getMessage(),
                        0
                    );

                    return [
                        'ok' => false,
                        'bridge' => $BridgeKey,
                        'object_id' => $ObjectID,
                        'errors' => [$Exception->getMessage()]
                    ];
                }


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
                            'Hue Connectivity Zuordnung',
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
                        $this->DeviceManager->ApplyConnectivity(
                            (int)$target['symcon_id'],
                            $NormalizedEvent['presence_status'],
                            'Hue SSE'
                        );

                        $this->SendDebug(
                            'Hue Connectivity Update',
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
                            'Hue Connectivity Update',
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
                    HW20_HUE_OBJECT_DATA_IDENT,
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
                    HW20_HUE_OBJECT_DATA_IDENT,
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
