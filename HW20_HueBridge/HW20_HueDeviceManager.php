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
        // 5. Zustandsdaten partiell übernehmen
        // --------------------------------------------------

        // Zustandsdaten zentral normalisieren.
        $NormalizedState = $this->NormalizeHueState(
            $State,
            false
        );

        // Normalisierte Werte partiell in HueData übernehmen.
        if (
            !isset($DeviceData['state'])
            || !is_array($DeviceData['state'])
        ) {
            $DeviceData['state'] = [];
        }

        foreach ($NormalizedState as $Key => $Value) {
            $DeviceData['state'][$Key] = $Value;
        }

        // --------------------------------------------------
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
                && $ExistingValue !== null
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
        // 5. Zustandsdaten vorbereiten
        // --------------------------------------------------

        // Zustandsdaten zentral normalisieren.
        $NormalizedState = $this->NormalizeHueState(
            $State,
            true
        );

        // Normalisierte Werte partiell in HueData übernehmen.
        if (
            !isset($GroupData['state'])
            || !is_array($GroupData['state'])
        ) {
            $GroupData['state'] = [];
        }

        foreach ($NormalizedState as $Key => $Value) {
            $GroupData['state'][$Key] = $Value;
        }

        // --------------------------------------------------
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
        $Result = [];

        foreach ($Definition as $Key => $DefaultValue) {
            $Result[$Key] = $Data[$Key] ?? $DefaultValue;
        }

        foreach (['groups', 'state', 'presence', 'last_update', 'power_supply'] as $Section) {
            if (!isset($Definition[$Section])) {
                continue;
            }

            if (!is_array($Definition[$Section])) {
                throw new RuntimeException('Ungültige Standardstruktur: ' . $Section);
            }

            $Incoming = $Data[$Section] ?? [];

            if (!is_array($Incoming)) {
                throw new InvalidArgumentException('Ungültige HueData-Sektion: ' . $Section);
            }

            $Result[$Section] = $this->MergeDeviceData(
                $Definition[$Section],
                $Incoming
            );
        }

        // Bridge und DeviceID sind für jedes Hue-Gerät Pflicht.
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



    /**
     * Erstellt die standardisierte Hue-Gruppendatenstruktur.
     *
     * Grundlage ist HW20_HUE_GROUP_DATA_DEFAULT aus HW20_Definitions.
     * Übergebene Daten ergänzen bzw. überschreiben die Standardwerte.
     *
     * Verschachtelte Bereiche werden separat zusammengeführt.
     *
     * @param array $Data Gruppendaten
     * @return array Standardisierte Gruppendaten
     */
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
        $Result = [];

        foreach ($Definition as $Key => $DefaultValue) {
            $Result[$Key] = $Data[$Key] ?? $DefaultValue;
        }

        // Verschachtelte Bereiche zusammenführen
        foreach (['state', 'last_update'] as $Section) {

            if (!isset($Definition[$Section])) {
                continue;
            }

            if (!is_array($Definition[$Section])) {
                throw new RuntimeException(
                    'Ungültige Gruppen-Standardstruktur: ' . $Section
                );
            }

            $Incoming = $Data[$Section] ?? [];

            if (!is_array($Incoming)) {
                throw new InvalidArgumentException(
                    'Ungültige Gruppen-HueData-Sektion: ' . $Section
                );
            }

            $Result[$Section] = $this->MergeDeviceData(
                $Definition[$Section],
                $Incoming
            );
        }

        // Optionale Zonen-Einstellung erhalten.
        // Sie ist Stammdatum und darf bei SSE-Zustandsupdates nicht verloren gehen.
        if (array_key_exists('InhibitLimits', $Data)) {
            if (!is_bool($Data['InhibitLimits'])) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: InhibitLimits muss true oder false sein.'
                );
            }
            $Result['InhibitLimits'] = $Data['InhibitLimits'];
        } elseif (array_key_exists('InhibitLimits', $Result)) {
            unset($Result['InhibitLimits']);
        }

        // Referenzleuchte einer Zone als Stammdatum erhalten.
        // Dieses Feld wird nicht von SSE-Zustandsereignissen geliefert,
        // darf bei der Normalisierung der HueData aber nicht verloren gehen.
        if (array_key_exists('reference', $Data)) {
            if (!is_array($Data['reference'])) {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: reference muss ein Array sein.'
                );
            }

            $Reference = $Data['reference'];
            $LightRID = trim((string)($Reference['light_rid'] ?? ''));

            if ($LightRID === '') {
                throw new InvalidArgumentException(
                    'Gruppen-HueData: Referenz light_rid fehlt.'
                );
            }

            $Result['reference'] = [
                'light_rid' => $LightRID,
                'device_object_id' => isset($Reference['device_object_id'])
                    ? (int)$Reference['device_object_id']
                    : null,
                'name' => (string)($Reference['name'] ?? '')
            ];
        } elseif (array_key_exists('reference', $Result)) {
            unset($Result['reference']);
        }

        // Pflichtfelder der Gruppe prüfen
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
                    'Gruppen-HueData: Pflichtfeld "' .
                    $Field . '" fehlt oder ist ungültig.'
                );
            }
        }

        // Nur unterstützte Hue-Gruppentypen zulassen
        if (
            !in_array(
                strtolower($Result['resource_type']),
                ['room', 'zone'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Gruppen-HueData: resource_type muss room oder zone sein.'
            );
        }

        $Result['resource_type'] = strtolower(
            $Result['resource_type']
        );

        return $Result;
    }


    /**
     * Führt verschachtelte Gerätedaten rekursiv zusammen.
     *
     * Assoziative Arrays werden weiter zusammengeführt.
     * Listen werden vollständig durch die neuen Werte ersetzt.
     *
     * @param array $Default Standardwerte
     * @param array $Incoming Neue Werte
     * @return array Zusammengeführte Daten
     * 
     * Beispiel:
     * Vorher:
     * 'xy' => [
     *   'x' => 0.35,
     *   'y' => 0.40
     * ]
     * 
     * Event liefert:
     * 'xy' => [
     * 'x' => 0.45
     *  ]
     * 
     * 
     * Ergebnis
     * 'xy' => [
     * 'x' => 0.45,
     * 'y' => 0.40
     * ]
     * 
     */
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
