<?php
declare(strict_types=1);

/**
 * Provisioniert Hue-Devices und Hue-Zones als IP-Symcon-Objekte.
 *
 * Die Klasse ist ausschließlich für Aufbau und Initialisierung zuständig.
 * Laufende Zustandsänderungen verarbeitet weiterhin HW20_HueDeviceManager.
 */
class HW20_HueProvisioningManager
{
    /**
     * Aktualisiert ausschließlich die PowerSupply-Zuordnungen eines vorhandenen
     * Hue-Devices oder einer vorhandenen Hue-Zone.
     *
     * @param int   $HueObjectID Symcon-Objekt-ID des Hue-Devices oder der Zone
     * @param array $PowerSupplies Liste der PowerSupply-Zuordnungen
     * @return array
     */
    public function SetPowerSupplyConfig(int $HueObjectID, array $PowerSupplies): array
    {
        if ($HueObjectID <= 0 || !IPS_ObjectExists($HueObjectID)) {
            throw new InvalidArgumentException(
                'HueObjectID muss auf ein vorhandenes Symcon-Objekt verweisen.'
            );
        }

        $HueObject = IPS_GetObject($HueObjectID);
        if (($HueObject['ObjectType'] ?? null) !== OBJECTTYPE_CATEGORY) {
            throw new InvalidArgumentException(
                'Das ausgewählte Hue-Objekt muss eine vorhandene Kategorie sein.'
            );
        }

        $HueDataID = @IPS_GetObjectIDByIdent(
            HW20_HUE_OBJECT_DATA_IDENT,
            $HueObjectID
        );
        if ($HueDataID === false) {
            throw new RuntimeException(
                'Die direkte HueData-Variable des ausgewählten Objekts fehlt.'
            );
        }

        $HueDataObject = IPS_GetObject($HueDataID);
        if (
            ($HueDataObject['ObjectType'] ?? null) !== OBJECTTYPE_VARIABLE
            || (IPS_GetVariable($HueDataID)['VariableType'] ?? null) !== VARIABLETYPE_STRING
        ) {
            throw new RuntimeException(
                'HueData muss eine direkte String-Variable des Hue-Objekts sein.'
            );
        }

        $HueData = $this->ReadHueData($HueDataID);
        if ($HueData === []) {
            throw new RuntimeException('HueData ist leer oder enthält kein gültiges Datenobjekt.');
        }

        $IsDevice = is_string($HueData['device_id'] ?? null)
            && trim($HueData['device_id']) !== '';
        $ResourceType = strtolower(trim((string)($HueData['resource_type'] ?? '')));
        $IsZone = $ResourceType === 'zone'
            && is_string($HueData['resource_id'] ?? null)
            && trim($HueData['resource_id']) !== ''
            && is_string($HueData['grouped_light_id'] ?? null)
            && trim($HueData['grouped_light_id']) !== '';

        if ($IsDevice === $IsZone) {
            throw new InvalidArgumentException(
                'HueData muss eindeutig zu einem Hue-Device oder einer Hue-Zone gehören.'
            );
        }

        if (!array_is_list($PowerSupplies)) {
            throw new InvalidArgumentException('power_supplies muss eine Liste sein.');
        }

        $Normalized = [];
        foreach ($PowerSupplies as $Index => $Supply) {
            if (!is_array($Supply)) {
                throw new InvalidArgumentException(
                    'power_supplies[' . $Index . '] muss ein Objekt sein.'
                );
            }

            $ID = $Supply['symcon_id'] ?? null;
            if (!is_int($ID) && !(is_string($ID) && ctype_digit($ID))) {
                throw new InvalidArgumentException(
                    'power_supplies[' . $Index . '].symcon_id muss eine positive Objekt-ID sein.'
                );
            }
            $ID = (int)$ID;
            if ($ID <= 0) {
                throw new InvalidArgumentException(
                    'power_supplies[' . $Index . '].symcon_id muss größer 0 sein.'
                );
            }

            $Allowed = $Supply['switch_allowed'] ?? 0;
            if (!is_int($Allowed) || $Allowed < 0 || $Allowed > 3) {
                throw new InvalidArgumentException(
                    'power_supplies[' . $Index . '].switch_allowed muss eine Integer-Bitmaske von 0 bis 3 sein.'
                );
            }

            $Supply['symcon_id'] = $ID;
            $Supply['switch_allowed'] = $Allowed;
            $Normalized[] = $Supply;
        }

        // Ausschließlich dieses Feld ändern; sämtliche übrigen HueData-Daten bleiben erhalten.
        $HueData['power_supplies'] = $Normalized;
        $this->WriteHueData($HueDataID, $HueData);

        return [
            'ok' => true,
            'step' => 'set_power_supply_config',
            'object_id' => $HueObjectID,
            'power_supplies' => $Normalized,
            'count' => count($Normalized)
        ];
    }

    /**
     * Aktualisiert ausschließlich die InhibitLimits-Einstellung einer vorhandenen Hue-Zone.
     *
     * @param int       $ZoneObjectID Symcon-Objekt-ID der Hue-Zone
     * @param bool|null $InhibitLimits Zoneneinstellung; null stellt den Standard wieder her
     * @return array
     */
    public function SetZoneLimitConfig(int $ZoneObjectID, ?bool $InhibitLimits): array
    {
        if ($ZoneObjectID <= 0 || !IPS_ObjectExists($ZoneObjectID)) {
            throw new InvalidArgumentException(
                'ZoneObjectID muss auf ein vorhandenes Symcon-Objekt verweisen.'
            );
        }

        $ZoneObject = IPS_GetObject($ZoneObjectID);
        if (($ZoneObject['ObjectType'] ?? null) !== OBJECTTYPE_CATEGORY) {
            throw new InvalidArgumentException(
                'Das ausgewählte Hue-Zonenobjekt muss eine vorhandene Kategorie sein.'
            );
        }

        $HueDataID = @IPS_GetObjectIDByIdent(
            HW20_HUE_OBJECT_DATA_IDENT,
            $ZoneObjectID
        );
        if ($HueDataID === false) {
            throw new RuntimeException(
                'Die direkte HueData-Variable der ausgewählten Zone fehlt.'
            );
        }

        $HueDataObject = IPS_GetObject($HueDataID);
        if (
            ($HueDataObject['ObjectType'] ?? null) !== OBJECTTYPE_VARIABLE
            || (IPS_GetVariable($HueDataID)['VariableType'] ?? null) !== VARIABLETYPE_STRING
        ) {
            throw new RuntimeException(
                'HueData muss eine direkte String-Variable des Zonenobjekts sein.'
            );
        }

        $HueData = $this->ReadHueData($HueDataID);
        if ($HueData === []) {
            throw new RuntimeException('HueData ist leer oder enthält kein gültiges Datenobjekt.');
        }

        $ResourceType = strtolower(trim((string)($HueData['resource_type'] ?? '')));
        $ResourceID = $HueData['resource_id'] ?? null;
        $GroupedLightID = $HueData['grouped_light_id'] ?? null;

        if (
            $ResourceType !== 'zone'
            || !is_string($ResourceID)
            || trim($ResourceID) === ''
            || !is_string($GroupedLightID)
            || trim($GroupedLightID) === ''
        ) {
            throw new InvalidArgumentException(
                'HueData muss eindeutig zu einer vorhandenen Hue-Zone gehören.'
            );
        }

        // Ausschließlich InhibitLimits ändern; alle übrigen HueData-Felder bleiben erhalten.
        $HueData['InhibitLimits'] = $InhibitLimits;
        $this->WriteHueData($HueDataID, $HueData);

        return [
            'ok' => true,
            'step' => 'set_zone_limit_config',
            'object_id' => $ZoneObjectID,
            'InhibitLimits' => $InhibitLimits
        ];
    }

    /**
     * Provisioniert eine Bridge anhand des normalisierten HueInventory.
     *
     * @param string   $BridgeKey
     * @param array    $BridgeData Normalisierte Bridge-Daten
     * @param callable $RequestMultiple Signatur: fn(string $bridge, array $paths): array
     */
    public function ProvisionBridge(
        string $BridgeKey,
        array $BridgeData,
        callable $RequestMultiple,
        array $BridgeCapabilities = []
    ): array {
        $Context = $this->PrepareBridgeProvisioning(
            $BridgeKey,
            $BridgeData,
            $RequestMultiple,
            $BridgeCapabilities
        );

        $BridgeKey = $Context['bridge_key'];
        $BridgeData = $Context['bridge_data'];
        $DeviceRecords = $Context['devices'];
        $ZoneRecords = $Context['zones'];
        $DeviceByLight = $Context['device_by_light'];
        $ApiResources = $Context['api_resources'];
        $BridgeCapabilities = $Context['bridge_capabilities'];
        $BridgeParentID = $Context['bridge_parent_id'];
        $InventoryList = $Context['inventory_list'];
        $DeviceObjectIDs = [];
        $UpdatedDevices = 0;
        $CreatedZones = 0;
        $UpdatedZones = 0;

        foreach ($DeviceRecords as $Device) {
            if (empty($Device['symcon_category_exists'])) {
                continue;
            }
            if ($BridgeParentID === null) {
                throw new RuntimeException('Bridge-Kategorie fehlt trotz ausgewählter Device-Kategorie.');
            }

            $LightRID = $Device['light_rid'];
            $LightResource = $LightRID !== null
                ? $ApiResources['light/' . $LightRID]['data'][0]
                : [];
            $State = $this->ExtractState($LightResource);
            $LightCapabilities = $LightRID !== null
                ? [$LightRID => $this->GetLightCapabilities($BridgeCapabilities, $LightRID)]
                : [];
            $Mask = $this->GetDeviceMask($LightCapabilities, $LightRID !== null);
            $Groups = $this->GetDeviceGroupRefs($BridgeData, $Device['id'], $LightRID);

            $ObjectID = $this->CreateOrUpdateDevice(
                $BridgeParentID,
                $BridgeKey,
                $Device,
                $LightRID,
                $Groups,
                $Mask,
                $State
            );
            $DeviceObjectIDs[$Device['id']] = $ObjectID;
            if ($LightRID !== null) {
                $DeviceObjectIDs[$LightRID] = $ObjectID;
            }
            $UpdatedDevices++;
        }

        foreach ($ZoneRecords as $Zone) {
            if (empty($Zone['symcon_category_exists'])) {
                continue;
            }
            if ($BridgeParentID === null) {
                throw new RuntimeException('Bridge-Kategorie fehlt trotz ausgewählter Zone-Kategorie.');
            }

            $GroupedResource = $ApiResources['grouped_light/' . $Zone['grouped_light_id']]['data'][0];
            $State = $this->ExtractState($GroupedResource);
            $ZoneCapabilities = $this->GetZoneLightCapabilities(
                $Zone,
                $DeviceByLight,
                $BridgeCapabilities
            );
            $Mask = $this->GetZoneMask($ZoneCapabilities);

            $Reference = $this->GetZoneReference($Zone, $DeviceByLight, $DeviceObjectIDs);
            $ObjectID = $this->CreateOrUpdateZone(
                $BridgeParentID,
                $BridgeKey,
                $Zone,
                $Mask,
                $State,
                $Reference,
                $DeviceByLight
            );
            $UpdatedZones++;
        }

        foreach ($InventoryList as &$Entry) {
            $Entry['action'] = $Entry['category_exists'] ? 'updated' : 'skipped';
        }
        unset($Entry);

        return [
            'ok' => true,
            'bridge' => $BridgeKey,
            'devices_created' => 0,
            'devices_updated' => $UpdatedDevices,
            'devices_skipped' => count($DeviceRecords) - $UpdatedDevices,
            'zones_created' => 0,
            'zones_updated' => $UpdatedZones,
            'zones_skipped' => count($ZoneRecords) - $UpdatedZones,
            'inventory' => $InventoryList
        ];
    }

    /**
     * Erstellt eine kompakte Übersicht vorhandener und noch fehlender Hue-Objekte.
     * Die Methode liest ausschließlich das HueInventory und die Symcon-Objektstruktur.
     *
     * @return array{existing: array<int, array{ident: string, name: string, symcon_id: int}>, missing: array<int, array{ident: string, name: string}>}
     */
    public function BuildProvisioningOverview(string $BridgeKey, array $BridgeData): array
    {
        $BridgeKey = strtoupper(trim($BridgeKey));
        if ($BridgeKey === '') {
            throw new InvalidArgumentException('BridgeKey darf nicht leer sein.');
        }

        foreach (['devices', 'zones'] as $Field) {
            if (!isset($BridgeData[$Field]) || !is_array($BridgeData[$Field])) {
                throw new InvalidArgumentException('BridgeInventory enthält kein gültiges Feld: ' . $Field);
            }
        }

        $BridgeParentID = $this->FindBridgeParentID($BridgeKey);
        $Overview = [
            'existing' => [],
            'missing' => []
        ];

        foreach (['devices', 'zones'] as $ResourceType) {
            foreach ($BridgeData[$ResourceType] as $Resource) {
                if (!is_array($Resource)
                    || !is_string($Resource['id'] ?? null)
                    || trim($Resource['id']) === ''
                    || !is_string($Resource['name'] ?? null)
                    || trim($Resource['name']) === '') {
                    throw new InvalidArgumentException(
                        'Ungültiger Inventory-Eintrag für Provisioning-Übersicht: ' . $ResourceType
                    );
                }

                $ResourceID = trim($Resource['id']);
                $Prefix = $ResourceType === 'zones' ? '_ZONE_' : '_';
                $Ident = 'HUE_' . $BridgeKey . $Prefix . $this->SanitizeIdent($ResourceID);
                $ObjectID = $BridgeParentID !== null
                    ? @IPS_GetObjectIDByIdent($Ident, $BridgeParentID)
                    : false;

                $Entry = [
                    'ident' => $Ident,
                    'name' => trim($Resource['name'])
                ];

                if ($ObjectID !== false) {
                    if (IPS_GetObject($ObjectID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
                        throw new RuntimeException('Vorhandenes Hue-Ident gehört nicht zu einer Kategorie: ' . $Ident);
                    }
                    $Entry['symcon_id'] = (int)$ObjectID;
                    $Overview['existing'][] = $Entry;
                } else {
                    $Overview['missing'][] = $Entry;
                }
            }
        }

        foreach (['existing', 'missing'] as $Section) {
            usort(
                $Overview[$Section],
                static fn(array $A, array $B): int =>
                    strcasecmp($A['name'], $B['name']) ?: strcmp($A['ident'], $B['ident'])
            );
        }

        return $Overview;
    }

    /**
     * Aktualisiert genau ein bereits vorhandenes Hue-Objekt anhand seiner Symcon-ID.
     *
     * Die vollständige Bridge-Vorbereitung bleibt vorgeschaltet. Dadurch gelten
     * dieselben Inventory-, Identitäts-, Kollisions- und API-Prüfungen wie bei
     * ProvisionBridge(). Es werden jedoch ausschließlich die Daten des
     * ausgewählten Objekts geschrieben.
     *
     * @param int      $ObjectID
     * @param array    $BridgeData Normalisierte Daten der zugehörigen Bridge
     * @param callable $RequestMultiple Signatur: fn(string $bridge, array $paths): array
     */
    public function ProvisionObject(
        int $ObjectID,
        array $BridgeData,
        callable $RequestMultiple,
        array $BridgeCapabilities = []
    ): array {
        if (!IPS_ObjectExists($ObjectID)
            || IPS_GetObject($ObjectID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
            throw new InvalidArgumentException('Ausgewähltes Hue-Objekt ist keine vorhandene Kategorie: ' . $ObjectID);
        }

        $ParentID = IPS_GetParent($ObjectID);
        if (!IPS_ObjectExists($ParentID)
            || IPS_GetObject($ParentID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
            throw new RuntimeException('Hue-Objekt besitzt keine gültige Bridge-Kategorie als direkten Parent.');
        }

        $ParentIdent = (string)IPS_GetObject($ParentID)['ObjectIdent'];
        $BridgePrefix = HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX;
        if (!str_starts_with($ParentIdent, $BridgePrefix)) {
            throw new RuntimeException('Parent des ausgewählten Objekts ist keine verwaltete Hue-Bridge-Kategorie.');
        }

        $BridgeKey = strtoupper(substr($ParentIdent, strlen($BridgePrefix)));
        if ($BridgeKey === '' || $this->FindBridgeParentID($BridgeKey) !== $ParentID) {
            throw new RuntimeException('Bridge-Kategorie des ausgewählten Objekts konnte nicht eindeutig zugeordnet werden.');
        }

        $Context = $this->PrepareBridgeProvisioning(
            $BridgeKey,
            $BridgeData,
            $RequestMultiple,
            $BridgeCapabilities
        );
        $BridgeParentID = $Context['bridge_parent_id'];
        if ($BridgeParentID === null) {
            throw new RuntimeException('Bridge-Kategorie fehlt trotz gültigem ausgewähltem Objekt.');
        }

        $Device = null;
        foreach ($Context['devices'] as $Record) {
            $Ident = 'HUE_' . $BridgeKey . '_' . $this->SanitizeIdent((string)$Record['id']);
            if ($Ident === IPS_GetObject($ObjectID)['ObjectIdent']) {
                $Device = $Record;
                break;
            }
        }

        $Zone = null;
        if ($Device === null) {
            foreach ($Context['zones'] as $Record) {
                $Ident = 'HUE_' . $BridgeKey . '_ZONE_' . $this->SanitizeIdent((string)$Record['id']);
                if ($Ident === IPS_GetObject($ObjectID)['ObjectIdent']) {
                    $Zone = $Record;
                    break;
                }
            }
        }

        if ($Device === null && $Zone === null) {
            throw new RuntimeException(
                'Das ausgewählte Objekt ist im HueInventory der Bridge nicht enthalten oder seine Identität stimmt nicht überein.'
            );
        }

        if ($Device !== null) {
            $LightRID = $Device['light_rid'];
            $LightResource = $LightRID !== null
                ? $Context['api_resources']['light/' . $LightRID]['data'][0]
                : [];
            $State = $this->ExtractState($LightResource);
            $LightCapabilities = $LightRID !== null
                ? [$LightRID => $this->GetLightCapabilities($Context['bridge_capabilities'], $LightRID)]
                : [];
            $Mask = $this->GetDeviceMask($LightCapabilities, $LightRID !== null);
            $Groups = $this->GetDeviceGroupRefs(
                $Context['bridge_data'],
                $Device['id'],
                $LightRID
            );

            $UpdatedObjectID = $this->CreateOrUpdateDevice(
                $BridgeParentID,
                $BridgeKey,
                $Device,
                $LightRID,
                $Groups,
                $Mask,
                $State
            );

            return [
                'ok' => true,
                'bridge' => $BridgeKey,
                'object_id' => $UpdatedObjectID,
                'resource_type' => 'device',
                'hue_id' => $Device['id'],
                'created' => false,
                'updated' => true
            ];
        }

        // Für die Referenz einer Zone werden vorhandene Device-Objekt-IDs
        // aufgelöst, ohne diese Devices selbst zu provisionieren oder zu ändern.
        $DeviceObjectIDs = [];
        foreach ($Context['devices'] as $DeviceRecord) {
            if (empty($DeviceRecord['symcon_category_exists'])) {
                continue;
            }
            $DeviceIdent = 'HUE_' . $BridgeKey . '_' . $this->SanitizeIdent((string)$DeviceRecord['id']);
            $ExistingDeviceID = @IPS_GetObjectIDByIdent($DeviceIdent, $BridgeParentID);
            if ($ExistingDeviceID !== false) {
                $DeviceObjectIDs[$DeviceRecord['id']] = (int)$ExistingDeviceID;
                if ($DeviceRecord['light_rid'] !== null) {
                    $DeviceObjectIDs[$DeviceRecord['light_rid']] = (int)$ExistingDeviceID;
                }
            }
        }

        $GroupedResource = $Context['api_resources']['grouped_light/' . $Zone['grouped_light_id']]['data'][0];
        $State = $this->ExtractState($GroupedResource);
        $ZoneCapabilities = $this->GetZoneLightCapabilities(
            $Zone,
            $Context['device_by_light'],
            $Context['bridge_capabilities']
        );
        $Mask = $this->GetZoneMask($ZoneCapabilities);
        $Reference = $this->GetZoneReference(
            $Zone,
            $Context['device_by_light'],
            $DeviceObjectIDs
        );

        $UpdatedObjectID = $this->CreateOrUpdateZone(
            $BridgeParentID,
            $BridgeKey,
            $Zone,
            $Mask,
            $State,
            $Reference,
            $Context['device_by_light']
        );

        return [
            'ok' => true,
            'bridge' => $BridgeKey,
            'object_id' => $UpdatedObjectID,
            'resource_type' => 'zone',
            'hue_id' => $Zone['id'],
            'created' => false,
            'updated' => true
        ];
    }

    /**
     * Bereitet die Provisionierung vollständig vor, ohne Symcon-Objekte zu verändern.
     *
     * Inventar, Identitäten, vorhandene Objektstruktur und benötigte Hue-API-
     * Ressourcen werden geprüft. Der zurückgegebene Kontext wird anschließend
     * von den schreibenden Provisionierungsphasen verwendet.
     */
    public function PrepareBridgeProvisioning(
        string $BridgeKey,
        array $BridgeData,
        callable $RequestMultiple,
        array $BridgeCapabilities = []
    ): array {
        $BridgeKey = strtoupper(trim($BridgeKey));
        if ($BridgeKey === '') {
            throw new InvalidArgumentException('BridgeKey darf nicht leer sein.');
        }

        foreach (['devices', 'zones'] as $Field) {
            if (!isset($BridgeData[$Field]) || !is_array($BridgeData[$Field])) {
                throw new InvalidArgumentException('BridgeInventory enthält kein gültiges Feld: ' . $Field);
            }
        }

        $BridgeParentID = $this->FindBridgeParentID($BridgeKey);
        $DeviceRecords = [];
        $ZoneRecords = [];
        $LightPaths = [];
        $GroupedLightPaths = [];
        $DeviceByLight = [];
        $SeenDeviceIDs = [];
        $SeenDeviceIdents = [];
        $SeenLightRIDs = [];
        $SeenZoneIDs = [];
        $SeenZoneIdents = [];
        $SeenGroupedLightIDs = [];
        $InventoryList = [];

        foreach ($BridgeData['devices'] as $Device) {
            if (!is_array($Device)
                || !is_string($Device['id'] ?? null)
                || trim($Device['id']) === ''
                || !is_string($Device['name'] ?? null)
                || trim($Device['name']) === '') {
                throw new InvalidArgumentException('Ungültiger Device-Eintrag oder leerer Device-Name im HueInventory.');
            }

            $DeviceID = trim($Device['id']);
            $DeviceIdent = 'HUE_' . $BridgeKey . '_' . $this->SanitizeIdent($DeviceID);
            if (isset($SeenDeviceIDs[$DeviceID]) || isset($SeenDeviceIdents[$DeviceIdent])) {
                throw new InvalidArgumentException('Doppelte Device-ID oder Ident-Kollision im HueInventory: ' . $DeviceID);
            }
            $SeenDeviceIDs[$DeviceID] = true;
            $SeenDeviceIdents[$DeviceIdent] = true;

            $DeviceObjectID = $BridgeParentID !== null
                ? @IPS_GetObjectIDByIdent($DeviceIdent, $BridgeParentID)
                : false;
            $Device['symcon_category_exists'] = $DeviceObjectID !== false;
            $InventoryList[] = [
                'name' => trim($Device['name']),
                'resource_type' => 'device',
                'hue_id' => $DeviceID,
                'ident' => $DeviceIdent,
                'category_exists' => $DeviceObjectID !== false
            ];

            if (!is_array($Device['services'] ?? null)) {
                throw new InvalidArgumentException('Device services ist kein Array: ' . $DeviceID);
            }

            $LightRID = null;
            foreach ($Device['services'] as $Service) {
                if (!is_array($Service)
                    || !is_string($Service['rtype'] ?? null)
                    || !is_string($Service['rid'] ?? null)
                    || trim($Service['rid']) === '') {
                    throw new InvalidArgumentException('Ungültiger Service-Eintrag beim Device: ' . $DeviceID);
                }
                if (strtolower(trim($Service['rtype'])) === 'light') {
                    $CandidateRID = trim($Service['rid']);
                    if ($LightRID !== null && $LightRID !== $CandidateRID) {
                        throw new InvalidArgumentException('Device besitzt mehrere unterschiedliche Light-Services: ' . $DeviceID);
                    }
                    $LightRID = $CandidateRID;
                }
            }

            if ($LightRID !== null) {
                if (isset($SeenLightRIDs[$LightRID])) {
                    throw new InvalidArgumentException('Light-RID ist mehreren Devices zugeordnet: ' . $LightRID);
                }
                $SeenLightRIDs[$LightRID] = true;
                if ($Device['symcon_category_exists']) {
                    $LightPaths[] = 'light/' . $LightRID;
                }
                $DeviceByLight[$LightRID] = $Device;
            }

            $Device['light_rid'] = $LightRID;
            $DeviceRecords[] = $Device;
        }

        foreach ($BridgeData['zones'] as $Zone) {
            if (!is_array($Zone)
                || !is_string($Zone['id'] ?? null)
                || trim($Zone['id']) === ''
                || !is_string($Zone['name'] ?? null)
                || trim($Zone['name']) === '') {
                throw new InvalidArgumentException('Ungültiger Zone-Eintrag oder leerer Zone-Name im HueInventory.');
            }

            $ZoneID = trim($Zone['id']);
            $ZoneIdent = 'HUE_' . $BridgeKey . '_ZONE_' . $this->SanitizeIdent($ZoneID);
            if (isset($SeenZoneIDs[$ZoneID]) || isset($SeenZoneIdents[$ZoneIdent])) {
                throw new InvalidArgumentException('Doppelte Zone-ID oder Ident-Kollision im HueInventory: ' . $ZoneID);
            }
            $SeenZoneIDs[$ZoneID] = true;
            $SeenZoneIdents[$ZoneIdent] = true;

            $ZoneObjectID = $BridgeParentID !== null
                ? @IPS_GetObjectIDByIdent($ZoneIdent, $BridgeParentID)
                : false;
            $Zone['symcon_category_exists'] = $ZoneObjectID !== false;
            $InventoryList[] = [
                'name' => trim($Zone['name']),
                'resource_type' => 'zone',
                'hue_id' => $ZoneID,
                'ident' => $ZoneIdent,
                'category_exists' => $ZoneObjectID !== false
            ];

            if (!is_array($Zone['children'] ?? null)) {
                throw new InvalidArgumentException('Zone children ist kein Array: ' . $ZoneID);
            }

            if (!is_array($Zone['services'] ?? null)) {
                throw new InvalidArgumentException('Zone services ist kein Array: ' . $ZoneID);
            }

            $GroupedLightID = null;
            foreach ($Zone['services'] as $Service) {
                if (!is_array($Service)
                    || !is_string($Service['rtype'] ?? null)
                    || !is_string($Service['rid'] ?? null)
                    || trim($Service['rid']) === '') {
                    throw new InvalidArgumentException('Ungültiger Service-Eintrag in Zone: ' . $ZoneID);
                }
                if (strtolower(trim($Service['rtype'])) === 'grouped_light') {
                    $CandidateID = trim($Service['rid']);
                    if ($GroupedLightID !== null && $GroupedLightID !== $CandidateID) {
                        throw new InvalidArgumentException('Zone besitzt mehrere unterschiedliche grouped_light-Referenzen: ' . $ZoneID);
                    }
                    $GroupedLightID = $CandidateID;
                }
            }

            if ($GroupedLightID === null) {
                throw new RuntimeException('Zone besitzt keine grouped_light-Referenz in services: ' . $ZoneID);
            }
            if (isset($SeenGroupedLightIDs[$GroupedLightID])) {
                throw new InvalidArgumentException('Grouped-Light-RID ist mehreren Zones zugeordnet: ' . $GroupedLightID);
            }
            $SeenGroupedLightIDs[$GroupedLightID] = true;

            $Zone['grouped_light_id'] = $GroupedLightID;
            $ZoneRecords[] = $Zone;
            if ($Zone['symcon_category_exists']) {
                $GroupedLightPaths[] = 'grouped_light/' . $GroupedLightID;
            }
        }

        $Paths = array_values(array_unique(array_merge($LightPaths, $GroupedLightPaths)));
        $ApiResources = [];
        if ($Paths !== []) {
            $ApiResult = $RequestMultiple($BridgeKey, $Paths);
            if (empty($ApiResult['ok']) || !is_array($ApiResult['resources'] ?? null)) {
                throw new RuntimeException(
                    'Hue-Ressourcen für die Provisionierung konnten nicht vollständig gelesen werden: '
                    . implode('; ', is_array($ApiResult['errors'] ?? null) ? $ApiResult['errors'] : [])
                );
            }
            $ApiResources = $ApiResult['resources'];
        }

        foreach ($Paths as $Path) {
            $Response = $ApiResources[$Path] ?? null;
            if (!is_array($Response)
                || empty($Response['ok'])
                || !is_array($Response['data'] ?? null)
                || count($Response['data']) !== 1
                || !is_array($Response['data'][0])) {
                throw new RuntimeException('Ungültige Hue-API-Antwort für ' . $Path . '.');
            }

            [$ExpectedType, $ExpectedRID] = array_pad(explode('/', $Path, 2), 2, '');
            $Resource = $Response['data'][0];
            if (($Resource['type'] ?? null) !== $ExpectedType
                || ($Resource['id'] ?? null) !== $ExpectedRID) {
                throw new RuntimeException(
                    'Hue-API-Antwort stimmt nicht mit der angefragten Ressource überein: '
                    . $Path . '.'
                );
            }
        }

        // Alle bereits vorhandenen, zentral definierten Hue-Variablen werden
        // unabhängig von der aktuellen Maske geprüft. Fehlende Variablen dürfen
        // später nur für die aktuelle Maske angelegt werden.
        if ($BridgeParentID !== null) {
            foreach ($DeviceRecords as $Device) {
                if (empty($Device['symcon_category_exists'])) {
                    continue;
                }
                $Ident = 'HUE_' . $BridgeKey . '_' . $this->SanitizeIdent($Device['id']);
                $this->ValidateExistingProvisioningObject(
                    $BridgeParentID,
                    $Ident,
                    ['bridge' => $BridgeKey, 'device_id' => $Device['id']]
                );
            }

            foreach ($ZoneRecords as $Zone) {
                if (empty($Zone['symcon_category_exists'])) {
                    continue;
                }
                $Ident = 'HUE_' . $BridgeKey . '_ZONE_' . $this->SanitizeIdent($Zone['id']);
                $this->ValidateExistingProvisioningObject(
                    $BridgeParentID,
                    $Ident,
                    [
                        'bridge' => $BridgeKey,
                        'resource_type' => 'zone',
                        'resource_id' => $Zone['id']
                    ]
                );
            }
        }

        return [
            'bridge_key' => $BridgeKey,
            'bridge_data' => $BridgeData,
            'bridge_parent_id' => $BridgeParentID,
            'devices' => $DeviceRecords,
            'zones' => $ZoneRecords,
            'device_by_light' => $DeviceByLight,
            'api_resources' => $ApiResources,
            'bridge_capabilities' => $BridgeCapabilities,
            'inventory_list' => $InventoryList
        ];
    }

    /**
     * Prüft ein vorhandenes Hue-Objekt und alle bereits angelegten zentral
     * definierten Hue-Variablen, unabhängig von der aktuellen Variablenmaske.
     * Es erfolgen ausschließlich lesende Symcon-Aufrufe.
     */
    private function ValidateExistingProvisioningObject(
        int $ParentID,
        string $Ident,
        array $ExpectedIdentity
    ): void {
        $ObjectID = @IPS_GetObjectIDByIdent($Ident, $ParentID);
        if ($ObjectID === false) {
            return;
        }

        if (IPS_GetObject($ObjectID)['ObjectType'] !== OBJECTTYPE_CATEGORY
            || IPS_GetParent($ObjectID) !== $ParentID) {
            throw new RuntimeException('Vorhandenes Hue-Objekt besitzt einen inkompatiblen Objekttyp oder Parent: ' . $Ident);
        }

        $HueDataID = @IPS_GetObjectIDByIdent(HW20_HUE_OBJECT_DATA_IDENT, $ObjectID);
        if ($HueDataID === false) {
            if (count(IPS_GetChildrenIDs($ObjectID)) !== 0) {
                throw new RuntimeException('Vorhandenes Hue-Objekt besitzt Kinder, aber keine HueData: ' . $Ident);
            }
        } else {
            if (IPS_GetObject($HueDataID)['ObjectType'] !== OBJECTTYPE_VARIABLE
                || IPS_GetVariable($HueDataID)['VariableType'] !== VARIABLETYPE_STRING) {
                throw new RuntimeException('HueData besitzt einen inkompatiblen Typ: ' . $Ident);
            }
            $Existing = $this->ReadHueData($HueDataID);
            foreach ($ExpectedIdentity as $Field => $Value) {
                if (isset($Existing[$Field]) && $Existing[$Field] !== '' && $Existing[$Field] !== $Value) {
                    throw new RuntimeException('Hue-Identität stimmt beim vorhandenen Objekt nicht überein: ' . $Field . ' (' . $Ident . ')');
                }
            }
        }

        foreach (HW20_HUE_VARIABLE_DEFINITIONS as $Definition) {
            $VariableIdent = (string)$Definition['ident'];
            $VariableID = @IPS_GetObjectIDByIdent($VariableIdent, $ObjectID);
            if ($VariableID === false) {
                continue;
            }

            $ExpectedType = match ($Definition['type']) {
                'boolean' => VARIABLETYPE_BOOLEAN,
                'integer' => VARIABLETYPE_INTEGER,
                'float' => VARIABLETYPE_FLOAT,
                'string' => VARIABLETYPE_STRING,
                default => throw new RuntimeException('Unbekannter Variablentyp: ' . $Definition['type'])
            };
            if (IPS_GetObject($VariableID)['ObjectType'] !== OBJECTTYPE_VARIABLE
                || IPS_GetVariable($VariableID)['VariableType'] !== $ExpectedType) {
                throw new RuntimeException('Vorhandene Hue-Variable hat einen inkompatiblen Typ: ' . $VariableIdent);
            }
        }
    }

    /**
     * Ermittelt die vorhandene Hue-Devices-Wurzel und validiert ihre Struktur.
     * Diese Methode verändert keine Symcon-Objekte.
     */
    private function GetHueDevicesParentID(): int
    {
        $FrameworkID = HW20_FRAMEWORK_CATEGORY_ID;
        if (!IPS_ObjectExists($FrameworkID)
            || IPS_GetObject($FrameworkID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
            throw new RuntimeException('HW20-Framework-Kategorie fehlt oder ist keine Kategorie: ' . $FrameworkID);
        }

        // Die bestehenden Hue-Wurzelkategorien werden vorausgesetzt und nicht
        // automatisch neu angelegt. Das entspricht der Legacy-Initialisierung.
        $HueDataID = @IPS_GetObjectIDByIdent(HW20_HUE_DATA_IDENT, $FrameworkID);
        if ($HueDataID === false
            || IPS_GetObject($HueDataID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
            throw new RuntimeException('Hue-Datenwurzel fehlt oder ist keine Kategorie.');
        }

        $HueDevicesID = @IPS_GetObjectIDByIdent(HW20_HUE_DEVICES_IDENT, $HueDataID);
        if ($HueDevicesID === false
            || IPS_GetObject($HueDevicesID)['ObjectType'] !== OBJECTTYPE_CATEGORY
            || IPS_GetParent($HueDevicesID) !== $HueDataID) {
            throw new RuntimeException('Hue-Devices-Wurzel fehlt oder besitzt eine ungültige Eltern-Kind-Beziehung.');
        }

        return (int)$HueDevicesID;
    }

    /**
     * Sucht die Bridge-Kategorie innerhalb der verwalteten Hue-Devices-Wurzel.
     * Liefert null, wenn sie noch nicht existiert. Keine Symcon-Schreibzugriffe.
     */
    private function FindBridgeParentID(string $BridgeKey): ?int
    {
        $HueDevicesID = $this->GetHueDevicesParentID();
        $BridgeIdent = HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX . $BridgeKey;
        $BridgeID = @IPS_GetObjectIDByIdent($BridgeIdent, $HueDevicesID);

        if ($BridgeID === false) {
            return null;
        }

        if (IPS_GetObject($BridgeID)['ObjectType'] !== OBJECTTYPE_CATEGORY
            || IPS_GetParent($BridgeID) !== $HueDevicesID) {
            throw new RuntimeException('Hue-Bridge-Objekt ist keine gültige Kategorie: ' . $BridgeIdent);
        }

        return (int)$BridgeID;
    }

    private function CreateOrUpdateDevice(
        int $ParentID,
        string $BridgeKey,
        array $Device,
        ?string $LightRID,
        array $Groups,
        int $Mask,
        array $State
    ): int {
        $DeviceID = trim((string)$Device['id']);
        $Name = trim((string)($Device['name'] ?? ''));
        if ($Name === '') {
            throw new RuntimeException('Hue-Device besitzt keinen Namen: ' . $DeviceID);
        }

        $Ident = 'HUE_' . $BridgeKey . '_' . $this->SanitizeIdent($DeviceID);
        $ObjectID = @IPS_GetObjectIDByIdent($Ident, $ParentID);
        if ($ObjectID === false) {
            throw new RuntimeException('Device-Kategorie fehlt trotz Auswahl zur Provisionierung: ' . $Ident);
        }
        $this->AssertExistingIdentity((int)$ObjectID, [
            'bridge' => $BridgeKey,
            'device_id' => $DeviceID
        ]);

        IPS_SetName((int)$ObjectID, $Name);
        $Variables = $this->CreateVariables((int)$ObjectID, $Mask);
        $Existing = $this->ReadHueData($Variables[HW20_HUE_OBJECT_DATA_IDENT]);
        $Data = array_replace(HW20_HUE_DEVICE_DATA_DEFAULT, $Existing, [
            'name' => $Name,
            'symcon_id' => (int)$ObjectID,
            'bridge' => $BridgeKey,
            'device_id' => $DeviceID,
            'light_rid' => $LightRID,
            'groups' => $Groups
        ]);
        $Data['groups'] = array_replace(['rooms' => [], 'zones' => []], is_array($Data['groups'] ?? null) ? $Data['groups'] : [], $Groups);
        foreach (['manufacturer', 'product_name', 'model_id', 'product_archetype', 'software_version', 'archetype'] as $Field) {
            if (isset($Device[$Field])) {
                $Data[$Field] = $Device[$Field];
            }
        }
        $this->WriteHueData($Variables[HW20_HUE_OBJECT_DATA_IDENT], $Data);
        $this->SetNativeValues((int)$ObjectID, $Variables, $State, $BridgeKey, $DeviceID, $LightRID, $Groups);
        return (int)$ObjectID;
    }

    private function CreateOrUpdateZone(
        int $ParentID,
        string $BridgeKey,
        array $Zone,
        int $Mask,
        array $State,
        array $Reference,
        array $DeviceByLight
    ): int {
        $ResourceID = trim((string)$Zone['id']);
        $Name = trim((string)($Zone['name'] ?? ''));
        if ($Name === '') {
            throw new RuntimeException('Hue-Zone besitzt keinen Namen: ' . $ResourceID);
        }

        $Ident = 'HUE_' . $BridgeKey . '_ZONE_' . $this->SanitizeIdent($ResourceID);
        $ObjectID = @IPS_GetObjectIDByIdent($Ident, $ParentID);
        if ($ObjectID === false) {
            throw new RuntimeException('Zone-Kategorie fehlt trotz Auswahl zur Provisionierung: ' . $Ident);
        }
        $this->AssertExistingIdentity((int)$ObjectID, [
            'bridge' => $BridgeKey,
            'resource_type' => 'zone',
            'resource_id' => $ResourceID
        ]);

        IPS_SetName((int)$ObjectID, $Name);
        $Variables = $this->CreateVariables((int)$ObjectID, $Mask);
        $Existing = $this->ReadHueData($Variables[HW20_HUE_OBJECT_DATA_IDENT]);
        $Data = array_replace(HW20_HUE_GROUP_DATA_DEFAULT, $Existing, [
            'name' => $Name,
            'symcon_id' => (int)$ObjectID,
            'bridge' => $BridgeKey,
            'resource_type' => 'zone',
            'resource_id' => $ResourceID,
            'grouped_light_id' => $Zone['grouped_light_id']
        ]);

        // Eine bestehende Referenz bleibt erhalten, solange ihre Light-RID
        // weiterhin zu einem Device des aktuellen HueInventory gehört.
        $ExistingReference = is_array($Existing['reference'] ?? null)
            ? $Existing['reference']
            : [];
        $ExistingReferenceRID = $ExistingReference['light_rid'] ?? null;

        if ($Reference !== []) {
            // Die aktuelle Zuordnung hat Vorrang. Insbesondere wird eine
            // veraltete Symcon-Objekt-ID entfernt, wenn das Device nicht
            // provisioniert/ausgewählt ist.
            $Data['reference'] = array_replace($ExistingReference, $Reference);
        } elseif (
            is_string($ExistingReferenceRID)
            && trim($ExistingReferenceRID) !== ''
            && isset($DeviceByLight[$ExistingReferenceRID])
        ) {
            $Data['reference'] = $ExistingReference;
        } else {
            // Keine gültige bisherige und keine geeignete neue Referenz.
            $Data['reference'] = HW20_HUE_GROUP_DATA_DEFAULT['reference'];
        }
        $this->WriteHueData($Variables[HW20_HUE_OBJECT_DATA_IDENT], $Data);
        $this->SetNativeValues((int)$ObjectID, $Variables, $State, $BridgeKey, null, null, []);
        return (int)$ObjectID;
    }

    private function CreateVariables(int $ParentID, int $Mask): array
    {
        $Created = [];
        foreach (HW20_HUE_VARIABLE_DEFINITIONS as $Bit => $Definition) {
            if (($Mask & (int)$Bit) === 0) {
                continue;
            }

            $Ident = (string)$Definition['ident'];
            $VariableID = @IPS_GetObjectIDByIdent($Ident, $ParentID);
            $Type = match ($Definition['type']) {
                'boolean' => VARIABLETYPE_BOOLEAN,
                'integer' => VARIABLETYPE_INTEGER,
                'float' => VARIABLETYPE_FLOAT,
                'string' => VARIABLETYPE_STRING,
                default => throw new RuntimeException('Unbekannter Variablentyp: ' . $Definition['type'])
            };

            if ($VariableID === false) {
                $VariableID = IPS_CreateVariable($Type);
                IPS_SetParent($VariableID, $ParentID);
                IPS_SetIdent($VariableID, $Ident);
                IPS_SetName($VariableID, (string)$Definition['name']);
                if ((string)($Definition['profile'] ?? '') !== '') {
                    IPS_SetVariableCustomProfile($VariableID, (string)$Definition['profile']);
                }
                $this->SetDefaultValue($VariableID, $Definition['type'], $Definition['default']);
            } else {
                if (IPS_GetObject($VariableID)['ObjectType'] !== OBJECTTYPE_VARIABLE
                    || IPS_GetVariable($VariableID)['VariableType'] !== $Type) {
                    throw new RuntimeException('Vorhandene Hue-Variable hat einen inkompatiblen Typ: ' . $Ident);
                }
            }
            $Created[$Ident] = (int)$VariableID;
        }

        if (!isset($Created[HW20_HUE_OBJECT_DATA_IDENT])) {
            throw new RuntimeException('HueData wurde bei der Provisionierung nicht angelegt.');
        }

        $this->ConfigureVariableActions($Created);
        return $Created;
    }

    /**
     * Bindet die nativen Bedienvariablen an das gemeinsame Hue-Aktionsskript.
     * Das Skript wird nur initial befüllt oder aktualisiert, wenn es bereits
     * durch den HW20-eigenen Versionsmarker gekennzeichnet ist.
     */
    private function ConfigureVariableActions(array $Variables): void
    {
        $ScriptsCategoryID = defined('HW20_FRAMEWORK_SCRIPTS_CATEGORY_ID')
            ? (int)HW20_FRAMEWORK_SCRIPTS_CATEGORY_ID
            : 0;

        if ($ScriptsCategoryID <= 0 || !IPS_ObjectExists($ScriptsCategoryID)) {
            throw new RuntimeException('Die zentrale HW20-Scriptkategorie fehlt.');
        }

        $ScriptID = @IPS_GetObjectIDByIdent(
            'HW20_globalHueActionScript',
            $ScriptsCategoryID
        );

        if ($ScriptID === false || !IPS_ObjectExists($ScriptID)) {
            throw new RuntimeException('Das zentrale Script HW20_globalHueActionScript fehlt.');
        }

        if ((IPS_GetObject($ScriptID)['ObjectType'] ?? null) !== OBJECTTYPE_SCRIPT) {
            throw new RuntimeException('HW20_globalHueActionScript ist kein Scriptobjekt.');
        }

        $ScriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'HW20_globalHueActionScript.php';
        if (!is_file($ScriptPath) || !is_readable($ScriptPath)) {
            throw new RuntimeException('Die Quelldatei des zentralen Hue-Aktionsskripts fehlt.');
        }

        $ScriptContent = file_get_contents($ScriptPath);
        if (!is_string($ScriptContent) || trim($ScriptContent) === '') {
            throw new RuntimeException('Die Quelldatei des zentralen Hue-Aktionsskripts ist leer.');
        }

        $ExistingContent = (string)IPS_GetScriptContent((int)$ScriptID);
        $ExistingExecutableContent = trim(str_replace(
            ['<?php', '<?', '?>'],
            '',
            $ExistingContent
        ));

        if (
            $ExistingExecutableContent !== ''
            && strpos($ExistingContent, 'HW20_GLOBAL_HUE_ACTION_V1') === false
        ) {
            throw new RuntimeException(
                'Das vorhandene HW20_globalHueActionScript enthält eigenen Inhalt und wird nicht überschrieben.'
            );
        }

        if (
            $ExistingExecutableContent === ''
            || $ExistingContent !== $ScriptContent
        ) {
            if (!IPS_SetScriptContent((int)$ScriptID, $ScriptContent)) {
                throw new RuntimeException('Das zentrale Hue-Aktionsskript konnte nicht aktualisiert werden.');
            }
        }

        $ActionIdents = [
            HW20_HUE_IDENT_ON,
            HW20_HUE_IDENT_BRIGHTNESS,
            HW20_HUE_IDENT_COLOR_X,
            HW20_HUE_IDENT_COLOR_Y,
            HW20_HUE_IDENT_COLOR_RGB,
            HW20_HUE_IDENT_MIREK
        ];

        foreach ($ActionIdents as $Ident) {
            if (!isset($Variables[$Ident])) {
                continue;
            }

            if (!IPS_SetVariableCustomAction((int)$Variables[$Ident], (int)$ScriptID)) {
                throw new RuntimeException('Custom Action konnte nicht gesetzt werden: ' . $Ident);
            }
        }
    }

    private function SetDefaultValue(int $VariableID, string $Type, mixed $Value): void
    {
        match ($Type) {
            'boolean' => SetValueBoolean($VariableID, (bool)$Value),
            'integer' => SetValueInteger($VariableID, (int)$Value),
            'float' => SetValueFloat($VariableID, (float)$Value),
            'string' => SetValueString($VariableID, (string)$Value),
            default => null
        };
    }

    private function SetNativeValues(
        int $ObjectID,
        array $Variables,
        array $State,
        string $BridgeKey,
        ?string $DeviceID,
        ?string $LightRID,
        array $Groups
    ): void {
        if (isset($Variables[HW20_HUE_IDENT_BRIDGE])) {
            SetValueString($Variables[HW20_HUE_IDENT_BRIDGE], $BridgeKey);
        }
        if ($DeviceID !== null && isset($Variables[HW20_HUE_IDENT_DEVICE_ID])) {
            SetValueString($Variables[HW20_HUE_IDENT_DEVICE_ID], $DeviceID);
        }
        // Die native Light-RID bleibt als Variable bestehen, auch wenn
        // der Light-Service vorübergehend aus dem Inventory verschwunden ist.
        // In diesem Fall wird ihr alter Wert ausdrücklich geleert.
        $LightRIDVariableID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_LIGHT_RID,
            $ObjectID
        );
        if ($LightRIDVariableID !== false) {
            SetValueString($LightRIDVariableID, $LightRID ?? '');
        }
        if (isset($Variables[HW20_HUE_IDENT_GROUP_REFS])) {
            $JSON = json_encode($Groups, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($JSON !== false) {
                SetValueString($Variables[HW20_HUE_IDENT_GROUP_REFS], $JSON);
            }
        }

        if (array_key_exists('on', $State) && isset($Variables[HW20_HUE_IDENT_ON])) {
            SetValueBoolean($Variables[HW20_HUE_IDENT_ON], $State['on']);
        }
        if (array_key_exists('brightness', $State) && isset($Variables[HW20_HUE_IDENT_BRIGHTNESS])) {
            SetValueFloat($Variables[HW20_HUE_IDENT_BRIGHTNESS], (float)$State['brightness']);
        }
        if (isset($State['color']['xy'])) {
            if (isset($Variables[HW20_HUE_IDENT_COLOR_X])) {
                SetValueFloat($Variables[HW20_HUE_IDENT_COLOR_X], (float)$State['color']['xy']['x']);
            }
            if (isset($Variables[HW20_HUE_IDENT_COLOR_Y])) {
                SetValueFloat($Variables[HW20_HUE_IDENT_COLOR_Y], (float)$State['color']['xy']['y']);
            }
        }
        if (array_key_exists('mirek', $State)) {
            if ($State['mirek'] !== null && isset($Variables[HW20_HUE_IDENT_MIREK])) {
                SetValueInteger($Variables[HW20_HUE_IDENT_MIREK], (int)$State['mirek']);
            }
            if (isset($Variables[HW20_HUE_IDENT_MIREK_VALID])) {
                SetValueBoolean($Variables[HW20_HUE_IDENT_MIREK_VALID], $State['mirek'] !== null);
            }
        }

        $Timestamp = time();
        if (isset($Variables[HW20_HUE_IDENT_LAST_UPDATE])) {
            SetValueInteger($Variables[HW20_HUE_IDENT_LAST_UPDATE], $Timestamp);
        }
        if (isset($Variables[HW20_HUE_IDENT_LAST_SOURCE])) {
            SetValueString($Variables[HW20_HUE_IDENT_LAST_SOURCE], 'Hue Provisioning');
        }
    }

    private function ReadHueData(int $VariableID): array
    {
        $JSON = GetValueString($VariableID);
        if (trim($JSON) === '') {
            return [];
        }
        $Data = json_decode($JSON, true);
        if (!is_array($Data)) {
            throw new RuntimeException('Vorhandene HueData enthält ungültiges JSON.');
        }
        return $Data;
    }

    private function WriteHueData(int $VariableID, array $Data): void
    {
        $JSON = json_encode($Data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($JSON === false) {
            throw new RuntimeException('HueData konnte nicht kodiert werden.');
        }
        SetValueString($VariableID, $JSON);
    }

    private function AssertExistingIdentity(int $ObjectID, array $Expected): void
    {
        $HueDataID = @IPS_GetObjectIDByIdent(HW20_HUE_OBJECT_DATA_IDENT, $ObjectID);
        if ($HueDataID === false) {
            if (count(IPS_GetChildrenIDs($ObjectID)) !== 0) {
                throw new RuntimeException('Vorhandenes Hue-Objekt besitzt Kinder, aber keine HueData. Provisionierung abgebrochen.');
            }
            return;
        }

        $Existing = $this->ReadHueData($HueDataID);
        foreach ($Expected as $Field => $Value) {
            if (isset($Existing[$Field]) && $Existing[$Field] !== '' && $Existing[$Field] !== $Value) {
                throw new RuntimeException('Hue-Identität stimmt beim vorhandenen Objekt nicht überein: ' . $Field);
            }
        }
    }

    private function GetLightCapabilities(array $BridgeCapabilities, string $LightRID): array
    {
        $Lights = $BridgeCapabilities['lights'] ?? null;
        if (!is_array($Lights) || !isset($Lights[$LightRID]) || !is_array($Lights[$LightRID])) {
            throw new RuntimeException('Capability-Datensatz fehlt für Light ' . $LightRID . '.');
        }
        $Capability = $Lights[$LightRID];
        if (($Capability['resource_id'] ?? null) !== $LightRID || empty($Capability['ok'])) {
            throw new RuntimeException('Capability-Datensatz ist ungültig oder gehört zu einer anderen Light-ID: ' . $LightRID);
        }
        return $Capability;
    }

    private function GetZoneLightCapabilities(array $Zone, array $DeviceByLight, array $BridgeCapabilities): array
    {
        $DeviceToLight = [];
        foreach ($DeviceByLight as $LightRID => $Device) {
            $DeviceID = (string)($Device['id'] ?? '');
            if ($DeviceID !== '') {
                $DeviceToLight[$DeviceID] = (string)$LightRID;
            }
        }

        $LightIDs = [];
        foreach (($Zone['children'] ?? []) as $Child) {
            $ResourceType = strtolower((string)($Child['rtype'] ?? ''));
            $ChildRID = trim((string)($Child['rid'] ?? ''));
            if ($ChildRID === '') {
                continue;
            }
            if ($ResourceType === 'light' && isset($DeviceByLight[$ChildRID])) {
                $LightIDs[$ChildRID] = true;
            } elseif ($ResourceType === 'device' && isset($DeviceToLight[$ChildRID])) {
                $LightIDs[$DeviceToLight[$ChildRID]] = true;
            }
        }

        $Capabilities = [];
        foreach (array_keys($LightIDs) as $LightRID) {
            $Capabilities[$LightRID] = $this->GetLightCapabilities($BridgeCapabilities, $LightRID);
        }
        return $Capabilities;
    }

    private function GetDeviceMask(array $Capabilities, bool $HasLight): int
    {
        $Mask = HW20_HUE_VAR_JSON
            | HW20_HUE_VAR_BRIDGE
            | HW20_HUE_VAR_DEVICE_ID
            | HW20_HUE_VAR_GROUP_REFS
            | HW20_HUE_VAR_CONNECTIVITY
            | HW20_HUE_VAR_LAST_SEEN
            | HW20_HUE_VAR_LAST_UPDATE
            | HW20_HUE_VAR_LAST_SOURCE;

        if ($HasLight) {
            $Features = (new HW20_HueCapabilityManager())->GetCommonFeatures($Capabilities);
            $Mask |= HW20_HUE_VAR_LIGHT_RID;
            if ($Features['on_off']) {
                $Mask |= HW20_HUE_VAR_ON;
            }
            if ($Features['dimming']) {
                $Mask |= HW20_HUE_VAR_BRIGHTNESS;
            }
            if ($Features['xy_color']) {
                $Mask |= HW20_HUE_VAR_COLOR_X | HW20_HUE_VAR_COLOR_Y | HW20_HUE_VAR_COLOR_RGB;
            }
            if ($Features['color_temperature']) {
                $Mask |= HW20_HUE_VAR_MIREK | HW20_HUE_VAR_MIREK_VALID;
            }
        }
        return $Mask;
    }

    private function GetZoneMask(array $Capabilities): int
    {
        $Mask = HW20_HUE_VAR_JSON
            | HW20_HUE_VAR_BRIDGE
            | HW20_HUE_VAR_LAST_SEEN
            | HW20_HUE_VAR_LAST_UPDATE
            | HW20_HUE_VAR_LAST_SOURCE;
        $Features = (new HW20_HueCapabilityManager())->GetCommonFeatures($Capabilities);
        if ($Features['on_off']) {
            $Mask |= HW20_HUE_VAR_ON;
        }
        if ($Features['dimming']) {
            $Mask |= HW20_HUE_VAR_BRIGHTNESS;
        }
        if ($Features['xy_color']) {
            $Mask |= HW20_HUE_VAR_COLOR_X | HW20_HUE_VAR_COLOR_Y | HW20_HUE_VAR_COLOR_RGB;
        }
        if ($Features['color_temperature']) {
            $Mask |= HW20_HUE_VAR_MIREK | HW20_HUE_VAR_MIREK_VALID;
        }
        return $Mask;
    }

    private function ExtractState(array $Resource): array
    {
        $State = [];
        if (isset($Resource['on']['on']) && is_bool($Resource['on']['on'])) {
            $State['on'] = $Resource['on']['on'];
        }
        if (isset($Resource['dimming']['brightness']) && is_numeric($Resource['dimming']['brightness'])) {
            $State['brightness'] = (float)$Resource['dimming']['brightness'];
        }
        if (isset($Resource['color']['xy']['x'], $Resource['color']['xy']['y'])) {
            $State['color']['xy'] = [
                'x' => (float)$Resource['color']['xy']['x'],
                'y' => (float)$Resource['color']['xy']['y']
            ];
        }
        if (array_key_exists('color_temperature', $Resource)) {
            $State['mirek'] = $Resource['color_temperature']['mirek'] ?? null;
        }
        return $State;
    }

    private function GetDeviceGroupRefs(array $BridgeData, string $DeviceID, ?string $LightRID): array
    {
        $Refs = ['rooms' => [], 'zones' => []];
        foreach (['rooms' => 'rooms', 'zones' => 'zones'] as $Key => $Field) {
            foreach (($BridgeData[$Field] ?? []) as $Group) {
                foreach (($Group['children'] ?? []) as $Child) {
                    $RID = (string)($Child['rid'] ?? '');
                    if ($RID === $DeviceID || ($LightRID !== null && $RID === $LightRID)) {
                        $Refs[$Key][] = [
                            'rid' => (string)$Group['id'],
                            'name' => (string)$Group['name']
                        ];
                        break;
                    }
                }
            }
        }
        return $Refs;
    }

    private function GetZoneReference(array $Zone, array $DeviceByLight, array $DeviceObjectIDs): array
    {
        foreach (($Zone['children'] ?? []) as $Child) {
            $ResourceType = strtolower((string)($Child['rtype'] ?? ''));
            if (!in_array($ResourceType, ['device', 'light'], true)) {
                continue;
            }

            $ChildRID = trim((string)($Child['rid'] ?? ''));
            if ($ChildRID === '') {
                continue;
            }

            foreach ($DeviceByLight as $LightRID => $Device) {
                if ($ChildRID !== $LightRID && $ChildRID !== (string)($Device['id'] ?? '')) {
                    continue;
                }

                return [
                    'light_rid' => (string)$LightRID,
                    'device_object_id' => $DeviceObjectIDs[$Device['id']] ?? null,
                    'name' => (string)($Device['name'] ?? '')
                ];
            }
        }
        return [];
    }

    private function SanitizeIdent(string $Value): string
    {
        $Ident = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', $Value) ?? '');
        return $Ident !== '' ? $Ident : 'UNKNOWN';
    }
}
