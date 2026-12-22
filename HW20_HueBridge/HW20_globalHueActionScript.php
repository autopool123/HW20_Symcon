<?php
/**
 * ============================================================================
 * HW20_globalHueActionScript
 *
 * Gemeinsames Aktionsskript für native Hue-Bedienvariablen.
 * Wird durch HW20_HueProvisioningManager in das vorhandene Symcon-Script
 * HW20_globalHueActionScript übertragen.
 *
 * Marker: HW20_GLOBAL_HUE_ACTION_V1
 * ============================================================================
 */

declare(strict_types=1);

const HW20_GLOBAL_HUE_ACTION_MARKER = 'HW20_GLOBAL_HUE_ACTION_V1';

function HW20_HueActionXYToRGB(float $X, float $Y): int
{
    if (
        !is_finite($X) || !is_finite($Y)
        || $X < 0.0 || $X > 1.0
        || $Y <= 0.0 || $Y > 1.0
        || ($X + $Y) > 1.0
    ) {
        throw new InvalidArgumentException('Ungültige CIE-XY-Koordinaten.');
    }

    // CIE xy nach XYZ; die Vorschau wird unabhängig von der Dimmstufe
    // als chromatische Farbe mit Y=1 berechnet.
    $Z = 1.0 - $X - $Y;
    $BigX = $X / $Y;
    $BigY = 1.0;
    $BigZ = $Z / $Y;

    // XYZ nach linear RGB (sRGB).
    $Red =  1.656492 * $BigX - 0.354851 * $BigY - 0.255038 * $BigZ;
    $Green = -0.707196 * $BigX + 1.655397 * $BigY + 0.036152 * $BigZ;
    $Blue = 0.051713 * $BigX - 0.121364 * $BigY + 1.011530 * $BigZ;

    $Maximum = max($Red, $Green, $Blue);
    if ($Maximum > 1.0) {
        $Red /= $Maximum;
        $Green /= $Maximum;
        $Blue /= $Maximum;
    }

    $Gamma = static function (float $Channel): int {
        $Channel = max(0.0, min(1.0, $Channel));
        $Corrected = $Channel <= 0.0031308
            ? 12.92 * $Channel
            : 1.055 * pow($Channel, 1.0 / 2.4) - 0.055;
        return (int)round(max(0.0, min(1.0, $Corrected)) * 255.0);
    };

    return ($Gamma($Red) << 16) | ($Gamma($Green) << 8) | $Gamma($Blue);
}

if (
    !isset($_IPS['SENDER'], $_IPS['VARIABLE'], $_IPS['VALUE'])
    || !in_array($_IPS['SENDER'], ['Action', 'WebFront'], true)
) {
    throw new RuntimeException('Das Hue-Aktionsskript wurde nicht durch eine Variablenaktion gestartet.');
}

$VariableID = (int)$_IPS['VARIABLE'];
$Value = $_IPS['VALUE'];

if ($VariableID <= 0 || !IPS_ObjectExists($VariableID)) {
    throw new RuntimeException('Ungültige auslösende Hue-Variable.');
}

$Variable = IPS_GetObject($VariableID);
$Ident = (string)($Variable['ObjectIdent'] ?? '');
$ObjectID = IPS_GetParent($VariableID);

if ($ObjectID <= 0 || !IPS_ObjectExists($ObjectID)) {
    throw new RuntimeException('Übergeordnetes Hue-Objekt wurde nicht gefunden.');
}

$HueDataID = @IPS_GetObjectIDByIdent('HueData', $ObjectID);
if ($HueDataID === false) {
    throw new RuntimeException('HueData fehlt am Hue-Objekt.');
}

$HueData = json_decode(GetValueString($HueDataID), true);
if (!is_array($HueData)) {
    throw new RuntimeException('HueData enthält kein gültiges JSON.');
}

// X/Y sind lokale Einstellwerte. Sie lösen keinen Hue-Schreibbefehl aus.
if ($Ident === 'Hue_Color_X' || $Ident === 'Hue_Color_Y') {
    if (!is_numeric($Value) || !is_finite((float)$Value) || (float)$Value < 0.0 || (float)$Value > 1.0) {
        throw new InvalidArgumentException('CIE-XY-Werte müssen zwischen 0 und 1 liegen.');
    }

    SetValueFloat($VariableID, (float)$Value);

    $XID = @IPS_GetObjectIDByIdent('Hue_Color_X', $ObjectID);
    $YID = @IPS_GetObjectIDByIdent('Hue_Color_Y', $ObjectID);
    $RGBID = @IPS_GetObjectIDByIdent('Hue_Color_RGB', $ObjectID);

    if ($XID !== false && $YID !== false && $RGBID !== false) {
        $RGB = HW20_HueActionXYToRGB(GetValueFloat($XID), GetValueFloat($YID));
        SetValueInteger($RGBID, $RGB);
    }
    return;
}

$Settings = [];

switch ($Ident) {
    case 'Hue_On':
        if (!is_bool($Value)) {
            throw new InvalidArgumentException('Ein/Aus erwartet einen Boolean-Wert.');
        }
        $Settings['on'] = $Value;
        break;

    case 'Hue_Brightness':
        if (!is_numeric($Value) || !is_finite((float)$Value) || (float)$Value < 0.0 || (float)$Value > 100.0) {
            throw new InvalidArgumentException('Helligkeit muss zwischen 0 und 100 liegen.');
        }
        $Settings['brightness'] = (float)$Value;
        break;

    case 'Hue_Mirek':
        if (!is_numeric($Value) || (int)$Value < 153 || (int)$Value > 500) {
            throw new InvalidArgumentException('Farbtemperatur muss zwischen 153 und 500 Mirek liegen.');
        }
        $ValidID = @IPS_GetObjectIDByIdent('Hue_MirekValid', $ObjectID);
        if ($ValidID !== false && !GetValueBoolean($ValidID)) {
            throw new RuntimeException('Die Hue-Lampe meldet keinen gültigen Farbtemperaturbereich.');
        }
        $Settings['mirek'] = (int)$Value;
        break;

    case 'Hue_Color_RGB':
        if (!is_int($Value) || $Value !== 1) {
            throw new InvalidArgumentException('Die RGB-Aktion erwartet den reservierten Commit-Wert 1.');
        }
        $XID = @IPS_GetObjectIDByIdent('Hue_Color_X', $ObjectID);
        $YID = @IPS_GetObjectIDByIdent('Hue_Color_Y', $ObjectID);
        if ($XID === false || $YID === false) {
            throw new RuntimeException('Die XY-Farbvariablen fehlen.');
        }
        $Settings['xy'] = [
            'x' => GetValueFloat($XID),
            'y' => GetValueFloat($YID)
        ];
        break;

    default:
        throw new RuntimeException('Nicht unterstützte Hue-Bedienvariable: ' . $Ident);
}

// Die bestehende Modulinstanz führt ausschließlich die zentrale Safe-Logik aus.
$ModuleID = '{17F063A6-7590-88F0-CE2E-9AD735D8B1E8}';
$Instances = IPS_GetInstanceListByModuleID($ModuleID);
if (!is_array($Instances) || count($Instances) !== 1) {
    throw new RuntimeException('Es muss genau eine HW20_HueBridge-Modulinstanz vorhanden sein.');
}
$InstanceID = (int)$Instances[0];
$ResponseID = @IPS_GetObjectIDByIdent('APIResponse', $InstanceID);
if ($ResponseID === false) {
    throw new RuntimeException('APIResponse-Variable der HW20_HueBridge fehlt.');
}

$Semaphore = 'HW20_HUE_ACTION_' . $InstanceID;
if (!IPS_SemaphoreEnter($Semaphore, 10000)) {
    throw new RuntimeException('Die Hue-Steuerung ist derzeit durch einen anderen Auftrag belegt.');
}

try {
    $Request = [
        'set_power_safe' => [
            'object_id' => $ObjectID,
            'settings' => $Settings
        ]
    ];
    $JSON = json_encode($Request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($JSON === false || !IPS_RequestAction($InstanceID, 'APIRequest', $JSON)) {
        throw new RuntimeException('Der sichere Hue-Steuerungsauftrag konnte nicht an das Modul übergeben werden.');
    }

    $Result = json_decode(GetValueString($ResponseID), true);
    if (!is_array($Result) || empty($Result['ok'])) {
        $Message = is_array($Result)
            ? (string)($Result['error'] ?? $Result['hue']['error'] ?? 'Hue-Steuerung fehlgeschlagen.')
            : 'Das Modul lieferte keine gültige Steuerungsantwort.';
        throw new RuntimeException($Message);
    }

    // Bedienvariablen erst nach bestätigtem Safe-Ergebnis aktualisieren.
    if ($Ident !== 'Hue_Color_RGB') {
        match ($Ident) {
            'Hue_On' => SetValueBoolean($VariableID, (bool)$Value),
            'Hue_Brightness' => SetValueFloat($VariableID, (float)($Result['effective_settings']['brightness'] ?? $Result['hue']['effective_settings']['brightness'] ?? $Value)),
            'Hue_Mirek' => SetValueInteger($VariableID, (int)($Result['effective_settings']['mirek'] ?? $Result['hue']['effective_settings']['mirek'] ?? $Value)),
            default => null
        };
    }
} finally {
    IPS_SemaphoreLeave($Semaphore);
}
