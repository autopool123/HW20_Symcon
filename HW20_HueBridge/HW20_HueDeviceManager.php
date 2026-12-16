<?php
/**
 * ============================================================================
 * HW20_HueDeviceManager.php
 *
 * Klasse zur Verwaltung und Aktualisierung von Hue-Geräteobjekten.
 *
 * Bestandteil des IP-Symcon-Moduls HW20_HueBridge.
 *
 * Version: 1.0
 * ============================================================================
 */

declare(strict_types=1);

class HW20_HueDeviceManager
{


    /**
     * Übernimmt einen Hue-Gerätezustand in ein IP-Symcon-Geräteobjekt.
     *
     * Aktualisiert:
     * - HueData JSON
     * - Stammdaten des Geräts
     * - Gerätezustand (Ein/Aus, Helligkeit, XY, Mirek)
     * - Native IP-Symcon-Variablen
     * - Aktualisierungszeitpunkt und Datenquelle
     *
     * Die Funktion verarbeitet auch partielle Zustandsänderungen.
     * Nicht im Parameter State enthaltene Werte bleiben unverändert.
     *
     * Es erfolgt kein eigener Aufruf der Hue Bridge.
     *
     * @param int    $DeviceObjectID Symcon-ID des Hue-Geräteobjekts
     * @param string $BridgeKey      Kennung der Hue Bridge
     * @param string $LightRID       Hue API V2 Light Resource ID
     * @param array  $State          Zu übernehmende Zustandsdaten
     * @param string $Source         Herkunft der Daten
     * @param array  $Metadata       Optionale Legacy-Metadaten
     *
     * @return bool Erfolgreiche Übernahme
     */
    public function ApplyDeviceState(
        int $DeviceObjectID,
        string $BridgeKey,
        string $LightRID,
        array $State,
        string $Source = 'Hue API',
        array $Metadata = []
    ): bool {

        $BridgeKey = strtoupper(trim($BridgeKey));
        $LightRID = trim($LightRID);

        // --------------------------------------------------
        // 1. Parameter prüfen
        // --------------------------------------------------

        if ($BridgeKey === '' || $LightRID === '') {
            throw new InvalidArgumentException(
                'BridgeKey und LightRID müssen angegeben werden.'
            );
        }



        // --------------------------------------------------
        // 2. HueData einlesen
        // --------------------------------------------------

        $HueDataID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );

        if ($HueDataID === false) {
            throw new RuntimeException('HueData fehlt.');
        }

        $DeviceData = json_decode(
            GetValueString($HueDataID),
            true
        );

        if (!is_array($DeviceData)) {
            throw new RuntimeException(
                'HueData enthält kein gültiges JSON.'
            );
        }

        // --------------------------------------------------
        // 3. Technische Identität absichern
        // --------------------------------------------------

        $Identity = [
            'bridge'   => $BridgeKey,
            'light_rid' => $LightRID
        ];

        foreach ($Identity as $Field => $Value) {

            $ExistingValue = $DeviceData[$Field] ?? null;

            // Leere Bestandswerte dürfen initialisiert werden.
            if (
                $ExistingValue !== null
                && $ExistingValue !== ''
                && $ExistingValue !== $Value
            ) {
                throw new RuntimeException(
                    'Geräteidentität stimmt nicht überein: ' . $Field .
                    ' (Bestand: ' . $ExistingValue .
                    ', Event: ' . $Value . ').'
                );
            }
        }

        // --------------------------------------------------
        // 4. Stammdaten aktualisieren
        // --------------------------------------------------

        $DeviceData['symcon_id'] = $DeviceObjectID;
        $DeviceData['bridge'] = $BridgeKey;
        $DeviceData['name'] = IPS_GetName($DeviceObjectID);
        $DeviceData['light_rid'] = $LightRID;

        // Nur ausdrücklich zugelassene Legacy-Metadaten übernehmen.
        $AllowedMetadata = [
            'legacy_id',
            'legacy_id_v1'
        ];

        foreach ($AllowedMetadata as $Key) {

            if (array_key_exists($Key, $Metadata)) {
                $DeviceData[$Key] = $Metadata[$Key];
            }
        }

                // --------------------------------------------------
        // 5. Zustandsdaten für native Variablen normalisieren
        // Laufende Zustände werden nicht in HueData gespeichert.
        // Die normalisierten Werte werden weiter unten ausschließlich
        // in die vorhandenen nativen Symcon-Variablen geschrieben.
        $NormalizedState = $this->NormalizeHueState(
            $State,
            false
        );

        // 6. Aktualisierungsinformationen
        // --------------------------------------------------

        $Timestamp = time();

        $DeviceData['last_update'] = [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ];

        $DeviceData['last_source'] = $Source;

        // --------------------------------------------------
        // 7. Standardisierte Gerätedaten erzeugen
        // --------------------------------------------------

        $DeviceData = $this->CreateDeviceData($DeviceData);

        $JSON = json_encode(
            $DeviceData,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

        if ($JSON === false) {
            throw new RuntimeException(
                'HueData konnte nicht kodiert werden.'
            );
        }

        SetValueString($HueDataID, $JSON);

        // --------------------------------------------------
        // 8. Native Symcon-Variablen aktualisieren
        // --------------------------------------------------

        // Bridge
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_BRIDGE,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueString($ID, $BridgeKey);
        }

        // Light RID
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_LIGHT_RID,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueString($ID, $LightRID);
        }

        // Device ID
        if (isset($DeviceData['device_id'])) {

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_DEVICE_ID,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueString(
                    $ID,
                    $DeviceData['device_id']
                );
            }
        }

    // --------------------------------------------------
    // Normalisierten Gerätezustand in native Variablen schreiben
    // --------------------------------------------------

    // Ein/Aus
    if (
        array_key_exists('on', $NormalizedState)
        && $NormalizedState['on'] !== null
    ) {
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_ON,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueBoolean($ID, $NormalizedState['on']);
        }
    }

    // Helligkeit
    if (
        array_key_exists('brightness', $NormalizedState)
        && $NormalizedState['brightness'] !== null
    ) {
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_BRIGHTNESS,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueFloat($ID, (float)$NormalizedState['brightness']);
        }
    }

    // XY-Farbe
    if (isset($NormalizedState['xy'])) {
        $XY = $NormalizedState['xy'];

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_COLOR_X,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueFloat($ID, $XY['x']);
        }

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_COLOR_Y,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueFloat($ID, $XY['y']);
        }
    }

    // Farbtemperatur (Mirek)
    if (array_key_exists('mirek', $NormalizedState)) {
        $Mirek = $NormalizedState['mirek'];

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_MIREK,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueInteger($ID, $Mirek !== null ? (int)$Mirek : 0);
        }

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_MIREK_VALID,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueBoolean(
                $ID,
                $NormalizedState['mirek_valid']
            );
        }
    }

        // Gruppenreferenzen
        if (isset($DeviceData['groups'])) {

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_GROUP_REFS,
                $DeviceObjectID
            );

            if ($ID !== false) {

                $GroupJSON = json_encode(
                    $DeviceData['groups'],
                    JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_UNICODE
                );

                if ($GroupJSON !== false) {
                    SetValueString($ID, $GroupJSON);
                }
            }
        }

        // Letzte Aktualisierung
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_LAST_UPDATE,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueInteger($ID, $Timestamp);
        }

        // Datenquelle
        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_LAST_SOURCE,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueString($ID, $Source);
        }

        return true;
    }


    /**
     * Übernimmt den Konnektivitätsstatus eines Hue-Geräts.
     *
     * Die Methode ist unabhängig vom Light-Service.
     * Sie kann daher auch Geräte ohne light_rid verarbeiten.
     *
     * Status:
     * - connected          => present = true
     * - disconnected       => present = false
     * - connectivity_issue => present = null
     *
     * Bei connectivity_issue bleibt die native Boolean-Variable
     * Hue_Present unverändert, da sie keinen unbekannten Zustand kennt.
     *
     * @param int    $DeviceObjectID Symcon-ID des Geräteobjekts
     * @param string $Status         Hue-Konnektivitätsstatus
     * @param string $Source         Herkunft der Daten
     *
     * @return bool Erfolgreiche Übernahme bzw. Änderung
     */
    public function ApplyPresence(
        int $DeviceObjectID,
        string $Status,
        string $Source = 'Hue SSE'
    ): bool {

        $Status = strtolower(trim($Status));

        // --------------------------------------------------
        // 1. Status prüfen und interpretieren
        // --------------------------------------------------

        switch ($Status) {

            case 'connected':
                $Present = true;
                break;

            case 'disconnected':
                $Present = false;
                break;

            case 'connectivity_issue':
                $Present = null;
                break;

            default:
                throw new InvalidArgumentException(
                    'Unbekannter Hue-Konnektivitätsstatus: ' . $Status
                );
        }

        // --------------------------------------------------
        // 2. HueData einlesen
        // --------------------------------------------------

        $HueDataID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );

        if ($HueDataID === false) {
            throw new RuntimeException(
                'HueData fehlt im Geräteobjekt ' . $DeviceObjectID
            );
        }

        $DeviceData = json_decode(
            GetValueString($HueDataID),
            true
        );

        if (!is_array($DeviceData)) {
            throw new RuntimeException(
                'HueData enthält kein gültiges JSON.'
            );
        }

        // --------------------------------------------------
        // 3. Bisherigen Presence-Bereich übernehmen
        // --------------------------------------------------

        $OldPresence = $DeviceData['presence'] ?? [];

        if (!is_array($OldPresence)) {
            $OldPresence = [];
        }

        $OldPresent = $OldPresence['present'] ?? null;
        $OldStatus = $OldPresence['status'] ?? 'unknown';
        $OldConnectivity = $OldPresence['connectivity'] ?? null;
        $OldLastSeen = (int)($OldPresence['last_seen'] ?? 0);

        $Timestamp = time();

        // Nur bei connected wird last_seen aktualisiert.
        $LastSeen = $Present === true
            ? $Timestamp
            : $OldLastSeen;

        // --------------------------------------------------
        // 4. Änderungen ermitteln
        // --------------------------------------------------

        $PresenceChanged = (
            $OldPresent !== $Present
            || $OldStatus !== $Status
            || $OldConnectivity !== $Status
            || $OldLastSeen !== $LastSeen
        );

        if ($PresenceChanged) {

            $DeviceData['presence'] = [
                'present'      => $Present,
                'last_seen'    => $LastSeen,
                'status'       => $Status,
                'connectivity' => $Status
            ];

            $DeviceData['last_update'] = [
                'unix'     => $Timestamp,
                'datetime' => date('d.m.Y H:i:s', $Timestamp)
            ];

            $DeviceData['last_source'] = $Source;

            $DeviceData = $this->CreateDeviceData($DeviceData);

            // --------------------------------------------------
            // 5. JSON speichern
            // --------------------------------------------------

            $JSON = json_encode(
                $DeviceData,
                JSON_PRETTY_PRINT |
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            );

            if ($JSON === false) {
                throw new RuntimeException(
                    'HueData konnte nicht kodiert werden.'
                );
            }

            SetValueString($HueDataID, $JSON);
        }

        // --------------------------------------------------
        // 6. Native Variablen aktualisieren
        // --------------------------------------------------

        $Changed = $PresenceChanged;

        // Boolean nur setzen, wenn der Status eindeutig ist.
        if ($Present !== null) {

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_PRESENT,
                $DeviceObjectID
            );

            if ($ID !== false) {

                $OldValue = GetValueBoolean($ID);

                if ($OldValue !== $Present) {
                    SetValueBoolean($ID, $Present);
                    $Changed = true;
                }
            }
        }

        // LastSeen nur bei connected aktualisieren.
        if ($Present === true) {

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SEEN,
                $DeviceObjectID
            );

            if ($ID !== false) {

                $OldValue = GetValueInteger($ID);

                if ($OldValue !== $LastSeen) {
                    SetValueInteger($ID, $LastSeen);
                    $Changed = true;
                }
            }
        }

        // Aktualisierungszeitpunkt und Datenquelle.
        if ($PresenceChanged) {

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_UPDATE,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueInteger($ID, $Timestamp);
            }

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SOURCE,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueString($ID, $Source);
            }
        }

        return $Changed;
    }





    /**
     * Übernimmt einen Hue-Gruppenzustand in ein bestehendes
     * IP-Symcon-Raum- oder Zonenobjekt.
     *
     * Es erfolgt kein eigener Aufruf der Hue Bridge.
     * Nicht übergebene Zustandswerte bleiben unverändert.
     *
     * @param int    $GroupObjectID
     * @param string $BridgeKey
     * @param string $ResourceType room oder zone
     * @param string $ResourceID
     * @param string $GroupedLightID
     * @param array  $State
     * @param string $Source
     *
     * @return bool
     */
    public function ApplyGroupState(
        int $GroupObjectID,
        string $BridgeKey,
        string $ResourceType,
        string $ResourceID,
        string $GroupedLightID,
        array $State,
        string $Source = 'Hue SSE'
    ): bool {

        $BridgeKey = strtoupper(trim($BridgeKey));
        $ResourceType = strtolower(trim($ResourceType));
        $ResourceID = trim($ResourceID);
        $GroupedLightID = trim($GroupedLightID);

        // --------------------------------------------------
        // 1. Parameter prüfen
        // --------------------------------------------------

        if (
            $BridgeKey === ''
            || !in_array($ResourceType, ['room', 'zone'], true)
            || $ResourceID === ''
            || $GroupedLightID === ''
        ) {
            throw new InvalidArgumentException(
                'Ungültige Parameter für die Gruppenaktualisierung.'
            );
        }


        // --------------------------------------------------
        // 2. HueData einlesen
        // --------------------------------------------------

        $HueDataID = @IPS_GetObjectIDByIdent(
            'HueData',
            $GroupObjectID
        );

        if ($HueDataID === false) {
            throw new RuntimeException(
                'HueData des Gruppenobjekts fehlt.'
            );
        }

        $ExistingData = json_decode(
            GetValueString($HueDataID),
            true
        );

        if (!is_array($ExistingData)) {
            throw new RuntimeException(
                'Gruppen-HueData enthält kein gültiges JSON.'
            );
        }

        // --------------------------------------------------
        // 3. Technische Identität absichern
        // --------------------------------------------------

        $Identity = [
            'bridge'           => $BridgeKey,
            'resource_type'    => $ResourceType,
            'resource_id'      => $ResourceID,
            'grouped_light_id' => $GroupedLightID
        ];

        foreach ($Identity as $Field => $Value) {

            $ExistingValue = $ExistingData[$Field] ?? '';

            // Leere Bestandswerte dürfen initialisiert werden.
            if (
                $ExistingValue !== ''
                && $ExistingValue !== $Value
            ) {
                throw new RuntimeException(
                    'Gruppenidentität stimmt nicht überein: ' . $Field .
                    ' (Bestand: ' . $ExistingValue .
                    ', Event: ' . $Value . ').'
                );
            }
        }

        // --------------------------------------------------
        // 4. Stammdaten übernehmen
        // --------------------------------------------------

        $GroupData = $ExistingData;

        $GroupData['symcon_id'] = $GroupObjectID;
        $GroupData['name'] = IPS_GetName($GroupObjectID);

        foreach ($Identity as $Field => $Value) {
            $GroupData[$Field] = $Value;
        }

        // --------------------------------------------------
        // 5. Zustandsdaten für native Variablen normalisieren
        // Auch bei Räumen und Zonen werden laufende Zustände nicht
        // in HueData gespeichert, sondern in native Symcon-Variablen
        // übernommen.
        $NormalizedState = $this->NormalizeHueState(
            $State,
            true
        );

        // 6. Aktualisierungsinformationen
        // --------------------------------------------------

        $Timestamp = time();

        $GroupData['last_update'] = [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ];

        $GroupData['last_source'] = $Source;

        // --------------------------------------------------
        // 7. Standardisierte Gruppendaten erzeugen
        // --------------------------------------------------

        $GroupData = $this->CreateGroupData($GroupData);

        $JSON = json_encode(
            $GroupData,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

        if ($JSON === false) {
            throw new RuntimeException(
                'Gruppen-HueData konnte nicht kodiert werden.'
            );
        }

        SetValueString($HueDataID, $JSON);

        // --------------------------------------------------
        // 8. Native Symcon-Variablen aktualisieren
        // --------------------------------------------------

        // Ein/Aus
        if (
            array_key_exists('on', $NormalizedState)
            && $NormalizedState['on'] !== null
        ) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_ON,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueBoolean($ID, $NormalizedState['on']);
            }
        }

        // Helligkeit
        if (
            array_key_exists('brightness', $NormalizedState)
            && $NormalizedState['brightness'] !== null
        ) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_BRIGHTNESS,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat($ID, (float)$NormalizedState['brightness']);
            }
        }

        // XY-Farbe
        if (isset($NormalizedState['xy'])) {
            $XY = $NormalizedState['xy'];

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_COLOR_X,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat($ID, $XY['x']);
            }

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_COLOR_Y,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat($ID, $XY['y']);
            }
        }

        // Farbtemperatur (Mirek)
        if (array_key_exists('mirek', $NormalizedState)) {

            $Mirek = $NormalizedState['mirek'];

            if ($Mirek !== null) {
                $MirekID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_MIREK,
                    $GroupObjectID
                );

                if ($MirekID !== false) {
                    SetValueInteger($MirekID, (int)$Mirek);
                }
            }

            $ValidID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_MIREK_VALID,
                $GroupObjectID
            );

            if ($ValidID !== false) {
                SetValueBoolean(
                    $ValidID,
                    $NormalizedState['mirek_valid']
                );
            }
        }

        return true;
    }


    

    /**
     * Prüft und normalisiert übergebene Hue-Zustandsdaten.
     *
     * Die Funktion ist unabhängig von Symcon-Objekten.
     * Sie liefert ausschließlich tatsächlich übergebene
     * bzw. gültig aufbereitete Zustandswerte zurück.
     *
     * @param array $State   Übergebene Hue-Zustandsdaten
     * @param bool  $IsGroup TRUE bei Gruppen, FALSE bei Geräten
     *
     * @return array Normalisierte Zustandsdaten
     */
    private function NormalizeHueState(
        array $State,
        bool $IsGroup
    ): array {

        $Result = [];

        // --------------------------------------------------
        // 1. Ein/Aus prüfen und übernehmen
        // --------------------------------------------------

        if (
            array_key_exists('on', $State)
            && $State['on'] !== null
            && !is_bool($State['on'])
        ) {
            throw new InvalidArgumentException(
                'Der Hue-Zustand "on" muss Boolean oder null sein.'
            );
        }

        if (array_key_exists('on', $State)) {
            $Result['on'] = $State['on'];
        }

        // --------------------------------------------------
        // 2. Helligkeit prüfen und übernehmen
        // --------------------------------------------------

        if (
            array_key_exists('brightness', $State)
            && $State['brightness'] !== null
            && (
                (!is_int($State['brightness']) && !is_float($State['brightness']))
                || $State['brightness'] < 0
                || $State['brightness'] > 100
            )
        ) {
            throw new InvalidArgumentException(
                'Die Hue-Helligkeit muss eine Zahl zwischen 0 und 100 oder null sein.'
            );
        }

        if (array_key_exists('brightness', $State)) {
            $Result['brightness'] = $State['brightness'];
        }

        // --------------------------------------------------
        // 3. XY-Farbe
        // --------------------------------------------------

        if (
            isset($State['color']['xy'])
            && is_array($State['color']['xy'])
            && isset(
                $State['color']['xy']['x'],
                $State['color']['xy']['y']
            )
            && is_numeric($State['color']['xy']['x'])
            && is_numeric($State['color']['xy']['y'])
            && $State['color']['xy']['x'] >= 0
            && $State['color']['xy']['x'] <= 1
            && $State['color']['xy']['y'] >= 0
            && $State['color']['xy']['y'] <= 1
        ) {
            $Result['xy'] = [
                'x' => (float)$State['color']['xy']['x'],
                'y' => (float)$State['color']['xy']['y']
            ];
        }

        // --------------------------------------------------
        // 4. Farbtemperatur (Mirek)
        // --------------------------------------------------

        $HasMirek = false;
        $Mirek = null;

        if ($IsGroup && array_key_exists('color_temperature', $State)) {

            $HasMirek = true;

            if (is_array($State['color_temperature'])) {
                $Mirek = $State['color_temperature']['mirek'] ?? null;
            }

        } elseif (
            isset($State['color_temperature'])
            && is_array($State['color_temperature'])
            && array_key_exists('mirek', $State['color_temperature'])
        ) {
            $HasMirek = true;
            $Mirek = $State['color_temperature']['mirek'];
        }

        if ($HasMirek) {
            $Result['mirek'] = $Mirek;
            $Result['mirek_valid'] = ($Mirek !== null);
        }

        return $Result;
    }


        /**
     * Erstellt die standardisierte Hue-Gerätedatenstruktur.
     *
     * Grundlage ist HW20_HUE_DEVICE_DATA_DEFAULT aus HW20_Definitions.
     * Übergebene Daten ergänzen bzw. überschreiben die Standardwerte.
     *
     * Verschachtelte Bereiche werden separat zusammengeführt.
     *
     * @param array $Data Gerätedaten
     * @return array Standardisierte Gerätedaten
     */
    
    private function CreateDeviceData(array $Data): array
    {
        if (
            !defined('HW20_HUE_DEVICE_DATA_DEFAULT')
            || !is_array(HW20_HUE_DEVICE_DATA_DEFAULT)
        ) {
            throw new RuntimeException('Hue Device Data Definition fehlt oder ist ungültig.');
        }

        $Definition = HW20_HUE_DEVICE_DATA_DEFAULT;
        $Result = $Data;

        // Unbekannte Top-Level-Felder bleiben erhalten; fehlende Defaults ergänzen.
        foreach ($Definition as $Key => $DefaultValue) {
            if (!array_key_exists($Key, $Result)) {
                $Result[$Key] = $DefaultValue;
            }
        }

        // Definierte assoziative Datenbereiche rekursiv vervollständigen.
        foreach (['groups', 'presence', 'last_update'] as $Section) {
            if (!array_key_exists($Section, $Definition)) {
                continue;
            }

            if (!is_array($Definition[$Section])) {
                throw new RuntimeException('Ungültige Standardstruktur: ' . $Section);
            }

            $Incoming = array_key_exists($Section, $Data) ? $Data[$Section] : [];
            if (!is_array($Incoming)) {
                throw new InvalidArgumentException('Ungültige HueData-Sektion: ' . $Section);
            }

            $Result[$Section] = $this->MergeDeviceData($Definition[$Section], $Incoming);
        }

        // Alte Einzelstruktur einmalig in das neue Array überführen.
        if (
            !array_key_exists('power_supplies', $Data)
            && isset($Data['power_supply'])
            && is_array($Data['power_supply'])
            && !empty($Data['power_supply']['symcon_id'])
        ) {
            $Data['power_supplies'] = [[
                'symcon_id' => $Data['power_supply']['symcon_id'],
                'switch_allowed' => $Data['power_supply']['switch_allowed'] ?? 0
            ]];
        }
        unset($Result['power_supply']);
        $Result['power_supplies'] = $this->NormalizePowerSupplies(
            $Data['power_supplies'] ?? $Definition['power_supplies']
        );

        // Laufende Zustände sind ausschließlich in nativen Symcon-Variablen.
        unset($Result['state']);

        foreach (['bridge', 'device_id'] as $Field) {
            if (
                !isset($Result[$Field])
                || !is_string($Result[$Field])
                || trim($Result[$Field]) === ''
            ) {
                throw new InvalidArgumentException(
                    'HueData: Pflichtfeld "' . $Field . '" fehlt oder ist ungültig.'
                );
            }
        }

        // Ein Gerät kann auch ohne Light-Service existieren.
        $LightRID = $Result['light_rid'] ?? null;
        if (
            $LightRID !== null
            && (!is_string($LightRID) || trim($LightRID) === '')
        ) {
            throw new InvalidArgumentException(
                'HueData: light_rid muss null oder eine gültige Zeichenkette sein.'
            );
        }

        return $Result;
    }


    private function CreateGroupData(array $Data): array
    {
        if (
            !defined('HW20_HUE_GROUP_DATA_DEFAULT')
            || !is_array(HW20_HUE_GROUP_DATA_DEFAULT)
        ) {
            throw new RuntimeException(
                'Hue Group Data Definition fehlt oder ist ungültig.'
            );
        }

        $Definition = HW20_HUE_GROUP_DATA_DEFAULT;
        $Result = $Data;

        // Unbekannte Top-Level-Felder bleiben erhalten; fehlende Defaults ergänzen.
        foreach ($Definition as $Key => $DefaultValue) {
            if (!array_key_exists($Key, $Result)) {
                $Result[$Key] = $DefaultValue;
            }
        }

        $IncomingLastUpdate = array_key_exists('last_update', $Data)
            ? $Data['last_update']
            : [];
        if (!is_array($IncomingLastUpdate)) {
            throw new InvalidArgumentException(
                'Gruppen-HueData-Sektion last_update muss ein Array sein.'
            );
        }

        $Result['last_update'] = $this->MergeDeviceData(
            $Definition['last_update'],
            $IncomingLastUpdate
        );

        $Result['power_supplies'] = $this->NormalizePowerSupplies(
            $Data['power_supplies'] ?? $Definition['power_supplies']
        );

        // Laufende Zustände werden nicht in HueData gespeichert.
        unset($Result['state']);

        foreach (
            ['bridge', 'resource_type', 'resource_id', 'grouped_light_id']
            as $Field
        ) {
            if (
                !isset($Result[$Field])
                || !is_string($Result[$Field])
                || trim($Result[$Field]) === ''
            ) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: Pflichtfeld "' . $Field . '" fehlt oder ist ungültig.'
                );
            }
        }

        $Result['resource_type'] = strtolower(trim($Result['resource_type']));
        if (!in_array($Result['resource_type'], ['room', 'zone'], true)) {
            throw new InvalidArgumentException(
                'Gruppen-HueData: resource_type muss room oder zone sein.'
            );
        }

        // InhibitLimits und reference sind ausschließlich Zonen-Stammdaten.
        if ($Result['resource_type'] !== 'zone') {
            unset($Result['InhibitLimits'], $Result['reference']);
            return $Result;
        }

        // null bedeutet: keine explizite Einstellung; das bisherige
        // Standardverhalten (keine automatische Begrenzung) bleibt bestehen.
        $InhibitLimits = array_key_exists('InhibitLimits', $Data)
            ? $Data['InhibitLimits']
            : $Definition['InhibitLimits'];
        if ($InhibitLimits !== null && !is_bool($InhibitLimits)) {
            throw new InvalidArgumentException(
                'Gruppen-HueData: InhibitLimits muss null, true oder false sein.'
            );
        }
        $Result['InhibitLimits'] = $InhibitLimits;

        // Referenzdaten vervollständigen und unbekannte Unterfelder erhalten.
        $HasReference = array_key_exists('reference', $Data);
        $Reference = $HasReference
            ? $Data['reference']
            : $Definition['reference'];

        if (!$HasReference || $Reference === null) {
            // Noch keine Referenz festgelegt. Die vollständige optionale
            // Struktur bleibt vorhanden; light_rid darf hier null sein.
            $Result['reference'] = $Definition['reference'];
        } else {
            if (!is_array($Reference)) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: reference muss null oder ein Array sein.'
                );
            }

            $Reference = $this->MergeDeviceData($Definition['reference'], $Reference);
            $LightRID = $Reference['light_rid'] ?? null;
            if (!is_string($LightRID) || trim($LightRID) === '') {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: Referenz light_rid fehlt.'
                );
            }
            $Reference['light_rid'] = trim($LightRID);

            if (
                $Reference['device_object_id'] !== null
                && !is_numeric($Reference['device_object_id'])
            ) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: reference.device_object_id muss null oder numerisch sein.'
                );
            }
            if ($Reference['device_object_id'] !== null) {
                $Reference['device_object_id'] = (int)$Reference['device_object_id'];
            }

            if ($Reference['name'] !== null && !is_string($Reference['name'])) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: reference.name muss null oder eine Zeichenkette sein.'
                );
            }

            $Result['reference'] = $Reference;
        }

        return $Result;
    }


    /**
     * Normalisiert die optionalen Versorgungsreferenzen.
     *
     * @param mixed $Supplies
     * @return array<int, array{symcon_id:int, switch_allowed:int}>
     */
    private function NormalizePowerSupplies($Supplies): array
    {
        if (!is_array($Supplies) || !array_is_list($Supplies)) {
            throw new InvalidArgumentException(
                'HueData: power_supplies muss eine Liste sein.'
            );
        }

        $Normalized = [];
        foreach ($Supplies as $Index => $Supply) {
            if (!is_array($Supply)) {
                throw new InvalidArgumentException(
                    'HueData: power_supplies[' . $Index . '] muss ein Objekt sein.'
                );
            }

            $ID = $Supply['symcon_id'] ?? null;
            if (!is_int($ID) && !(is_string($ID) && ctype_digit($ID))) {
                throw new InvalidArgumentException(
                    'HueData: power_supplies[' . $Index . '].symcon_id muss eine positive Objekt-ID sein.'
                );
            }
            $ID = (int)$ID;
            if ($ID <= 0) {
                throw new InvalidArgumentException(
                    'HueData: power_supplies[' . $Index . '].symcon_id muss größer 0 sein.'
                );
            }

            $Allowed = $Supply['switch_allowed'] ?? 0;
            if (!is_int($Allowed) || $Allowed < 0 || $Allowed > 3) {
                throw new InvalidArgumentException(
                    'HueData: power_supplies[' . $Index . '].switch_allowed muss eine Integer-Bitmaske von 0 bis 3 sein.'
                );
            }

            $Supply['symcon_id'] = $ID;
            $Supply['switch_allowed'] = $Allowed;
            $Normalized[] = $Supply;
        }

        return $Normalized;
    }


    private function MergeDeviceData(array $Default, array $Incoming): array
    {
        $Result = $Default;

        foreach ($Incoming as $Key => $Value) {

            if (
                is_array($Value) &&
                isset($Result[$Key]) &&
                is_array($Result[$Key]) &&
                !array_is_list($Result[$Key]) &&
                (empty($Value) || !array_is_list($Value))
            ) {
                $Result[$Key] = $this->MergeDeviceData(
                    $Result[$Key],
                    $Value
                );
            } else {
                $Result[$Key] = $Value;
            }
        }

        return $Result;
    }

}
