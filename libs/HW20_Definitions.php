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

// Ident der bestehenden zentralen Framework-Kategorie.
if (!defined('HW20_FRAMEWORK_CATEGORY_IDENT')) {
    define('HW20_FRAMEWORK_CATEGORY_IDENT', 'HW20_FRAMEWORK');
}

// Zentrale Ablage für globale HW20-Framework-Scripts.
if (!defined('HW20_FRAMEWORK_SCRIPTS_CATEGORY_ID')) {
    define('HW20_FRAMEWORK_SCRIPTS_CATEGORY_ID', 15084);
}
if (!defined('HW20_FRAMEWORK_SCRIPTS_CATEGORY_IDENT')) {
    define('HW20_FRAMEWORK_SCRIPTS_CATEGORY_IDENT', 'HW20_FrameWorkScripts');
}

// Zentrale Hue-Objektkategorien.
if (!defined('HW20_HUE_DATA_IDENT')) {
    define('HW20_HUE_DATA_IDENT', 'HW20_HueData');
}
if (!defined('HW20_HUE_DEVICES_IDENT')) {
    define('HW20_HUE_DEVICES_IDENT', 'HW20_HueDevices');
}

// Ident der HueData-JSON-Variable innerhalb eines provisionierten Hue-Objekts.
if (!defined('HW20_HUE_OBJECT_DATA_IDENT')) {
    define('HW20_HUE_OBJECT_DATA_IDENT', 'HueData');
}

// Ident-Präfix der Hue-Bridge-Unterkategorien (Legacy-Objektstruktur).
if (!defined('HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX')) {
    define('HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX', 'HW20_HueBridge_');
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
    'HW20_HUE_IDENT_COLOR_RGB'   => 'Hue_Color_RGB',
    'HW20_HUE_IDENT_MIREK'       => 'Hue_Mirek',
    'HW20_HUE_IDENT_MIREK_VALID' => 'Hue_MirekValid',
    'HW20_HUE_IDENT_LAST_UPDATE' => 'Hue_LastUpdate',
    'HW20_HUE_IDENT_LAST_SOURCE' => 'Hue_LastSource',
    'HW20_HUE_IDENT_CONNECTIVITY' => 'Hue_Connectivity',
    'HW20_HUE_IDENT_LAST_SEEN'   => 'Hue_LastSeen'
];
foreach ($HW20HueIdents as $HW20HueIdent => $HW20HueValue) {
    if (!defined($HW20HueIdent)) {
        define($HW20HueIdent, $HW20HueValue);
    }
}
unset($HW20HueIdents, $HW20HueIdent, $HW20HueValue);


// ==================================================
// HUE BRIDGE CONFIGURATION INITIALIZATION
// ==================================================

// Baut die nicht-vertrauliche Bridge-Konfigurationsstruktur auf,
// sobald HW20_Secrets die benötigten Verbindungs-Konstanten geladen hat.
// Die Zugangsdaten selbst verbleiben ausschließlich in HW20_Secrets.
if (!function_exists('HW20_InitializeHueBridgeDefinitions')) {
    function HW20_InitializeHueBridgeDefinitions(): bool
    {
        if (defined('HW20_HUE_BRIDGES')) {
            return is_array(HW20_HUE_BRIDGES) && count(HW20_HUE_BRIDGES) > 0;
        }

        $RequiredConstants = [
            'HW20_HUE_SPA_BRIDGE_IP',
            'HW20_HUE_SPA_API_USER',
            'HW20_HUE_PH_BRIDGE_IP',
            'HW20_HUE_PH_API_USER'
        ];

        foreach ($RequiredConstants as $Constant) {
            if (!defined($Constant)) {
                return false;
            }
        }

        define('HW20_HUE_BRIDGES', [
            'SPA' => [
                'name'     => 'Hue-SPA-002-66',
                'ip'       => HW20_HUE_SPA_BRIDGE_IP,
                'api_user' => HW20_HUE_SPA_API_USER
            ],
            'PENTHAUS' => [
                'name'     => 'Hue-Penthaus-40',
                'ip'       => HW20_HUE_PH_BRIDGE_IP,
                'api_user' => HW20_HUE_PH_API_USER
            ]
        ]);

        return true;
    }
}

// ==================================================
// HUE VARIABLE SELECTION / VARIABLE DEFINITIONS
// ==================================================

// Die Bitpositionen entsprechen der bisherigen HW20-Hue-Variablenauswahl.
// Die früheren Bits 13 (Hue_Info) und 14 (Hue_SceneRefs) bleiben reserviert,
// werden aber nicht mehr als Variablen angeboten: In der aktuellen Architektur
// gibt es dafür keine Verwendung in den Hue-Modulklassen.
$HW20HueVariableBits = [
    'HW20_HUE_VAR_JSON'        => 1 << 0,
    'HW20_HUE_VAR_BRIDGE'      => 1 << 1,
    'HW20_HUE_VAR_DEVICE_ID'   => 1 << 2,
    'HW20_HUE_VAR_LIGHT_RID'   => 1 << 3,
    'HW20_HUE_VAR_GROUP_REFS'  => 1 << 4,
    'HW20_HUE_VAR_ON'          => 1 << 5,
    'HW20_HUE_VAR_BRIGHTNESS'  => 1 << 6,
    'HW20_HUE_VAR_COLOR_X'     => 1 << 7,
    'HW20_HUE_VAR_COLOR_Y'     => 1 << 8,
    'HW20_HUE_VAR_COLOR_RGB'   => 1 << 18,
    'HW20_HUE_VAR_MIREK'       => 1 << 9,
    'HW20_HUE_VAR_MIREK_VALID' => 1 << 10,
    'HW20_HUE_VAR_LAST_UPDATE' => 1 << 11,
    'HW20_HUE_VAR_LAST_SOURCE' => 1 << 12,
    'HW20_HUE_VAR_LAST_SEEN'   => 1 << 16,
    'HW20_HUE_VAR_CONNECTIVITY' => 1 << 17
];
foreach ($HW20HueVariableBits as $HW20HueVariableBit => $HW20HueVariableValue) {
    if (!defined($HW20HueVariableBit)) {
        define($HW20HueVariableBit, $HW20HueVariableValue);
    }
}
unset($HW20HueVariableBits, $HW20HueVariableBit, $HW20HueVariableValue);

// Standardauswahl: HueData, Ein/Aus, XY-Farbe und Geräteverfügbarkeit.
if (!defined('HW20_HUE_VAR_DEFAULT')) {
    define(
        'HW20_HUE_VAR_DEFAULT',
        HW20_HUE_VAR_JSON |
        HW20_HUE_VAR_ON |
        HW20_HUE_VAR_COLOR_X |
        HW20_HUE_VAR_COLOR_Y |
        HW20_HUE_VAR_CONNECTIVITY |
        HW20_HUE_VAR_LAST_SEEN
    );
}

// Vollständige historische Bitmaske einschließlich der reservierten Bits 13/14.
if (!defined('HW20_HUE_VAR_ALL')) {
    define('HW20_HUE_VAR_ALL', 0x7FFFF);
}

// Zentrale Definition der aktuell unterstützten nativen Hue-Variablen.
// Der Typ ist bewusst als semantischer String angegeben; die Übersetzung in
// VARIABLETYPE_* erfolgt später zentral bei der Symcon-Objekterstellung.
if (!defined('HW20_HUE_VARIABLE_DEFINITIONS')) {
    define('HW20_HUE_VARIABLE_DEFINITIONS', [
        HW20_HUE_VAR_JSON => [
            'ident' => HW20_HUE_OBJECT_DATA_IDENT,
            'name' => 'HueData',
            'type' => 'string',
            'profile' => '~String',
            'default' => '{}'
        ],
        HW20_HUE_VAR_BRIDGE => [
            'ident' => HW20_HUE_IDENT_BRIDGE,
            'name' => 'Hue Bridge',
            'type' => 'string',
            'profile' => '',
            'default' => ''
        ],
        HW20_HUE_VAR_DEVICE_ID => [
            'ident' => HW20_HUE_IDENT_DEVICE_ID,
            'name' => 'Hue Device ID',
            'type' => 'string',
            'profile' => '',
            'default' => ''
        ],
        HW20_HUE_VAR_LIGHT_RID => [
            'ident' => HW20_HUE_IDENT_LIGHT_RID,
            'name' => 'Hue Light RID',
            'type' => 'string',
            'profile' => '',
            'default' => ''
        ],
        HW20_HUE_VAR_GROUP_REFS => [
            'ident' => HW20_HUE_IDENT_GROUP_REFS,
            'name' => 'Hue Group References',
            'type' => 'string',
            'profile' => '~String',
            'default' => '{"rooms":[],"zones":[]}'
        ],
        HW20_HUE_VAR_ON => [
            'ident' => HW20_HUE_IDENT_ON,
            'name' => 'Ein/Aus',
            'type' => 'boolean',
            'profile' => '',
            'default' => false
        ],
        HW20_HUE_VAR_BRIGHTNESS => [
            'ident' => HW20_HUE_IDENT_BRIGHTNESS,
            'name' => 'Helligkeit',
            'type' => 'float',
            'profile' => '',
            'default' => 0.0
        ],
        HW20_HUE_VAR_COLOR_X => [
            'ident' => HW20_HUE_IDENT_COLOR_X,
            'name' => 'Farbwert X',
            'type' => 'float',
            'profile' => '',
            'default' => 0.0
        ],
        HW20_HUE_VAR_COLOR_Y => [
            'ident' => HW20_HUE_IDENT_COLOR_Y,
            'name' => 'Farbwert Y',
            'type' => 'float',
            'profile' => '',
            'default' => 0.0
        ],
        HW20_HUE_VAR_COLOR_RGB => [
            'ident' => HW20_HUE_IDENT_COLOR_RGB,
            'name' => 'Farbe RGB',
            'type' => 'integer',
            'profile' => '',
            'default' => 0
        ],
        HW20_HUE_VAR_MIREK => [
            'ident' => HW20_HUE_IDENT_MIREK,
            'name' => 'Farbtemperatur Mirek',
            'type' => 'integer',
            'profile' => '',
            'default' => 0
        ],
        HW20_HUE_VAR_MIREK_VALID => [
            'ident' => HW20_HUE_IDENT_MIREK_VALID,
            'name' => 'Farbtemperatur gültig',
            'type' => 'boolean',
            'profile' => '',
            'default' => false
        ],
        HW20_HUE_VAR_LAST_UPDATE => [
            'ident' => HW20_HUE_IDENT_LAST_UPDATE,
            'name' => 'Letzte Aktualisierung',
            'type' => 'integer',
            'profile' => '~UnixTimestamp',
            'default' => 0
        ],
        HW20_HUE_VAR_LAST_SOURCE => [
            'ident' => HW20_HUE_IDENT_LAST_SOURCE,
            'name' => 'Letzte Datenquelle',
            'type' => 'string',
            'profile' => '',
            'default' => ''
        ],
        HW20_HUE_VAR_CONNECTIVITY => [
            'ident' => HW20_HUE_IDENT_CONNECTIVITY,
            'name' => 'Verbindungsstatus',
            'type' => 'integer',
            'profile' => '',
            'default' => 0
        ],
        HW20_HUE_VAR_LAST_SEEN => [
            'ident' => HW20_HUE_IDENT_LAST_SEEN,
            'name' => 'Zuletzt gesehen',
            'type' => 'integer',
            'profile' => '~UnixTimestamp',
            'default' => 0
        ]
    ]);
}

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
        'power_supplies' => [],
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
        'power_supplies' => [],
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
