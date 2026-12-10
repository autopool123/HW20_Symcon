<?php
// Datei = legacy/HW20_Visu_framework.php
// Symcon = 419896, HW20_Visu_Framework(1.0)

/***********************************************************************
 *
 *  Projekt   : HW20 Framework
 *  Datei     : HW20_Visu_Framework
 *  Version   : 1.1
 *
 *  Autor     : Willi Fröhlich / ChatGPT
 *
 *----------------------------------------------------------------------
 *
 *  Verwaltung der standardisierten HW20 Visu-Schnittstelle.
 *
 **********************************************************************/



/***********************************************************************
 *
 *  HW20_GetInterfaceVariable()
 *  sucht Ident
 **********************************************************************/
function HW20_GetInterfaceVariable(
    int $InterfaceID,
    string $Ident
)
{
    return @IPS_GetObjectIDByIdent(
        $Ident,
        $InterfaceID
    );
}


function HW20_GetActionScript_Action()
{
return <<<'PHP'
<?php

/***********************************************************************
 *
 * Action_ASkript
 *
 * Hier erfolgt die gerätespezifische Umsetzung der Action.
 *
 * Beispiele:
 *
 * RequestAction(<VariableID>, true);
 * RequestAction(<VariableID>, false);
 *
 **********************************************************************/
$HW20GlobalID =  32396;
$DefinitionsID = IPS_GetObjectIDByIdent("HW20_Definitions", $HW20GlobalID);
$FunctionsID = IPS_GetObjectIDByIdent("HW20_Functions", $HW20GlobalID);

include(IPS_GetScriptFile($DefinitionsID));//HW20_Visu_Definitions
include(IPS_GetScriptFile($FunctionsID));//Funktionsbibliothek



if ($_IPS['VALUE'])
{
    // TODO:
    // Hier die gewünschte Aktion für EIN aufrufen.
    //
    // Beispiel:
    // RequestAction(<VariableID>, true);

    SetValue($_IPS['VARIABLE'], 1);
}
else
{
    // TODO:
    // Hier die gewünschte Aktion für AUS aufrufen.
    //
    // Beispiel:
    // RequestAction(<VariableID>, false);

    SetValue($_IPS['VARIABLE'], 0);
}
$VisuButtonID =IPS_GetParent(IPS_GetParent($_IPS['VARIABLE']));
HW20_UpdateLastAction($VisuButtonID ?? 0,"IPS-View",HW20_TRIGGER_IPSVIEW);//Trigger mit Uhrzeit speichern

PHP;
}


function HW20_GetActionScript_ActionState()
{
return <<<'PHP'
<?php

$HW20GlobalID =  32396;
$DefinitionsID = IPS_GetObjectIDByIdent("HW20_Definitions", $HW20GlobalID);
$FunctionsID = IPS_GetObjectIDByIdent("HW20_Functions", $HW20GlobalID);

include(IPS_GetScriptFile($DefinitionsID));//HW20_Visu_Definitions
include(IPS_GetScriptFile($FunctionsID));//Funktionsbibliothek

if ($_IPS['SENDER'] != "Action")
{
    return;
}

if (in_array($_IPS['VALUE'], HW20_ACTION_STATE_VALID, true))
{
    SetValue($_IPS['VARIABLE'], $_IPS['VALUE']);
}

PHP;
}

function HW20_GetActionScript_State()
{
return <<<'PHP'
<?php

$HW20GlobalID =  32396;
$DefinitionsID = IPS_GetObjectIDByIdent("HW20_Definitions", $HW20GlobalID);
$FunctionsID = IPS_GetObjectIDByIdent("HW20_Functions", $HW20GlobalID);

include(IPS_GetScriptFile($DefinitionsID));//HW20_Visu_Definitions
include(IPS_GetScriptFile($FunctionsID));//Funktionsbibliothek

if ($_IPS['SENDER'] != "Action")
{
    return;
}

if (in_array($_IPS['VALUE'], HW20_DEVICE_STATE_VALID, true))
{
    SetValue($_IPS['VARIABLE'], $_IPS['VALUE']);
}

PHP;
}


function HW20_GetActionScript_Indicator()
{
return <<<'PHP'
<?php

$HW20GlobalID =  32396;
$DefinitionsID = IPS_GetObjectIDByIdent("HW20_Definitions", $HW20GlobalID);
$FunctionsID = IPS_GetObjectIDByIdent("HW20_Functions", $HW20GlobalID);

include(IPS_GetScriptFile($DefinitionsID));//HW20_Visu_Definitions
include(IPS_GetScriptFile($FunctionsID));//Funktionsbibliothek

if ($_IPS['SENDER'] != "Action")
{
    return;
}

$Indicator = $_IPS['VALUE'];

if (isset(HW20_INDICATOR_INFO[$Indicator]))
{
    SetValue($_IPS['VARIABLE'], $Indicator);
}

PHP;
}


function HW20_GetActionScript_Trigger()
{
return <<<'PHP'
<?php

$HW20GlobalID =  32396;
$DefinitionsID = IPS_GetObjectIDByIdent("HW20_Definitions", $HW20GlobalID);
$FunctionsID = IPS_GetObjectIDByIdent("HW20_Functions", $HW20GlobalID);

include(IPS_GetScriptFile($DefinitionsID));//HW20_Visu_Definitions
include(IPS_GetScriptFile($FunctionsID));//Funktionsbibliothek

if ($_IPS['SENDER'] != "Action")
{
    return;
}

SetValue($_IPS['VARIABLE'],$_IPS['VALUE']);

PHP;
}



/***********************************************************************
 *
 *  HW20_CreateActionScript()
 *
 **********************************************************************/
function HW20_CreateActionScript(int $VariableID, array $Definition)
{
    $ScriptName  = $Definition["Name"] . "_ASkript";
    $ScriptIdent = $Definition["Ident"] . "_ASkript";

    $ScriptID = @IPS_GetObjectIDByIdent($ScriptIdent, $VariableID);

    if ($ScriptID === false)
    {
        $ScriptID = IPS_CreateScript(0);

        IPS_SetParent($ScriptID, $VariableID);
        IPS_SetName($ScriptID, $ScriptName);
        IPS_SetIdent($ScriptID, $ScriptIdent);

        switch ($Definition["Ident"])
        {
            case HW20_IDENT_ACTION:
                $Content = HW20_GetActionScript_Action();
                break;

            case HW20_IDENT_ACTIONSTATE:
                $Content = HW20_GetActionScript_ActionState();
                break;

            case HW20_IDENT_STATE:
                $Content = HW20_GetActionScript_State();
                break;

            case HW20_IDENT_INDICATOR:
                $Content = HW20_GetActionScript_Indicator();
                break;

            case HW20_IDENT_TRIGGER:
                $Content = HW20_GetActionScript_Trigger();
                break;                



            default:
                return 0;
        }

        IPS_SetScriptContent(
            $ScriptID,
            $Content
        );
    }

    IPS_SetVariableCustomAction(
        $VariableID,
        $ScriptID
    );

    return $ScriptID;
}



/***********************************************************************
 *
 *  HW20_CreateProfile()   
 *
 **********************************************************************/
function HW20_CreateProfile(string $ProfileName, array $Definition): void
{
    if (!IPS_VariableProfileExists($ProfileName))
    {
        IPS_CreateVariableProfile($ProfileName, VARIABLETYPE_INTEGER);
    }

    IPS_SetVariableProfileIcon($ProfileName, "");
    IPS_SetVariableProfileText($ProfileName, "", "");
    IPS_SetVariableProfileDigits($ProfileName, 0);

    for ($i = 0; $i < 32; $i++)
    {
        @IPS_DeleteVariableProfileAssociation($ProfileName, $i);
    }

    foreach ($Definition as $Value => $Info)
    {
        IPS_SetVariableProfileAssociation(
            $ProfileName,
            $Value,
            $Info["Text"],
            "",
            -1
        );
    }
}


/***********************************************************************
 *
 *  HW20_CreateIndicatorProfile()   
 *
 **********************************************************************/
function HW20_CreateIndicatorProfile(): void
{
    HW20_CreateProfile(
        "HW20.Indicator",
        HW20_INDICATOR_INFO
    );
}




/*******************************************************************************
 *
 *  HW20_CreateHueProfiles()
 *
 *  Erstellt die numerischen Variablenprofile für die Hue-Statuswerte.
 *
 *******************************************************************************/
function HW20_CreateHueProfiles(): void

{

    $Profiles =

    [

        [
            "Name"   => "HW20.Hue.Brightness",
            "Type"   => VARIABLETYPE_FLOAT,
            "Min"    => 0.0,
            "Max"    => 100.0,
            "Step"   => 0.01,
            "Digits" => 2,
            "Suffix" => " %"
        ],

        [
            "Name"   => "HW20.Hue.Coordinate",
            "Type"   => VARIABLETYPE_FLOAT,
            "Min"    => 0.0,
            "Max"    => 1.0,
            "Step"   => 0.0001,
            "Digits" => 4,
            "Suffix" => ""
        ],

        [
            "Name"   => "HW20.Hue.Mirek",
            "Type"   => VARIABLETYPE_INTEGER,
            "Min"    => 0,
            "Max"    => 1000,
            "Step"   => 1,
            "Digits" => 0,
            "Suffix" => " Mirek"
        ]

    ];



    foreach ($Profiles as $Definition)

    {

        $ProfileName = $Definition["Name"];



        if (!IPS_VariableProfileExists($ProfileName))

        {

            IPS_CreateVariableProfile(

                $ProfileName,

                $Definition["Type"]

            );

        }

        else

        {

            $ExistingProfile = IPS_GetVariableProfile($ProfileName);

            if ($ExistingProfile["ProfileType"] !== $Definition["Type"])

            {

                IPS_LogMessage(

                    "HW20",

                    "Hue-Profil '" . $ProfileName . "' hat einen unpassenden Variablentyp."

                );

                continue;

            }

        }



        IPS_SetVariableProfileIcon($ProfileName, "");

        IPS_SetVariableProfileText(

            $ProfileName,

            "",

            $Definition["Suffix"]

        );

        IPS_SetVariableProfileDigits(

            $ProfileName,

            $Definition["Digits"]

        );

        IPS_SetVariableProfileValues(

            $ProfileName,

            $Definition["Min"],

            $Definition["Max"],

            $Definition["Step"]

        );

    }

}



/***********************************************************************
 *
 *  HW20_GetInterfaceDefinition()
 *
 **********************************************************************/

 

function HW20_GetInterfaceDefinition()
{
    return
    [

        [
            "Ident"         => HW20_IDENT_DETAILCONFIG,
            "Name"          => "DetailConfig",
            "Type"          => VARIABLETYPE_STRING,
            "Profile"       => "",
            "CreateAction"  => false
        ],

        [
            "Ident"         => HW20_IDENT_ACTION,
            "Name"          => "Action",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "",
            "CreateAction"  => true
        ],

        [
            "Ident"         => HW20_IDENT_ACTIONSTATE,
            "Name"          => "ActionState",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "HW20.ActionState",
            "CreateAction"  => true            
        ],

        [
            "Ident"         => HW20_IDENT_STATE,
            "Name"          => "State",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "HW20.State",
            "CreateAction"  => true            
        ],

        [
            "Ident"         => HW20_IDENT_INDICATOR,
            "Name"          => "Indicator",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "HW20.Indicator",
            "CreateAction"  => true            
        ],

        [
            "Ident"          => HW20_IDENT_INDICATORCONFIG,
            "Name"           => "IndicatorConfig",
            "Type"           => VARIABLETYPE_STRING,
            "Profile"        => "~String",
            "DefaultValue"   => "{}",
            "CreateAction"   => false
        ],

        [
            "Ident"         => HW20_IDENT_TRIGGER,
            "Name"          => "Trigger",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "",
            "CreateAction"  => true
        ],        

        [
            "Ident"         => HW20_IDENT_LASTSOURCE,
            "Name"          => "Last Source",
            "Type"          => VARIABLETYPE_STRING
        ],

        [
            "Ident"         => HW20_IDENT_LASTACTIONTIME,
            "Name"          => "Last Action Time",
            "Type"          => VARIABLETYPE_INTEGER,
            "Profile"       => "~UnixTimestamp"
        ]

    ];
}


/***********************************************************************
 *
 *  HW20_GetVisuDummy()
 *
 **********************************************************************/

function HW20_GetVisuDummy(int $DeviceID)
{
    return @IPS_GetObjectIDByIdent(
        HW20_VISU_DUMMY,
        $DeviceID
    );
}


/***********************************************************************
 *
 *  HW20_CreateVariable()
 *
 **********************************************************************/

 
//old Version: eingestzt bis zum 30.10.2026
/*
function HW20_CreateVariable(
    int $ParentID,
    array $Definition
)
{

    $ID = @IPS_GetObjectIDByIdent(
        $Definition["Ident"],
        $ParentID
    );

    if ($ID === false)
    {

        $ID = IPS_CreateVariable(
            $Definition["Type"]
        );

        IPS_SetParent(
            $ID,
            $ParentID
        );

        IPS_SetIdent(
            $ID,
            $Definition["Ident"]
        );

    }

    IPS_SetName(
        $ID,
        $Definition["Name"]
    );

    if ($Definition["Profile"] != "")
    {

        if (IPS_VariableProfileExists($Definition["Profile"]))
        {

            IPS_SetVariableCustomProfile(
                $ID,
                $Definition["Profile"]
            );

        }
        else
        {

            IPS_LogMessage(
                "HW20",
                "Variableprofil '".$Definition["Profile"]."' existiert nicht."
            );

        }

    }

    if (!empty($Definition["CreateAction"]))
{
    HW20_CreateActionScript($ID, $Definition);
}

    return $ID;

}
*/

//ueberarbeitete Version mit Fehlerbehandlung: (30.10.2026)
function HW20_CreateVariable(
    int $ParentID,
    array $Definition
) {
    // Pflichtangaben prüfen
    foreach (["Ident", "Name", "Type"] as $Key) {
        if (!isset($Definition[$Key])) {
            IPS_LogMessage(
                "HW20",
                "HW20_CreateVariable: Pflichtangabe fehlt: ".$Key
            );
            return false;
        }
    }

    // Optionale Angaben mit kompatiblen Standardwerten
    $Profile     = $Definition["Profile"] ?? "";
    $CreateAction = $Definition["CreateAction"] ?? false;

    // Vorhandene Variable suchen
    $ID = @IPS_GetObjectIDByIdent(
        $Definition["Ident"],
        $ParentID
    );

    $NewVariable = ($ID === false);

    // Neue Variable anlegen
    if ($NewVariable) {

        $ID = IPS_CreateVariable(
            $Definition["Type"]
        );

        IPS_SetParent($ID, $ParentID);
        IPS_SetIdent($ID, $Definition["Ident"]);

    } else {

        // Vorhandenen Variablentyp kontrollieren
        $Existing = IPS_GetVariable($ID);

        if ($Existing["VariableType"] != $Definition["Type"]) {

            IPS_LogMessage(
                "HW20",
                "HW20_CreateVariable: Typkonflikt bei ".
                $Definition["Ident"].
                ". Vorhanden: ".$Existing["VariableType"].
                ", erwartet: ".$Definition["Type"]
            );
        }
    }

    // Namen aktualisieren
    IPS_SetName(
        $ID,
        $Definition["Name"]
    );

    // Profil nur setzen, wenn eines angegeben wurde
    if ($Profile != "") {

        if (IPS_VariableProfileExists($Profile)) {

            IPS_SetVariableCustomProfile(
                $ID,
                $Profile
            );

        } else {

            IPS_LogMessage(
                "HW20",
                "HW20_CreateVariable: Profil '".$Profile.
                "' existiert nicht."
            );
        }
    }

    // DefaultValue ausschließlich bei neuen Variablen setzen
    if ($NewVariable && array_key_exists("DefaultValue", $Definition)) {

        switch ($Definition["Type"]) {

            case VARIABLETYPE_BOOLEAN:
                SetValueBoolean($ID, (bool)$Definition["DefaultValue"]);
                break;

            case VARIABLETYPE_INTEGER:
                SetValueInteger($ID, (int)$Definition["DefaultValue"]);
                break;

            case VARIABLETYPE_FLOAT:
                SetValueFloat($ID, (float)$Definition["DefaultValue"]);
                break;

            case VARIABLETYPE_STRING:
                SetValueString($ID, (string)$Definition["DefaultValue"]);
                break;
        }
    }

    // Optionales Aktionsskript
    if (!empty($CreateAction)) {
        HW20_CreateActionScript($ID, $Definition);
    }

    return $ID;
}





/***********************************************************************
 *
 *  HW20_CreateVisuInterface()
 *
 **********************************************************************/
function HW20_CreateVisuInterface(
    int $DeviceID
)

{

    $DummyID =
        HW20_GetVisuDummy(
            $DeviceID
        );

    if ($DummyID === false)
    {

        $DummyID =
            IPS_CreateInstance(
                "{485D0419-BE97-4548-AA9C-C083EB82E61E}"
            );

        IPS_SetParent(
            $DummyID,
            $DeviceID
        );

        IPS_SetName(
            $DummyID,
            HW20_VISU_DUMMY
        );

        IPS_SetIdent(
            $DummyID,
            HW20_VISU_DUMMY
        );

    }

    

    foreach (HW20_GetInterfaceDefinition() as $Definition)
    {
        if ($Definition["Ident"] == HW20_IDENT_INDICATORCONFIG)
        {
            $IndicatorID = HW20_GetVisuVariable(
                $DeviceID,
                HW20_IDENT_INDICATOR            
            );

            HW20_CreateVariable(
                $IndicatorID,
                $Definition
            );
        }
        else
        {
            HW20_CreateVariable(
                $DummyID,
                $Definition
            );
        }
    }

    return $DummyID;

}

/***********************************************************************
 *
 *  HW20_CreateVisuButton()
 *
 **********************************************************************/
function HW20_CreateVisuButton(
    int $CategoryID,
    string $Name
)
{
    $ButtonID = @IPS_GetObjectIDByName(
        $Name,
        $CategoryID
    );

    if ($ButtonID === false)
    {
        $ButtonID = IPS_CreateVariable(0); // Boolean

        IPS_SetParent(
            $ButtonID,
            $CategoryID
        );

        IPS_SetName(
            $ButtonID,
            $Name
        );
    }

    return $ButtonID;
}


/***********************************************************************
 *
 *  HW20_GetVisuVariable()
 *
 **********************************************************************/

function HW20_GetVisuVariable(
    int $DeviceID,
    string $Ident
)
{

    $DummyID =
        HW20_GetVisuDummy(
            $DeviceID
        );

    if ($DummyID === false)
        return false;

    return @IPS_GetObjectIDByIdent(
        $Ident,
        $DummyID
    );

}



/***********************************************************************
 *
 *  HW20_OpenDetailPage()
 *
 **********************************************************************/

function HW20_OpenDetailPage(int $InterfaceID)
{
    $ConfigID = HW20_GetInterfaceVariable(
        $InterfaceID,
        HW20_IDENT_DETAILCONFIG
    );//ID der Config-Variablen ermitteln

    if ($ConfigID === false)
    {
        IPS_LogMessage(
            "HW20",
            "Keine DetailConfig gefunden. InterfaceID=".$InterfaceID
        );

        return false;
    }

    $Json = GetValueString($ConfigID);//laden des JSON-Config-Strings

    if ($Json == "")
    {
        IPS_LogMessage(
            "HW20",
            "DetailConfig leer. InterfaceID=".$InterfaceID
        );

        return false;
    }

    $Config = json_decode(
        $Json,
        true
    );//Config-Array bilden

    if (!is_array($Config))
    {
        IPS_LogMessage(
            "HW20",
            "DetailConfig fehlerhaft. InterfaceID=".$InterfaceID
        );

        return false;
    }

    return $Config;//Return Config-Array
}



/***********************************************************************
 *
 *  HW20_LoadDetailRuntime()
 *
 **********************************************************************/

function HW20_LoadDetailRuntime(int $FrameworkID, array $Config)
{

    /*******************************************************************
     *
     * Runtime ermitteln
     *
     ******************************************************************/

    $RuntimeID = IPS_GetObjectIDByIdent(
        HW20_IDENT_DETAIL_RUNTIME,
        $FrameworkID
    );

    if ($RuntimeID === false)
    {
        IPS_LogMessage(
            "HW20",
            "Detail_Runtime nicht gefunden. FrameworkID=".$FrameworkID
        );

        return false;
    }


    /*******************************************************************
     *
     * Header
     *
     ******************************************************************/

    $HeaderMappings = [
        "Line01" => "Header_01",
        "Line02" => "Header_02",
        "Line03" => "Header_03",
        "Line04" => "Header_04"
    ];


    foreach ($HeaderMappings as $ConfigIdent => $RuntimeIdent)
    {
        $VariableID = IPS_GetObjectIDByIdent(
            $RuntimeIdent,
            $RuntimeID
        );

        HW20_SetValueIfChanged(
            $VariableID,
            $Config["Header"][$ConfigIdent] ?? ""
        );
    }


    // ---------------------------------------------------------
    // Dokument-Labels
    // ---------------------------------------------------------

    $DocumentLabels = [
        0 => "Document_01_Label",
        1 => "Document_02_Label",
        2 => "Document_03_Label"
    ];

    $Documents = $Config["Documents"] ?? [];

    foreach ($DocumentLabels as $Index => $RuntimeIdent)
    {
        $VariableID = IPS_GetObjectIDByIdent(
            $RuntimeIdent,
            $RuntimeID
        );

        if ($VariableID === false)
        {
            continue;
        }

        $Label = "";

        if (
            isset($Documents[$Index]) &&
            is_array($Documents[$Index])
        )
        {
            $Label = $Documents[$Index]["Label"] ?? "";
        }

        HW20_SetValueIfChanged(
            $VariableID,
            $Label
        );
    }




    /*******************************************************************
     *
     * Current
     *
     ******************************************************************/

    $CurrentID = $Config["Current"]["VariableID"] ?? 0;

    SetValueInteger(
        IPS_GetObjectIDByIdent(
            "CurrentSource_ID",
            $RuntimeID
        ),
        $CurrentID
    );

    if ($CurrentID > 0)
    {
        $CurrentValueID = IPS_GetObjectIDByIdent(
            "Current_Value",
            $RuntimeID
        );

        HW20_SetValueIfChanged(
            $CurrentValueID,
            GetValueFormatted($CurrentID)
        );
    }




    /*******************************************************************
     *
     * State / Trigger
     *
     ******************************************************************/

    $ValueMappings = [
        "State"   => "Status",
        "Trigger" => "Trigger"
    ];

    foreach ($ValueMappings as $ConfigIdent => $RuntimeIdent)
    {
        $VariableID = $Config[$ConfigIdent]["VariableID"] ?? 0;

        if ($VariableID > 0)
        {
            $RuntimeValueID = IPS_GetObjectIDByIdent(
                $RuntimeIdent,
                $RuntimeID
            );

            $VariableType = IPS_GetVariable(
                $VariableID
            )["VariableType"];

            /***********************************************************
             *
             * State
             *
             * Boolean wird in 0/1 umgesetzt.
             * Optional kann der Zustand über "Invert" negiert werden.
             *
             **********************************************************/

            if ($ConfigIdent == "State")
            {
                if ($VariableType == 0)
                {
                    $Value = (int)GetValueBoolean(
                        $VariableID
                    );

                    if ($Config["State"]["Invert"] ?? false)
                    {
                        $Value = $Value ? 0 : 1;
                    }
                }
                elseif ($VariableType == 1)
                {
                    $Value = GetValueInteger(
                        $VariableID
                    );
                }
                else
                {
                    IPS_LogMessage(
                        "HW20",
                        "State: Nicht unterstützter Variablentyp. ".
                        "VariableID=".$VariableID
                    );

                    continue;
                }
            }

            /***********************************************************
             *
             * Trigger
             *
             **********************************************************/

            else
            {
                if ($VariableType == 1)
                {
                    $Value = GetValueInteger(
                        $VariableID
                    );
                }
                elseif ($VariableType == 0)
                {
                    $Value = (int)GetValueBoolean(
                        $VariableID
                    );
                }
                else
                {
                    IPS_LogMessage(
                        "HW20",
                        "Trigger: Nicht unterstützter Variablentyp. ".
                        "VariableID=".$VariableID
                    );

                    continue;
                }
            }

            HW20_SetValueIfChanged(
                $RuntimeValueID,
                $Value
            );
        }
    }

    /*******************************************************************
    *
    * SetPoint vorbereiten
    *
    ******************************************************************/

    $SetPointID = $Config["SetPoint"]["VariableID"] ?? 0;

    $InputType = $Config["SetPoint"]["InputType"] ?? "";


    /*******************************************************************
    *
    * SetPoint Source
    *
    ******************************************************************/

    $SetPointSourceID = IPS_GetObjectIDByIdent(
        "SetPointSource_ID",
        $RuntimeID
    );

    HW20_SetValueIfChanged(
        $SetPointSourceID,
        $SetPointID
    );


    /*******************************************************************
    *
    * SetPoint Input Type
    *
    ******************************************************************/

    $SetPointInputTypeID = IPS_GetObjectIDByIdent(
        "SetPoint_Input_Type",
        $RuntimeID
    );

    HW20_SetValueIfChanged(
        $SetPointInputTypeID,
        $InputType
    );

    /*******************************************************************
    *
    * SetPoint Label
    *
    ******************************************************************/

    $SetPointLabelID = IPS_GetObjectIDByIdent(
        "SetPointValue_Bool_Label",
        $RuntimeID
    );

    HW20_SetValueIfChanged(
        $SetPointLabelID,
        $Config["SetPoint"]["Label"] ?? ""
    );


    /*******************************************************************
    *
    * Editor-Sichtbarkeit
    *
    ******************************************************************/

    $ShowMappings = [
        "Show_Time",
        "Show_Slider",
        "Show_String",
        "Show_Bool",
        "Show_Value"
    ];


    $ShowStates = [
        "Show_Time"   => false,
        "Show_Slider" => false,
        "Show_String" => false,
        "Show_Bool"   => false,
        "Show_Value"  => false
    ];


    switch ($InputType)
    {
        case "Time":
            $ShowStates["Show_Time"] = true;
            break;

        case "Slider":
            $ShowStates["Show_Slider"] = true;
            break;

        case "Text":
            $ShowStates["Show_String"] = true;
            break;

        case "Toggle":
            $ShowStates["Show_Bool"] = true;
            break;

        case "Value":
            $ShowStates["Show_Value"] = true;
            break;
    }


    foreach ($ShowMappings as $RuntimeIdent)
    {
        $VariableID = IPS_GetObjectIDByIdent(
            $RuntimeIdent,
            $RuntimeID
        );

        HW20_SetValueIfChanged(
            $VariableID,
            $ShowStates[$RuntimeIdent]
        );
    }
            /*******************************************************************
            *
            * SetPoint Validation
            *
            ******************************************************************/

            $Validation = $Config["SetPoint"]["Validation"] ?? [];

            $Min  = $Validation["Min"]  ?? 0;
            $Max  = $Validation["Max"]  ?? 100;
            $Step = $Validation["Step"] ?? 1;

            SetValueFloat(
                IPS_GetObjectIDByIdent(
                    "SetPoint_Min",
                    $RuntimeID
                ),
                (float)$Min
            );

            SetValueFloat(
                IPS_GetObjectIDByIdent(
                    "SetPoint_Max",
                    $RuntimeID
                ),
                (float)$Max
            );

            SetValueFloat(
                IPS_GetObjectIDByIdent(
                    "SetPoint_Step",
                    $RuntimeID
                ),
                (float)$Step
            );


        /*******************************************************************
        *
        * SetPoint aktueller Wert
        *
        ******************************************************************/

        if ($SetPointID > 0)
        {
            $VariableType = IPS_GetVariable(
                $SetPointID
            )["VariableType"];


            /*******************************************************************
            *
            * Time
            *
            ******************************************************************/

            if ($InputType == "Time")
            {
                $Timestamp = GetValueInteger(
                    $SetPointID
                );


                $HourID = IPS_GetObjectIDByIdent(
                    "SetPoint_Value_TimeStd",
                    $RuntimeID
                );

                $MinuteID = IPS_GetObjectIDByIdent(
                    "SetPoint_Value_TimeMin",
                    $RuntimeID
                );


                HW20_SetValueIfChanged(
                    $HourID,
                    (int)date("G", $Timestamp)
                );

                HW20_SetValueIfChanged(
                    $MinuteID,
                    (int)date("i", $Timestamp)
                );
            }


            /*******************************************************************
            *
            * Andere Variablentypen
            *
            ******************************************************************/

            else
            {
                switch ($VariableType)
                {
                    case 0:

                        $ValueID = IPS_GetObjectIDByIdent(
                            "SetPoint_Value_Bool",
                            $RuntimeID
                        );

                        HW20_SetValueIfChanged(
                            $ValueID,
                            GetValueBoolean($SetPointID)
                        );

                        break;


                    case 1:

                        $ValueID = IPS_GetObjectIDByIdent(
                            "SetPoint_Value",
                            $RuntimeID
                        );

                        HW20_SetValueIfChanged(
                            $ValueID,
                            (float)GetValueInteger($SetPointID)
                        );

                        break;


                    case 2:

                        $ValueID = IPS_GetObjectIDByIdent(
                            "SetPoint_Value",
                            $RuntimeID
                        );

                        HW20_SetValueIfChanged(
                            $ValueID,
                            GetValueFloat($SetPointID)
                        );

                        break;


                    case 3:

                        $ValueID = IPS_GetObjectIDByIdent(
                            "SetPoint_Value_String",
                            $RuntimeID
                        );

                        HW20_SetValueIfChanged(
                            $ValueID,
                            GetValueString($SetPointID)
                        );

                        break;
                }
            }
        }

    /*******************************************************************
    *
    * Fields
    *
    ******************************************************************/

    foreach (($Config["Fields"] ?? []) as $Field)
    {
        $Ident = $Field["Ident"];

        /***************************************************************
        *
        * Label
        *
        ***************************************************************/

        SetValueString(
            IPS_GetObjectIDByIdent(
                $Ident . "_Label",
                $RuntimeID
            ),
            $Field["Label"] ?? ""
        );

        /***************************************************************
        *
        * Variable
        *
        ***************************************************************/

        $VariableID = $Field["VariableID"] ?? 0;

        if (
            $VariableID > 0 &&
            IPS_VariableExists($VariableID)
        )
        {
            /***********************************************************
            *
            * Standarddarstellung
            *
            * Die bisher funktionierende Logik bleibt erhalten.
            *
            **********************************************************/

            $Value = GetValueFormatted(
                $VariableID
            );

            /***********************************************************
            *
            * Eigene Boolean-Darstellung
            *
            **********************************************************/

            if (isset($Field["Display"]))
            {
                $VariableType = IPS_GetVariable(
                    $VariableID
                )["VariableType"];

                if ($VariableType == 0)
                {
                    $Value =
                        GetValueBoolean($VariableID)
                        ? ($Field["Display"]["True"] ?? "Ein")
                        : ($Field["Display"]["False"] ?? "Aus");
                }
            }

            /***********************************************************
            *
            * Eigene Formatierung
            *
            * Beispiel:
            * "Format": "H:i"
            *
            **********************************************************/

            if (
                isset($Field["Format"]) &&
                $Field["Format"] != ""
            )
            {
                $VariableType = IPS_GetVariable(
                    $VariableID
                )["VariableType"];

                if ($VariableType == 1)
                {
                    $Value = date(
                        $Field["Format"],
                        GetValueInteger($VariableID)
                    );
                }
            }

            /***********************************************************
            *
            * Wert in Runtime schreiben
            *
            **********************************************************/

            SetValueString(
                IPS_GetObjectIDByIdent(
                    $Ident . "_Value",
                    $RuntimeID
                ),
                $Value
            );
        }
        else
        {
            /***********************************************************
            *
            * Keine oder ungültige Variable
            *
            **********************************************************/

            SetValueString(
                IPS_GetObjectIDByIdent(
                    $Ident . "_Value",
                    $RuntimeID
                ),
                ""
            );
        }
    }

/*******************************************************************
 *
 * Documents
 *
 * Optionale Dokumentdefinitionen aus der DetailConfig.
 *
 * Fehlt der Documents-Block, bleibt die Funktion vollständig
 * rückwärtskompatibel und es passiert nichts.
 *
 ******************************************************************/

$Documents = $Config["Documents"] ?? [];

if (!is_array($Documents))
{
    $Documents = [];
}


/*******************************************************************
 *
 * Dokumente prüfen
 *
 ******************************************************************/

foreach ($Documents as $Document)
{
    $Label = $Document["Label"] ?? "";
    $URL   = $Document["URL"] ?? "";
    $Bookmark = $Document["Bookmark"] ?? "";
    $Page     = $Document["Page"] ?? 0;

    /***************************************************************
     *
     * Nur gültige Dokumentdefinitionen weiterverarbeiten.
     *
     ***************************************************************/

    if ($URL == "")
    {
        continue;
    }

    /***************************************************************
     *
     * Bookmark und Page sind optional.
     *
     * Derzeit werden die Werte nur aus der JSON gelesen.
     * Die eigentliche Anzeige erfolgt später über den
     * HW20_DocumentViewer.
     *
     ***************************************************************/
/*
    IPS_LogMessage(
        "HW20",
        "Document: ".
        "Label=[".$Label."] ".
        "URL=[".$URL."] ".
        "Bookmark=[".$Bookmark."] ".
        "Page=[".$Page."]"
    );
*/    
}

}

/***********************************************************************
 *
 *  HW20_RefreshDetail()
 *
 *  Aktualisiert die aktuell angezeigte Detailseite.
 *
 *  Interface_ID
 *      = ID der Button-Visu-Schnittstelle
 *
 *  CurrentSource_ID
 *      = aktuelle Istwert-/Source-Variable
 *
 *  ShowDetailPage
 *      = TRUE  -> Detailseite aktiv, Refresh durchführen
 *      = FALSE -> keine Detailseite, nichts tun
 *
 **********************************************************************/

function HW20_RefreshDetail()
{

    /*******************************************************************
     *
     * Detailseite überhaupt sichtbar?
     *
     ******************************************************************/

    if (!GetValueBoolean(HW20_DETAIL_VISIBLE))
    {
        return false;
    }


    /*******************************************************************
     *
     * Framework
     *
     ******************************************************************/

    $FrameworkID = 30961;


    /*******************************************************************
     *
     * Detail_Runtime ermitteln
     *
     ******************************************************************/

    $RuntimeID = IPS_GetObjectIDByIdent(
        HW20_IDENT_DETAIL_RUNTIME,
        $FrameworkID
    );

    if ($RuntimeID === false)
    {
        IPS_LogMessage(
            "HW20",
            "Refresh: Detail_Runtime nicht gefunden. FrameworkID=".$FrameworkID
        );

        return false;
    }


    /*******************************************************************
     *
     * Aktuelle Button-Visu-Schnittstelle ermitteln
     *
     * Interface_ID enthält die ID der Schnittstelle,
     * über die die aktuelle Detailseite aufgerufen wurde.
     *
     ******************************************************************/

    $InterfaceSourceID = IPS_GetObjectIDByIdent(
        "Interface_ID",
        $RuntimeID
    );

    if ($InterfaceSourceID === false)
    {
        IPS_LogMessage(
            "HW20",
            "Refresh: Interface_ID nicht gefunden."
        );

        return false;
    }


    $InterfaceID = GetValueInteger(
        $InterfaceSourceID
    );


    /*******************************************************************
     *
     * Gültige InterfaceID?
     *
     ******************************************************************/

    if ($InterfaceID <= 0)
    {
        IPS_LogMessage(
            "HW20",
            "Refresh: Keine gültige InterfaceID."
        );

        return false;
    }


    /*******************************************************************
     *
     * DetailConfig der aktuell aktiven Button-Visu-Schnittstelle
     * laden
     *
     ******************************************************************/

    $Config = HW20_OpenDetailPage(
        $InterfaceID
    );


    if ($Config === false)
    {
        IPS_LogMessage(
            "HW20",
            "Refresh: DetailConfig konnte nicht geladen werden. ".
            "InterfaceID=".$InterfaceID
        );

        return false;
    }


    /*******************************************************************
     *
     * Runtime komplett neu laden
     *
     * Dadurch werden aktualisiert:
     *
     * - Header
     * - Current
     * - State
     * - Trigger
     * - SetPoint
     * - Fields
     * - Show_XXX
     * - Validation
     *
     ******************************************************************/

    HW20_LoadDetailRuntime(
        $FrameworkID,
        $Config
    );


    return true;
}


/*******************************************************************
 *
 * HW20_SetPointAction
 *
 * Zentrale Action-Verarbeitung für alle SetPoint-Eingabetypen
 *
 * Toggle  -> RequestAction()
 * Text    -> SetValueString()
 * Value   -> HW20_SetPointNumber()
 * Slider  -> HW20_SetPointNumber()
 * Time    -> Stunden-/Minutenvariable auswerten
 *
 ******************************************************************/
function HW20_SetPointAction(
    int $RuntimeID,
    $Value,
    int $ActionVariableID
)
{
    /***************************************************************
     *
     * InputType ermitteln
     *
     ***************************************************************/

    $InputTypeID = IPS_GetObjectIDByIdent(
        "SetPoint_Input_Type",
        $RuntimeID
    );

    if ($InputTypeID === false)
    {
        IPS_LogMessage(
            "HW20",
            "SetPointAction: SetPoint_Input_Type nicht gefunden."
        );

        return false;
    }

    $InputType = GetValueString(
        $InputTypeID
    );

    /***************************************************************
     *
     * Zielvariable ermitteln
     *
     ***************************************************************/

    $SourceID = IPS_GetObjectIDByIdent(
        "SetPointSource_ID",
        $RuntimeID
    );

    if ($SourceID === false)
    {
        IPS_LogMessage(
            "HW20",
            "SetPointAction: SetPointSource_ID nicht gefunden."
        );

        return false;
    }

    $TargetID = GetValueInteger(
        $SourceID
    );

    if ($TargetID <= 0)
    {
        IPS_LogMessage(
            "HW20",
            "SetPointAction: Keine gültige Zielvariable."
        );

        return false;
    }

    /***************************************************************
     *
     * Eingabetyp verarbeiten
     *
     ***************************************************************/

    switch ($InputType)
    {
        /***********************************************************
         *
         * Toggle
         *
         **********************************************************/

        case "Toggle":

            RequestAction(
                $TargetID,
                (bool)$Value
            );

            SetValueBoolean(
                $ActionVariableID,
                (bool)$Value
            );

            HW20_RefreshDetail();

            return true;


        /***********************************************************
         *
         * Text
         *
         **********************************************************/

        case "Text":

            SetValueString(
                $TargetID,
                (string)$Value
            );

            SetValueString(
                $ActionVariableID,
                (string)$Value
            );

            HW20_RefreshDetail();

            return true;


        /***********************************************************
         *
         * Numerisch
         *
         **********************************************************/

        case "Value":

            return HW20_SetPointNumber(
                $RuntimeID,
                $Value
            );


        case "Slider":

            return HW20_SetPointNumber(
                $RuntimeID,
                $Value
            );


        /***********************************************************
         *
         * Zeit
         *
         **********************************************************/

case "Time":

    $ActionIdent = IPS_GetObject(
        $ActionVariableID
    )["ObjectIdent"];

    $HourID = IPS_GetObjectIDByIdent(
        "SetPoint_Value_TimeStd",
        $RuntimeID
    );

    $MinuteID = IPS_GetObjectIDByIdent(
        "SetPoint_Value_TimeMin",
        $RuntimeID
    );

    if (
        $HourID === false ||
        $MinuteID === false
    )
    {
        IPS_LogMessage(
            "HW20",
            "SetPointAction: Zeitvariablen nicht gefunden."
        );

        return false;
    }

    $Hour = GetValueInteger(
        $HourID
    );

    $Minute = GetValueInteger(
        $MinuteID
    );

    /***************************************************************
     *
     * Stunde
     *
     ***************************************************************/

    if ($ActionIdent == "SetPoint_Value_TimeStd")
    {
        $Hour = (int)$Value;

        if ($Hour < 0)
        {
            $Hour = 0;
        }

        if ($Hour > 23)
        {
            $Hour = 23;
        }

        SetValueInteger(
            $HourID,
            $Hour
        );
    }

    /***************************************************************
     *
     * Minute
     *
     ***************************************************************/

    elseif ($ActionIdent == "SetPoint_Value_TimeMin")
    {
        $Minute = (int)$Value;

        if ($Minute < 0)
        {
            $Minute = 0;
        }

        if ($Minute > 59)
        {
            $Minute = 59;
        }

        SetValueInteger(
            $MinuteID,
            $Minute
        );
    }

    else
    {
        IPS_LogMessage(
            "HW20",
            "SetPointAction: Unbekannte Zeitvariable. ".
            "Ident=".$ActionIdent
        );

        return false;
    }

    /***************************************************************
     *
     * Alten Timestamp lesen
     *
     ***************************************************************/

    $OldTimestamp = GetValueInteger(
        $TargetID
    );

    /***************************************************************
     *
     * Neuen Timestamp erzeugen
     *
     ***************************************************************/

    $Timestamp = mktime(
        $Hour,
        $Minute,
        0,
        date("n", $OldTimestamp),
        date("j", $OldTimestamp),
        date("Y", $OldTimestamp)
    );

    /***************************************************************
     *
     * Zielvariable schreiben
     *
     ***************************************************************/

    SetValueInteger(
        $TargetID,
        $Timestamp
    );

    HW20_RefreshDetail();

    return true;


        /***********************************************************
         *
         * Unbekannter InputType
         *
         **********************************************************/

        default:

            IPS_LogMessage(
                "HW20",
                "SetPointAction: Unbekannter InputType '" .
                $InputType .
                "'."
            );

            return false;
    }
}


/***********************************************************************
 *
 * HW20_SetPointNumber()
 *
 * Generisches Schreiben numerischer SetPoint-Werte.
 *
 * Unterstützt:
 *
 *   Integer
 *   Float
 *
 * Der InputType (Slider / Value) spielt keine Rolle.
 *
 * Die Zielvariable wird über SetPointSource_ID ermittelt.
 *
 **********************************************************************/



function HW20_SetPointNumber(int $RuntimeID, $Value)
{
    $SourceID = IPS_GetObjectIDByIdent(
        "SetPointSource_ID",
        $RuntimeID
    );

    if ($SourceID === false)
    {
        IPS_LogMessage(
            "HW20",
            "SetPointNumber: SetPointSource_ID nicht gefunden."
        );

        return false;
    }

    $TargetID = GetValueInteger($SourceID);

    if ($TargetID <= 0)
    {
        IPS_LogMessage(
            "HW20",
            "SetPointNumber: Keine gültige Zielvariable."
        );

        return false;
    }

    $VariableType = IPS_GetVariable(
        $TargetID
    )["VariableType"];

    $MinID = IPS_GetObjectIDByIdent(
        "SetPoint_Min",
        $RuntimeID
    );

    $MaxID = IPS_GetObjectIDByIdent(
        "SetPoint_Max",
        $RuntimeID
    );

    $StepID = IPS_GetObjectIDByIdent(
        "SetPoint_Step",
        $RuntimeID
    );

    $Min  = GetValueFloat($MinID);
    $Max  = GetValueFloat($MaxID);
    $Step = GetValueFloat($StepID);

    $Value = (float)$Value;

    if ($Value < $Min)
    {
        $Value = $Min;
    }

    if ($Value > $Max)
    {
        $Value = $Max;
    }

    if ($Step > 0)
    {
        $Value =
            $Min +
            round(
                ($Value - $Min) / $Step
            ) * $Step;
    }

    if ($Value < $Min)
    {
        $Value = $Min;
    }

    if ($Value > $Max)
    {
        $Value = $Max;
    }

    switch ($VariableType)
    {
        case 1:
            $Value = (int)round($Value);
            break;

        case 2:
            $Value = (float)$Value;
            break;

        default:
            IPS_LogMessage(
                "HW20",
                "SetPointNumber: Zielvariable ".$TargetID.
                " ist weder Integer noch Float."
            );

            return false;
    }

    RequestAction($TargetID, $Value);//geaendert am 20.10.2026...vor wurde über SetValue... im jeweilige case die Variable gesetzt..

    HW20_RefreshDetail();

    return true;
}




/***********************************************************************
 *
 * HW20_SetValueIfChanged()
 *
 * Pruefen auf Wertanderungen.
 *
 * Verglichen wird aktueller Wert mit zuletzt in der Visu vorhandenem
 *
 **********************************************************************/
function HW20_SetValueIfChanged(int $VariableID, $Value)
{
    if ($VariableID <= 0)
    {
        return false;
    }

    if (!IPS_VariableExists($VariableID))
    {
        return false;
    }

    $VariableType = IPS_GetVariable(
        $VariableID
    )["VariableType"];

    switch ($VariableType)
    {
        case 0:

            if (GetValueBoolean($VariableID) !== (bool)$Value)
            {
                SetValueBoolean(
                    $VariableID,
                    (bool)$Value
                );

                return true;
            }

            break;


        case 1:

            if (GetValueInteger($VariableID) !== (int)$Value)
            {
                SetValueInteger(
                    $VariableID,
                    (int)$Value
                );

                return true;
            }

            break;


        case 2:

            if (GetValueFloat($VariableID) != (float)$Value)
            {
                SetValueFloat(
                    $VariableID,
                    (float)$Value
                );

                return true;
            }

            break;


        case 3:

            if (GetValueString($VariableID) !== (string)$Value)
            {
                SetValueString(
                    $VariableID,
                    (string)$Value
                );

                return true;
            }

            break;
    }

    return false;
}