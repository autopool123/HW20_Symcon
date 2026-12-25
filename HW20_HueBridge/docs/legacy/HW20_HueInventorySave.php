<?php
//Hinweis: Dieses Script zur Inventarversorgung wurde inzwischen durch den neuen HW20_Workflow_Inventory bzw. die neue HW20-Inventararchitektur abgelöst wird.
//==============================================================
// HW20 Hue Inventory Save
// Geräte, Räume und Zonen aller Bridges speichern
// wird zyklisch einmal am Tag aufgerufen um die HueBridge Inhalte
// in der Variablen hue_bridges_contents (JSON) zu aktualisieren
//==============================================================


// Datei = legacy/HW20_HueInventorySave.php
// Symcon: 38125, HW20_HueInventorySave

$HW20GlobalID = 32396;
$HW20FrameWorkScriptsID = 15084;

//--------------------------------------------------------------
// Definitions laden
//--------------------------------------------------------------

$DefinitionsID = IPS_GetObjectIDByIdent(
    "HW20_Definitions",
    $HW20GlobalID
);

include_once IPS_GetScriptFile($DefinitionsID);

//--------------------------------------------------------------
// Hue API laden
//--------------------------------------------------------------

$HueAPIID = IPS_GetObjectIDByIdent(
    "HW20_HueAPI",
    $HW20FrameWorkScriptsID
);

include_once IPS_GetScriptFile($HueAPIID);

//--------------------------------------------------------------
// Inventar-Variable Json-String
//--------------------------------------------------------------


//--------------------------------------------------------------
// Bridge-Konfiguration und Inventory vorbereiten
//--------------------------------------------------------------

$BridgeDefinitions = HW20_HUE_BRIDGES;

$ExpectedBridgeKeys = array_keys($BridgeDefinitions);

if (count($ExpectedBridgeKeys) === 0) {
    IPS_LogMessage(
        'HW20 Hue Save',
        'Abbruch: Keine Hue-Bridges konfiguriert.'
    );
    return;
}

$Inventory = [
    'version' => 1,
    'updated' => date('c'),
    'definitions' => [
        'bridge_mapping_constant' => 'HW20_HUE_BRIDGES',
        'bridges' => []
    ],
    'bridges' => []
];

//--------------------------------------------------------------
// Hilfsfunktion: Hue-Gruppen aufbereiten
//--------------------------------------------------------------

function HW20_HueInventoryFormatGroups(array $Resources): array
{
    $Result = [];

    foreach ($Resources as $Resource) {

        $Children = [];

        foreach (($Resource['children'] ?? []) as $Child) {
            $Children[] = [
                'rid' => $Child['rid'] ?? '',
                'rtype' => $Child['rtype'] ?? 'unknown'
            ];
        }

        $Result[] = [
            'id' => $Resource['id'] ?? '',
            'id_v1' => $Resource['id_v1'] ?? null,
            'name' => $Resource['metadata']['name'] ?? 'Unbenannt',
            'children' => $Children
        ];
    }

    return $Result;
}

//--------------------------------------------------------------
// Beide Bridges abfragen
//--------------------------------------------------------------

foreach ($ExpectedBridgeKeys as $BridgeKey) {

    $Config = HW20_HueResolveBridgeConfig($BridgeKey);

    if ($Config === null) {
        IPS_LogMessage(
            'HW20 Hue Save',
            $BridgeKey . ' | Bridge-Konfiguration fehlt'
        );
        continue;
    }

    //----------------------------------------------------------
    // Geräte lesen
    //----------------------------------------------------------

    $DeviceResult = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'device'
    );

    if (
        !($DeviceResult['ok'] ?? false) ||
        !is_array($DeviceResult['data'] ?? null)
    ) {
        IPS_LogMessage(
            'HW20 Hue Save',
            $BridgeKey . ' | Geräteabfrage fehlgeschlagen'
        );
        continue;
    }

    $Devices = $DeviceResult['data'];
    $SavedDevices = [];

    foreach ($Devices as $Device) {

        $Services = [];

        foreach (($Device['services'] ?? []) as $Service) {
            $Services[] = [
                'rid' => $Service['rid'] ?? '',
                'rtype' => $Service['rtype'] ?? 'unknown'
            ];
        }

        $SavedDevices[] = [
            'id' => $Device['id'] ?? '',
            'id_v1' => $Device['id_v1'] ?? null,
            'name' => $Device['metadata']['name'] ?? 'Unbenannt',
            'archetype' => $Device['metadata']['archetype'] ?? null,
            'manufacturer' =>
                $Device['product_data']['manufacturer_name'] ?? null,
            'product_name' =>
                $Device['product_data']['product_name'] ?? null,
            'model_id' =>
                $Device['product_data']['model_id'] ?? null,
            'product_archetype' =>
                $Device['product_data']['product_archetype'] ?? null,
            'software_version' =>
                $Device['product_data']['software_version'] ?? null,
            'services' => $Services
        ];
    }

    //----------------------------------------------------------
    // Räume lesen
    //----------------------------------------------------------

    $RoomResult = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'room'
    );

    if (
        !($RoomResult['ok'] ?? false) ||
        !is_array($RoomResult['data'] ?? null)
    ) {
        IPS_LogMessage(
            'HW20 Hue Save',
            $BridgeKey . ' | Raumabfrage fehlgeschlagen'
        );
        continue;
    }

    $Rooms = HW20_HueInventoryFormatGroups(
        $RoomResult['data']
    );

    //----------------------------------------------------------
    // Zonen lesen
    //----------------------------------------------------------

    $ZoneResult = HW20_HueRequest(
        $BridgeKey,
        'GET',
        'zone'
    );

    if (
        !($ZoneResult['ok'] ?? false) ||
        !is_array($ZoneResult['data'] ?? null)
    ) {
        IPS_LogMessage(
            'HW20 Hue Save',
            $BridgeKey . ' | Zonenabfrage fehlgeschlagen'
        );
        continue;
    }

    $Zones = HW20_HueInventoryFormatGroups(
        $ZoneResult['data']
    );

    //----------------------------------------------------------
    // Bridge-Daten übernehmen
    //----------------------------------------------------------

    $Inventory['bridges'][$BridgeKey] = [
        'name' => $Config['name'],
        'ip' => $Config['ip'],
        'devices' => $SavedDevices,
        'rooms' => $Rooms,
        'zones' => $Zones
    ];

    IPS_LogMessage(
        'HW20 Hue Save',
        $BridgeKey
        . ' | Geräte: ' . count($SavedDevices)
        . ' | Räume: ' . count($Rooms)
        . ' | Zonen: ' . count($Zones)
    );
}

//--------------------------------------------------------------
// Nur bei vollständigem Erfolg speichern
//--------------------------------------------------------------

if (
    count($Inventory['bridges']) !== count($ExpectedBridgeKeys)
    || array_diff(
        $ExpectedBridgeKeys,
        array_keys($Inventory['bridges'])
    ) !== []
) {

    IPS_LogMessage(
        'HW20 Hue Save',
        'Abbruch: Nicht alle Bridges und Ressourcen erfolgreich gelesen. '
        . 'Die vorhandene Inventory Variable bleibt unverändert.'
    );

    return;
}

//--------------------------------------------------------------
// JSON erzeugen
//--------------------------------------------------------------

$Json = json_encode(
    $Inventory,
    JSON_PRETTY_PRINT
    | JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
);

if ($Json === false) {

    IPS_LogMessage(
        'HW20 Hue Save',
        'Abbruch: JSON konnte nicht erzeugt werden.'
    );

    return;
}

//--------------------------------------------------------------
// JSON in IPS-Variable speichern
//--------------------------------------------------------------

$InventoryVariableID = HW20_HUE_INVENTORY_VARIABLE_ID;

if (
    !IPS_VariableExists($InventoryVariableID)
    || IPS_GetVariable($InventoryVariableID)['VariableType'] !== 3
) {
    IPS_LogMessage(
        'HW20 Hue Save',
        'Abbruch: Inventory-Variable fehlt oder ist keine Stringvariable.'
    );

    return;
}

$Written = SetValueString(
    $InventoryVariableID,
    $Json
);

if (!$Written) {

    IPS_LogMessage(
        'HW20 Hue Save',
        'Fehler beim Schreiben der Inventory-Variable.'
    );

    return;
}

//--------------------------------------------------------------
// Abschlussmeldung
//--------------------------------------------------------------

$Summary = 'Erfolgreich gespeichert: Inventory-Variable ID '
    . $InventoryVariableID;

foreach ($ExpectedBridgeKeys as $BridgeKey) {

    $BridgeData = $Inventory['bridges'][$BridgeKey];

    $Summary .= ' | ' . $BridgeKey
        . ' Geräte: ' . count($BridgeData['devices'])
        . ' | Räume: ' . count($BridgeData['rooms'])
        . ' | Zonen: ' . count($BridgeData['zones']);
}

IPS_LogMessage(
    'HW20 Hue Save',
    $Summary
);
