<?php
/**
 * ============================================================================
 * HW20_Definitions.php
 *
 * Gemeinsame Definitionen des HW20-Frameworks.
 *
 * Die Datei wird schrittweise um Definitionen ergänzt, sobald diese aus dem
 * bisherigen Symcon-Definitionsskript oder aus Modulen in den gemeinsamen
 * Bereich migriert werden. Der aktuelle Inhalt umfasst zunächst die vom
 * HW20_GroupManager benötigten Definitionen.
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
        HW20_MEMBER_TYPE_KNX_SWITCH => 2 // Symcon-Variable (ObjectType 2)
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

// ==================================================
// HUE FRAMEWORK / OBJECT DEFINITIONS
// ==================================================

// Zentrale Symcon-Kategorie des HW20-Frameworks.
if (!defined('HW20_FRAMEWORK_CATEGORY_ID')) {
    define('HW20_FRAMEWORK_CATEGORY_ID', 30961);
}

// Zentrale Hue-Objektkategorien.
if (!defined('HW20_HUE_DATA_IDENT')) {
    define('HW20_HUE_DATA_IDENT', 'HW20_HueData');
}
if (!defined('HW20_HUE_DEVICES_IDENT')) {
    define('HW20_HUE_DEVICES_IDENT', 'HW20_HueDevices');
}

// Hue-Identifikatoren der nativen Symcon-Variablen.
$HW20HueIdents = [
    'HW20_HUE_IDENT_BRIDGE'      => 'HueBridge',
    'HW20_HUE_IDENT_DEVICE_ID'   => 'HueDeviceID',
    'HW20_HUE_IDENT_LIGHT_RID'   => 'HueLightRID',
    'HW20_HUE_IDENT_GROUP_REFS'  => 'HueGroupRefs',
    'HW20_HUE_IDENT_ON'           => 'Hue_On',
    'HW20_HUE_IDENT_BRIGHTNESS'  => 'Hue_Brightness',
    'HW20_HUE_IDENT_COLOR_X'     => 'Hue_Color_X',
    'HW20_HUE_IDENT_COLOR_Y'     => 'Hue_Color_Y',
    'HW20_HUE_IDENT_MIREK'       => 'Hue_Mirek',
    'HW20_HUE_IDENT_MIREK_VALID' => 'Hue_MirekValid',
    'HW20_HUE_IDENT_LAST_UPDATE' => 'Hue_LastUpdate',
    'HW20_HUE_IDENT_LAST_SOURCE' => 'Hue_LastSource',
    'HW20_HUE_IDENT_PRESENT'     => 'Hue_Present',
    'HW20_HUE_IDENT_LAST_SEEN'   => 'Hue_LastSeen'
];
foreach ($HW20HueIdents as $HW20HueIdent => $HW20HueValue) {
    if (!defined($HW20HueIdent)) {
        define($HW20HueIdent, $HW20HueValue);
    }
}
unset($HW20HueIdents, $HW20HueIdent, $HW20HueValue);

// Standardstruktur der Hue-Geräte-HueData.
// Laufende Gerätezustände gehören ausschließlich in native Symcon-Variablen.
if (!defined('HW20_HUE_DEVICE_DATA_DEFAULT')) {
    define('HW20_HUE_DEVICE_DATA_DEFAULT', [
        'name' => '',
        'symcon_id' => null,
        'bridge' => '',
        'device_id' => '',
        'light_rid' => null,
        'legacy_id' => null,
        'legacy_id_v1' => null,
        'groups' => [
            'rooms' => [],
            'zones' => []
        ],
        'power_supply' => [
            'symcon_id' => null,
            'switch_allowed' => 0
        ],
        'presence' => [
            'present' => null,
            'last_seen' => 0,
            'status' => 'unknown',
            'connectivity' => null
        ],
        'last_update' => [
            'unix' => 0,
            'datetime' => ''
        ],
        'last_source' => ''
    ]);
}

// Standardstruktur der Hue-Raum- und Zonen-HueData.
// InhibitLimits und reference sind optionale Zonen-Stammdaten.
if (!defined('HW20_HUE_GROUP_DATA_DEFAULT')) {
    define('HW20_HUE_GROUP_DATA_DEFAULT', [
        'symcon_id' => null,
        'name' => '',
        'bridge' => '',
        'resource_type' => '',
        'resource_id' => '',
        'grouped_light_id' => '',
        'last_update' => [
            'unix' => 0,
            'datetime' => ''
        ],
        'last_source' => '',
        'InhibitLimits' => null,
        'reference' => [
            'light_rid' => null,
            'device_object_id' => null,
            'name' => null
        ]
    ]);
}

// ==================================================
// HW20 TEACH / SCENE DEFINITIONS
// ==================================================

// Maximale Anzahl an Szenen-Slots pro Szenendatei.
if (!defined('HW20_MAX_SCENE_SLOTS')) {
    define('HW20_MAX_SCENE_SLOTS', 20);
}
