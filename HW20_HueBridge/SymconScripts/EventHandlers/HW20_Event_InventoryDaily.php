<?php

/**
 * ============================================================================
 * HW20 EVENT HANDLER – DAILY HUE INVENTORY TRIGGER
 * ============================================================================
 *
 * Version: 1.0
 *
 * Zweck:
 *   Löst die Aktionsvariable für die HueInventory-Aktualisierung aus.
 *
 * Verwendung:
 *   Dieses Skript wird einem zyklischen IP-Symcon-Ereignis zugeordnet,
 *   das täglich um 03:00 Uhr ausgeführt wird.
 *
 *   Die eigentliche Aktualisierung und die Bridge-Auswahl liegen im
 *   Aktionsskript HW20_Event_InventoryUpdate.php.
 *
 * ============================================================================
 */


/* ============================================================================
 * 01 – KONFIGURATION
 * ============================================================================
 *
 * InventoryUpdateVariableID:
 *   Objekt-ID der Integer-Trigger-Variable, der das Aktionsskript
 *   HW20_Event_InventoryUpdate.php zugeordnet ist.
 *
 * Die ID nach dem Anlegen der Variable in IP-Symcon hier eintragen.
 */

$InventoryUpdateVariableID = 0;


/* ============================================================================
 * 02 – VARIABLE PRÜFEN UND AKTION AUSLÖSEN
 * ============================================================================
 */

if ($InventoryUpdateVariableID <= 0) {
    throw new RuntimeException(
        'Bitte zuerst die InventoryUpdateVariableID im Konfigurationsblock eintragen.'
    );
}

$Object = IPS_GetObject($InventoryUpdateVariableID);

if (($Object['ObjectType'] ?? -1) !== 2) {
    throw new RuntimeException(
        'Die InventoryUpdateVariableID verweist nicht auf eine Variable.'
    );
}

$Variable = IPS_GetVariable($InventoryUpdateVariableID);

if (($Variable['VariableType'] ?? -1) !== 1) {
    throw new RuntimeException(
        'Die Inventory-Trigger-Variable muss vom Typ Integer sein.'
    );
}

if (!RequestAction($InventoryUpdateVariableID, 1)) {
    throw new RuntimeException(
        'Die Inventory-Aktion konnte nicht erfolgreich ausgelöst werden.'
    );
}

echo "HueInventory-Aktualisierung wurde über die Aktionsvariable ausgelöst.\n";
