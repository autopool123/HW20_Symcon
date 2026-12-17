<?php
declare(strict_types=1);

/**
 * HW20_HueControlManager
 *
 * Fachliche, sichere Steuerung von einzelnen Hue-Lampen und Hue-Zonen.
 * Die technische Kommunikation erfolgt ausschließlich über HW20_HueApi.
 */
class HW20_HueControlManager
{
    private HW20_HueApi $HueApi;

    public function __construct(HW20_HueApi $HueApi)
    {
        $this->HueApi = $HueApi;
    }

    /**
     * Einheitlicher Einstieg für die sichere Steuerung von einzelnen Hue-Lampen
     * und Hue-Zonen einschließlich der konfigurierten Versorgungen.
     *
     * Der Ressourcentyp wird ausschließlich aus der HueData des Zielobjekts
     * bestimmt. Die Versorgungsorchestrierung ist für alle Typen identisch.
     */
    public function SetPowerSafe(int $ObjectID, array $Settings): array
    {
        if ($ObjectID <= 0) {
            return $this->Failure('validate_input', 'Ungültige Objekt-ID.');
        }

        $HueDataID = @IPS_GetObjectIDByIdent('HueData', $ObjectID);
        if ($HueDataID === false) {
            return $this->Failure('read_huedata', 'HueData des Steuerungsobjekts fehlt.');
        }

        $HueData = json_decode(GetValueString($HueDataID), true);
        if (!is_array($HueData)) {
            return $this->Failure('read_huedata', 'HueData enthält kein gültiges JSON.');
        }

        // Einzelne Geräte-HueData verwenden light_rid; Gruppen-HueData
        // verwenden resource_type sowie resource_id/grouped_light_id.
        $LightRID = $HueData['light_rid'] ?? null;
        $ResourceType = strtolower(trim((string)($HueData['resource_type'] ?? '')));

        if (is_string($LightRID) && trim($LightRID) !== '') {
            return $this->ExecutePowerSafe(
                $ObjectID,
                $Settings,
                fn(): array => $this->SetLightSafe($ObjectID, $Settings)
            );
        }

        if ($ResourceType === 'zone') {
            return $this->ExecutePowerSafe(
                $ObjectID,
                $Settings,
                fn(): array => $this->SetRoomOrZoneSafe($ObjectID, $Settings)
            );
        }

        if ($ResourceType === 'room') {
            return $this->Failure(
                'unsupported_resource_type',
                'Hue-Räume werden derzeit nicht angesteuert. Unterstützt werden einzelne Hue-Leuchten und Hue-Zonen.'
            );
        }

        return $this->Failure(
            'validate_huedata',
            'Nicht unterstützter Hue-Ressourcentyp: ' . ($ResourceType !== '' ? $ResourceType : '(leer)')
        );
    }

    /**
     * Rückwärtskompatibler Einstieg für bisherige Zonen-Aufrufer.
     */
    public function SetZonePowerSafe(int $ZoneObjectID, array $Settings): array
    {
        return $this->SetPowerSafe($ZoneObjectID, $Settings);
    }

    /**
     * Rückwärtskompatibler Einstieg für bisherige Einzellicht-Aufrufer.
     */
    public function SetLightPowerSafe(int $LightObjectID, array $Settings): array
    {
        return $this->SetPowerSafe($LightObjectID, $Settings);
    }

    /**
     * Führt die Versorgungsorchestrierung unabhängig vom Hue-Schaltbefehl aus.
     *
     * Versorgungsschaltfehler verhindern den Hue-Befehl ausdrücklich nicht.
     *
     * @param callable():array $HueAction
     */
    private function ExecutePowerSafe(
        int $ObjectID,
        array $Settings,
        callable $HueAction
    ): array {
        if (!array_key_exists('on', $Settings)) {
            return $HueAction();
        }

        // Ungültige Einstellungen dürfen keine Versorgung schalten.
        $Build = $this->BuildChanges($Settings);
        if (empty($Build['ok'])) {
            return $this->Failure(
                'validate_settings',
                $Build['error'] ?? 'Ungültige Einstellungen.'
            );
        }

        $On = $Settings['on'];
        if (!is_bool($On)) {
            return $this->Failure('validate_settings', "'on' muss true oder false sein.");
        }

        if ($On) {
            $PowerResult = $this->ProcessPowerSupplies($ObjectID, true);
            $HueResult = $HueAction();
        } else {
            // Strom erst nach bestätigtem Hue-Ausschaltbefehl wegnehmen.
            $HueResult = $HueAction();
            if (!empty($HueResult['ok'])) {
                $PowerResult = $this->ProcessPowerSupplies($ObjectID, false);
            } else {
                $PowerResult = [
                    'ok' => true,
                    'requested_state' => false,
                    'items' => [],
                    'skipped' => true,
                    'reason' => 'Hue-Ausschaltung nicht erfolgreich; Versorgungen bleiben unverändert.'
                ];
            }
        }

        return [
            'ok' => !empty($HueResult['ok']) && !empty($PowerResult['ok']),
            'step' => 'power_and_hue',
            'object_id' => $ObjectID,
            'requested_on' => $On,
            'power_supplies' => $PowerResult,
            'hue' => $HueResult,
            'hue_ok' => !empty($HueResult['ok']),
            'power_supplies_ok' => !empty($PowerResult['ok'])
        ];
    }

    /**
     * Bearbeitet alle Versorgungen einzeln. Fehler eines Eintrags verhindern
     * nicht die Bearbeitung der nachfolgenden Einträge.
     */
    private function ProcessPowerSupplies(int $ObjectID, bool $On): array
    {
        $HueDataID = @IPS_GetObjectIDByIdent('HueData', $ObjectID);
        if ($HueDataID === false) {
            return [
                'ok' => false,
                'requested_state' => $On,
                'items' => [],
                'errors' => ['HueData des Steuerungsobjekts fehlt.']
            ];
        }

        $HueData = json_decode(GetValueString($HueDataID), true);
        if (!is_array($HueData)) {
            return [
                'ok' => false,
                'requested_state' => $On,
                'items' => [],
                'errors' => ['HueData enthält kein gültiges JSON.']
            ];
        }

        $Supplies = $HueData['power_supplies'] ?? [];
        if (!is_array($Supplies) || !array_is_list($Supplies)) {
            return [
                'ok' => false,
                'requested_state' => $On,
                'items' => [],
                'errors' => ['HueData.power_supplies muss eine Liste sein.']
            ];
        }

        $Items = [];
        $Errors = [];
        $SwitchedOn = false;

        foreach ($Supplies as $Index => $Supply) {
            $Item = [
                'index' => $Index,
                'symcon_id' => null,
                'status' => 'error'
            ];

            try {
                if (!is_array($Supply)) {
                    throw new InvalidArgumentException('Eintrag muss ein Objekt sein.');
                }

                $ID = $Supply['symcon_id'] ?? null;
                if (
                    (!is_int($ID) && !(is_string($ID) && ctype_digit($ID)))
                    || (int)$ID <= 0
                ) {
                    throw new InvalidArgumentException('symcon_id muss eine positive Objekt-ID sein.');
                }
                $ID = (int)$ID;
                $Item['symcon_id'] = $ID;

                $Allowed = $Supply['switch_allowed'] ?? 0;
                if (
                    (!is_int($Allowed) && !(is_string($Allowed) && ctype_digit($Allowed)))
                    || (int)$Allowed < 0
                    || (int)$Allowed > 3
                ) {
                    throw new InvalidArgumentException('switch_allowed muss eine Integer-Bitmaske von 0 bis 3 sein.');
                }
                $Allowed = (int)$Allowed;
                $Item['switch_allowed'] = $Allowed;

                if (!IPS_ObjectExists($ID)) {
                    throw new RuntimeException('Versorgungsobjekt existiert nicht.');
                }

                $Object = IPS_GetObject($ID);
                if (($Object['ObjectType'] ?? null) !== OBJECTTYPE_VARIABLE) {
                    throw new RuntimeException('Versorgungsreferenz ist keine Variable.');
                }

                $Variable = IPS_GetVariable($ID);
                if (($Variable['VariableType'] ?? null) !== VARIABLETYPE_BOOLEAN) {
                    throw new RuntimeException('Versorgungsvariable muss Boolean sein.');
                }

                $Current = GetValueBoolean($ID);
                $Item['current_state'] = $Current;
                $Item['requested_state'] = $On;

                if ($Current === $On) {
                    $Item['status'] = 'already_in_state';
                    $Items[] = $Item;
                    continue;
                }

                $PermissionBit = $On ? 1 : 2;
                if (($Allowed & $PermissionBit) === 0) {
                    $Item['status'] = 'not_allowed';
                    $Item['message'] = $On
                        ? 'Einschalten dieser Versorgung ist nicht freigegeben.'
                        : 'Ausschalten dieser Versorgung ist nicht freigegeben.';
                    $Items[] = $Item;
                    continue;
                }

                RequestAction($ID, $On);
                $Item['status'] = 'switch_requested';
                $Item['message'] = $On
                    ? 'Einschaltanforderung gesendet.'
                    : 'Ausschaltanforderung gesendet.';
                $Items[] = $Item;

                if ($On) {
                    $SwitchedOn = true;
                }
            } catch (Throwable $e) {
                $Item['status'] = 'error';
                $Item['error'] = $e->getMessage();
                $Items[] = $Item;
                $Errors[] = [
                    'index' => $Index,
                    'symcon_id' => $Item['symcon_id'],
                    'error' => $e->getMessage()
                ];
            }
        }

        // Einmalige Stabilisierungszeit, nachdem alle Einschaltanforderungen
        // abgesetzt wurden. Ein Fehler dabei wird ebenfalls separat gemeldet.
        if ($On && $SwitchedOn) {
            try {
                IPS_Sleep(2000);
            } catch (Throwable $e) {
                $Errors[] = [
                    'index' => null,
                    'symcon_id' => null,
                    'error' => 'Versorgungs-Stabilisierungszeit fehlgeschlagen: ' . $e->getMessage()
                ];
            }
        }

        return [
            'ok' => $Errors === [],
            'requested_state' => $On,
            'items' => $Items,
            'changed_count' => count(array_filter(
                $Items,
                static fn(array $Item): bool => $Item['status'] === 'switch_requested'
            )),
            'skipped_count' => count(array_filter(
                $Items,
                static fn(array $Item): bool => in_array(
                    $Item['status'],
                    ['already_in_state', 'not_allowed'],
                    true
                )
            )),
            'errors' => $Errors
        ];
    }

    /**
     * Steuert eine Hue-Zone anhand der Symcon-Objekt-ID.
     *
     * InhibitLimits ist eine optionale Zoneneinstellung in deren HueData:
     * - true oder nicht vorhanden: keine automatische Min-/Max-Anpassung
     * - false: gemeinsame Min-/Max-Grenzen der enthaltenen Lampen anwenden
     */
    public function SetRoomOrZoneSafe(int $GroupObjectID, array $Settings): array
    {
        if ($GroupObjectID <= 0) {
            return $this->Failure('validate_input', 'Ungültige GroupObjectID.');
        }

        if ($Settings === []) {
            return $this->Failure('validate_settings', 'Keine Einstellungen übergeben.');
        }

        $HueDataID = @IPS_GetObjectIDByIdent('HueData', $GroupObjectID);
        if ($HueDataID === false) {
            return $this->Failure('read_huedata', 'HueData der Zone fehlt.');
        }

        $HueData = json_decode(GetValueString($HueDataID), true);
        if (!is_array($HueData)) {
            return $this->Failure('read_huedata', 'HueData der Zone enthält kein gültiges JSON.');
        }

        $BridgeKey = strtoupper(trim((string)($HueData['bridge'] ?? '')));
        $ResourceType = strtolower(trim((string)($HueData['resource_type'] ?? '')));
        $ResourceID = trim((string)($HueData['resource_id'] ?? ''));
        $GroupedLightID = trim((string)($HueData['grouped_light_id'] ?? ''));

        if ($ResourceType === 'room') {
            return $this->Failure(
                'unsupported_resource_type',
                'Hue-Räume werden derzeit nicht angesteuert. Diese Methode ist ausschließlich für Hue-Zonen vorgesehen.'
            );
        }

        if ($BridgeKey === '' || $ResourceType !== 'zone' || $ResourceID === '' || $GroupedLightID === '') {
            return $this->Failure(
                'validate_huedata',
                'HueData muss bridge, resource_type=zone, resource_id und grouped_light_id enthalten.'
            );
        }

        $InhibitLimits = true;
        if (
            array_key_exists('InhibitLimits', $HueData)
            && $HueData['InhibitLimits'] !== null
        ) {
            if (!is_bool($HueData['InhibitLimits'])) {
                return $this->Failure(
                    'validate_huedata',
                    'HueData.InhibitLimits muss null, true oder false sein.'
                );
            }
            $InhibitLimits = $HueData['InhibitLimits'];
        }

        $Build = $this->BuildChanges($Settings);
        if (empty($Build['ok'])) {
            return $this->Failure('validate_settings', $Build['error'] ?? 'Ungültige Einstellungen.');
        }

        $GroupResult = $this->ReadResource($BridgeKey, $ResourceType, $ResourceID);
        if (empty($GroupResult['ok'])) {
            return $this->Failure('read_group', 'Hue-Zone konnte nicht gelesen werden.', $GroupResult);
        }

        $Group = $GroupResult['resource'];
        $LightIDs = [];
        $DeviceIDs = [];

        foreach (($Group['children'] ?? []) as $Child) {
            if (!is_array($Child)) {
                continue;
            }

            $Type = strtolower(trim((string)($Child['rtype'] ?? '')));
            $RID = trim((string)($Child['rid'] ?? ''));

            if ($RID === '') {
                continue;
            }

            if ($Type === 'light') {
                $LightIDs[$RID] = $RID;
            } elseif ($Type === 'device') {
                $DeviceIDs[$RID] = $RID;
            }
        }

        // Hue-Zonen enthalten direkte Light-Referenzen. Die Auflösung bleibt
        // defensiv auch für Device-Referenzen, falls die Hue-API sie liefert.
        if ($DeviceIDs !== []) {
            $DevicesResult = $this->HueApi->HueRequest($BridgeKey, 'GET', 'device');
            if (empty($DevicesResult['ok'])) {
                return $this->Failure('read_devices', 'Hue-Devices konnten nicht gelesen werden.', $DevicesResult);
            }

            $Devices = $this->NormalizeResourceList($DevicesResult['data'] ?? []);
            $DevicesByID = [];
            foreach ($Devices as $Device) {
                if (is_array($Device) && !empty($Device['id'])) {
                    $DevicesByID[(string)$Device['id']] = $Device;
                }
            }

            $MissingDevices = [];
            foreach ($DeviceIDs as $DeviceID) {
                if (!isset($DevicesByID[$DeviceID])) {
                    $MissingDevices[] = $DeviceID;
                    continue;
                }

                foreach (($DevicesByID[$DeviceID]['services'] ?? []) as $Service) {
                    if (
                        is_array($Service)
                        && strtolower((string)($Service['rtype'] ?? '')) === 'light'
                        && !empty($Service['rid'])
                    ) {
                        $LightIDs[(string)$Service['rid']] = (string)$Service['rid'];
                    }
                }
            }

            if ($MissingDevices !== []) {
                return $this->Failure(
                    'resolve_devices',
                    'Nicht alle Geräte der Raum-/Zonengruppe konnten aufgelöst werden.',
                    ['missing_devices' => $MissingDevices]
                );
            }
        }

        if ($LightIDs === []) {
            return $this->Failure('resolve_lights', 'Die Zone enthält keine auflösbaren Hue-Lampen.');
        }

        $Capabilities = [];
        foreach ($LightIDs as $LightID) {
            $LightResult = $this->ReadResource($BridgeKey, 'light', $LightID);
            if (empty($LightResult['ok'])) {
                return $this->Failure(
                    'read_capabilities',
                    'Fähigkeiten einer Gruppenlampe konnten nicht ermittelt werden.',
                    ['resource_id' => $LightID, 'details' => $LightResult]
                );
            }
            $Capabilities[$LightID] = $this->ExtractCapabilities($LightResult['resource']);
        }

        $CapabilityProblems = $this->ValidateCapabilities($Settings, $Capabilities);
        if ($CapabilityProblems !== []) {
            return $this->Failure(
                'validate_capabilities',
                'Gruppenbefehl wegen fehlender oder nicht unterstützter Funktionen abgebrochen.',
                ['problems' => $CapabilityProblems, 'light_count' => count($Capabilities)]
            );
        }

        $EffectiveSettings = $Settings;
        $Adjustments = [];

        // Ohne automatische Anpassung muss der angeforderte Mirek-Wert
        // weiterhin innerhalb jedes individuellen Lampenbereichs liegen.
        if ($InhibitLimits && array_key_exists('mirek', $Settings)) {
            $RangeProblems = [];
            foreach ($Capabilities as $ResourceID => $Cap) {
                $RequestedMirek = (float)$Settings['mirek'];
                $Minimum = $Cap['mirek_minimum'] ?? null;
                $Maximum = $Cap['mirek_maximum'] ?? null;

                if (
                    !is_numeric($Minimum)
                    || !is_numeric($Maximum)
                    || $RequestedMirek < (float)$Minimum
                    || $RequestedMirek > (float)$Maximum
                ) {
                    $RangeProblems[] = [
                        'resource_id' => $ResourceID,
                        'name' => $Cap['name'],
                        'requested' => $RequestedMirek,
                        'minimum' => $Minimum,
                        'maximum' => $Maximum,
                        'reason' => 'Angeforderter Mirek-Wert liegt außerhalb des individuellen Lampenbereichs.'
                    ];
                }
            }

            if ($RangeProblems !== []) {
                return $this->Failure(
                    'validate_mirek',
                    'Gruppenbefehl wegen eines individuellen Mirek-Grenzwerts abgebrochen. Es wurde nichts angepasst.',
                    ['problems' => $RangeProblems]
                );
            }
        }

        if (!$InhibitLimits) {
            $LimitResult = $this->ApplyCommonLimits($EffectiveSettings, $Capabilities);
            if (empty($LimitResult['ok'])) {
                return $this->Failure(
                    'validate_limits',
                    $LimitResult['error'] ?? 'Gemeinsame Grenzwerte konnten nicht ermittelt werden.',
                    $LimitResult
                );
            }

            $EffectiveSettings = $LimitResult['settings'];
            $Adjustments = $LimitResult['adjustments'];
        }

        $EffectiveBuild = $this->BuildChanges($EffectiveSettings);
        if (empty($EffectiveBuild['ok'])) {
            return $this->Failure('build_payload', $EffectiveBuild['error'] ?? 'Hue-Payload ungültig.');
        }

        $WriteResult = $this->HueApi->HueRequest(
            $BridgeKey,
            'PUT',
            'grouped_light/' . rawurlencode($GroupedLightID),
            $EffectiveBuild['changes']
        );

        return [
            'ok' => !empty($WriteResult['ok']),
            'step' => 'write_group',
            'bridge_key' => $BridgeKey,
            'group_object_id' => $GroupObjectID,
            'resource_id' => $ResourceID,
            'grouped_light_id' => $GroupedLightID,
            'light_count' => count($Capabilities),
            'resource_type' => $ResourceType,
            'inhibit_limits' => $InhibitLimits,
            'requested_settings' => $Settings,
            'effective_settings' => $EffectiveSettings,
            'adjustments' => $Adjustments,
            'write_result' => $WriteResult
        ];
    }

    /**
     * Steuert eine einzelne Hue-Lampe anhand ihrer Symcon-Objekt-ID.
     *
     * Bei einer einzelnen Lampe gibt es nur einen individuellen
     * Capability-Bereich. Helligkeit und Mirek werden deshalb immer
     * auf die für diese Lampe zulässigen Grenzen angepasst.
     */
    public function SetLightSafe(int $LightObjectID, array $Settings): array
    {
        if ($LightObjectID <= 0) {
            return $this->Failure('validate_input', 'Ungültige LightObjectID.');
        }

        if ($Settings === []) {
            return $this->Failure('validate_settings', 'Keine Einstellungen übergeben.');
        }

        $Build = $this->BuildChanges($Settings);
        if (empty($Build['ok'])) {
            return $this->Failure('validate_settings', $Build['error'] ?? 'Ungültige Einstellungen.');
        }

        $HueDataID = @IPS_GetObjectIDByIdent('HueData', $LightObjectID);
        if ($HueDataID === false) {
            return $this->Failure('read_huedata', 'HueData der Lampe fehlt.');
        }

        $HueData = json_decode(GetValueString($HueDataID), true);
        if (!is_array($HueData)) {
            return $this->Failure('read_huedata', 'HueData der Lampe enthält kein gültiges JSON.');
        }

        $BridgeKey = strtoupper(trim((string)($HueData['bridge'] ?? '')));
        $ResourceID = trim((string)($HueData['light_rid'] ?? ''));

        if ($BridgeKey === '' || $ResourceID === '') {
            return $this->Failure(
                'validate_huedata',
                'HueData muss bridge und light_rid enthalten.'
            );
        }

        $LightResult = $this->ReadResource($BridgeKey, 'light', $ResourceID);
        if (empty($LightResult['ok'])) {
            return $this->Failure(
                'read_light',
                'Hue-Lampe konnte nicht gelesen werden.',
                $LightResult
            );
        }

        $Capabilities = [
            $ResourceID => $this->ExtractCapabilities($LightResult['resource'])
        ];

        $CapabilityProblems = $this->ValidateCapabilities($Settings, $Capabilities);
        if ($CapabilityProblems !== []) {
            return $this->Failure(
                'validate_capabilities',
                'Lampenbefehl wegen fehlender oder nicht unterstützter Funktionen abgebrochen.',
                ['problems' => $CapabilityProblems]
            );
        }

        // Bei einer einzelnen Lampe entsprechen die gemeinsamen Grenzen
        // exakt ihren individuellen Capability-Grenzen.
        $LimitResult = $this->ApplyCommonLimits($Settings, $Capabilities, true);
        if (empty($LimitResult['ok'])) {
            return $this->Failure(
                'validate_limits',
                $LimitResult['error'] ?? 'Individuelle Lampengrenzen konnten nicht ermittelt werden.',
                $LimitResult
            );
        }

        $EffectiveSettings = $LimitResult['settings'];
        $EffectiveBuild = $this->BuildChanges($EffectiveSettings);
        if (empty($EffectiveBuild['ok'])) {
            return $this->Failure(
                'build_payload',
                $EffectiveBuild['error'] ?? 'Hue-Payload ungültig.'
            );
        }

        $WriteResult = $this->HueApi->HueRequest(
            $BridgeKey,
            'PUT',
            'light/' . rawurlencode($ResourceID),
            $EffectiveBuild['changes']
        );

        return [
            'ok' => !empty($WriteResult['ok']),
            'step' => 'write_light',
            'bridge_key' => $BridgeKey,
            'light_object_id' => $LightObjectID,
            'resource_id' => $ResourceID,
            'requested_settings' => $Settings,
            'effective_settings' => $EffectiveSettings,
            'adjustments' => $LimitResult['adjustments'],
            'write_result' => $WriteResult
        ];
    }

    private function ReadResource(string $BridgeKey, string $ResourceType, string $ResourceID): array
    {
        $Result = $this->HueApi->HueRequest(
            $BridgeKey,
            'GET',
            $ResourceType . '/' . rawurlencode($ResourceID)
        );

        if (empty($Result['ok'])) {
            return $Result;
        }

        $Resources = $this->NormalizeResourceList($Result['data'] ?? []);
        foreach ($Resources as $Resource) {
            if (is_array($Resource) && (string)($Resource['id'] ?? '') === $ResourceID) {
                return ['ok' => true, 'resource' => $Resource];
            }
        }

        return [
            'ok' => false,
            'error' => 'Hue-Ressource wurde in der API-Antwort nicht gefunden.',
            'resource_type' => $ResourceType,
            'resource_id' => $ResourceID,
            'data' => $Result['data'] ?? []
        ];
    }

    private function NormalizeResourceList($Resources): array
    {
        if (!is_array($Resources)) {
            return [];
        }
        if (isset($Resources['id'])) {
            return [$Resources];
        }
        return $Resources;
    }

    private function ExtractCapabilities(array $Light): array
    {
        $ColorTemperature = $Light['color_temperature'] ?? [];
        $Schema = $ColorTemperature['mirek_schema'] ?? [];

        $HasMirekRange =
            isset($Schema['mirek_minimum'], $Schema['mirek_maximum'])
            && is_numeric($Schema['mirek_minimum'])
            && is_numeric($Schema['mirek_maximum']);

        $Minimum = $HasMirekRange ? (float)$Schema['mirek_minimum'] : null;
        $Maximum = $HasMirekRange ? (float)$Schema['mirek_maximum'] : null;

        $Plausible =
            $HasMirekRange
            && $Minimum >= 153
            && $Maximum <= 500
            && $Minimum <= $Maximum;

        return [
            'name' => (string)($Light['metadata']['name'] ?? ''),
            'on_off' => isset($Light['on']['on']),
            'dimming' => isset($Light['dimming']['brightness']),
            'min_dim_level' => $Light['dimming']['min_dim_level'] ?? null,
            'xy_color' => isset($Light['color']['xy']) && is_array($Light['color']['xy']),
            'color_temperature' => $HasMirekRange,
            'color_temperature_usable' => $Plausible,
            'mirek_minimum' => $Minimum,
            'mirek_maximum' => $Maximum
        ];
    }

    private function ValidateCapabilities(array $Settings, array $Capabilities): array
    {
        $Problems = [];

        foreach ($Capabilities as $ResourceID => $Cap) {
            $Name = $Cap['name'] !== '' ? $Cap['name'] : $ResourceID;

            $Checks = [
                'on' => ['on_off', 'Ein/Aus'],
                'brightness' => ['dimming', 'Dimmen'],
                'xy' => ['xy_color', 'XY-Farbe']
            ];

            foreach ($Checks as $Setting => [$Capability, $Label]) {
                if (array_key_exists($Setting, $Settings) && empty($Cap[$Capability])) {
                    $Problems[] = [
                        'resource_id' => $ResourceID,
                        'name' => $Name,
                        'reason' => $Label . ' wird nicht unterstützt.'
                    ];
                }
            }

            if (array_key_exists('mirek', $Settings)) {
                if (empty($Cap['color_temperature']) || empty($Cap['color_temperature_usable'])) {
                    $Problems[] = [
                        'resource_id' => $ResourceID,
                        'name' => $Name,
                        'reason' => 'Kein zuverlässig nutzbarer Farbtemperaturbereich.'
                    ];
                }
            }
        }

        return $Problems;
    }

    private function ApplyCommonLimits(array $Settings, array $Capabilities, bool $AllowMissingBrightnessMinimum = false): array
    {
        $Adjustments = [];

        if (array_key_exists('brightness', $Settings)) {
            $Minimums = [];
            foreach ($Capabilities as $ResourceID => $Cap) {
                $Minimum = $Cap['min_dim_level'] ?? null;

                if (
                    !is_numeric($Minimum)
                    || !is_finite((float)$Minimum)
                    || (float)$Minimum < 0
                    || (float)$Minimum > 100
                ) {
                    if ($AllowMissingBrightnessMinimum && $Minimum === null) {
                        continue;
                    }

                    return [
                        'ok' => false,
                        'error' => 'Mindesthelligkeit fehlt oder ist ungültig; Helligkeitsgrenze nicht bestimmbar.',
                        'resource_id' => $ResourceID
                    ];
                }

                $Minimums[] = (float)$Minimum;
            }

            // Bei Einzel-Lampen ohne von Hue gelieferten Mindestwert
            // bleibt die bereits auf 0–100 validierte Anforderung unverändert.
            if ($Minimums !== []) {
                $CommonMinimum = max($Minimums);
                $Requested = (float)$Settings['brightness'];
                $Effective = max($CommonMinimum, min(100.0, $Requested));

                if ($Effective !== $Requested) {
                    $Settings['brightness'] = $Effective;
                    $Adjustments['brightness'] = [
                        'requested' => $Requested,
                        'effective' => $Effective,
                        'common_minimum' => $CommonMinimum,
                        'common_maximum' => 100.0
                    ];
                }
            }
        }

        if (array_key_exists('mirek', $Settings)) {
            $Minimums = [];
            $Maximums = [];

            foreach ($Capabilities as $ResourceID => $Cap) {
                if (!is_numeric($Cap['mirek_minimum'] ?? null) || !is_numeric($Cap['mirek_maximum'] ?? null)) {
                    return [
                        'ok' => false,
                        'error' => 'Mirek-Grenzen fehlen; gemeinsamer Farbtemperaturbereich nicht bestimmbar.',
                        'resource_id' => $ResourceID
                    ];
                }
                $Minimums[] = (float)$Cap['mirek_minimum'];
                $Maximums[] = (float)$Cap['mirek_maximum'];
            }

            $CommonMinimum = max($Minimums);
            $CommonMaximum = min($Maximums);

            if ($CommonMinimum > $CommonMaximum) {
                return [
                    'ok' => false,
                    'error' => 'Die Lampen des Raums/der Zone besitzen keinen gemeinsamen Mirek-Bereich.',
                    'common_minimum' => $CommonMinimum,
                    'common_maximum' => $CommonMaximum
                ];
            }

            $Requested = (float)$Settings['mirek'];
            $Effective = max($CommonMinimum, min($CommonMaximum, $Requested));

            if ($Effective !== $Requested) {
                $Settings['mirek'] = (int)round($Effective);
                $Adjustments['mirek'] = [
                    'requested' => $Requested,
                    'effective' => $Settings['mirek'],
                    'common_minimum' => $CommonMinimum,
                    'common_maximum' => $CommonMaximum
                ];
            }
        }

        return [
            'ok' => true,
            'settings' => $Settings,
            'adjustments' => $Adjustments
        ];
    }

    private function BuildChanges(array $Settings): array
    {
        if ($Settings === []) {
            return ['ok' => false, 'error' => 'Keine Einstellungen übergeben.'];
        }

        $Changes = [];
        foreach ($Settings as $Key => $Value) {
            switch ($Key) {
                case 'on':
                    if (!is_bool($Value)) {
                        return ['ok' => false, 'error' => "'on' muss true oder false sein."];
                    }
                    $Changes['on'] = ['on' => $Value];
                    break;

                case 'brightness':
                    if (!is_numeric($Value) || !is_finite((float)$Value) || (float)$Value < 0 || (float)$Value > 100) {
                        return ['ok' => false, 'error' => "'brightness' muss zwischen 0 und 100 liegen."];
                    }
                    $Changes['dimming'] = ['brightness' => (float)$Value];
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
                        return ['ok' => false, 'error' => "'xy' benötigt gültige x- und y-Werte zwischen 0 und 1."];
                    }
                    $Changes['color'] = ['xy' => ['x' => (float)$Value['x'], 'y' => (float)$Value['y']]];
                    break;

                case 'mirek':
                    if (!is_numeric($Value) || !is_finite((float)$Value) || (float)$Value < 153 || (float)$Value > 500) {
                        return ['ok' => false, 'error' => "'mirek' muss zwischen 153 und 500 liegen."];
                    }
                    $Changes['color_temperature'] = ['mirek' => (int)$Value];
                    break;

                default:
                    return ['ok' => false, 'error' => 'Unbekannte Einstellung: ' . $Key];
            }
        }

        return ['ok' => true, 'changes' => $Changes];
    }

    private function Failure(string $Step, string $Error, array $Details = []): array
    {
        return [
            'ok' => false,
            'step' => $Step,
            'error' => $Error,
            'details' => $Details
        ];
    }
}
