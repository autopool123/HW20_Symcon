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
            HW20_HUE_OBJECT_DATA_IDENT,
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

        // RGB ist eine abgeleitete Anzeigegröße. Jedes vollständige XY-Update
        // (einschließlich partieller SSE-Ereignisse nach Normalisierung)
        // aktualisiert deshalb auch die RGB-Variable.
        $RGBID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_COLOR_RGB,
            $DeviceObjectID
        );

        if (
            $RGBID !== false
            && is_numeric($XY['x'] ?? null)
            && is_numeric($XY['y'] ?? null)
        ) {
            SetValueInteger(
                $RGBID,
                $this->ConvertXYToRGB((float)$XY['x'], (float)$XY['y'])
            );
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
     * Übernimmt einen Hue-Connectivity-Status in die nativen Symcon-Variablen.
     *
     * Connectivity ist kein Bestandteil der HueData-Stammdaten.
     * Der Status wird ausschließlich in Hue_Connectivity gespeichert.
     * Hue_LastSeen wird nur bei connected aktualisiert.
     *
     * @param int    $DeviceObjectID Symcon-ID des Geräteobjekts
     * @param string $Status         connected, disconnected oder connectivity_issue
     * @param string $Source         Herkunft der Daten
     *
     * @return bool Erfolgreiche Übernahme bzw. Änderung
     */
    public function ApplyConnectivity(
        int $DeviceObjectID,
        string $Status,
        string $Source = 'Hue SSE'
    ): bool {

        $Status = strtolower(trim($Status));

        $Connectivity = match ($Status) {
            'connected' => 1,
            'disconnected' => 2,
            'connectivity_issue' => 3,
            default => throw new InvalidArgumentException(
                'Unbekannter Hue-Connectivity-Status: ' . $Status
            )
        };

        $Changed = false;

        $ConnectivityID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_CONNECTIVITY,
            $DeviceObjectID
        );

        if ($ConnectivityID !== false) {
            if (GetValueInteger($ConnectivityID) !== $Connectivity) {
                SetValueInteger($ConnectivityID, $Connectivity);
                $Changed = true;
            }
        }

        // Nur eine bestätigte Verbindung setzt den letzten Kontaktzeitpunkt.
        if ($Status === 'connected') {
            $LastSeenID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SEEN,
                $DeviceObjectID
            );

            if ($LastSeenID !== false) {
                $Timestamp = time();
                if (GetValueInteger($LastSeenID) !== $Timestamp) {
                    SetValueInteger($LastSeenID, $Timestamp);
                    $Changed = true;
                }
            }
        }

        // Diagnose-Metadaten bleiben native Variablen; HueData wird nicht verändert.
        if ($Changed) {
            $LastUpdateID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_UPDATE,
                $DeviceObjectID
            );
            if ($LastUpdateID !== false) {
                SetValueInteger($LastUpdateID, time());
            }

            $LastSourceID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SOURCE,
                $DeviceObjectID
            );
            if ($LastSourceID !== false) {
                SetValueString($LastSourceID, $Source);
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
            HW20_HUE_OBJECT_DATA_IDENT,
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

            // RGB wird auch bei Zone-SSE-Ereignissen aus dem neuen XY-Zustand berechnet.
            $RGBID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_COLOR_RGB,
                $GroupObjectID
            );

            if (
                $RGBID !== false
                && is_numeric($XY['x'] ?? null)
                && is_numeric($XY['y'] ?? null)
            ) {
                SetValueInteger(
                    $RGBID,
                    $this->ConvertXYToRGB((float)$XY['x'], (float)$XY['y'])
                );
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

        // Für Zones markiert LastSeen den zuletzt erfolgreich verarbeiteten SSE-Zustand.
        if ($ResourceType === 'zone') {
            $LastSeenID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SEEN,
                $GroupObjectID
            );

            if ($LastSeenID !== false) {
                SetValueInteger($LastSeenID, time());
            }
        }

        return true;
    }


    

    /**
     * Erstellt eine rein lesende Bestandsaufnahme der vom HW20-Hue-Modul
     * verwalteten Symcon-Geräte sowie Hue-Räume und -Zonen.
     *
     * Berücksichtigt ausschließlich Objekte innerhalb der bekannten
     * HW20-Struktur, die eine direkte HueData-Variable besitzen.
     * Es werden keine Symcon-Objekte oder Variablen verändert.
     *
     * @return array JSON-fähiger Prüfbericht
     */
    public function ScanSymconInventory(): array
    {
        $Timestamp = time();
        $Objects = [];
        $Issues = [];
        $IdentityIndex = [];

        $AddIssue = static function (
            string $Severity,
            string $Code,
            string $Message,
            ?int $ObjectID = null
        ) use (&$Issues): void {
            $Issues[] = [
                'severity' => $Severity,
                'code' => $Code,
                'message' => $Message,
                'symcon_id' => $ObjectID
            ];
        };

        // Die Suche beginnt ausschließlich an der definierten HW20-Wurzel.
        $FrameworkID = HW20_FRAMEWORK_CATEGORY_ID;
        if (
            !IPS_ObjectExists($FrameworkID)
            || IPS_GetObject($FrameworkID)['ObjectType'] !== OBJECTTYPE_CATEGORY
        ) {
            $AddIssue(
                'ERROR',
                'FRAMEWORK_MISSING',
                'Die definierte HW20-Framework-Kategorie ist nicht vorhanden.',
                $FrameworkID
            );

            return [
                'metadata' => [
                    'timestamp' => $Timestamp,
                    'datetime' => date('c', $Timestamp),
                    'mode' => 'READ_ONLY',
                    'scope' => 'HW20_HUE_STRUCTURE'
                ],
                'hue_objects' => [],
                'issues' => $Issues,
                'summary' => [
                    'total' => 0,
                    'valid' => 0,
                    'warnings' => 0,
                    'errors' => 1,
                    'duplicates' => 0
                ]
            ];
        }

        $HueDataCategoryID = @IPS_GetObjectIDByIdent(
            HW20_HUE_DATA_IDENT,
            $FrameworkID
        );

        if ($HueDataCategoryID === false) {
            $AddIssue(
                'ERROR',
                'HUE_DATA_CATEGORY_MISSING',
                'Die HW20-HueData-Kategorie fehlt.',
                $FrameworkID
            );
        } else {
            $HueDevicesID = @IPS_GetObjectIDByIdent(
                HW20_HUE_DEVICES_IDENT,
                $HueDataCategoryID
            );

            if ($HueDevicesID === false) {
                $AddIssue(
                    'ERROR',
                    'HUE_DEVICES_CATEGORY_MISSING',
                    'Die HW20-HueDevices-Kategorie fehlt.',
                    $HueDataCategoryID
                );
            } else {
                foreach (IPS_GetChildrenIDs($HueDevicesID) as $BridgeID) {
                    $BridgeObject = IPS_GetObject($BridgeID);

                    if (
                        $BridgeObject['ObjectType'] !== OBJECTTYPE_CATEGORY
                        || !str_starts_with(
                            (string)$BridgeObject['ObjectIdent'],
                            HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX
                        )
                    ) {
                        continue;
                    }

                    $BridgeIdent = (string)$BridgeObject['ObjectIdent'];
                    $BridgeIdentKey = substr(
                        $BridgeIdent,
                        strlen(HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX)
                    );

                    foreach (IPS_GetChildrenIDs($BridgeID) as $HueObjectID) {
                        $HueObject = IPS_GetObject($HueObjectID);

                        if ($HueObject['ObjectType'] !== OBJECTTYPE_CATEGORY) {
                            continue;
                        }

                        $HueDataID = @IPS_GetObjectIDByIdent(
                            HW20_HUE_OBJECT_DATA_IDENT,
                            $HueObjectID
                        );

                        // Nur tatsächlich provisionierte Hue-Objekte prüfen.
                        if ($HueDataID === false) {
                            continue;
                        }

                        $Entry = [
                            'symcon_id' => $HueObjectID,
                            'parent_id' => $BridgeID,
                            'name' => $HueObject['ObjectName'],
                            'ident' => $HueObject['ObjectIdent'],
                            'bridge_ident' => $BridgeIdent,
                            'hue_data_id' => $HueDataID,
                            'object_type' => 'unknown',
                            'identity' => [],
                            'status' => 'VALID'
                        ];

                        $ObjectIssues = [];

                        $HueDataObject = IPS_GetObject($HueDataID);
                        if (
                            $HueDataObject['ObjectType'] !== OBJECTTYPE_VARIABLE
                            || IPS_GetVariable($HueDataID)['VariableType'] !== 3
                        ) {
                            $ObjectIssues[] = [
                                'severity' => 'ERROR',
                                'code' => 'HUE_DATA_TYPE_INVALID',
                                'message' => 'Die direkte HueData-Variable ist keine String-Variable.'
                            ];
                            $HueData = null;
                        } else {
                            $HueDataJSON = GetValueString($HueDataID);
                            $HueData = json_decode($HueDataJSON, true);

                            if (
                                json_last_error() !== JSON_ERROR_NONE
                                || !is_array($HueData)
                            ) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'HUE_DATA_JSON_INVALID',
                                    'message' => 'HueData enthält kein gültiges JSON-Objekt.'
                                ];
                                $HueData = null;
                            }
                        }

                        if (is_array($HueData)) {
                            $Entry['identity'] = [
                                'bridge' => $HueData['bridge'] ?? null,
                                'device_id' => $HueData['device_id'] ?? null,
                                'resource_type' => $HueData['resource_type'] ?? null,
                                'resource_id' => $HueData['resource_id'] ?? null,
                                'grouped_light_id' => $HueData['grouped_light_id'] ?? null,
                                'light_rid' => $HueData['light_rid'] ?? null
                            ];

                            $Bridge = $HueData['bridge'] ?? null;
                            if (
                                !is_string($Bridge)
                                || trim($Bridge) === ''
                            ) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'BRIDGE_MISSING',
                                    'message' => 'HueData enthält keine gültige Bridge-Kennung.'
                                ];
                            } elseif (
                                strtoupper(trim($Bridge))
                                !== strtoupper($BridgeIdentKey)
                            ) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'BRIDGE_MISMATCH',
                                    'message' => 'Die Bridge-Kennung in HueData stimmt nicht mit der übergeordneten Bridge-Kategorie überein.'
                                ];
                            }

                            if (
                                array_key_exists('symcon_id', $HueData)
                                && (string)$HueData['symcon_id'] !== (string)$HueObjectID
                            ) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'SYMCON_ID_MISMATCH',
                                    'message' => 'Die symcon_id in HueData stimmt nicht mit der tatsächlichen Objekt-ID überein.'
                                ];
                            }

                            $IsDevice = array_key_exists('device_id', $HueData);
                            $IsGroup = array_key_exists('resource_type', $HueData);

                            if ($IsDevice && $IsGroup) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'IDENTITY_TYPE_AMBIGUOUS',
                                    'message' => 'HueData enthält gleichzeitig Geräte- und Gruppenidentität.'
                                ];
                            } elseif ($IsDevice) {
                                $Entry['object_type'] = 'device';
                                $DeviceID = $HueData['device_id'];

                                if (
                                    !is_string($DeviceID)
                                    || trim($DeviceID) === ''
                                ) {
                                    $ObjectIssues[] = [
                                        'severity' => 'ERROR',
                                        'code' => 'DEVICE_ID_INVALID',
                                        'message' => 'HueData enthält keine gültige device_id.'
                                    ];
                                } else {
                                    $IdentityKey = 'device|'
                                        . strtoupper(trim((string)$Bridge))
                                        . '|' . trim($DeviceID);
                                }
                            } elseif ($IsGroup) {
                                $Entry['object_type'] = 'group';
                                $ResourceType = $HueData['resource_type'];
                                $ResourceID = $HueData['resource_id'] ?? null;
                                $GroupedLightID = $HueData['grouped_light_id'] ?? null;

                                if (
                                    !is_string($ResourceType)
                                    || !in_array(strtolower(trim($ResourceType)), ['room', 'zone'], true)
                                    || !is_string($ResourceID)
                                    || trim($ResourceID) === ''
                                    || !is_string($GroupedLightID)
                                    || trim($GroupedLightID) === ''
                                ) {
                                    $ObjectIssues[] = [
                                        'severity' => 'ERROR',
                                        'code' => 'GROUP_IDENTITY_INVALID',
                                        'message' => 'HueData benötigt resource_type (room/zone), resource_id und grouped_light_id.'
                                    ];
                                } else {
                                    $Entry['object_type'] = strtolower(trim($ResourceType));
                                    $IdentityKey = 'group|'
                                        . strtoupper(trim((string)$Bridge))
                                        . '|' . strtolower(trim($ResourceType))
                                        . '|' . trim($ResourceID);
                                }
                            } else {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'HUE_IDENTITY_MISSING',
                                    'message' => 'HueData enthält weder eine Geräte- noch eine Raum-/Zonenidentität.'
                                ];
                            }

                            if (
                                array_key_exists('light_rid', $HueData)
                                && $HueData['light_rid'] !== null
                                && (
                                    !is_string($HueData['light_rid'])
                                    || trim($HueData['light_rid']) === ''
                                )
                            ) {
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'LIGHT_RID_INVALID',
                                    'message' => 'light_rid muss eine nichtleere Zeichenkette oder null sein.'
                                ];
                            }
                        }

                        if (isset($IdentityKey)) {
                            if (isset($IdentityIndex[$IdentityKey])) {
                                $FirstID = $IdentityIndex[$IdentityKey];
                                $ObjectIssues[] = [
                                    'severity' => 'ERROR',
                                    'code' => 'DUPLICATE_HUE_IDENTITY',
                                    'message' => 'Dieselbe logische Hue-Identität ist bereits unter Symcon-ID '
                                        . $FirstID . ' vorhanden.'
                                ];
                            } else {
                                $IdentityIndex[$IdentityKey] = $HueObjectID;
                            }
                            unset($IdentityKey);
                        }

                        foreach ($ObjectIssues as $ObjectIssue) {
                            $AddIssue(
                                $ObjectIssue['severity'],
                                $ObjectIssue['code'],
                                $ObjectIssue['message'],
                                $HueObjectID
                            );
                        }

                        if ($ObjectIssues !== []) {
                            $Entry['status'] = 'ERROR';
                        }

                        $Entry['issues'] = $ObjectIssues;
                        $Objects[] = $Entry;
                    }
                }
            }
        }

        $ValidCount = 0;
        $WarningCount = 0;
        $ErrorCount = 0;
        $DuplicateCount = 0;

        foreach ($Objects as $Object) {
            if ($Object['status'] === 'VALID') {
                $ValidCount++;
            } elseif ($Object['status'] === 'WARNING') {
                $WarningCount++;
            } else {
                $ErrorCount++;
            }
        }

        foreach ($Issues as $Issue) {
            if ($Issue['code'] === 'DUPLICATE_HUE_IDENTITY') {
                $DuplicateCount++;
            }
        }

        return [
            'metadata' => [
                'timestamp' => $Timestamp,
                'datetime' => date('c', $Timestamp),
                'mode' => 'READ_ONLY',
                'scope' => 'HW20_HUE_STRUCTURE'
            ],
            'hue_objects' => $Objects,
            'issues' => $Issues,
            'summary' => [
                'total' => count($Objects),
                'valid' => $ValidCount,
                'warnings' => $WarningCount,
                'errors' => $ErrorCount,
                'duplicates' => $DuplicateCount
            ]
        ];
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
        foreach (['groups', 'last_update'] as $Section) {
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

        // Laufende Zustände und Connectivity gehören nicht in HueData.
        unset($Result['state'], $Result['presence']);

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


    /**
     * Wandelt CIE-xy in einen sRGB-Integer (0xRRGGBB) um.
     * Die RGB-Variable dient als chromatische Vorschau; die Helligkeit
     * bleibt eine davon getrennte native Variable.
     */
    private function ConvertXYToRGB(float $X, float $Y): int
    {
        if (
            !is_finite($X) || !is_finite($Y)
            || $X < 0.0 || $X > 1.0
            || $Y <= 0.0 || $Y > 1.0
            || ($X + $Y) > 1.0
        ) {
            throw new InvalidArgumentException('Ungültige CIE-XY-Koordinaten für RGB-Konvertierung.');
        }

        $Z = 1.0 - $X - $Y;
        $BigX = $X / $Y;
        $BigY = 1.0;
        $BigZ = $Z / $Y;

        $Red = 1.656492 * $BigX - 0.354851 * $BigY - 0.255038 * $BigZ;
        $Green = -0.707196 * $BigX + 1.655397 * $BigY + 0.036152 * $BigZ;
        $Blue = 0.051713 * $BigX - 0.121364 * $BigY + 1.011530 * $BigZ;

        $Maximum = max($Red, $Green, $Blue);
        if ($Maximum > 1.0) {
            $Red /= $Maximum;
            $Green /= $Maximum;
            $Blue /= $Maximum;
        }

        $Gamma = static function (float $Channel): int {
            $Channel = max(0.0, min(1.0, $Channel));
            $Corrected = $Channel <= 0.0031308
                ? 12.92 * $Channel
                : 1.055 * pow($Channel, 1.0 / 2.4) - 0.055;
            return (int)round(max(0.0, min(1.0, $Corrected)) * 255.0);
        };

        return ($Gamma($Red) << 16) | ($Gamma($Green) << 8) | $Gamma($Blue);
    }

}
