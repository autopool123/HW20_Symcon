<?php
// Datei = legacy/HW20_HueDeviceManager.php
// Symcon = 13278, HW20_HueDeviceManager
//==============================================================
// HW20 Hue Device Manager
// Gerätevariablen definieren und verwalten
//
// function HW20_HueGetDeviceGroupRefs()
// function HW20_UpdateHueDeviceGroupRefs()
// function HW20_HueGetLegacyLightID()
// function HW20_GetHueDeviceVariableMaskFromCapabilities()
// function HW20_HueDeviceManagerInit()
// function HW20_HueCreateDeviceData()
// function HW20_CreateHueDeviceFromInventory()
// function HW20_CreateHueDeviceObject()
// function HW20_GetHueDeviceVariableDefinitions()
// function HW20_HueDeviceManagerSync()
// function HW20_CreateHueDeviceVariables()
// function HW20_UpdateHueDeviceObject()
// function HW20_HueSetDevicePower() ....schatet ein Device ein oder aus
// function HW20_HueSetZonePower() ....schatet eine Zone ein oder aus
// function HW20_HueGetGroupReferenceLight()
// function HW20_CreateHueGroupObject()
// function HW20_UpdateHueGroupObject()
//==============================================================

function HW20_HueGetDeviceGroupRefs(
    array $Inventory,
    string $BridgeKey,
    string $DeviceID,
    string $LightRID
): array {
    $BridgeKey = strtoupper(trim($BridgeKey));
    if (!isset($Inventory['bridges'][$BridgeKey])) {
        throw new RuntimeException(
            'Hue-Bridge nicht im Inventory gefunden: ' . $BridgeKey
        );
    }
    $Bridge = $Inventory['bridges'][$BridgeKey];
    $Result = [
        'rooms' => [],
        'zones' => []
    ];
    // Räume: children enthalten Device-Referenzen
    foreach (($Bridge['rooms'] ?? []) as $Room) {
        foreach (($Room['children'] ?? []) as $Child) {
            if (
                ($Child['rtype'] ?? '') === 'device' &&
                ($Child['rid'] ?? '') === $DeviceID
            ) {
                $Result['rooms'][] = [
                    'rid' => $Room['id'] ?? '',
                    'name' => $Room['name'] ?? 'Unbenannt'
                ];
                break;
            }
        }
    }
    // Zonen: children enthalten Light-Referenzen
    foreach (($Bridge['zones'] ?? []) as $Zone) {
        foreach (($Zone['children'] ?? []) as $Child) {
            if (
                ($Child['rtype'] ?? '') === 'light' &&
                ($Child['rid'] ?? '') === $LightRID
            ) {
                $Result['zones'][] = [
                    'rid' => $Zone['id'] ?? '',
                    'name' => $Zone['name'] ?? 'Unbenannt'
                ];
                break;
            }
        }
    }
    return $Result;
}

function HW20_UpdateHueDeviceGroupRefs(
    int $DeviceObjectID,
    array $Inventory,
    string $BridgeKey,
    string $DeviceID,
    string $LightRID
): bool {
    // --------------------------------------------------
    // 1. Gruppenreferenzen aus dem Inventory ermitteln
    // --------------------------------------------------
    $BridgeKey = strtoupper(trim($BridgeKey));
    $GroupRefs = HW20_HueGetDeviceGroupRefs(
        $Inventory,
        $BridgeKey,
        $DeviceID,
        $LightRID
    );
    // --------------------------------------------------
    // 2. Gruppenreferenz-Variable ermitteln
    // --------------------------------------------------
    $VariableID = @IPS_GetObjectIDByIdent(
        HW20_HUE_IDENT_GROUP_REFS,
        $DeviceObjectID
    );
    if ($VariableID === false) {
        throw new RuntimeException(
            'HueGroupRefs-Variable nicht gefunden. ' .
            'Möglicherweise ist sie in der Variablenmaske nicht aktiviert.'
        );
    }
    // --------------------------------------------------
    // 3. Gruppenreferenzen als JSON kodieren
    // --------------------------------------------------
    $JSON = json_encode(
        $GroupRefs,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );
    if ($JSON === false) {
        throw new RuntimeException(
            'Gruppenzuordnung konnte nicht als JSON kodiert werden.'
        );
    }
    // --------------------------------------------------
    // 4. Gruppenreferenz-Variable aktualisieren
    // --------------------------------------------------
    SetValueString($VariableID, $JSON);
    return true;
}
/**
 * Ermittelt die von der Hue-Bridge vergebene Legacy-ID eines Geräts.
 *
 * Die API-v2-UUID bleibt die kanonische Kennung.
 * id_v1 wird ausschließlich als zusätzliche Anzeige-/Altkennung genutzt.
 *
 * Beispiel:
 *   id_v1     = "/lights/3"
 *   legacy_id = 3
 *
 * @return array{legacy_id:?int, legacy_id_v1:?string}
 */

function HW20_HueGetLegacyLightID(
    string $BridgeKey,
    string $DeviceID
): array {
    $Device = HW20_HueFindDevice($BridgeKey, $DeviceID);
    if ($Device === null) {
        return [
            'legacy_id' => null,
            'legacy_id_v1' => null
        ];
    }
    $LegacyPath = trim((string)($Device['id_v1'] ?? ''));
    if ($LegacyPath === '') {
        return [
            'legacy_id' => null,
            'legacy_id_v1' => null
        ];
    }
    if (preg_match('~^/lights/([0-9]+)$~', $LegacyPath, $Match) !== 1) {
        return [
            'legacy_id' => null,
            'legacy_id_v1' => $LegacyPath
        ];
    }
    return [
        'legacy_id' => (int)$Match[1],
        'legacy_id_v1' => $LegacyPath
    ];
}

function HW20_GetHueDeviceVariableMaskFromCapabilities(
    array $Capabilities
): int {
    if (empty($Capabilities['ok'])) {
        throw new RuntimeException(
            'Hue-Capabilities konnten nicht zuverlässig gelesen werden.'
        );
    }
    // HueData ist immer Bestandteil des Geräteobjekts.
    $Mask = HW20_HUE_VAR_JSON;
    if (!empty($Capabilities['on_off'])) {
        $Mask |= HW20_HUE_VAR_ON;
    }
    if (!empty($Capabilities['dimming'])) {
        $Mask |= HW20_HUE_VAR_BRIGHTNESS;
    }
    if (!empty($Capabilities['xy_color'])) {
        $Mask |= HW20_HUE_VAR_COLOR_X;
        $Mask |= HW20_HUE_VAR_COLOR_Y;
    }
    // Farbtemperaturvariablen nur bei nutzbarem Mirek-Bereich.
    // MirekValid bildet den aktuellen Mess-/Zustandswert ab.
    if (!empty($Capabilities['color_temperature_usable'])) {
        $Mask |= HW20_HUE_VAR_MIREK;
        $Mask |= HW20_HUE_VAR_MIREK_VALID;
    }
    return $Mask;
}
/**
 * Initialisiert die Objektstruktur des Hue Device Managers.
 *
 * Die beiden bestehenden Wurzelkategorien werden systemweit
 * anhand ihrer Idents gesucht und auf ihre Struktur geprüft.
 *
 * Fehlende Bridge-Unterkategorien werden automatisch angelegt.
 * Die beiden Wurzelkategorien werden niemals automatisch erzeugt.
 *
 * @return array BridgeKey => Kategorie-ID
 */

function HW20_HueDeviceManagerInit(): array
{
    // --------------------------------------------------
    // 1. Bridge-Konfiguration prüfen
    // --------------------------------------------------
    if (!defined('HW20_HUE_BRIDGES') || !is_array(HW20_HUE_BRIDGES)) {
        throw new RuntimeException(
            'Hue Device Manager: HW20_HUE_BRIDGES fehlt oder ist ungültig.'
        );
    }
    // --------------------------------------------------
    // 2. Übergeordnete Datenkategorie suchen
    // --------------------------------------------------
    $DataRootID = @IPS_GetObjectIDByIdent(
        HW20_HUE_DATA_ROOT_IDENT,
        HW20_FRAMEWORK_CATEGORY_ID
    );
    if ($DataRootID === false) {
        throw new RuntimeException(
            'Hue Device Manager: Datenkategorie HW20 Hue-Daten fehlt.'
        );
    }
    if (IPS_GetObject($DataRootID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
        throw new RuntimeException(
            'Hue Device Manager: HW20 Hue-Daten ist keine Kategorie.'
        );
    }
    // --------------------------------------------------
    // 3. Zentrale Geräte-Wurzel suchen
    // --------------------------------------------------
    $RootID = @IPS_GetObjectIDByIdent(
        HW20_HUE_DEVICES_ROOT_IDENT,
        $DataRootID
    );
    if ($RootID === false) {
        throw new RuntimeException(
            'Hue Device Manager: Wurzelkategorie HW20 Hue-Devices fehlt.'
        );
    }
    if (IPS_GetObject($RootID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
        throw new RuntimeException(
            'Hue Device Manager: HW20 Hue-Devices ist keine Kategorie.'
        );
    }
    // Tatsächliche Eltern-Kind-Beziehung prüfen
    if (IPS_GetParent($RootID) !== $DataRootID) {
        throw new RuntimeException(
            'Hue Device Manager: HW20 Hue-Devices liegt nicht unter HW20 Hue-Daten.'
        );
    }
    // --------------------------------------------------
    // 4. Bridge-Unterkategorien prüfen / anlegen
    // --------------------------------------------------
    $Result = [];
    foreach (array_keys(HW20_HUE_BRIDGES) as $BridgeKey) {
        $BridgeKey = strtoupper(trim($BridgeKey));
        if ($BridgeKey === '') {
            throw new RuntimeException(
                'Hue Device Manager: Ungültiger BridgeKey.'
            );
        }
        $BridgeIdent =
            HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX . $BridgeKey;
        $BridgeID = @IPS_GetObjectIDByIdent(
            $BridgeIdent,
            $RootID
        );
        if ($BridgeID === false) {
            $BridgeID = IPS_CreateCategory();
            IPS_SetParent($BridgeID, $RootID);
            IPS_SetIdent($BridgeID, $BridgeIdent);
            IPS_SetName($BridgeID, $BridgeKey);
        } else {
            if (IPS_GetObject($BridgeID)['ObjectType'] !== OBJECTTYPE_CATEGORY) {
                throw new RuntimeException(
                    'Hue Device Manager: Bridge-Objekt ' .
                    $BridgeKey . ' ist keine Kategorie.'
                );
            }
        }
        $Result[$BridgeKey] = $BridgeID;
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

function HW20_HueCreateDeviceData(array $Data): array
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
    // Ergebnis in der Reihenfolge der Definition aufbauen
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
        $Result[$Section] = array_replace(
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
 * Erstellt ein Hue-Geräteobjekt direkt aus dem Inventory.
 *
 * Ermittelt automatisch:
 * - Gerätename
 * - Light-Resource-ID
 * - Raum- und Zonenzugehörigkeiten
 * - aktuellen, normalisierten Lampenzustand
 *
 * Die eigentliche Objekterstellung erfolgt über
 * HW20_CreateHueDeviceObject().
 *
 * Diese Funktion erstellt ein einzelnes Geräteobjekt explizit.
 * Sie ist nicht Bestandteil des automatischen Inventory-Sync.
 *
 * @param int      $ParentID             Zielkategorie in Symcon
 * @param string   $BridgeKey            Bridge-Kennung
 * @param string   $DeviceID             Hue Device UUID
 * @param int|null $VariablenSelectMask  Optionale Variablenmaske
 *
 * @return int Symcon-Objekt-ID
 */

function HW20_CreateHueDeviceFromInventory(
    int $ParentID,
    string $BridgeKey,
    string $DeviceID,
    ?int $VariablenSelectMask = null
): int {
    // --------------------------------------------------
    // 1. Parameter prüfen
    // --------------------------------------------------
    $BridgeKey = strtoupper(trim($BridgeKey));
    $DeviceID = trim($DeviceID);
    if ($BridgeKey === '') {
        throw new InvalidArgumentException(
            'BridgeKey darf nicht leer sein.'
        );
    }
    if ($DeviceID === '') {
        throw new InvalidArgumentException(
            'DeviceID darf nicht leer sein.'
        );
    }
    if (!IPS_ObjectExists($ParentID)) {
        throw new RuntimeException(
            'ParentID existiert nicht: ' . $ParentID
        );
    }
    // --------------------------------------------------
    // 2. Inventory laden
    // --------------------------------------------------
    $Inventory = HW20_HueInventoryLoad();
    if (!isset($Inventory['bridges'][$BridgeKey])) {
        throw new RuntimeException(
            'Hue-Bridge nicht im Inventory gefunden: '
            . $BridgeKey
        );
    }
    $Bridge = $Inventory['bridges'][$BridgeKey];
    // --------------------------------------------------
    // 3. Gerät im Inventory suchen
    // --------------------------------------------------
    $Device = null;
    foreach (($Bridge['devices'] ?? []) as $Entry) {
        if (($Entry['id'] ?? '') === $DeviceID) {
            $Device = $Entry;
            break;
        }
    }
    if ($Device === null) {
        throw new RuntimeException(
            'Hue-Gerät nicht im Inventory gefunden: '
            . $DeviceID
        );
    }
    $DeviceName = trim($Device['name'] ?? '');
    if ($DeviceName === '') {
        throw new RuntimeException(
            'Gerätename fehlt im Inventory.'
        );
    }
    // --------------------------------------------------
    // 4. Light-Resource-ID ermitteln
    // --------------------------------------------------
    $LightRID = null;
    foreach (($Device['services'] ?? []) as $Service) {
        if (
            strtolower($Service['rtype'] ?? '') === 'light'
        ) {
            $LightRID = $Service['rid'] ?? null;
            break;
        }
    }
    if ($LightRID === null || trim($LightRID) === '') {
        throw new RuntimeException(
            'Das Hue-Gerät besitzt keine Light-Ressource: '
            . $DeviceName
        );
    }
    // --------------------------------------------------
    // 5. Raum- und Zonenzugehörigkeiten optional ermitteln
    // --------------------------------------------------
    // Gruppenreferenzen sind Zusatzinformationen.
    // Ihre Ermittlung darf die Geräteanlage nicht verhindern.
    $GroupRefs = [
        'rooms' => [],
        'zones' => []
    ];
    try {
        $GroupRefs = HW20_HueGetDeviceGroupRefs(
            $Inventory,
            $BridgeKey,
            $DeviceID,
            $LightRID
        );
    } catch (Throwable $e) {
        // Geräteanlage auch ohne Gruppenreferenzen fortsetzen.
        // Leere Referenzen bleiben im HueData erhalten.
        $GroupRefs = [
            'rooms' => [],
            'zones' => []
        ];
    }
    // Rückgabeformat absichern
    if (!is_array($GroupRefs)) {
        $GroupRefs = [
            'rooms' => [],
            'zones' => []
        ];
    }
    $GroupRefs['rooms'] = $GroupRefs['rooms'] ?? [];
    $GroupRefs['zones'] = $GroupRefs['zones'] ?? [];
    // --------------------------------------------------
    // 6. Aktuellen Lampenzustand lesen
    // --------------------------------------------------
    $State = HW20_HueGetLightStateNormalized(
        $BridgeKey,
        $LightRID
    );
    if (empty($State['ok'])) {
        throw new RuntimeException(
            'Hue-Lampenzustand konnte nicht gelesen werden.'
        );
    }
    // --------------------------------------------------
    // 7. Symcon-Geräteobjekt erstellen
    // --------------------------------------------------
    return HW20_CreateHueDeviceObject(
        $ParentID,
        $DeviceName,
        $BridgeKey,
        $DeviceID,
        $LightRID,
        $GroupRefs,
        $State,
        $VariablenSelectMask
    );
}


function HW20_CreateHueDeviceObject(
    int $ParentID,
    string $DeviceName,
    string $BridgeKey,
    string $DeviceID,
    string $LightRID,
    array $GroupRefs,
    array $State = [],
    ?int $VariablenSelectMask = null
): int {

    // --------------------------------------------------
    // 1. Parameter prüfen und normalisieren
    // --------------------------------------------------

    $BridgeKey = strtoupper(trim($BridgeKey));
    $DeviceID = trim($DeviceID);
    $DeviceName = trim($DeviceName);

    if (
        $BridgeKey === ''
        || $DeviceID === ''
        || $DeviceName === ''
    ) {
        throw new RuntimeException(
            'BridgeKey, DeviceID und DeviceName dürfen nicht leer sein.'
        );
    }

    // --------------------------------------------------
    // 2. Variablenauswahl bestimmen
    // --------------------------------------------------

    if ($VariablenSelectMask === null) {

        $Capabilities = HW20_HueReadLightCapabilities(
            $BridgeKey,
            $LightRID
        );

        $VariablenSelectMask =
            HW20_GetHueDeviceVariableMaskFromCapabilities(
                $Capabilities
            );
    }

    // --------------------------------------------------
    // 3. Stabilen Device-Ident bilden
    // --------------------------------------------------

    $IdentDeviceID = strtoupper(
        preg_replace('/[^A-Za-z0-9_]/', '_', $DeviceID)
    );

    $DeviceIdent = 'HUE_' . $BridgeKey . '_' . $IdentDeviceID;

    // Bisheriger, namensbasierter Ident für die kontrollierte Migration

    $IdentName = strtoupper(
        preg_replace('/[^A-Za-z0-9_]/', '_', $DeviceName)
    );

    $LegacyDeviceIdent = 'HUE_' . $BridgeKey . '_' . $IdentName;

    // --------------------------------------------------
    // 4. Geräteobjekt suchen und Identität verifizieren
    // --------------------------------------------------

    $DeviceObjectID = @IPS_GetObjectIDByIdent(
        $DeviceIdent,
        $ParentID
    );

    if ($DeviceObjectID !== false) {

        $HueDataVariableID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );

        // Fall A: HueData ist bereits vorhanden

        if ($HueDataVariableID !== false) {

            $ExistingData = json_decode(
                GetValueString($HueDataVariableID),
                true
            );

            if (
                !is_array($ExistingData)
                || strtoupper((string)($ExistingData['bridge'] ?? '')) !== $BridgeKey
                || (string)($ExistingData['device_id'] ?? '') !== $DeviceID
            ) {
                throw new RuntimeException(
                    'Vorhandene HueData bestätigt die Geräteidentität nicht.'
                );
            }

        } else {

            // Fall B: Leere Kategorie nach abgebrochenem Erstanlauf

            $Children = IPS_GetChildrenIDs(
                $DeviceObjectID
            );

            if (count($Children) !== 0) {

                throw new RuntimeException(
                    'Vorhandenes Geräteobjekt enthält bereits andere '
                    . 'Objekte, aber keine HueData. Übernahme abgebrochen.'
                );
            }

            // Leere Kategorie darf initialisiert werden.
        }
    }

    // --------------------------------------------------
    // 5. Namensbasiertes Altobjekt kontrolliert übernehmen
    // --------------------------------------------------

    if (
        $DeviceObjectID === false
        && $LegacyDeviceIdent !== $DeviceIdent
    ) {

        $LegacyObjectID = @IPS_GetObjectIDByIdent(
            $LegacyDeviceIdent,
            $ParentID
        );

        if ($LegacyObjectID !== false) {

            $HueDataVariableID = @IPS_GetObjectIDByIdent(
                'HueData',
                $LegacyObjectID
            );

            $ExistingData = ($HueDataVariableID !== false)
                ? json_decode(
                    GetValueString($HueDataVariableID),
                    true
                )
                : null;

            if (
                is_array($ExistingData)
                && strtoupper((string)($ExistingData['bridge'] ?? '')) === $BridgeKey
                && (string)($ExistingData['device_id'] ?? '') === $DeviceID
            ) {

                $DeviceObjectID = $LegacyObjectID;

                IPS_SetIdent(
                    $DeviceObjectID,
                    $DeviceIdent
                );
            }
        }
    }

    // --------------------------------------------------
    // 6. Geräteobjekt bei Bedarf neu anlegen
    // --------------------------------------------------

    if ($DeviceObjectID === false) {

        $DeviceObjectID = IPS_CreateCategory();

        IPS_SetParent(
            $DeviceObjectID,
            $ParentID
        );

        IPS_SetIdent(
            $DeviceObjectID,
            $DeviceIdent
        );
    }

    // Anzeigename entspricht exakt dem Namen aus der Hue-Bridge.

    IPS_SetName(
        $DeviceObjectID,
        $DeviceName
    );

    // --------------------------------------------------
    // 7. Variablen entsprechend der Bitmaske anlegen
    // --------------------------------------------------

    $VariableIDs = HW20_CreateHueDeviceVariables(
        $DeviceObjectID,
        $VariablenSelectMask
    );

    // --------------------------------------------------
    // 8. Zustandsdaten vorbereiten
    // --------------------------------------------------

    $DeviceState = $State['state'] ?? [];

    $On = $DeviceState['on'] ?? null;
    $Brightness = $DeviceState['brightness'] ?? null;
    $XY = $DeviceState['color']['xy'] ?? null;
    $Mirek = $DeviceState['color_temperature']['mirek'] ?? null;

    $Timestamp = time();

    // --------------------------------------------------
    // 9. Bridge-interne Legacy-ID ermitteln
    // --------------------------------------------------

    $LegacyIDData = HW20_HueGetLegacyLightID(
        $BridgeKey,
        $DeviceID
    );

    // --------------------------------------------------
    // 10. HueData JSON aufbauen und speichern
    // --------------------------------------------------

    $HueData = HW20_HueCreateDeviceData([
        'symcon_id' => $DeviceObjectID,
        'bridge'    => $BridgeKey,
        'name'      => $DeviceName,
        'device_id' => $DeviceID,
        'light_rid' => $LightRID,

        // Zusätzliche Bridge-Kennungen

        'legacy_id' => $LegacyIDData['legacy_id'],
        'legacy_id_v1' => $LegacyIDData['legacy_id_v1'],

        'groups' => [
            'rooms' => $GroupRefs['rooms'] ?? [],
            'zones' => $GroupRefs['zones'] ?? []
        ],

        'state' => [
            'on' => $On,
            'brightness' => $Brightness,
            'xy' => $XY,
            'mirek' => $Mirek
        ],

        'presence' => [
            'present' => true,
            'last_seen' => $Timestamp,
            'status' => 'available'
        ],

        'last_update' => [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ],

        'last_source' => 'Hue API'
    ]);

    $HueData['symcon_id'] = $DeviceObjectID;

    $JSON = json_encode(
        $HueData,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    if ($JSON === false) {

        throw new RuntimeException(
            'HueData konnte nicht als JSON kodiert werden.'
        );
    }

    // --------------------------------------------------
    // 11. Ausgewählte Variablen befüllen
    // --------------------------------------------------

    // HueData

    if (isset($VariableIDs['HueData'])) {

        SetValueString(
            $VariableIDs['HueData'],
            $JSON
        );
    }

    // Bridge

    if (isset($VariableIDs[HW20_HUE_IDENT_BRIDGE])) {

        SetValueString(
            $VariableIDs[HW20_HUE_IDENT_BRIDGE],
            $BridgeKey
        );
    }

    // Device ID

    if (isset($VariableIDs[HW20_HUE_IDENT_DEVICE_ID])) {

        SetValueString(
            $VariableIDs[HW20_HUE_IDENT_DEVICE_ID],
            $DeviceID
        );
    }

    // Light RID

    if (isset($VariableIDs[HW20_HUE_IDENT_LIGHT_RID])) {

        SetValueString(
            $VariableIDs[HW20_HUE_IDENT_LIGHT_RID],
            $LightRID
        );
    }

    // Gruppenreferenzen

    if (isset($VariableIDs[HW20_HUE_IDENT_GROUP_REFS])) {

        $GroupJSON = json_encode(
            $HueData['groups'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );

        SetValueString(
            $VariableIDs[HW20_HUE_IDENT_GROUP_REFS],
            $GroupJSON
        );
    }

    // Ein/Aus

    if (
        isset($VariableIDs[HW20_HUE_IDENT_ON])
        && $On !== null
    ) {

        SetValueBoolean(
            $VariableIDs[HW20_HUE_IDENT_ON],
            (bool)$On
        );
    }

    // Helligkeit

    if (
        isset($VariableIDs[HW20_HUE_IDENT_BRIGHTNESS])
        && $Brightness !== null
    ) {

        SetValueFloat(
            $VariableIDs[HW20_HUE_IDENT_BRIGHTNESS],
            (float)$Brightness
        );
    }

    // Farbkoordinaten X/Y

    if (is_array($XY)) {

        if (
            isset($VariableIDs[HW20_HUE_IDENT_COLOR_X])
            && isset($XY['x'])
        ) {

            SetValueFloat(
                $VariableIDs[HW20_HUE_IDENT_COLOR_X],
                (float)$XY['x']
            );
        }

        if (
            isset($VariableIDs[HW20_HUE_IDENT_COLOR_Y])
            && isset($XY['y'])
        ) {

            SetValueFloat(
                $VariableIDs[HW20_HUE_IDENT_COLOR_Y],
                (float)$XY['y']
            );
        }
    }

    // Farbtemperatur Mirek

    if (isset($VariableIDs[HW20_HUE_IDENT_MIREK])) {

        SetValueInteger(
            $VariableIDs[HW20_HUE_IDENT_MIREK],
            $Mirek !== null ? (int)$Mirek : 0
        );
    }

    if (isset($VariableIDs[HW20_HUE_IDENT_MIREK_VALID])) {

        SetValueBoolean(
            $VariableIDs[HW20_HUE_IDENT_MIREK_VALID],
            $Mirek !== null
        );
    }

    // Letzte Aktualisierung (native Unix-Zeit)

    if (isset($VariableIDs[HW20_HUE_IDENT_LAST_UPDATE])) {

        SetValueInteger(
            $VariableIDs[HW20_HUE_IDENT_LAST_UPDATE],
            $Timestamp
        );
    }

    // Datenquelle

    if (isset($VariableIDs[HW20_HUE_IDENT_LAST_SOURCE])) {

        SetValueString(
            $VariableIDs[HW20_HUE_IDENT_LAST_SOURCE],
            'Hue API'
        );
    }

    // Geräteverfügbarkeit

    if (isset($VariableIDs[HW20_HUE_IDENT_PRESENT])) {

        SetValueBoolean(
            $VariableIDs[HW20_HUE_IDENT_PRESENT],
            true
        );
    }

    // Zuletzt gesehen

    if (isset($VariableIDs[HW20_HUE_IDENT_LAST_SEEN])) {

        SetValueInteger(
            $VariableIDs[HW20_HUE_IDENT_LAST_SEEN],
            $Timestamp
        );
    }

    return $DeviceObjectID;
}


function HW20_GetHueDeviceVariableDefinitions(): array
{
    return [
        HW20_HUE_VAR_JSON => [
            "Ident" => "HueData",
            "Name" => "HueData",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "\~String",
            "DefaultValue" => "{}"
        ],
        HW20_HUE_VAR_BRIDGE => [
            "Ident" => HW20_HUE_IDENT_BRIDGE,
            "Name" => "Hue Bridge",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "",
            "DefaultValue" => ""
        ],
        HW20_HUE_VAR_DEVICE_ID => [
            "Ident" => HW20_HUE_IDENT_DEVICE_ID,
            "Name" => "Hue Device ID",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "",
            "DefaultValue" => ""
        ],
        HW20_HUE_VAR_LIGHT_RID => [
            "Ident" => HW20_HUE_IDENT_LIGHT_RID,
            "Name" => "Hue Light RID",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "",
            "DefaultValue" => ""
        ],
        HW20_HUE_VAR_GROUP_REFS => [
            "Ident" => HW20_HUE_IDENT_GROUP_REFS,
            "Name" => "Hue Group References",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "\~String",
            "DefaultValue" => "{}"
        ],
        HW20_HUE_VAR_ON => [
            "Ident" => HW20_HUE_IDENT_ON,
            "Name" => "Ein/Aus",
            "Type" => VARIABLETYPE_BOOLEAN,
            "Profile" => "",
            "DefaultValue" => false
        ],
        HW20_HUE_VAR_BRIGHTNESS => [
            "Ident" => HW20_HUE_IDENT_BRIGHTNESS,
            "Name" => "Helligkeit",
            "Type" => VARIABLETYPE_FLOAT,
            "Profile" => "",
            "DefaultValue" => 0.0
        ],
        HW20_HUE_VAR_COLOR_X => [
            "Ident" => HW20_HUE_IDENT_COLOR_X,
            "Name" => "Farbwert X",
            "Type" => VARIABLETYPE_FLOAT,
            "Profile" => "",
            "DefaultValue" => 0.0
        ],
        HW20_HUE_VAR_COLOR_Y => [
            "Ident" => HW20_HUE_IDENT_COLOR_Y,
            "Name" => "Farbwert Y",
            "Type" => VARIABLETYPE_FLOAT,
            "Profile" => "",
            "DefaultValue" => 0.0
        ],
        HW20_HUE_VAR_MIREK => [
            "Ident" => HW20_HUE_IDENT_MIREK,
            "Name" => "Farbtemperatur Mirek",
            "Type" => VARIABLETYPE_INTEGER,
            "Profile" => "",
            "DefaultValue" => 0
        ],
        HW20_HUE_VAR_MIREK_VALID => [
            "Ident" => HW20_HUE_IDENT_MIREK_VALID,
            "Name" => "Farbtemperatur gültig",
            "Type" => VARIABLETYPE_BOOLEAN,
            "Profile" => "",
            "DefaultValue" => false
        ],
        HW20_HUE_VAR_LAST_UPDATE => [
            "Ident" => HW20_HUE_IDENT_LAST_UPDATE,
            "Name" => "Letzte Aktualisierung",
            "Type" => VARIABLETYPE_INTEGER,
            "Profile" => "\~UnixTimestamp",
            "DefaultValue" => 0
        ],
        HW20_HUE_VAR_LAST_SOURCE => [
            "Ident" => HW20_HUE_IDENT_LAST_SOURCE,
            "Name" => "Letzte Datenquelle",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "",
            "DefaultValue" => ""
        ],
        HW20_HUE_VAR_PRESENT => [
            "Ident" => HW20_HUE_IDENT_PRESENT,
            "Name" => "Gerät vorhanden",
            "Type" => VARIABLETYPE_BOOLEAN,
            "Profile" => "",
            "DefaultValue" => true
        ],
        HW20_HUE_VAR_LAST_SEEN => [
            "Ident" => HW20_HUE_IDENT_LAST_SEEN,
            "Name" => "Zuletzt gesehen",
            "Type" => VARIABLETYPE_INTEGER,
            "Profile" => "\~UnixTimestamp",
            "DefaultValue" => 0
        ],
        HW20_HUE_VAR_INFO => [
            "Ident" => HW20_HUE_IDENT_INFO,
            "Name" => "Information",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "\~String",
            "DefaultValue" => ""
        ],
        HW20_HUE_VAR_SCENE_REFS => [
            "Ident" => HW20_HUE_IDENT_SCENE_REFS,
            "Name" => "Szenenreferenzen",
            "Type" => VARIABLETYPE_STRING,
            "Profile" => "\~String",
            "DefaultValue" => "[]"
        ]
    ];
}
/**
 * Synchronisiert bestehende Hue-Geräteobjekte mit dem Inventory.
 *
 * Es werden ausschließlich bereits verwaltete Geräte berücksichtigt.
 * Neue Geräte werden niemals automatisch angelegt.
 *
 * Voraussetzung: Das übergebene Inventory wurde vollständig
 * und erfolgreich von allen konfigurierten Bridges gelesen.
 *
 * @param array $Inventory Erfolgreich gespeichertes Hue-Inventory
 * @return array Synchronisationsstatistik
 */

function HW20_HueDeviceManagerSync(array $Inventory): array
{
    // --------------------------------------------------
    // 1. Inventory und Bridge-Konfiguration prüfen
    // --------------------------------------------------
    if (
        !isset($Inventory['bridges']) ||
        !is_array($Inventory['bridges'])
    ) {
        throw new RuntimeException(
            'Hue Device Manager: Ungültiges Inventory.'
        );
    }
    if (!defined('HW20_HUE_BRIDGES') ||
        !is_array(HW20_HUE_BRIDGES) ||
        count(HW20_HUE_BRIDGES) === 0
    ) {
        throw new RuntimeException(
            'Hue Device Manager: Keine Bridges konfiguriert.'
        );
    }
    $BridgeKeys = array_map(
        'strtoupper',
        array_keys(HW20_HUE_BRIDGES)
    );
    // Vollständigkeit aller Bridges prüfen
    foreach ($BridgeKeys as $BridgeKey) {
        if (
            !isset($Inventory['bridges'][$BridgeKey]) ||
            !is_array($Inventory['bridges'][$BridgeKey]) ||
            !isset($Inventory['bridges'][$BridgeKey]['devices']) ||
            !is_array($Inventory['bridges'][$BridgeKey]['devices']) ||
            !isset($Inventory['bridges'][$BridgeKey]['rooms']) ||
            !is_array($Inventory['bridges'][$BridgeKey]['rooms']) ||
            !isset($Inventory['bridges'][$BridgeKey]['zones']) ||
            !is_array($Inventory['bridges'][$BridgeKey]['zones'])
        ) {
            throw new RuntimeException(
                'Hue Device Manager: Inventory für Bridge ' .
                $BridgeKey . ' ist unvollständig.'
            );
        }
    }
    // --------------------------------------------------
    // 2. Bridge-Kategorien ermitteln
    // --------------------------------------------------
    $BridgeCategories = HW20_HueDeviceManagerInit();
    // --------------------------------------------------
    // 3. Inventory nach DeviceID indizieren
    // --------------------------------------------------
    $DeviceMaps = [];
    foreach ($BridgeKeys as $BridgeKey) {
        $DeviceMaps[$BridgeKey] = [];
        foreach ($Inventory['bridges'][$BridgeKey]['devices'] as $Device) {
            $DeviceID = trim((string)($Device['id'] ?? ''));
            if ($DeviceID === '') {
                throw new RuntimeException(
                    'Hue Device Manager: Inventory enthält eine leere DeviceID.'
                );
            }
            if (isset($DeviceMaps[$BridgeKey][$DeviceID])) {
                throw new RuntimeException(
                    'Hue Device Manager: Doppelte DeviceID ' .
                    $DeviceID . ' auf Bridge ' . $BridgeKey
                );
            }
            $LightRID = '';
            foreach (($Device['services'] ?? []) as $Service) {
                if (($Service['rtype'] ?? '') === 'light') {
                    $LightRID = (string)($Service['rid'] ?? '');
                    break;
                }
            }
            $DeviceMaps[$BridgeKey][$DeviceID] = [
                'name' => (string)($Device['name'] ?? 'Unbenannt'),
                'light_rid' => $LightRID
            ];
        }
    }
    // --------------------------------------------------
// 4. Bestehende Geräteobjekte erfassen
// --------------------------------------------------
$Operations = [];
foreach ($BridgeKeys as $BridgeKey) {
    $BridgeCategoryID = $BridgeCategories[$BridgeKey];
    $Children = IPS_GetChildrenIDs($BridgeCategoryID);
    foreach ($Children as $DeviceObjectID) {
        if (
            IPS_GetObject($DeviceObjectID)['ObjectType']
            !== OBJECTTYPE_CATEGORY
        ) {
            continue;
        }
        // HueData ermitteln
        $HueDataID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );
        if ($HueDataID === false) {
            throw new RuntimeException(
                'Hue Device Manager: HueData fehlt im Objekt ' .
                $DeviceObjectID
            );
        }
        $JSON = GetValueString($HueDataID);
        $HueData = json_decode($JSON, true);
        if (
            !is_array($HueData) ||
            empty($HueData['device_id'])
        ) {
            throw new RuntimeException(
                'Hue Device Manager: Ungültige Geräte-ID in HueData, Objekt ' .
                $DeviceObjectID
            );
        }
        if (($HueData['bridge'] ?? '') !== $BridgeKey) {
            throw new RuntimeException(
                'Hue Device Manager: Bridge-Zuordnung stimmt nicht überein, Objekt ' .
                $DeviceObjectID
            );
        }
        // Kanonische Hue-Geräte-ID
        $DeviceID = trim($HueData['device_id']);
        $Present = isset(
            $DeviceMaps[$BridgeKey][$DeviceID]
        );
        $LightRID = $Present
            ? $DeviceMaps[$BridgeKey][$DeviceID]['light_rid']
            : '';
        $Operations[] = [
            'object_id' => $DeviceObjectID,
            'bridge' => $BridgeKey,
            'device_id' => $DeviceID,
            'present' => $Present,
            'name' => $Present
                ? $DeviceMaps[$BridgeKey][$DeviceID]['name']
                : null,
            'light_rid' => $LightRID,
            'hue_data_id' => $HueDataID,
            'hue_data' => $HueData
        ];
    }
}
    // --------------------------------------------------
    // 5. Bestehende Geräte synchronisieren
    // --------------------------------------------------
    $Timestamp = time();
    $Result = [
        'checked' => 0,
        'present' => 0,
        'missing' => 0,
        'updated' => 0
    ];
    foreach ($Operations as $Operation) {
        $DeviceObjectID = $Operation['object_id'];
        $BridgeKey = $Operation['bridge'];
        $DeviceID = $Operation['device_id'];
        $Present = $Operation['present'];
        $Result['checked']++;
        // Geräteverfügbarkeit
        $PresentID = @IPS_GetObjectIDByIdent(
            HW20_HUE_IDENT_PRESENT,
            $DeviceObjectID
        );
        if ($PresentID !== false) {
            SetValueBoolean($PresentID, $Present);
        }
        // HueData aktualisieren
        $HueData = $Operation['hue_data'];
        $HueData['symcon_id'] = $DeviceObjectID;
        $HueData['bridge'] = $BridgeKey;
        $HueData['device_id'] = $DeviceID;
        if ($Present) {
            $Result['present']++;
            $HueData['presence'] = [
                'present' => true,
                'last_seen' => $Timestamp,
                'status' => 'available'
            ];
            // Gerätenamen aktualisieren
            IPS_SetName(
                $DeviceObjectID,
                $Operation['name']
            );
            $HueData['name'] = $Operation['name'];
            // Light RID aktualisieren, sofern vorhanden
            if ($Operation['light_rid'] !== '') {
                $HueData['light_rid'] = $Operation['light_rid'];
                $LightRIDID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_LIGHT_RID,
                    $DeviceObjectID
                );
                if ($LightRIDID !== false) {
                    SetValueString(
                        $LightRIDID,
                        $Operation['light_rid']
                    );
                }
                // Gruppenzuordnungen aktualisieren
                $GroupRefs = HW20_HueGetDeviceGroupRefs(
                    $Inventory,
                    $BridgeKey,
                    $DeviceID,
                    $Operation['light_rid']
                );
                $GroupJSON = json_encode(
                    $GroupRefs,
                    JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                );
                if ($GroupJSON === false) {
                    throw new RuntimeException(
                        'Hue Device Manager: Gruppenreferenzen ' .
                        'konnten nicht kodiert werden.'
                    );
                }
                $GroupRefsID = @IPS_GetObjectIDByIdent(
                    HW20_HUE_IDENT_GROUP_REFS,
                    $DeviceObjectID
                );
                if ($GroupRefsID !== false) {
                    SetValueString($GroupRefsID, $GroupJSON);
                }
                $HueData['groups'] = $GroupRefs;
            }
            // LastSeen nur bei tatsächlich vorhandenem Gerät
            $LastSeenID = @IPS_GetObjectIDByIdent(
                HW20_HUE_IDENT_LAST_SEEN,
                $DeviceObjectID
            );
            if ($LastSeenID !== false) {
                SetValueInteger($LastSeenID, $Timestamp);
            }
            $Result['updated']++;
        } else {
            $Result['missing']++;
            $HueData['presence'] = [
                'present' => false,
                'last_seen' => $HueData['presence']['last_seen'] ?? 0,
                'status' => 'missing'
            ];
        }
        // Aktualisierungsinformationen
        $HueData['last_update'] = [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ];
        $HueData['last_source'] = 'Hue API';
        // HueData auf die zentrale Standardstruktur bringen
        $HueData = HW20_HueCreateDeviceData($HueData);
        // HueData JSON speichern
        if ($Operation['hue_data_id'] !== false) {
            $JSON = json_encode(
                $HueData,
                JSON_PRETTY_PRINT |
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            );
            if ($JSON === false) {
                throw new RuntimeException(
                    'Hue Device Manager: HueData konnte nicht kodiert werden.'
                );
            }
            SetValueString(
                $Operation['hue_data_id'],
                $JSON
            );
        }
    }
    return $Result;
}

//--------------------------------------------------------------
// Hue-Gerätevariablen anlegen

//--------------------------------------------------------------

function HW20_CreateHueDeviceVariables(
    int $DeviceObjectID,
    int $VariablenSelectMask = HW20_HUE_VAR_DEFAULT
): array {
    $Definitions = HW20_GetHueDeviceVariableDefinitions();
    $CreatedVariables = [];
    foreach ($Definitions as $Bit => $Definition) {
        // Prüfen, ob dieses Bit ausgewählt ist
        if (($VariablenSelectMask & $Bit) === 0) {
            continue;
        }
        $VariableID = HW20_CreateVariable(
            $DeviceObjectID,
            $Definition
        );
        $CreatedVariables[$Definition['Ident']] = $VariableID;
    }
    return $CreatedVariables;
}


function HW20_ApplyHueDeviceState(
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

    $DeviceData = HW20_HueCreateDeviceData($DeviceData);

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


function HW20_UpdateHueDeviceObject(
    int $DeviceObjectID,
    string $BridgeKey,
    string $LightRID
): bool {

    $BridgeKey = strtoupper(trim($BridgeKey));

    // --------------------------------------------------
    // 1. Aktuellen Zustand von der Hue Bridge abrufen
    // --------------------------------------------------

    $Data = HW20_HueGetLightStateNormalized(
        $BridgeKey,
        $LightRID
    );

    if (empty($Data['ok'])) {
        throw new RuntimeException(
            'Hue-Zustand konnte nicht abgerufen werden.'
        );
    }

    $State = $Data['state'] ?? [];

    if (!is_array($State)) {
        throw new RuntimeException(
            'Ungültige Zustandsdaten von der Hue API.'
        );
    }

    // --------------------------------------------------
    // 2. Gerätemetadaten ermitteln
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

    $Metadata = [];

    $DeviceID = trim(
        (string)($DeviceData['device_id'] ?? '')
    );

    if ($DeviceID !== '') {

        $LegacyIDData = HW20_HueGetLegacyLightID(
            $BridgeKey,
            $DeviceID
        );

        $Metadata['legacy_id'] =
            $LegacyIDData['legacy_id'];

        $Metadata['legacy_id_v1'] =
            $LegacyIDData['legacy_id_v1'];
    }

    // --------------------------------------------------
    // 3. Gemeinsame Zustandsaktualisierung
    // --------------------------------------------------

    return HW20_ApplyHueDeviceState(
        $DeviceObjectID,
        $BridgeKey,
        $LightRID,
        $State,
        'Hue API',
        $Metadata
    );
}


function HW20_HueSetDevicePower(
    int $DeviceObjectID,
    bool $On
): array {

    // --------------------------------------------------
    // 1. Geräteobjekt und HueData prüfen
    // --------------------------------------------------

    if (!IPS_ObjectExists($DeviceObjectID)) {
        throw new RuntimeException(
            'Hue-Geräteobjekt existiert nicht: ' . $DeviceObjectID
        );
    }

    $HueDataID = @IPS_GetObjectIDByIdent(
        'HueData',
        $DeviceObjectID
    );

    if ($HueDataID === false) {
        throw new RuntimeException('HueData fehlt.');
    }

    $HueData = json_decode(
        GetValueString($HueDataID),
        true
    );

    if (!is_array($HueData)) {
        throw new RuntimeException('HueData ist ungültig.');
    }

    $BridgeKey = strtoupper(
        trim((string)($HueData['bridge'] ?? ''))
    );

    $LightRID = trim(
        (string)($HueData['light_rid'] ?? '')
    );

    if ($BridgeKey === '' || $LightRID === '') {
        throw new RuntimeException(
            'BridgeKey oder Light-RID fehlt.'
        );
    }

    // --------------------------------------------------
    // 2. Versorgungskonfiguration prüfen
    // --------------------------------------------------

    $PowerSupply = $HueData['power_supply'] ?? [];

    if (!is_array($PowerSupply)) {
        throw new RuntimeException(
            'HueData: power_supply ist ungültig.'
        );
    }

    $PowerSupplyID = $PowerSupply['symcon_id'] ?? null;

    $SwitchAllowed = (int)(
        $PowerSupply['switch_allowed'] ?? 0
    );

    if ($SwitchAllowed < 0 || $SwitchAllowed > 3) {
        throw new RuntimeException(
            'Ungültiger Wert für switch_allowed.'
        );
    }

    $HasPowerSupply = $PowerSupplyID !== null
        && (int)$PowerSupplyID > 0;

    if ($HasPowerSupply) {

        $PowerSupplyID = (int)$PowerSupplyID;

        if (!IPS_ObjectExists($PowerSupplyID)) {
            throw new RuntimeException(
                'KNX-Versorgungsvariable existiert nicht: '
                . $PowerSupplyID
            );
        }

        $SupplyObject = IPS_GetObject($PowerSupplyID);

        if ($SupplyObject['ObjectType'] !== OBJECTTYPE_VARIABLE) {
            throw new RuntimeException(
                'KNX-Versorgungsreferenz ist keine Variable.'
            );
        }

        $SupplyVariable = IPS_GetVariable($PowerSupplyID);

        if ($SupplyVariable['VariableType'] !== VARIABLETYPE_BOOLEAN) {
            throw new RuntimeException(
                'KNX-Versorgungsvariable muss Boolean sein.'
            );
        }

        $SupplyOn = GetValueBoolean($PowerSupplyID);

    } else {

        $SupplyOn = false;
    }

    // --------------------------------------------------
    // 3. Einschalten: Versorgung zuerst
    // --------------------------------------------------

    if ($On) {

        if ($HasPowerSupply && !$SupplyOn) {

            if (($SwitchAllowed & 1) === 0) {
                return [
                    'ok' => false,
                    'blocked' => true,
                    'reason' => 'power_supply_not_allowed',
                    'message' => 'KNX-Versorgung ist AUS. '
                        . 'Einschalten ist nicht freigegeben.',
                    'device_id' => $DeviceObjectID,
                    'power_supply_id' => $PowerSupplyID,
                    'switch_allowed' => $SwitchAllowed
                ];
            }


            RequestAction($PowerSupplyID, true);

            // Versorgung stabilisieren lassen
            IPS_Sleep(2000);
        }
    }

    // --------------------------------------------------
    // 4. Hue-Schaltbefehl senden
    // --------------------------------------------------

    $Result = HW20_HueSetLightSafe(
        $BridgeKey,
        $LightRID,
        [
            'on' => $On
        ]
    );

    $WriteFailed = empty($Result['ok']);

    // --------------------------------------------------
    // 5. Tatsächlichen Hue-Zustand zurücklesen
    // --------------------------------------------------

    $UpdateError = null;

    try {

        $Updated = HW20_UpdateHueDeviceObject(
            $DeviceObjectID,
            $BridgeKey,
            $LightRID
        );

    } catch (Throwable $e) {

        $Updated = false;
        $UpdateError = $e->getMessage();
    }

    if (!$Updated) {

        if ($WriteFailed) {
            throw new RuntimeException(
                'Hue-Schaltbefehl fehlgeschlagen und '
                . 'Zustandsprüfung nicht möglich. '
                . 'Schreibfehler: '
                . json_encode(
                    $Result,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                )
                . ' | Lesefehler: '
                . ($UpdateError ?? 'Unbekannter Fehler')
            );
        }

        throw new RuntimeException(
            'Hue-Gerätezustand konnte nicht aktualisiert werden: '
            . ($UpdateError ?? 'Unbekannter Fehler')
        );
    }

    // --------------------------------------------------
    // 6. Bei Schreibfehler tatsächlichen Zustand prüfen
    // --------------------------------------------------

    if ($WriteFailed) {

        $VerifiedHueData = json_decode(
            GetValueString($HueDataID),
            true
        );

        if (!is_array($VerifiedHueData)) {
            throw new RuntimeException(
                'Hue-Schreibfehler: HueData nach '
                . 'Zustandsprüfung ungültig.'
            );
        }

        $ActualOn = $VerifiedHueData['state']['on'] ?? null;

        if (!is_bool($ActualOn) || $ActualOn !== $On) {
            throw new RuntimeException(
                'Hue-Schaltbefehl fehlgeschlagen. '
                . 'Der gewünschte Zustand wurde nicht bestätigt. '
                . 'Erwartet: ' . ($On ? 'EIN' : 'AUS')
                . ', Ist: ' . var_export($ActualOn, true)
                . ' | API-Ergebnis: '
                . json_encode(
                    $Result,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                )
            );
        }

        // Schreibfehler, aber gewünschter Zustand bestätigt
        $Result['ok'] = true;
        $Result['verified'] = true;
        $Result['warning'] =
            'Hue meldete einen Schreibfehler. '
            . 'Der gewünschte Zustand wurde anschließend '
            . 'durch erneutes Lesen von der Bridge bestätigt.';
    }

    // --------------------------------------------------
    // 7. Ausschalten: Versorgung erst nach Hue-Bestätigung
    // --------------------------------------------------

    if (
        !$On
        && $HasPowerSupply
        && $SupplyOn
        && ($SwitchAllowed & 2) !== 0
    ) {

        RequestAction($PowerSupplyID, false);
    }

    return $Result;
}



function HW20_HueSetZonePower(
    int $ZoneObjectID,
    bool $On
): array {

    // --------------------------------------------------
    // 1. Zonenobjekt und HueData prüfen
    // --------------------------------------------------

    if (!IPS_ObjectExists($ZoneObjectID)) {
        throw new RuntimeException(
            'Hue-Zonenobjekt existiert nicht: ' . $ZoneObjectID
        );
    }

    $HueDataID = @IPS_GetObjectIDByIdent(
        'HueData',
        $ZoneObjectID
    );

    if ($HueDataID === false) {
        throw new RuntimeException('HueData fehlt.');
    }

    $HueData = json_decode(
        GetValueString($HueDataID),
        true
    );

    if (!is_array($HueData)) {
        throw new RuntimeException('HueData ist ungültig.');
    }

    $BridgeKey = strtoupper(
        trim((string)($HueData['bridge'] ?? ''))
    );

    $ResourceType = strtolower(
        trim((string)($HueData['resource_type'] ?? ''))
    );

    $ResourceID = trim(
        (string)($HueData['resource_id'] ?? '')
    );

    if ($ResourceType !== 'zone') {
        throw new RuntimeException(
            'Das angegebene Objekt ist keine Hue-Zone.'
        );
    }

    if ($BridgeKey === '' || $ResourceID === '') {
        throw new RuntimeException(
            'BridgeKey oder Zone-ResourceID fehlt.'
        );
    }

    // --------------------------------------------------
    // 2. Schalten mit Fähigkeitsprüfung
    // --------------------------------------------------

    $Result = HW20_HueSetRoomOrZoneSafe(
        $BridgeKey,
        'zone',
        $ResourceID,
        [
            'on' => $On
        ]
    );

    if (empty($Result['ok'])) {
        throw new RuntimeException(
            'Hue-Zonenschaltung fehlgeschlagen: '
            . json_encode(
                $Result,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            )
        );
    }

    // --------------------------------------------------
    // 3. Tatsächlichen Zustand zurücklesen
    // --------------------------------------------------

    $Updated = HW20_UpdateHueGroupObject(
        $ZoneObjectID,
        $BridgeKey,
        'zone',
        $ResourceID
    );

    if (!$Updated) {
        throw new RuntimeException(
            'Hue-Zonenstatus konnte nicht aktualisiert werden.'
        );
    }

    return $Result;
}



/*
Referenzlampe einer Gruppe aus dem Inventory ermitteln:
Ermittelt für einen Raum oder eine Zone die erste geeignete Referenzlampe anhand der Gruppenmitgliedschaften im Inventory.&#x20;
Bei direkten Light-Referenzen wird die Light-Resource-ID aus der Gruppenstruktur übernommen. Bei Device-Referenzen wird der&#x20;
zugehörige Light-Service ermittelt. Anschließend wird anhand der Light-Resource-ID das zugehörige Gerät im Inventory gesucht&#x20;
und dessen Name übernommen. Die Funktion liefert Light-RID und Gerätenamen zurück. Alle Informationen werden ausschließlich&#x20;
aus dem Inventory ermittelt.
*/

function HW20_HueGetGroupReferenceLight(
    array $Inventory,
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID
): array {
    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceType = strtolower(trim($ResourceType));
    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        throw new RuntimeException('Ungültiger Gruppentyp.');
    }
    $Bridge = $Inventory['bridges'][$BridgeKey] ?? null;
    if (!is_array($Bridge)) {
        throw new RuntimeException(
            'Hue-Bridge nicht im Inventory gefunden: ' . $BridgeKey
        );
    }
    // Gruppe im Inventory suchen
    $Groups = $Bridge[$ResourceType . 's'] ?? [];
    $Group = null;
    foreach ($Groups as $Item) {
        if (($Item['id'] ?? '') === $ResourceID) {
            $Group = $Item;
            break;
        }
    }
    if ($Group === null) {
        throw new RuntimeException(
            'Hue-Gruppe im Inventory nicht gefunden: ' . $ResourceID
        );
    }
    // Erste geeignete Referenzlampe aus der Gruppenstruktur ermitteln
    $LightRID = '';
    foreach (($Group['children'] ?? []) as $Child) {
        $ChildType = $Child['rtype'] ?? '';
        $ChildRID = trim((string)($Child['rid'] ?? ''));
        // Direkte Light-Referenz
        if ($ChildType === 'light' && $ChildRID !== '') {
            $LightRID = $ChildRID;
            break;
        }
        // Device-Referenz: Light-Service des Geräts suchen
        if ($ChildType === 'device' && $ChildRID !== '') {
            foreach (($Bridge['devices'] ?? []) as $Device) {
                if (($Device['id'] ?? '') !== $ChildRID) {
                    continue;
                }
                foreach (($Device['services'] ?? []) as $Service) {
                    if (
                        ($Service['rtype'] ?? '') === 'light'
                        && !empty($Service['rid'])
                    ) {
                        $LightRID = trim((string)$Service['rid']);
                        break 2;
                    }
                }
            }
            if ($LightRID !== '') {
                break;
            }
        }
    }
    if ($LightRID === '') {
        throw new RuntimeException(
            'In der Hue-Gruppe wurde keine Referenzlampe gefunden.'
        );
    }
    // Zugehöriges Gerät anhand der Light-UUID im Inventory suchen
    $LightName = '';
    foreach (($Bridge['devices'] ?? []) as $Device) {
        foreach (($Device['services'] ?? []) as $Service) {
            if (
                ($Service['rtype'] ?? '') === 'light'
                && ($Service['rid'] ?? '') === $LightRID
            ) {
                // Name steht direkt auf Geräteebene
                $LightName = trim(
                    (string)($Device['name'] ?? '')
                );
                break 2;
            }
        }
    }
    return [
        'light_rid' => $LightRID,
        'name' => $LightName
    ];
}
/**
 * Erstellt ein HW20-Geräteobjekt für einen Hue-Raum oder eine Hue-Zone.
 *
 * Die Objektstruktur und Variablendefinitionen entsprechen
 * den bestehenden Hue-Einzelgeräten.
 *
 * @param int         $ParentID
 * @param string      $GroupName
 * @param string      $BridgeKey
 * @param string      $ResourceType room oder zone
 * @param string      $ResourceID
 * @param int|null    $VariablenSelectMask
 *
 * @return int Geräteobjekt-ID
 */


function HW20_CreateHueGroupObject(
    int $ParentID,
    string $GroupName,
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID,
    ?int $VariablenSelectMask = null
): int {
    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceType = strtolower(trim($ResourceType));
    $GroupName = trim($GroupName);
    $ResourceID = trim($ResourceID);

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        throw new RuntimeException('Ungültiger Gruppentyp.');
    }

    if ($BridgeKey === '' || $ResourceID === '' || $GroupName === '') {
        throw new RuntimeException(
            'BridgeKey, GroupName und ResourceID dürfen nicht leer sein.'
        );
    }

    // 1. Gruppenstatus von der Hue-Bridge lesen
    $State = HW20_HueResolveRoomOrZoneState(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($State['ok'])) {
        throw new RuntimeException(
            'Gruppenstatus konnte nicht gelesen werden: '
            . ($State['error'] ?? 'Unbekannter Fehler')
        );
    }

    // 2. Referenzlampe ausschließlich für Zonen bestimmen
    $Reference = null;
    $ReferenceDeviceObjectID = null;

    if ($ResourceType === 'zone') {
        $Inventory = HW20_HueInventoryLoad();

        $Reference = HW20_HueGetGroupReferenceLight(
            $Inventory,
            $BridgeKey,
            $ResourceType,
            $ResourceID
        );

        // Symcon-Geräteobjekt der Referenzlampe suchen
        foreach (IPS_GetChildrenIDs($ParentID) as $ChildID) {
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

            $DeviceData = json_decode(
                GetValueString($HueDataID),
                true
            );

            if (!is_array($DeviceData)) {
                continue;
            }

            if (
                strtoupper((string)($DeviceData['bridge'] ?? ''))
                    !== $BridgeKey
                || (string)($DeviceData['light_rid'] ?? '')
                    !== $Reference['light_rid']
                || empty($DeviceData['device_id'])
            ) {
                continue;
            }

            $ReferenceDeviceObjectID = $ChildID;
            break;
        }
    }

    // 3. Standardmaske festlegen
    if ($VariablenSelectMask === null) {
        $VariablenSelectMask =
            HW20_HUE_VAR_JSON |
            HW20_HUE_VAR_ON |
            HW20_HUE_VAR_BRIGHTNESS |
            HW20_HUE_VAR_COLOR_X |
            HW20_HUE_VAR_COLOR_Y |
            HW20_HUE_VAR_MIREK |
            HW20_HUE_VAR_MIREK_VALID;
    }

    // 4. Stabilen Ident aus BridgeKey, Typ und ResourceID bilden
    $IdentResourceID = strtoupper(
        preg_replace('/[^A-Za-z0-9_]/', '_', $ResourceID)
    );

    $DeviceIdent =
        'HUE_' . $BridgeKey . '_'
        . strtoupper($ResourceType) . '_'
        . $IdentResourceID;

    // Alter namensbasierter Ident für kontrollierte Migration
    $IdentName = strtoupper(
        preg_replace('/[^A-Za-z0-9_]/', '_', $GroupName)
    );

    $LegacyDeviceIdent =
        'HUE_' . $BridgeKey . '_'
        . strtoupper($ResourceType) . '_'
        . $IdentName;

    // 5. Vorhandenes Gruppenobjekt suchen
    $DeviceObjectID = @IPS_GetObjectIDByIdent(
        $DeviceIdent,
        $ParentID
    );

    // Identität anhand der HueData verifizieren
    if ($DeviceObjectID !== false) {
        $HueDataVariableID = @IPS_GetObjectIDByIdent(
            'HueData',
            $DeviceObjectID
        );

        $ExistingData = ($HueDataVariableID !== false)
            ? json_decode(GetValueString($HueDataVariableID), true)
            : null;

        if (
            !is_array($ExistingData)
            || strtoupper((string)($ExistingData['bridge'] ?? '')) !== $BridgeKey
            || strtolower((string)($ExistingData['resource_type'] ?? '')) !== $ResourceType
            || (string)($ExistingData['resource_id'] ?? '') !== $ResourceID
        ) {
            throw new RuntimeException(
                'Der vorhandene Gruppen-Ident wird nicht durch passende HueData bestätigt.'
            );
        }
    }

    // 6. Namensbasiertes Altobjekt kontrolliert übernehmen
    if (
        $DeviceObjectID === false
        && $LegacyDeviceIdent !== $DeviceIdent
    ) {
        $LegacyObjectID = @IPS_GetObjectIDByIdent(
            $LegacyDeviceIdent,
            $ParentID
        );

        if ($LegacyObjectID !== false) {
            $HueDataVariableID = @IPS_GetObjectIDByIdent(
                'HueData',
                $LegacyObjectID
            );

            $ExistingData = ($HueDataVariableID !== false)
                ? json_decode(GetValueString($HueDataVariableID), true)
                : null;

            if (
                is_array($ExistingData)
                && strtoupper((string)($ExistingData['bridge'] ?? '')) === $BridgeKey
                && strtolower((string)($ExistingData['resource_type'] ?? '')) === $ResourceType
                && (string)($ExistingData['resource_id'] ?? '') === $ResourceID
            ) {
                $DeviceObjectID = $LegacyObjectID;

                IPS_SetIdent(
                    $DeviceObjectID,
                    $DeviceIdent
                );
            }
        }
    }

    // 7. Gruppenobjekt gegebenenfalls neu anlegen
    if ($DeviceObjectID === false) {
        $DeviceObjectID = IPS_CreateCategory();

        IPS_SetParent($DeviceObjectID, $ParentID);
        IPS_SetIdent($DeviceObjectID, $DeviceIdent);
    }

    // Anzeigename exakt aus der Hue-Bridge übernehmen
    IPS_SetName($DeviceObjectID, $GroupName);

    // 8. Variablen anlegen bzw. vorhandene Variablen übernehmen
    $VariableIDs = HW20_CreateHueDeviceVariables(
        $DeviceObjectID,
        $VariablenSelectMask
    );

    // 9. HueData aufbauen
    $Timestamp = time();

    $HueData = [
        'name' => $GroupName,
        'symcon_id' => $DeviceObjectID,
        'bridge' => $BridgeKey,
        'resource_type' => $ResourceType,
        'resource_id' => $ResourceID,
        'grouped_light_id' => $State['grouped_light_id'],
        'state' => [
            'on' => $State['on'],
            'brightness' => $State['brightness'],
            'xy' => null,
            'mirek' => null
        ],
        'last_update' => [
            'unix' => $Timestamp,
            'datetime' => date('d.m.Y H:i:s', $Timestamp)
        ],
        'last_source' => 'Hue API'
    ];
    // Referenzdaten ausschließlich bei Zonen speichern
    if ($ResourceType === 'zone') {
        $HueData['reference'] = [
            'light_rid' => $Reference['light_rid'],
            'device_object_id' => $ReferenceDeviceObjectID,
            'name' => $Reference['name']
        ];
    }


    // 10. JSON kodieren
    $JSON = json_encode(
        $HueData,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    if ($JSON === false) {
        throw new RuntimeException(
            'HueData konnte nicht als JSON kodiert werden.'
        );
    }

    // 11. HueData speichern
    if (isset($VariableIDs['HueData'])) {
        SetValueString(
            $VariableIDs['HueData'],
            $JSON
        );
    }

    // 12. Native Zustandsvariablen aktualisieren
    if (
        isset($VariableIDs[HW20_HUE_IDENT_ON])
        && $State['on'] !== null
    ) {
        SetValueBoolean(
            $VariableIDs[HW20_HUE_IDENT_ON],
            (bool)$State['on']
        );
    }

    if (
        isset($VariableIDs[HW20_HUE_IDENT_BRIGHTNESS])
        && $State['brightness'] !== null
    ) {
        SetValueFloat(
            $VariableIDs[HW20_HUE_IDENT_BRIGHTNESS],
            (float)$State['brightness']
        );
    }

    return $DeviceObjectID;
}


/**
 * Aktualisiert ein HW20-Geräteobjekt für einen Hue-Raum
 * oder eine Hue-Zone.
 *
 * @param int    $DeviceObjectID
 * @param string $BridgeKey
 * @param string $ResourceType room oder zone
 * @param string $ResourceID
 *
 * @return bool
 */


function HW20_UpdateHueGroupObject(
    int $DeviceObjectID,
    string $BridgeKey,
    string $ResourceType,
    string $ResourceID
): bool {
    $BridgeKey = strtoupper(trim($BridgeKey));
    $ResourceType = strtolower(trim($ResourceType));
    $ResourceID = trim($ResourceID);

    if (!in_array($ResourceType, ['room', 'zone'], true)) {
        throw new RuntimeException('Ungültiger Gruppentyp.');
    }

    if ($BridgeKey === '' || $ResourceID === '') {
        throw new RuntimeException(
            'BridgeKey und ResourceID dürfen nicht leer sein.'
        );
    }

    // 1. Gruppenobjekt und HueData prüfen
    if (!IPS_ObjectExists($DeviceObjectID)) {
        throw new RuntimeException(
            'Gruppenobjekt existiert nicht: ' . $DeviceObjectID
        );
    }

    $HueDataID = @IPS_GetObjectIDByIdent(
        'HueData',
        $DeviceObjectID
    );

    if ($HueDataID === false) {
        throw new RuntimeException(
            'HueData-Variable des Gruppenobjekts fehlt.'
        );
    }

    $HueData = json_decode(
        GetValueString($HueDataID),
        true
    );

    if (!is_array($HueData)) {
        throw new RuntimeException(
            'HueData enthält kein gültiges JSON.'
        );
    }

    // 2. Vorhandene Gruppenidentität überprüfen
    if (
        strtoupper((string)($HueData['bridge'] ?? '')) !== $BridgeKey
        || strtolower((string)($HueData['resource_type'] ?? '')) !== $ResourceType
        || (string)($HueData['resource_id'] ?? '') !== $ResourceID
    ) {
        throw new RuntimeException(
            'Die HueData-Identität stimmt nicht mit den übergebenen Parametern überein.'
        );
    }

    // 3. Gruppenstatus von der Hue-Bridge lesen
    $State = HW20_HueResolveRoomOrZoneState(
        $BridgeKey,
        $ResourceType,
        $ResourceID
    );

    if (empty($State['ok'])) {
        throw new RuntimeException(
            'Gruppenstatus konnte nicht gelesen werden: '
            . ($State['error'] ?? 'Unbekannter Fehler')
        );
    }

    // 4. Inventory laden und Gruppennamen ermitteln
    $Inventory = HW20_HueInventoryLoad();

    $Bridge = $Inventory['bridges'][$BridgeKey] ?? null;

    if (!is_array($Bridge)) {
        throw new RuntimeException(
            'Hue-Bridge nicht im Inventory gefunden: ' . $BridgeKey
        );
    }

    $Groups = $Bridge[$ResourceType . 's'] ?? [];
    $GroupName = '';

    foreach ($Groups as $Group) {
        if (($Group['id'] ?? '') === $ResourceID) {
            $GroupName = trim(
                (string)($Group['name'] ?? '')
            );
            break;
        }
    }

    if ($GroupName === '') {
        throw new RuntimeException(
            'Gruppenname konnte im Inventory nicht ermittelt werden.'
        );
    }

    // 5. Referenzlampe ausschließlich für Zonen bestimmen
    $Reference = null;
    $ReferenceDeviceObjectID = null;

    if ($ResourceType === 'zone') {
        $Reference = HW20_HueGetGroupReferenceLight(
            $Inventory,
            $BridgeKey,
            $ResourceType,
            $ResourceID
        );

        // Symcon-Geräteobjekt der Referenzlampe suchen
        $ParentID = IPS_GetParent($DeviceObjectID);

        foreach (IPS_GetChildrenIDs($ParentID) as $ChildID) {
            if (
                IPS_GetObject($ChildID)['ObjectType']
                !== OBJECTTYPE_CATEGORY
            ) {
                continue;
            }

            $DeviceHueDataID = @IPS_GetObjectIDByIdent(
                'HueData',
                $ChildID
            );

            if ($DeviceHueDataID === false) {
                continue;
            }

            $DeviceData = json_decode(
                GetValueString($DeviceHueDataID),
                true
            );

            if (!is_array($DeviceData)) {
                continue;
            }

            if (
                strtoupper((string)($DeviceData['bridge'] ?? ''))
                    !== $BridgeKey
                || (string)($DeviceData['light_rid'] ?? '')
                    !== $Reference['light_rid']
                || empty($DeviceData['device_id'])
            ) {
                continue;
            }

            $ReferenceDeviceObjectID = $ChildID;
            break;
        }
    }

    // 6. Symcon-Objektname aktualisieren
    IPS_SetName(
        $DeviceObjectID,
        $GroupName
    );

    // 7. Stammdaten aktualisieren
    $Timestamp = time();

    $HueData['name'] = $GroupName;
    $HueData['symcon_id'] = $DeviceObjectID;
    $HueData['bridge'] = $BridgeKey;
    $HueData['resource_type'] = $ResourceType;
    $HueData['resource_id'] = $ResourceID;
    $HueData['grouped_light_id'] = $State['grouped_light_id'];

    // Referenzdaten ausschließlich bei Zonen führen
    if ($ResourceType === 'zone') {
        $HueData['reference'] = [
            'light_rid' => $Reference['light_rid'],
            'device_object_id' => $ReferenceDeviceObjectID,
            'name' => $Reference['name']
        ];
    } else {
        unset($HueData['reference']);
    }

    // 8. Gruppenstatus aktualisieren
    if (!isset($HueData['state']) || !is_array($HueData['state'])) {
        $HueData['state'] = [];
    }

    $HueData['state']['on'] = $State['on'];
    $HueData['state']['brightness'] = $State['brightness'];

    // XY und Mirek ausdrücklich unverändert lassen

    // 9. Aktualisierungsinformationen
    $HueData['last_update'] = [
        'unix' => $Timestamp,
        'datetime' => date('d.m.Y H:i:s', $Timestamp)
    ];

    $HueData['last_source'] = 'Hue API';

    // 10. HueData speichern
    $JSON = json_encode(
        $HueData,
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

    // 11. Native Ein/Aus-Variable aktualisieren
    $ID = @IPS_GetObjectIDByIdent(
        HW20_HUE_IDENT_ON,
        $DeviceObjectID
    );

    if ($ID !== false && $State['on'] !== null) {
        SetValueBoolean(
            $ID,
            (bool)$State['on']
        );
    }

    // 12. Native Helligkeitsvariable aktualisieren
    $ID = @IPS_GetObjectIDByIdent(
        HW20_HUE_IDENT_BRIGHTNESS,
        $DeviceObjectID
    );

    if ($ID !== false && $State['brightness'] !== null) {
        SetValueFloat(
            $ID,
            (float)$State['brightness']
        );
    }

    // 13. Letzte Aktualisierung
    $ID = @IPS_GetObjectIDByIdent(
        HW20_HUE_IDENT_LAST_UPDATE,
        $DeviceObjectID
    );

    if ($ID !== false) {
        SetValueInteger($ID, $Timestamp);
    }

    // 14. Datenquelle
    $ID = @IPS_GetObjectIDByIdent(
        HW20_HUE_IDENT_LAST_SOURCE,
        $DeviceObjectID
    );

    if ($ID !== false) {
        SetValueString($ID, 'Hue API');
    }

    return true;
}


