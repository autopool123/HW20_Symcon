<?php
/**
 * ============================================================================
 * HW20_TeachManager.php
 *
 * Koordiniert den Teach-Ablauf für HW20-Szenen.
 *
 * Liest ausgewählte HW20-Gruppen und bereitet deren Teilnehmer anhand
 * der vorhandenen Symcon-Stammdaten für den Teach vor.
 * Hue-Abfragen und Änderungen an Szenendaten sind noch nicht enthalten.
 *
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/../libs/HW20_GroupManager.php';

class HW20_TeachManager
{
    private HW20_GroupManager $GroupManager;

    public function __construct()
    {
        $this->GroupManager = new HW20_GroupManager();
    }

    /**
     * Liest die ausgewählten Gruppen und erstellt eine eindeutige
     * Teilnehmerliste.
     *
     * @param array $GroupIDs Positive Symcon-Objekt-IDs der HW20-Gruppen
     * @return array Strukturierte Gruppen- und Teilnehmerdaten
     */
    public function TeachGroups(array $GroupIDs): array
    {
        $Result = [
            'ok' => false,
            'groups' => [],
            'participants' => []
        ];

        if ($GroupIDs === []) {
            $Result['error'] = 'Es wurde keine Gruppen-ID übergeben.';
            return $Result;
        }

        $SeenGroupIDs = [];
        $Participants = [];

        try {
            foreach ($GroupIDs as $GroupObjectID) {
                if (!is_int($GroupObjectID) || $GroupObjectID <= 0) {
                    throw new InvalidArgumentException(
                        'Jede Gruppen-ID muss eine positive Integer-Objekt-ID sein.'
                    );
                }

                if (isset($SeenGroupIDs[$GroupObjectID])) {
                    throw new InvalidArgumentException(
                        'Die Gruppen-ID ' . $GroupObjectID . ' wurde mehrfach übergeben.'
                    );
                }

                $SeenGroupIDs[$GroupObjectID] = true;

                $GroupData = $this->GroupManager->GetGroupData($GroupObjectID);

                $Result['groups'][] = [
                    'group_id' => $GroupObjectID,
                    'group_name' => $GroupData['group_name'],
                    'members' => $GroupData['members']
                ];

                foreach ($GroupData['members'] as $Member) {
                    $MemberObjectID = $Member['object_id'];

                    if (isset($Participants[$MemberObjectID])) {
                        if ($Participants[$MemberObjectID]['type'] !== $Member['type']) {
                            throw new RuntimeException(
                                'Das Objekt ' . $MemberObjectID .
                                ' ist in den ausgewählten Gruppen mit unterschiedlichen Typen eingetragen.'
                            );
                        }

                        $Participants[$MemberObjectID]['group_ids'][] = $GroupObjectID;
                        continue;
                    }

                    $Participants[$MemberObjectID] = [
                        'object_id' => $MemberObjectID,
                        'type' => $Member['type'],
                        'group_ids' => [$GroupObjectID]
                    ];
                }
            }

            $Result['participants'] = array_values($Participants);
            $Result['ok'] = true;

        } catch (Throwable $Exception) {
            $Result['groups'] = [];
            $Result['participants'] = [];
            $Result['error'] = $Exception->getMessage();
        }

        return $Result;
    }
    /**
     * Bereitet die aufgelösten HW20-Gruppenteilnehmer für den Teach vor.
     *
     * Es werden ausschließlich vorhandene Symcon-Stammdaten gelesen.
     * Es erfolgen keine Hue-API-Aufrufe und keine Änderungen an Szenendaten.
     *
     * HUE_LIGHT:
     *   Liest die HueData des zugehörigen Hue-Objekts und bildet daraus
     *   die technische Ressourcenzuordnung für den späteren Teach.
     *
     * HUE_SENSOR und KNX_SWITCH:
     *   Bleiben typisiert erhalten. Ihre konkrete Überführung in die
     *   Szenenstruktur wird separat behandelt, da sie nicht dem
     *   Hue-Licht-Schema entsprechen.
     *
     * @param array $GroupIDs Symcon-IDs der ausgewählten HW20-Gruppen
     * @return array
     */
    public function PrepareTeachParticipants(array $GroupIDs): array
    {
        $Result = $this->TeachGroups($GroupIDs);

        if (empty($Result['ok'])) {
            return $Result;
        }

        $Result['hue_participants'] = [];
        $Result['deferred_participants'] = [];
        $Result['errors'] = [];

        foreach ($Result['participants'] as $Participant) {
            $ObjectID = $Participant['object_id'];
            $Type = $Participant['type'];

            try {
                $Object = @IPS_GetObject($ObjectID);

                if (!is_array($Object)) {
                    throw new RuntimeException(
                        'Symcon-Objekt ' . $ObjectID . ' existiert nicht mehr.'
                    );
                }

                if ($Type === HW20_MEMBER_TYPE_HUE_LIGHT) {
                    if (($Object['ObjectType'] ?? null) !== OBJECTTYPE_CATEGORY) {
                        throw new RuntimeException(
                            'HUE_LIGHT muss auf ein Kategorieobjekt zeigen.'
                        );
                    }

                    $HueDataID = @IPS_GetObjectIDByIdent('HueData', $ObjectID);

                    if ($HueDataID === false) {
                        throw new RuntimeException(
                            'HueData fehlt im Hue-Objekt ' . $ObjectID . '.'
                        );
                    }

                    $HueData = json_decode(GetValueString($HueDataID), true);

                    if (!is_array($HueData)) {
                        throw new RuntimeException(
                            'HueData des Objekts ' . $ObjectID . ' enthält kein gültiges JSON.'
                        );
                    }

                    $BridgeKey = strtoupper(trim((string)($HueData['bridge'] ?? '')));

                    if ($BridgeKey === '') {
                        throw new RuntimeException(
                            'Bridge-Key fehlt in der HueData des Objekts ' . $ObjectID . '.'
                        );
                    }

                    // Einzelnes Hue-Licht
                    if (!empty($HueData['light_rid'])) {
                        $LightRID = trim((string)$HueData['light_rid']);

                        $Result['hue_participants'][] = [
                            'object_id' => $ObjectID,
                            'id_Symcon' => $ObjectID,
                            'type' => $Type,
                            'group_ids' => $Participant['group_ids'],
                            'name' => (string)($HueData['name'] ?? IPS_GetName($ObjectID)),
                            'bridge_key' => $BridgeKey,
                            'resource_type' => 'light',
                            'uniqueid' => $LightRID,
                            'uniqueRefId' => $LightRID,
                            'grouped_light_id' => null
                        ];

                        continue;
                    }

                    // Hue-Raum oder Hue-Zone
                    $GroupResourceType = strtolower(
                        trim((string)($HueData['resource_type'] ?? ''))
                    );

                    if (in_array($GroupResourceType, ['room', 'zone'], true)) {
                        $ResourceID = trim((string)($HueData['resource_id'] ?? ''));
                        $GroupedLightID = trim((string)($HueData['grouped_light_id'] ?? ''));
                        $Reference = $HueData['reference'] ?? [];
                        $ReferenceRID = is_array($Reference)
                            ? trim((string)($Reference['light_rid'] ?? ''))
                            : '';

                        if ($ResourceID === '' || $GroupedLightID === '') {
                            throw new RuntimeException(
                                'Resource-ID oder grouped_light_id fehlt in der HueData des Objekts '
                                . $ObjectID . '.'
                            );
                        }

                        if ($GroupResourceType === 'zone') {
                            $SceneResourceType = 'zone';
                            $UniqueID = $ResourceID;
                        } else {
                            // Die bisherige Szenenlogik adressiert Räume über grouped_light.
                            $SceneResourceType = 'grouped_light';
                            $UniqueID = $GroupedLightID;
                        }

                        $Prepared = [
                            'object_id' => $ObjectID,
                            'id_Symcon' => $ObjectID,
                            'type' => $Type,
                            'group_ids' => $Participant['group_ids'],
                            'name' => (string)($HueData['name'] ?? IPS_GetName($ObjectID)),
                            'bridge_key' => $BridgeKey,
                            'resource_type' => $SceneResourceType,
                            'uniqueid' => $UniqueID,
                            'uniqueRefId' => $ReferenceRID,
                            'grouped_light_id' => $GroupedLightID
                        ];

                        if ($ReferenceRID === '') {
                            $Prepared['warning'] =
                                'In der HueData ist noch keine Referenzlampe hinterlegt.';
                        }

                        $Result['hue_participants'][] = $Prepared;
                        continue;
                    }

                    throw new RuntimeException(
                        'HueData des Objekts ' . $ObjectID .
                        ' enthält weder light_rid noch einen unterstützten Gruppentyp.'
                    );
                }

                if ($Type === HW20_MEMBER_TYPE_HUE_SENSOR) {
                    if (($Object['ObjectType'] ?? null) !== OBJECTTYPE_CATEGORY) {
                        throw new RuntimeException(
                            'HUE_SENSOR muss auf ein Kategorieobjekt zeigen.'
                        );
                    }

                    $Result['deferred_participants'][] = [
                        'object_id' => $ObjectID,
                        'type' => $Type,
                        'group_ids' => $Participant['group_ids'],
                        'name' => IPS_GetName($ObjectID),
                        'reason' => 'Die Sensor-Datenstruktur und ihre Szenenrolle sind noch nicht festgelegt.'
                    ];

                    continue;
                }

                if ($Type === HW20_MEMBER_TYPE_KNX_SWITCH) {
                    if (($Object['ObjectType'] ?? null) !== OBJECTTYPE_INSTANCE) {
                        throw new RuntimeException(
                            'KNX_SWITCH muss auf ein Symcon-Instanzobjekt zeigen.'
                        );
                    }

                    $Result['deferred_participants'][] = [
                        'object_id' => $ObjectID,
                        'type' => $Type,
                        'group_ids' => $Participant['group_ids'],
                        'name' => IPS_GetName($ObjectID),
                        'reason' => 'Die Zuordnung zur Szenenstruktur für KNX wird separat behandelt.'
                    ];

                    continue;
                }

                throw new RuntimeException(
                    'Nicht unterstützter HW20-Mitgliedertyp: ' . $Type
                );

            } catch (Throwable $Exception) {
                $Result['errors'][] = [
                    'object_id' => $ObjectID,
                    'type' => $Type,
                    'error' => $Exception->getMessage()
                ];
            }
        }

        $Result['ok'] = count($Result['errors']) === 0;
        $Result['partial'] =
            count($Result['deferred_participants']) > 0
            || count($Result['errors']) > 0;

        return $Result;
    }

}
