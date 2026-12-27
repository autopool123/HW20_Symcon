<?php

/**
 * ============================================================================
 * HW20 ACTION – INVENTORY UPDATE TRIGGER
 * ============================================================================
 *
 * Version: 1.0
 *
 * Zweck:
 *   Minimales Aktionsskript für die Integer-Trigger-Variable.
 *   Es übernimmt den angeforderten Wert, startet bei Wert 1 das normale
 *   Inventory-Workflow-Skript synchron und setzt den Trigger danach zurück.
 *
 * WICHTIG:
 *   Dieses Skript wird ausschließlich als Custom Action einer Integer-
 *   Variable verwendet. Die eigentliche Inventory-Logik liegt getrennt in
 *   HW20_Event_InventoryUpdate.php und läuft dort als normales Skript.
 *
 * ============================================================================
 */


/* ============================================================================
 * 01 – KONFIGURATION
 * ============================================================================
 *
 * InventoryUpdateScriptID:
 *   Objekt-ID des normalen Skriptobjekts HW20_Event_InventoryUpdate.
 *   Die ID nach dem Anlegen des Skripts in IP-Symcon eintragen.
 */

$InventoryUpdateScriptID = 0;


/* ============================================================================
 * 02 – AKTIONSKONTEXT PRÜFEN
 * ============================================================================
 */

$TriggerVariableID = (int)($_IPS['VARIABLE'] ?? 0);
$TriggerValue      = (int)($_IPS['VALUE'] ?? 0);

if ($TriggerVariableID <= 0) {
    throw new RuntimeException(
        'Das Skript muss als Aktionsskript einer Integer-Variable aufgerufen werden.'
    );
}

$Variable = IPS_GetVariable($TriggerVariableID);

if (($Variable['VariableType'] ?? -1) !== 1) {
    throw new RuntimeException(
        'Die Trigger-Variable muss vom Typ Integer sein.'
    );
}

// Der angeforderte Wert wird zunächst von der Aktion übernommen.
SetValue($TriggerVariableID, $TriggerValue);

if ($TriggerValue !== 1) {
    return;
}


/* ============================================================================
 * 03 – NORMALES INVENTORY-SKRIPT SYNCHRON STARTEN
 * ============================================================================
 */

try {
    if ($InventoryUpdateScriptID <= 0) {
        throw new RuntimeException(
            'Bitte zuerst die InventoryUpdateScriptID im Konfigurationsblock eintragen.'
        );
    }

    $ScriptObject = IPS_GetObject($InventoryUpdateScriptID);

    if (($ScriptObject['ObjectType'] ?? -1) !== 3) {
        throw new RuntimeException(
            'Die InventoryUpdateScriptID verweist nicht auf ein Skriptobjekt.'
        );
    }

    // Wait ist hier bewusst gewählt: Der Trigger bleibt während des gesamten
    // Workflows aktiv und wird erst nach dessen Ende zurückgesetzt.
    $Result = IPS_RunScriptWait($InventoryUpdateScriptID);

    if (is_string($Result) && $Result !== '') {
        echo $Result;
    }

} finally {
    // Auch bei einem Fehler wird die Impulsvariable wieder auf 0 gesetzt.
    SetValue($TriggerVariableID, 0);
}
