<?php

/**
 * HW20 WORKFLOW – MIGRATION DER ZENTRALEN HUE-DATEN
 *
 * Zweck:
 *   Übernimmt bestehende HueInventory- und HueCapabilities-Daten aus den
 *   bisherigen HW20_HueBridge-Instanzen in die zentrale HW20_Core-Instanz.
 *
 * Sicherheitsprinzip:
 *   - Standardmäßig nur Dry-Run.
 *   - Alle nichtleeren Bridge-Kopien müssen je Datentyp bytegenau identisch sein.
 *   - Bei widersprüchlichen Kopien wird nichts geschrieben.
 *   - Bereits gefüllte Core-Variablen werden nur akzeptiert, wenn sie identisch sind.
 *   - Die alten Bridge-Variablen werden niemals gelöscht oder verändert.
 */

$Execute = false; // Erst nach erfolgreichem Dry-Run ausdrücklich auf true setzen.

$CoreModuleID = '{9B403F7F-29CA-4EF8-263E-DD8F896F56E8}';
$BridgeModuleID = '{17F063A6-7590-88F0-CE2E-9AD735D8B1E8}';
$DataIdents = ['HueInventory', 'HueCapabilities'];

$CoreInstances = IPS_GetInstanceListByModuleID($CoreModuleID);
if (count($CoreInstances) !== 1) {
    throw new RuntimeException(
        'Es muss genau eine HW20_Core-Instanz vorhanden sein. Gefunden: '
        . count($CoreInstances)
    );
}
$CoreInstanceID = $CoreInstances[0];

$BridgeInstances = IPS_GetInstanceListByModuleID($BridgeModuleID);
if (count($BridgeInstances) === 0) {
    throw new RuntimeException('Es wurden keine HW20_HueBridge-Instanzen gefunden.');
}

$Migration = [];
$Errors = [];

foreach ($DataIdents as $Ident) {
    $Sources = [];

    foreach ($BridgeInstances as $BridgeInstanceID) {
        $VariableID = @IPS_GetObjectIDByIdent($Ident, $BridgeInstanceID);
        if ($VariableID === false) {
            continue;
        }

        $Value = GetValueString($VariableID);
        if (trim($Value) !== '') {
            $Sources[$BridgeInstanceID] = $Value;
        }
    }

    $UniqueValues = array_values(array_unique(array_values($Sources), SORT_STRING));
    if (count($UniqueValues) > 1) {
        $Errors[] = $Ident . ': Die bisherigen Bridge-Variablen enthalten unterschiedliche Daten.';
        continue;
    }

    if (count($UniqueValues) === 0) {
        $Errors[] = $Ident . ': Keine nichtleere Quelldatei/Variable gefunden.';
        continue;
    }

    $TargetID = @IPS_GetObjectIDByIdent($Ident, $CoreInstanceID);
    if ($TargetID === false) {
        $Errors[] = $Ident . ': Zentrale Core-Variable fehlt. Core-Modul zuerst aktualisieren und ApplyChanges ausführen.';
        continue;
    }

    $TargetValue = GetValueString($TargetID);
    $SourceValue = $UniqueValues[0];

    if (trim($TargetValue) !== '' && $TargetValue !== $SourceValue) {
        $Errors[] = $Ident . ': Die zentrale Core-Variable ist bereits gefüllt und weicht von den Bridge-Daten ab.';
        continue;
    }

    $Migration[$Ident] = [
        'target_id' => $TargetID,
        'value' => $SourceValue,
        'source_instances' => array_keys($Sources),
        'already_equal' => $TargetValue === $SourceValue
    ];
}

if (count($Errors) > 0) {
    echo "MIGRATION ABGEBROCHEN – ES WURDE NICHTS GESCHRIEBEN.\n";
    foreach ($Errors as $Error) {
        echo '- ' . $Error . "\n";
    }
    return;
}

echo "MIGRATIONSPRÜFUNG ERFOLGREICH\n";
foreach ($Migration as $Ident => $Entry) {
    echo $Ident
        . ': Quellen=' . implode(',', $Entry['source_instances'])
        . ', Ziel=' . $Entry['target_id']
        . ', bereits identisch=' . ($Entry['already_equal'] ? 'ja' : 'nein')
        . "\n";
}

if (!$Execute) {
    echo "DRY-RUN: Es wurden keine Werte geschrieben. Nach Prüfung Execute=true setzen und erneut ausführen.\n";
    return;
}

$PreviousValues = [];
foreach ($Migration as $Ident => $Entry) {
    $PreviousValues[$Ident] = GetValueString($Entry['target_id']);
}

try {
    foreach ($Migration as $Ident => $Entry) {
        if (!$Entry['already_equal']) {
            if (!SetValueString($Entry['target_id'], $Entry['value'])) {
                throw new RuntimeException($Ident . ': Schreiben der zentralen Variable fehlgeschlagen.');
            }
        }
    }
} catch (Throwable $Exception) {
    foreach ($Migration as $Ident => $Entry) {
        SetValueString($Entry['target_id'], $PreviousValues[$Ident]);
    }
    throw new RuntimeException(
        'Migration fehlgeschlagen; vorherige Core-Werte wurden wiederhergestellt: '
        . $Exception->getMessage()
    );
}

echo "MIGRATION ERFOLGREICH. Die bisherigen Bridge-Variablen wurden nicht verändert.\n";
