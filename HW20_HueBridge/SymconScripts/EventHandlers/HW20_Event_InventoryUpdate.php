<?php

/**
 * ============================================================================
 * HW20 EVENT HANDLER – HUE INVENTORY UPDATE
 * ============================================================================
 *
 * Version: 1.0
 *
 * Zweck:
 *   Aktualisiert das zentrale HueInventory über die API einer
 *   HW20_HueBridge-Instanz. Das Skript wird als Aktionsskript einer
 *   Integer-Variable verwendet und kann manuell oder durch ein Ereignis
 *   ausgelöst werden.
 *
 * Auslöser:
 *   RequestAction(<TriggerVariableID>, 1)
 *
 * Die Trigger-Variable wird nach Annahme des Auftrags wieder auf 0 gesetzt.
 *
 * ============================================================================
 */


/* ============================================================================
 * 01 – KONFIGURATION
 * ============================================================================
 *
 * BridgeInstanceID:
 *   Eine vorhandene HW20_HueBridge-Instanz als API-Zugang.
 *   Die Instanz-ID bestimmt NICHT automatisch den Umfang des Updates.
 *
 * BridgeKey:
 *   null oder '' = alle konfigurierten Hue-Bridges aktualisieren.
 *   Ein konkreter Schlüssel (z. B. 'PENTHAUS') aktualisiert nur diese Bridge.
 *
 * Standardmäßig werden alle Bridges aktualisiert.
 */

$BridgeInstanceID = 51040;
$BridgeKey        = null;


/* ============================================================================
 * 02 – AUSLÖSER PRÜFEN
 * ============================================================================
 */

$TriggerVariableID = (int)($_IPS['VARIABLE'] ?? 0);
$TriggerValue      = (int)($_IPS['VALUE'] ?? 0);

if ($TriggerVariableID <= 0) {
    throw new RuntimeException(
        'Das Skript muss als Aktionsskript einer Integer-Variable aufgerufen werden.'
    );
}

if ($TriggerValue !== 1) {
    SetValue($TriggerVariableID, 0);
    return;
}

// Trigger sofort zurücksetzen, damit die Variable wieder auslösbar ist.
SetValue($TriggerVariableID, 0);


/* ============================================================================
 * 03 – KONFIGURATION VALIDIEREN
 * ============================================================================
 */

$BridgeKey = $BridgeKey === null
    ? null
    : strtoupper(trim($BridgeKey));

if ($BridgeKey === '') {
    $BridgeKey = null;
}

$BridgeObject = IPS_GetObject($BridgeInstanceID);

if (($BridgeObject['ObjectType'] ?? -1) !== 1) {
    throw new RuntimeException(
        'Die konfigurierte BridgeInstanceID ist keine gültige Instanz.'
    );
}


/* ============================================================================
 * 04 – PARALLELAUFRUFE DIESES WORKFLOWS VERHINDERN
 * ============================================================================
 *
 * Die Sperre verhindert, dass zwei Ausführungen dieses Inventory-Workflows
 * gleichzeitig dieselbe APIResponse-Variable verwenden.
 *
 * Andere, unabhängig gestartete API-Aufrufe außerhalb dieses Workflows
 * werden dadurch nicht gesperrt.
 */

$SemaphoreIdent = 'HW20_HueInventoryUpdate_' . $BridgeInstanceID;

if (!IPS_SemaphoreEnter($SemaphoreIdent, 1)) {
    echo "HueInventory-Aktualisierung läuft bereits. Neuer Aufruf verworfen.\n";
    return;
}


/* ============================================================================
 * 05 – API-REQUEST AUSFÜHREN
 * ============================================================================
 */

try {
    $APIResponseID = IPS_GetObjectIDByIdent(
        'APIResponse',
        $BridgeInstanceID
    );

    $Request = [
        'update_inventory' => true
    ];

    // Nur bei expliziter Auswahl wird ein BridgeKey mitgesendet.
    // Ohne diesen Parameter verarbeitet das Modul alle konfigurierten Bridges.
    if ($BridgeKey !== null) {
        $Request['bridge'] = $BridgeKey;
    }

    $RequestJSON = json_encode(
        $Request,
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    echo "====================================================\n";
    echo "HW20 HUE INVENTORY UPDATE\n";
    echo "====================================================\n";
    echo "API-Instanz: {$BridgeInstanceID}\n";
    echo "Umfang: " . ($BridgeKey ?? 'ALLE KONFIGURIERTEN BRIDGES') . "\n\n";

    $RequestAccepted = IPS_RequestAction(
        $BridgeInstanceID,
        'APIRequest',
        $RequestJSON
    );

    if (!$RequestAccepted) {
        throw new RuntimeException(
            'Die HW20_HueBridge-Instanz hat den APIRequest nicht angenommen.'
        );
    }

    $ResponseJSON = GetValueString($APIResponseID);

    if (trim($ResponseJSON) === '') {
        throw new RuntimeException('Die APIResponse ist leer.');
    }

    $Response = json_decode(
        $ResponseJSON,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($Response)) {
        throw new RuntimeException('Die APIResponse enthält kein gültiges Ergebnis-Array.');
    }

    echo "Ergebnis:\n";
    echo json_encode(
        $Response,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    echo "\n\n";

    echo "OK: " . (!empty($Response['ok']) ? 'JA' : 'NEIN') . "\n";
    echo "Gespeichert: " . (!empty($Response['saved']) ? 'JA' : 'NEIN') . "\n";

    if (array_key_exists('provisioning_ok', $Response)) {
        echo "Provisionierung: "
            . (!empty($Response['provisioning_ok']) ? 'JA' : 'NEIN')
            . "\n";
    }

    if (empty($Response['ok'])) {
        echo "\nACHTUNG: Das Modul meldet einen nicht erfolgreichen Inventory-Lauf.\n";
    }

    echo "\nHueInventory-Aktualisierung beendet.\n";

} catch (Throwable $Exception) {
    echo "FEHLER bei der HueInventory-Aktualisierung: "
        . $Exception->getMessage()
        . "\n";

    throw $Exception;

} finally {
    IPS_SemaphoreLeave($SemaphoreIdent);
}
