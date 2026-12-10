<?php
// Datei = legacy/HW20_Viu_Definitions.php
// Symcon = 15622, HW20_Visu_Definitions

/***********************************************************************
 *
 *  Projekt   : HW20 Framework
 *  Datei     : HW20_Definitions
 *  Version   : 1.2
 *
 *  Autor     : Willi Fröhlich
 *
 ***********************************************************************/


//==============================================================
// Framework
//==============================================================

define("HW20_VERSION", "1.2");

define("HW20_VISU_DUMMY", "Visu_Schnittstelle");

define('HW20_DOCUMENT_INTERFACE', 39417);

// Zentrale Symcon-Objekt-ID: globalObjects
if (!defined('HW20_GLOBAL_OBJECTS_ID')) {
    define('HW20_GLOBAL_OBJECTS_ID', 32396);
}

if (!defined('HW20_FRAMEWORK_CATEGORY_ID')) {
    define('HW20_FRAMEWORK_CATEGORY_ID', 30961);
}

// Zentrale Hue-Data-Kategorie
if (!defined('HW20_HUE_DATA_IDENT')) {
    define('HW20_HUE_DATA_IDENT', 'HW20_HueData');
}

// Zentrale Hue-Bridge-Kategorie
if (!defined('HW20_HUE_BRIDGE_PENTHAUS_IDENT')) {
    define(
        'HW20_HUE_BRIDGE_PENTHAUS_IDENT',
        'HW20_HueBridge_PENTHAUS'
    );
}

// Zentrale Hue-Objekt-Kategorie
if (!defined('HW20_HUE_DEVICES_IDENT')) {
    define(
        'HW20_HUE_DEVICES_IDENT',
        'HW20_HueDevices'
    );
}


//==============================================================
// Verzeichnisse und Variablen
//==============================================================

define('FILE_HUE_OBJ', '/var/lib/symcon/user/hue_devices.json');       // Dateispeicher für Hue-Objekte
define('FILE_SCENES', '/var/lib/symcon/user/scenen_SPA.json');         // Dateispeicher für SPA-Szenen
define('FILE_HUE_OBJ_LAST', '/var/lib/symcon/user/hue_devicesLast.json'); // Dateispeicher für SPA-Szenentest

// Hue Inventory
define('HW20_HUE_INVENTORY_VARIABLE_ID', 38491);



//============================================================
// Vertrauliche Konfiguration – HW20_Secrets
//============================================================

$SecretsID = IPS_GetObjectIDByIdent(
    'HW20_Secrets',
    HW20_GLOBAL_OBJECTS_ID
);

if ($SecretsID === false) {
    throw new RuntimeException(
        'HW20_Secrets nicht gefunden. Ident: secrets'
    );
}

// Absoluten Scriptpfad aufbauen
$SecretsFile = IPS_GetScriptFile($SecretsID);

$SecretsFilePath =
    rtrim(IPS_GetKernelDir(), '/\\') .
    DIRECTORY_SEPARATOR . 'scripts' .
    DIRECTORY_SEPARATOR . $SecretsFile;

// Datei prüfen
if (
    !is_string($SecretsFilePath) ||
    !is_file($SecretsFilePath)
) {
    throw new RuntimeException(
        'Datei von HW20_Secrets nicht gefunden. ' .
        'Pfad: ' . $SecretsFilePath
    );
}

// Secrets laden
include_once $SecretsFilePath;



//echo "HW20_Secrets erfolgreich geladen.";



 //==============================================================
 // Vorhandene Hue-Bridges
 //==============================================================

if (!defined('HW20_HUE_BRIDGES')) {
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
}






//==============================================================
// Script-IDs
//==============================================================

define("HW20_SCRIPT_DEFINITIONS",      15622);
define("HW20_SCRIPT_FUNCTIONS",        39993);
define("HW20_SCRIPT_AlexaEchoBot",     10374);
define("HW20_SCRIPT_AlexaSWITCH",      18448);
define("HW20_SCRIPT_AlexaSOMFY",       14777);


//==============================================================
// Idents der Visu-Schnittstelle
//==============================================================

define("HW20_IDENT_ACTION",       "Action");
define("HW20_IDENT_ACTIONSTATE",  "ActionState");
define("HW20_IDENT_STATE",        "State");
define("HW20_IDENT_INDICATOR",    "Indicator");
define("HW20_IDENT_INDICATORCONFIG",    "IndicatorConfig");

define("HW20_IDENT_LASTSOURCE",     "LastSource");
define("HW20_IDENT_LASTACTIONTIME", "LastActionTime");
define("HW20_IDENT_TRIGGER", "Trigger");





//==============================================================
// ActionState
//==============================================================

define("HW20_ACTION_OFF", 0);
define("HW20_ACTION_ON",  1);
define("HW20_ACTION_DARK",  2);
define("HW20_ACTION_BRIGHT",  3);
define("HW20_ACTION_ALARM",  11);

define("HW20_ACTION_STATE_VALID", [
    HW20_ACTION_OFF,
    HW20_ACTION_ON,
    HW20_ACTION_DARK,
    HW20_ACTION_BRIGHT,
    HW20_ACTION_ALARM,    
]); 


//==============================================================
// Device State
//==============================================================

define("HW20_STATE_OFF",      0);//steht oder aus
define("HW20_STATE_GREEN",    1);//läuft oder on
define("HW20_STATE_YELLOW",   2);//Bereit zum Einschalten
define("HW20_STATE_ORANGE",   3);//offline nicht einschaltbereit
define("HW20_STATE_BLUE",     4);//läuft im Automatikbetrieb
define("HW20_STATE_RED",      5);//zB Alarm

define("HW20_DEVICE_STATE_VALID", [
    HW20_STATE_OFF,
    HW20_STATE_GREEN,
    HW20_STATE_YELLOW,
    HW20_STATE_ORANGE,
    HW20_STATE_BLUE,
    HW20_STATE_RED,
]);    


//==============================================================
// Indicator
//==============================================================

define("HW20_INDICATORCONFIG_VERSION", 1);

define("HW20_INDICATOR_NONE",      0);   // Transparent
define("HW20_INDICATOR_WARNING",   1);
define("HW20_INDICATOR_ERROR",     2);
define("HW20_INDICATOR_HAND",      3);
define("HW20_INDICATOR_AUTO",      4);
define("HW20_INDICATOR_TEMP",      5);
define("HW20_INDICATOR_WATER",     6);
define("HW20_INDICATOR_BATTERY",   7);
define("HW20_INDICATOR_NETWORK",   8);
define("HW20_INDICATOR_SERVICE",   9);
define("HW20_INDICATOR_CLOCK",    10);
define("HW20_INDICATOR_ALARM",    11);
define("HW20_INDICATOR_STANDBY",  12);
define("HW20_INDICATOR_ECO",      13);
define("HW20_INDICATOR_VOICE",    14);

define("HW20_PRIORITY_NONE",        0);
define("HW20_PRIORITY_STANDBY",    40);
define("HW20_PRIORITY_VOICE",      42);
define("HW20_PRIORITY_SERVICE",    45);
define("HW20_PRIORITY_ECO",        50);
define("HW20_PRIORITY_CLOCK",      55);
define("HW20_PRIORITY_HAND",       60);
define("HW20_PRIORITY_AUTO",       65);
define("HW20_PRIORITY_NETWORK",    70);
define("HW20_PRIORITY_WATER",      80);
define("HW20_PRIORITY_WARNING",    85);
define("HW20_PRIORITY_BATTERY",    90);
define("HW20_PRIORITY_TEMP",       95);
define("HW20_PRIORITY_ERROR",      96);
define("HW20_PRIORITY_ALARM",     100);




define("HW20_INDICATOR_INFO", [
    HW20_INDICATOR_NONE => [
        "Text"     => "Kein Symbol",
        "Priority" => HW20_PRIORITY_NONE
    ],

    HW20_INDICATOR_WARNING => [
        "Text"     => "Warnung",
        "Priority" => HW20_PRIORITY_WARNING
    ],

    HW20_INDICATOR_ERROR => [
        "Text"     => "Fehler",
        "Priority" => HW20_PRIORITY_ERROR
    ],

    HW20_INDICATOR_ECO => [
        "Text"     => "Eco",
        "Priority" => HW20_PRIORITY_ECO
    ],    

    HW20_INDICATOR_HAND => [
        "Text"     => "Handbetrieb",
        "Priority" => HW20_PRIORITY_HAND
    ],

    HW20_INDICATOR_AUTO => [
        "Text"     => "Automatik",
        "Priority" => HW20_PRIORITY_AUTO
    ],

    HW20_INDICATOR_TEMP => [
        "Text"     => "Temperatur",
        "Priority" => HW20_PRIORITY_TEMP
    ],

    HW20_INDICATOR_WATER => [
        "Text"     => "Wasser",
        "Priority" => HW20_PRIORITY_WATER
    ],

    HW20_INDICATOR_BATTERY => [
        "Text"     => "Batterie",
        "Priority" => HW20_PRIORITY_BATTERY
    ],

    HW20_INDICATOR_VOICE => [   
        "Text"     => "Sprache",
        "Priority" => HW20_PRIORITY_VOICE
    ],

    HW20_INDICATOR_NETWORK => [
        "Text"     => "Netzwerk",
        "Priority" => HW20_PRIORITY_NETWORK
    ],

    HW20_INDICATOR_SERVICE => [
        "Text"     => "Service",
        "Priority" => HW20_PRIORITY_SERVICE
    ],

    HW20_INDICATOR_CLOCK => [
        "Text"     => "Uhr",
        "Priority" => HW20_PRIORITY_CLOCK
    ],

    HW20_INDICATOR_ALARM => [
        "Text"     => "Alarm",
        "Priority" => HW20_PRIORITY_ALARM
    ],

    HW20_INDICATOR_STANDBY => [
        "Text"     => "STANDBY",
        "Priority" => HW20_PRIORITY_STANDBY
    ]    

]);

//==============================================================
// Trigger
//==============================================================

define("HW20_TRIGGER_NONE",      0);   // Transparent

define("HW20_TRIGGER_SPEECH",    1);
define("HW20_TRIGGER_ERROR",     2);
define("HW20_TRIGGER_HAND",      3);
define("HW20_TRIGGER_AUTO",      4);
define("HW20_TRIGGER_IPSVIEW",   5);
define("HW20_TRIGGER_RES6",      6);
define("HW20_TRIGGER_RES7",      7);
define("HW20_TRIGGER_RES8",      8);
define("HW20_TRIGGER_RES9",      9);
define("HW20_TRIGGER_CLOCK",    10);

//==============================================================
// Detailseite
//==============================================================
define("HW20_IDENT_DETAIL_RUNTIME","Detail_Runtime");
define("HW20_IDENT_DETAILCONFIG","DetailConfig");

define("HW20_IDENT_DETAIL_ACTIVE","DetailActive");

define("HW20_IDENT_DETAIL_STATE_LABEL",    "DetailStateLabel");
define("HW20_IDENT_DETAIL_STATE",          "DetailState");

define("HW20_IDENT_DETAIL_TRIGGER_LABEL",  "DetailTriggerLabel");
define("HW20_IDENT_DETAIL_TRIGGER",        "DetailTrigger");

define("HW20_IDENT_DETAIL_CURRENT_LABEL",  "DetailCurrentLabel");
define("HW20_IDENT_DETAIL_CURRENT",        "DetailCurrent");

define("HW20_IDENT_SETPOINT_01","SetPoint_01");
define("HW20_IDENT_SETPOINT_02","SetPoint_02");
define("HW20_IDENT_SETPOINT_03","SetPoint_03");

define("HW20_IDENT_INFO_01_LABEL", "Info_01_Label");
define("HW20_IDENT_INFO_01","Info_01");
define("HW20_IDENT_INFO_02_LABEL", "Info_02_Label");
define("HW20_IDENT_INFO_02","Info_02");
define("HW20_IDENT_INFO_03_LABEL", "Info_03_Label");
define("HW20_IDENT_INFO_03","Info_03");
define("HW20_IDENT_INFO_04_LABEL", "Info_04_Label");
define("HW20_IDENT_INFO_04","Info_04");
define("HW20_IDENT_INFO_05_LABEL", "Info_05_Label");
define("HW20_IDENT_INFO_05","Info_05");

define("HW20_DETAIL_VISIBLE", 34073);
define("HW20_LAST_CALLER",    21584);



//==============================================================
// HW20 Hue – Geräteverwaltung
//==============================================================

// --------------------------------------------------------------
// Hue Device Manager – Objektstruktur
// --------------------------------------------------------------

// Übergeordnete Datenkategorie
define('HW20_HUE_DATA_ROOT_IDENT', 'HW20_HueData');
define('HW20_HUE_DATA_ROOT_NAME',  'HW20 Hue-Daten');

// Zentrale Wurzelkategorie (muss vorhanden sein)
define('HW20_HUE_DEVICES_ROOT_IDENT', 'HW20_HueDevices');
define('HW20_HUE_DEVICES_ROOT_NAME',  'HW20 Hue-Devices');


// Präfix für Bridge-Unterkategorien
define('HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX', 'HW20_HueBridge_');


// Präfix für automatisch erzeugte Geräte-Idents
if (!defined('HW20_HUE_OBJECT_IDENT_PREFIX')) {
    define('HW20_HUE_OBJECT_IDENT_PREFIX', 'HW20_HUE_');
}



// ==================================================
// HUE DEVICE DATA – STECKBRIEF-STRUKTUR
// ==================================================


define('HW20_HUE_DEVICE_DATA_DEFAULT', [

    // Teilnehmer – Überschrift
    'name' => '',

    // Lokale IP-Symcon-Referenz (vorerst aus Kompatibilitätsgründen erhalten)
    'symcon_id' => null,

    // Technische Identität
    'bridge' => '',
    'device_id' => '',

    // Optional: nur vorhanden, wenn das Gerät einen Light-Service besitzt
    'light_rid' => null,

    // Legacy-Kennungen
    'legacy_id' => null,
    'legacy_id_v1' => null,

    // Gruppenzuordnungen
    'groups' => [
        'rooms' => [],
        'zones' => []
    ],

    // Vorgeschaltete Versorgung (z. B. KNX)
    // 0: keine automatische Schaltung
    // 1: EIN erlaubt
    // 2: AUS erlaubt
    // 3: EIN und AUS erlaubt
    'power_supply' => [
        'symcon_id' => null,
        'switch_allowed' => 0
    ],

    // Gerätezustand – nur relevant bei Geräten mit Light-Service
    'state' => [
        'on' => null,
        'brightness' => null,
        'xy' => null,
        'mirek' => null,
        'mirek_valid' => null
    ],

    // Geräteverfügbarkeit
    'presence' => [
        'present' => null,
        'last_seen' => 0,
        'status' => 'unknown',
        'connectivity' => null
    ],

    // Letzte Aktualisierung
    'last_update' => [
        'unix' => 0,
        'datetime' => ''
    ],

    // Datenquelle
    'last_source' => ''

]);

// ==================================================
// HUE GROUP DATA – GRUPPENSTRUKTUR
// ==================================================

define('HW20_HUE_GROUP_DATA_DEFAULT', [

    // Lokale IP-Symcon-Referenz
    'symcon_id' => null,

    // Gruppenname
    'name' => '',

    // Technische Identität
    'bridge' => '',
    'resource_type' => '',
    'resource_id' => '',
    'grouped_light_id' => '',

    // Gruppenzustand
    'state' => [
        'on' => null,
        'brightness' => null,
        'xy' => null,
        'mirek' => null,
        'mirek_valid' => null
    ],

    // Letzte Aktualisierung
    'last_update' => [
        'unix' => 0,
        'datetime' => ''
    ],

    // Datenquelle
    'last_source' => ''

]);




//--------------------------------------------------------------
// Hue-Gerätevariablen – Ident-Definitionen
//--------------------------------------------------------------

define('HW20_HUE_IDENT_BRIDGE',       'HueBridge');
define('HW20_HUE_IDENT_DEVICE_ID',    'HueDeviceID');
define('HW20_HUE_IDENT_LIGHT_RID',    'HueLightRID');
define('HW20_HUE_IDENT_GROUP_REFS',   'HueGroupRefs');

define('HW20_HUE_IDENT_ON',           'Hue_On');
define('HW20_HUE_IDENT_BRIGHTNESS',   'Hue_Brightness');
define('HW20_HUE_IDENT_COLOR_X',      'Hue_Color_X');
define('HW20_HUE_IDENT_COLOR_Y',      'Hue_Color_Y');
define('HW20_HUE_IDENT_MIREK',        'Hue_Mirek');
define('HW20_HUE_IDENT_MIREK_VALID',  'Hue_MirekValid');

define('HW20_HUE_IDENT_LAST_UPDATE',  'Hue_LastUpdate');
define('HW20_HUE_IDENT_LAST_SOURCE',  'Hue_LastSource');

define('HW20_HUE_IDENT_PRESENT',       'Hue_Present');
define('HW20_HUE_IDENT_LAST_SEEN',     'Hue_LastSeen');

define('HW20_HUE_IDENT_INFO',         'Hue_Info');
define('HW20_HUE_IDENT_SCENE_REFS',   'Hue_SceneRefs');

// ========================================================================================================
// Hue-Variablenauswahl – Bitmaske, Entscheidet welche Variable fuer das Device angelegt wird
// ========================================================================================================

if (!defined('HW20_HUE_VAR_JSON')) {
    define('HW20_HUE_VAR_JSON',        1 << 0);
    define('HW20_HUE_VAR_BRIDGE',      1 << 1);
    define('HW20_HUE_VAR_DEVICE_ID',   1 << 2);
    define('HW20_HUE_VAR_LIGHT_RID',   1 << 3);
    define('HW20_HUE_VAR_GROUP_REFS',  1 << 4);
    define('HW20_HUE_VAR_ON',          1 << 5);
    define('HW20_HUE_VAR_BRIGHTNESS',  1 << 6);
    define('HW20_HUE_VAR_COLOR_X',     1 << 7);
    define('HW20_HUE_VAR_COLOR_Y',     1 << 8);
    define('HW20_HUE_VAR_MIREK',       1 << 9);
    define('HW20_HUE_VAR_MIREK_VALID', 1 << 10);
    define('HW20_HUE_VAR_LAST_UPDATE', 1 << 11);
    define('HW20_HUE_VAR_LAST_SOURCE', 1 << 12);
    define('HW20_HUE_VAR_INFO',        1 << 13);
    define('HW20_HUE_VAR_SCENE_REFS',  1 << 14);
    define('HW20_HUE_VAR_PRESENT',     1 << 15);
    define('HW20_HUE_VAR_LAST_SEEN',   1 << 16);

    // Standard: JSON, Status, XY und Geräteverfügbarkeit
    define(
        'HW20_HUE_VAR_DEFAULT',
        HW20_HUE_VAR_JSON |
        HW20_HUE_VAR_ON |
        HW20_HUE_VAR_COLOR_X |
        HW20_HUE_VAR_COLOR_Y |
        HW20_HUE_VAR_PRESENT |
        HW20_HUE_VAR_LAST_SEEN
    );
}

// ==================================================
// HW20 GROUP MEMBER TYPES
// ==================================================

// Symcon ObjectTypes
define('HW20_SYMCON_OBJECTTYPE_CATEGORY', 0);
define('HW20_SYMCON_OBJECTTYPE_INSTANCE', 1);

// HW20 Member-Typen
define('HW20_MEMBER_TYPE_HUE_LIGHT',  'HUE_LIGHT');
define('HW20_MEMBER_TYPE_HUE_SENSOR', 'HUE_SENSOR');
define('HW20_MEMBER_TYPE_KNX_SWITCH', 'KNX_SWITCH');

// Zuordnung HW20 Member-Typ → Symcon ObjectType
define('HW20_MEMBER_SYMCON_OBJECT_TYPES', [
    HW20_MEMBER_TYPE_HUE_LIGHT  => HW20_SYMCON_OBJECTTYPE_CATEGORY,
    HW20_MEMBER_TYPE_HUE_SENSOR => HW20_SYMCON_OBJECTTYPE_CATEGORY,
    HW20_MEMBER_TYPE_KNX_SWITCH => HW20_SYMCON_OBJECTTYPE_INSTANCE
]);

// Gültige Member-Typen
define('HW20_MEMBER_TYPES_VALID', [
    HW20_MEMBER_TYPE_HUE_LIGHT,
    HW20_MEMBER_TYPE_HUE_SENSOR,
    HW20_MEMBER_TYPE_KNX_SWITCH
]);

// ==================================================
// HW20 GROUP DATA – SYSTEMÜBERGREIFENDE FUNKTIONSGRUPPEN
// ==================================================

define('HW20_GROUP_DATA_DEFAULT', [
    // Frei änderbarer Gruppenname
    'group_name' => '',

    // IP-Symcon-ObjectIDs der Gruppenmitglieder
    'members' => []
]);

// Alle 17 Variablen
define('HW20_HUE_VAR_ALL', 0x1FFFF);