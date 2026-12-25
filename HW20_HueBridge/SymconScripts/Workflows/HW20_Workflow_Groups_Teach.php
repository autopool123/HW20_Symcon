<?php
/**
 * ============================================================================
 * HW20 WORKFLOW – GROUPS / TEACH
 * ============================================================================
 *
 * Version: 1.1
 *
 * Zweck:
 *   Verbindet die vorhandene HW20-Gruppenverwaltung mit den bereits
 *   implementierten Teach-Schnittstellen von HW20_HueBridge.
 *
 * Ablauf:
 *   1. Vorhandene HW20-Gruppen lesen.
 *   2. Konfigurierte Gruppe anhand ihres Namens finden.
 *   3. Optional: Gruppe anlegen, falls sie noch nicht existiert.
 *   4. Optional: konfigurierte Mitglieder einzeln und idempotent hinzufügen.
 *   5. Gruppen über teach_groups auflösen.
 *   6. Teilnehmer-Stammdaten über prepare_teach_participants lesen.
 *   7. Aktuelle Hue-Zustände über read_teach_states live lesen.
 *   8. Optional: Szene mit teach_hue_scene in eine Szenenvariable schreiben.
 *   9. Optional: gespeicherte Szene mit apply_scene im Modus dry_run prüfen.
 *
 * Sicherheit:
 *   - Standardmäßig werden keine Gruppen angelegt und keine Mitglieder geändert.
 *   - SetMembers() wird bewusst nicht verwendet, da es die gesamte Liste ersetzt.
 *   - Der Szenen-Teach ist standardmäßig deaktiviert, da er Szenendaten ändert.
 *   - read_teach_states verwendet GET.
 *   - Apply läuft standardmäßig nur als dry_run und löst keine Schaltbefehle aus.
 *   - execute ist in diesem Workflow bewusst nicht freigegeben.
 *
 * Vor der Ausführung die Konfiguration prüfen.
 * ============================================================================
 */

declare(strict_types=1);

require_once '/var/lib/symcon/modules/HW20_Symcon/libs/HW20_GroupManager.php';


/* ============================================================================
 * 01 – KONFIGURATION
 * ========================================================================== */

// HW20_HueBridge-Instanz (Beispiel: PENTHAUS).
$BridgeInstanceID = 51040;
$BridgeKey        = 'PENTHAUS';

// Symcon-Kategorie, unter der HW20-Gruppen liegen.
$GroupParentID = 42949;

// Bestehende Gruppe, die für diesen Workflow verwendet werden soll.
// Der Name wird unterhalb von GroupParentID gesucht.
$GroupName = 'HW20_Testgruppe2';

// Nur bei true wird eine fehlende Gruppe angelegt.
$CreateGroupIfMissing = false;

// Mitglieder, die optional einzeln ergänzt werden sollen.
// Format: ['object_id' => <Symcon-ID>, 'type' => HW20_MEMBER_TYPE_*]
// Beispiel:
// $MembersToAdd = [
//     ['object_id' => 35301, 'type' => HW20_MEMBER_TYPE_HUE_LIGHT],
//     ['object_id' => 33841, 'type' => HW20_MEMBER_TYPE_KNX_SWITCH]
// ];
$MembersToAdd = [];

// Nur bei true wird ein Szenen-Teach ausgeführt und die Szenenvariable geändert.
// Vorher unbedingt SceneVariableID, SceneName und SceneSlot kontrollieren.
$RunSceneTeach = false;
$SceneVariableID = 25905;
$SceneName       = 'HW20_Workflow_Test';
$SceneSlot       = 2;

// Apply zunächst ausschließlich als Dry-Run ausführen.
$RunApplyDryRun = true;


/* ============================================================================
 * 02 – HILFSFUNKTIONEN
 * ========================================================================== */

function HW20_WorkflowPrint(string $Title, $Data): void
{
    echo "\n====================================================\n";
    echo $Title . "\n";
    echo "====================================================\n";

    if (is_string($Data)) {
        echo $Data . "\n";
        return;
    }

    echo json_encode(
        $Data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) . "\n";
}

/**
 * Führt genau einen APIRequest aus und liefert die dekodierte APIResponse.
 */
function HW20_WorkflowAPIRequest(
    int $BridgeInstanceID,
    string $BridgeKey,
    string $Command,
    $Payload
): array {
    $Request = [
        'bridge' => $BridgeKey,
        $Command => $Payload
    ];

    $RequestJSON = json_encode(
        $Request,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $RequestID = IPS_GetObjectIDByIdent('APIRequest', $BridgeInstanceID);
    $ResponseID = IPS_GetObjectIDByIdent('APIResponse', $BridgeInstanceID);

    IPS_RequestAction($BridgeInstanceID, 'APIRequest', $RequestJSON);

    $ResponseJSON = GetValueString($ResponseID);
    $Response = json_decode($ResponseJSON, true, 512, JSON_THROW_ON_ERROR);

    HW20_WorkflowPrint('REQUEST: ' . $Command, $Request);
    HW20_WorkflowPrint('RESPONSE: ' . $Command, $Response);

    if (!is_array($Response) || empty($Response['ok'])) {
        throw new RuntimeException(
            'API-Aufruf "' . $Command . '" war nicht erfolgreich: '
            . (string)($Response['error'] ?? 'Unbekannter Fehler')
        );
    }

    return $Response;
}


/* ============================================================================
 * 03 – GRUPPE ERMITTELN / OPTIONAL ANLEGEN
 * ========================================================================== */

try {
    $GroupManager = new HW20_GroupManager();

    $AllGroups = $GroupManager->GetAllGroups();
    HW20_WorkflowPrint('VORHANDENE HW20-GRUPPEN', $AllGroups);

    $GroupID = $GroupManager->GroupNameExists($GroupParentID, $GroupName);

    if ($GroupID === false) {
        if (!$CreateGroupIfMissing) {
            throw new RuntimeException(
                'Die Gruppe "' . $GroupName . '" wurde nicht gefunden. '
                . 'CreateGroupIfMissing ist false; es wurde nichts angelegt.'
            );
        }

        $GroupID = $GroupManager->CreateGroup(
            $GroupParentID,
            $GroupName,
            []
        );

        echo "Gruppe angelegt: " . $GroupName . " (ID " . $GroupID . ")\n";
    } else {
        echo "Gruppe gefunden: " . $GroupName . " (ID " . $GroupID . ")\n";
    }

    /* ========================================================================
     * 04 – OPTIONAL: MITGLIEDER ERGÄNZEN
     * ====================================================================== */

    foreach ($MembersToAdd as $Member) {
        if (
            !isset($Member['object_id'], $Member['type'])
            || !is_int($Member['object_id'])
            || !is_string($Member['type'])
        ) {
            throw new InvalidArgumentException(
                'Ungültiger Mitgliederdatensatz in MembersToAdd.'
            );
        }

        $Added = $GroupManager->AddMember(
            $GroupID,
            $Member['object_id'],
            $Member['type']
        );

        echo 'Mitglied ' . $Member['object_id'] . ': '
            . ($Added ? 'hinzugefügt' : 'bereits vorhanden')
            . "\n";
    }

    $GroupData = $GroupManager->GetGroupData($GroupID);
    HW20_WorkflowPrint('GRUPPENDATEN NACH KONFIGURATION', $GroupData);

    $GroupIDs = [$GroupID];

    /* ========================================================================
     * 05 – TEACH-GRUPPEN AUFLÖSEN
     * ====================================================================== */

    HW20_WorkflowAPIRequest(
        $BridgeInstanceID,
        $BridgeKey,
        'teach_groups',
        $GroupIDs
    );

    /* ========================================================================
     * 06 – TEACH-TEILNEHMER VORBEREITEN
     * ====================================================================== */

    HW20_WorkflowAPIRequest(
        $BridgeInstanceID,
        $BridgeKey,
        'prepare_teach_participants',
        $GroupIDs
    );

    /* ========================================================================
     * 07 – AKTUELLE HUE-ZUSTÄNDE LESEN (GET)
     * ====================================================================== */

    HW20_WorkflowAPIRequest(
        $BridgeInstanceID,
        $BridgeKey,
        'read_teach_states',
        $GroupIDs
    );

    /* ========================================================================
     * 08 – OPTIONAL: SZENE TEACHEN
     * ====================================================================== */

    if ($RunSceneTeach) {
        HW20_WorkflowAPIRequest(
            $BridgeInstanceID,
            $BridgeKey,
            'teach_hue_scene',
            [
                'scene_variable_id' => $SceneVariableID,
                'group_ids' => $GroupIDs,
                'scene_name' => $SceneName,
                'slot' => $SceneSlot
            ]
        );
    } else {
        echo "\nSzenen-Teach übersprungen (RunSceneTeach = false).\n";
    }

    /* ========================================================================
     * 09 – OPTIONAL: APPLY-PLAN ERSTELLEN (AUSSCHLIESSLICH DRY_RUN)
     * ====================================================================== */

    if ($RunApplyDryRun) {
        HW20_WorkflowAPIRequest(
            $BridgeInstanceID,
            $BridgeKey,
            'apply_scene',
            [
                'scene_variable_id' => $SceneVariableID,
                'slot' => $SceneSlot,
                'mode' => 'dry_run'
            ]
        );
    } else {
        echo "\nApply-Dry-Run übersprungen (RunApplyDryRun = false).\n";
    }

    echo "\nHW20 Groups/Teach/Apply-Dry-Run-Workflow erfolgreich beendet.\n";

} catch (Throwable $Exception) {
    echo "\nWORKFLOW-ABBRUCH: " . $Exception->getMessage() . "\n";
    throw $Exception;
}
