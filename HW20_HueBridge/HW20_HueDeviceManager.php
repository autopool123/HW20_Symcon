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
     * @param array  $Metadata       Optionale zusätzliche Metadaten
     *
     * @return bool Erfolgreiche Übernahme
     *
     * @throws RuntimeException Bei fehlenden oder ungültigen Gerätedaten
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

        // --------------------------------------------------
        // 1. HueData einlesen
        // --------------------------------------------------

        $HueDataID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );

        if ($HueDataID === false) {
            throw new RuntimeException('HueData fehlt.');
        }

        $JSON = GetValueString($HueDataID);

        $DeviceData = json_decode($JSON, true);

        if (!is_array($DeviceData)) {
            throw new RuntimeException(
                'HueData enthält kein gültiges JSON.'
            );
        }

        $Timestamp = time();

        // --------------------------------------------------
        // 2. Stammdaten aktualisieren
        // --------------------------------------------------

        $DeviceData['symcon_id'] = $DeviceObjectID;
        $DeviceData['bridge'] = $BridgeKey;
        $DeviceData['name'] = IPS_GetName($DeviceObjectID);
        $DeviceData['light_rid'] = $LightRID;

        // Optionale Metadaten, z. B. Legacy-IDs
        foreach ($Metadata as $Key => $Value) {
            $DeviceData[$Key] = $Value;
        }

        // --------------------------------------------------
        // 3. Zustandsdaten partiell übernehmen
        // --------------------------------------------------

        if (!isset($DeviceData['state']) ||
            !is_array($DeviceData['state'])) {
            $DeviceData['state'] = [];
        }

        if (array_key_exists('on', $State)) {
            $DeviceData['state']['on'] = $State['on'];
        }

        if (array_key_exists('brightness', $State)) {
            $DeviceData['state']['brightness'] =
                $State['brightness'];
        }

        if (isset($State['color']['xy'])) {
            $DeviceData['state']['xy'] =
                $State['color']['xy'];
        }

        if (isset($State['color_temperature']) &&
            array_key_exists('mirek', $State['color_temperature'])) {
            $DeviceData['state']['mirek'] =
                $State['color_temperature']['mirek'];
        }

        // --------------------------------------------------
        // 4. Aktualisierungsinformationen
        // --------------------------------------------------

        $DeviceData['last_update'] = [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ];

        $DeviceData['last_source'] = $Source;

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
        // 5. Native Symcon-Variablen aktualisieren
        // --------------------------------------------------

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_BRIDGE,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueString($ID, $BridgeKey);
        }

        $ID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_LIGHT_RID,
            $DeviceObjectID
        );

        if ($ID !== false) {
            SetValueString($ID, $LightRID);
        }

        if (isset($DeviceData['device_id'])) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_DEVICE_ID,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueString($ID, $DeviceData['device_id']);
            }
        }

        // Ein/Aus
        if (array_key_exists('on', $State)) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_ON,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueBoolean($ID, (bool)$State['on']);
            }
        }

        // Helligkeit
        if (array_key_exists('brightness', $State)) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_BRIGHTNESS,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueFloat($ID, (float)$State['brightness']);
            }
        }

        // XY-Farbe
        if (isset($State['color']['xy'])) {
            $XY = $State['color']['xy'];

            if (isset($XY['x'])) {
                $ID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_COLOR_X,
                    $DeviceObjectID
                );

                if ($ID !== false) {
                    SetValueFloat($ID, (float)$XY['x']);
                }
            }

            if (isset($XY['y'])) {
                $ID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_COLOR_Y,
                    $DeviceObjectID
                );

                if ($ID !== false) {
                    SetValueFloat($ID, (float)$XY['y']);
                }
            }
        }

        // Farbtemperatur
        if (isset($State['color_temperature']) &&
            array_key_exists('mirek', $State['color_temperature'])) {

            $Mirek = $State['color_temperature']['mirek'];

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_MIREK,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueInteger(
                    $ID,
                    $Mirek !== null ? (int)$Mirek : 0
                );
            }

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_MIREK_VALID,
                $DeviceObjectID
            );

            if ($ID !== false) {
                SetValueBoolean($ID, $Mirek !== null);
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
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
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

        $GroupData = json_decode(
            GetValueString($HueDataID),
            true
        );

        if (!is_array($GroupData)) {
            throw new RuntimeException(
                'Gruppen-HueData enthält kein gültiges JSON.'
            );
        }

        // --------------------------------------------------
        // 3. Stammdaten aktualisieren
        // --------------------------------------------------

        $GroupData['symcon_id'] = $GroupObjectID;
        $GroupData['name'] = IPS_GetName($GroupObjectID);
        $GroupData['bridge'] = $BridgeKey;
        $GroupData['resource_type'] = $ResourceType;
        $GroupData['resource_id'] = $ResourceID;
        $GroupData['grouped_light_id'] = $GroupedLightID;

        // --------------------------------------------------
        // 4. Nur übergebene Zustandswerte übernehmen
        // --------------------------------------------------

        if (
            !isset($GroupData['state'])
            || !is_array($GroupData['state'])
        ) {
            $GroupData['state'] = [];
        }

        if (array_key_exists('on', $State)) {
            $GroupData['state']['on'] = $State['on'];
        }

        if (array_key_exists('brightness', $State)) {
            $GroupData['state']['brightness'] =
                $State['brightness'];
        }

        // XY-Farbe
        if (
            isset($State['color']['xy'])
            && is_array($State['color']['xy'])
            && isset(
                $State['color']['xy']['x'],
                $State['color']['xy']['y']
            )
        ) {
            $GroupData['state']['xy'] = $State['color']['xy'];
        }

        // Farbtemperatur (Mirek)
        if (array_key_exists('color_temperature', $State)) {
            $GroupData['state']['mirek'] =
                $State['color_temperature']['mirek'] ?? null;
        }

        // --------------------------------------------------
        // 5. Aktualisierungsinformationen
        // --------------------------------------------------

        $Timestamp = time();

        $GroupData['last_update'] = [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ];

        $GroupData['last_source'] = $Source;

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
        // 6. Native Symcon-Variablen aktualisieren
        // --------------------------------------------------

        // Ein/Aus
        if (
            array_key_exists('on', $State)
            && $State['on'] !== null
        ) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_ON,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueBoolean($ID, (bool)$State['on']);
            }
        }

        // Helligkeit
        if (
            array_key_exists('brightness', $State)
            && $State['brightness'] !== null
        ) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_BRIGHTNESS,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat($ID, (float)$State['brightness']);
            }
        }

        // XY-Farbe
        if (
            isset($State['color']['xy'])
            && is_array($State['color']['xy'])
            && isset(
                $State['color']['xy']['x'],
                $State['color']['xy']['y']
            )
        ) {
            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_COLOR_X,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat(
                    $ID,
                    (float)$State['color']['xy']['x']
                );
            }

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_COLOR_Y,
                $GroupObjectID
            );

            if ($ID !== false) {
                SetValueFloat(
                    $ID,
                    (float)$State['color']['xy']['y']
                );
            }
        }

        // Farbtemperatur (Mirek)
        if (array_key_exists('color_temperature', $State)) {
            $Mirek = $State['color_temperature']['mirek'] ?? null;

            $ID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_MIREK_VALID,
                $GroupObjectID
            );

            if ($Mirek !== null) {
                $MirekID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_MIREK,
                    $GroupObjectID
                );

                if ($MirekID !== false) {
                    SetValueInteger($MirekID, (int)$Mirek);
                }

                if ($ID !== false) {
                    SetValueBoolean($ID, true);
                }
            } elseif ($ID !== false) {
                SetValueBoolean($ID, false);
            }
        }


        return true;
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
        // Zentrale Definition prüfen
        if (
            !defined('HW20_HUE_DEVICE_DATA_DEFAULT') ||
            !is_array(HW20_HUE_DEVICE_DATA_DEFAULT)
        ) {
            throw new RuntimeException(
                'Hue Device Data Definition fehlt oder ist ungültig.'
            );
        }

        $Definition = HW20_HUE_DEVICE_DATA_DEFAULT;

        // Grundstruktur übernehmen und übergebene Werte ergänzen
        $Result = [];

        foreach ($Definition as $Key => $DefaultValue) {
            $Result[$Key] = $Data[$Key] ?? $DefaultValue;
        }

        // Verschachtelte Bereiche gezielt zusammenführen
        $Sections = [
            'groups',
            'state',
            'presence',
            'last_update',
            'power_supply'
        ];

        foreach ($Sections as $Section) {
            if (!isset($Definition[$Section])) {
                continue;
            }

            if (!is_array($Definition[$Section])) {
                throw new RuntimeException(
                    'Ungültige Standardstruktur: ' . $Section
                );
            }

            $Incoming = $Data[$Section] ?? [];

            if (!is_array($Incoming)) {
                throw new InvalidArgumentException(
                    'Ungültige HueData-Sektion: ' . $Section
                );
            }

            $Result[$Section] = $this->MergeDeviceData(
                $Definition[$Section],
                $Incoming
            );
        }

        // Pflichtfelder prüfen
        $RequiredFields = [
            'bridge',
            'device_id',
            'light_rid'
        ];

        foreach ($RequiredFields as $Field) {
            if (
                !isset($Result[$Field]) ||
                !is_string($Result[$Field]) ||
                trim($Result[$Field]) === ''
            ) {
                throw new InvalidArgumentException(
                    'HueData: Pflichtfeld "' . $Field .
                    '" fehlt oder ist ungültig.'
                );
            }
        }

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
