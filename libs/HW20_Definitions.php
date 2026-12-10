<?php
/**
 * ============================================================================
 * HW20_Definitions.php
 *
 * Gemeinsame Definitionen für die HW20-Gruppenverwaltung.
 *
 * Diese Datei enthält zunächst ausschließlich die Definitionen, die der
 * HW20_GroupManager benötigt. Weitere Definitionen werden bei ihrer Migration
 * aus dem bisherigen Symcon-Definitionsskript schrittweise ergänzt.
 *
 * ============================================================================
 */

declare(strict_types=1);

// ==================================================
// HW20 GROUP MEMBER TYPES
// ==================================================

// Symcon ObjectTypes
if (!defined('HW20_SYMCON_OBJECTTYPE_CATEGORY')) {
    define('HW20_SYMCON_OBJECTTYPE_CATEGORY', 0);
}

if (!defined('HW20_SYMCON_OBJECTTYPE_INSTANCE')) {
    define('HW20_SYMCON_OBJECTTYPE_INSTANCE', 1);
}

// HW20 Member-Typen
if (!defined('HW20_MEMBER_TYPE_HUE_LIGHT')) {
    define('HW20_MEMBER_TYPE_HUE_LIGHT', 'HUE_LIGHT');
}

if (!defined('HW20_MEMBER_TYPE_HUE_SENSOR')) {
    define('HW20_MEMBER_TYPE_HUE_SENSOR', 'HUE_SENSOR');
}

if (!defined('HW20_MEMBER_TYPE_KNX_SWITCH')) {
    define('HW20_MEMBER_TYPE_KNX_SWITCH', 'KNX_SWITCH');
}

// Zuordnung HW20 Member-Typ -> Symcon ObjectType
if (!defined('HW20_MEMBER_SYMCON_OBJECT_TYPES')) {
    define('HW20_MEMBER_SYMCON_OBJECT_TYPES', [
        HW20_MEMBER_TYPE_HUE_LIGHT  => HW20_SYMCON_OBJECTTYPE_CATEGORY,
        HW20_MEMBER_TYPE_HUE_SENSOR => HW20_SYMCON_OBJECTTYPE_CATEGORY,
        HW20_MEMBER_TYPE_KNX_SWITCH => HW20_SYMCON_OBJECTTYPE_INSTANCE
    ]);
}

// Gültige Member-Typen
if (!defined('HW20_MEMBER_TYPES_VALID')) {
    define('HW20_MEMBER_TYPES_VALID', [
        HW20_MEMBER_TYPE_HUE_LIGHT,
        HW20_MEMBER_TYPE_HUE_SENSOR,
        HW20_MEMBER_TYPE_KNX_SWITCH
    ]);
}

// ==================================================
// HW20 GROUP DATA – SYSTEMÜBERGREIFENDE FUNKTIONSGRUPPEN
// ==================================================

if (!defined('HW20_GROUP_DATA_DEFAULT')) {
    define('HW20_GROUP_DATA_DEFAULT', [
        'group_name' => '',
        'members'    => []
    ]);
}
