<?php
/**
 * ============================================================================
 * HW20_TeachManager.php
 *
 * Koordiniert den Teach-Ablauf für HW20-Szenen.
 *
 * Liest ausgewählte HW20-Gruppen, bereitet deren Teilnehmer anhand
 * der Symcon-Stammdaten auf und liest für Hue-Teilnehmer die aktuellen
 * Zustände direkt von der Hue Bridge. Szenendaten werden noch nicht geändert.
 *
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/../libs/HW20_GroupManager.php';

class HW20_TeachManager
{
    private HW20_GroupManager $GroupManager;
    private ?HW20_HueApi $HueApi;

    public function __construct(?HW20_HueApi $HueApi = null)
    {
        $this->GroupManager = new HW20_GroupManager();
        $this->HueApi = $HueApi;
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
     * Bereitet die Zielszene für einen Teach-Vorgang vor.
     *
     * Die Szenendaten werden nur als lokale Arbeitskopie verarbeitet.
     * Es erfolgt hier keinerlei Dateizugriff oder Persistenz.
     *
     * Regeln:
     * - Slot hat Vorrang, wenn Slot und Name angegeben sind.
     * - Ein nicht vorhandener Slot wird bis HW20_MAX_SCENE_SLOTS neu angelegt.
     * - Ohne Namen erhält ein neuer Slot den Namen Slot_XX.
     * - Nur ein Name: ausschließlich eine exakt passende bestehende Szene.
     * - Weder Slot noch Name: Abbruch.
     *
     * @param array       $SceneData Bestehende Szenendaten
     * @param string|null $SceneName Optionaler Szenenname
     * @param int|null    $Slot Optionaler Slot (1 bis HW20_MAX_SCENE_SLOTS)
     * @return array Ergebnis inklusive vollständiger Arbeitskopie
     */
    public function PrepareTeachScene(
        array $SceneData,
        ?string $SceneName,
        ?int $Slot
    ): array {
        $Result = [
            'ok' => false,
            'created' => false,
            'renamed' => false,
            'scene' => null,
            'scene_data' => $SceneData,
            'error' => null
        ];

        $SceneName = $SceneName !== null ? trim($SceneName) : '';
        $HasName = $SceneName !== '';
        $HasSlot = $Slot !== null;

        if (!$HasName && !$HasSlot) {
            $Result['error'] = 'Weder Szenenname noch Slot angegeben.';
            return $Result;
        }

        if ($HasSlot && ($Slot < 1 || $Slot > HW20_MAX_SCENE_SLOTS)) {
            $Result['error'] = 'Der Slot muss zwischen 1 und '
                . HW20_MAX_SCENE_SLOTS . ' liegen.';
            return $Result;
        }

        // Szenenliste und vorhandene Slot-Nummern validieren.
        $SlotIndexes = [];
        foreach ($SceneData as $Index => $Scene) {
            if (!is_array($Scene)) {
                $Result['error'] = 'Ungültiger Szeneneintrag an Index ' . $Index . '.';
                return $Result;
            }

            if (!array_key_exists('slot', $Scene) || !is_numeric($Scene['slot'])) {
                $Result['error'] = 'Eine vorhandene Szene besitzt keine gültige Slot-Nummer.';
                return $Result;
            }

            $ExistingSlot = (int)$Scene['slot'];
            if ($ExistingSlot < 1 || $ExistingSlot > HW20_MAX_SCENE_SLOTS) {
                $Result['error'] = 'Ungültige Slot-Nummer in der Szenendatei: '
                    . $ExistingSlot . '.';
                return $Result;
            }

            if (isset($SlotIndexes[$ExistingSlot])) {
                $Result['error'] = 'Der Slot ' . $ExistingSlot
                    . ' ist in der Szenendatei mehrfach vorhanden.';
                return $Result;
            }

            $SlotIndexes[$ExistingSlot] = $Index;
        }

        $SceneIndex = null;

        // Slot ist bei gemeinsamer Angabe maßgeblich.
        if ($HasSlot) {
            if (isset($SlotIndexes[$Slot])) {
                $SceneIndex = $SlotIndexes[$Slot];
            } else {
                if (count($SlotIndexes) >= HW20_MAX_SCENE_SLOTS) {
                    $Result['error'] = 'Das Slot-Limit von '
                        . HW20_MAX_SCENE_SLOTS . ' Szenen ist erreicht.';
                    return $Result;
                }

                $NewName = $HasName
                    ? $SceneName
                    : sprintf('Slot_%02d', $Slot);

                $SceneData[] = [
                    'slot' => $Slot,
                    'scene_name' => $NewName,
                    'participants' => [],
                    'otherObjects' => []
                ];

                $SceneIndex = array_key_last($SceneData);
                $Result['created'] = true;
            }
        } else {
            // Name ohne Slot: nur eine exakt passende bestehende Szene suchen.
            foreach ($SceneData as $Index => $Scene) {
                if (($Scene['scene_name'] ?? null) === $SceneName) {
                    $SceneIndex = $Index;
                    break;
                }
            }

            if ($SceneIndex === null) {
                $Result['error'] = 'Keine bestehende Szene mit dem Namen "'
                    . $SceneName . '" gefunden.';
                return $Result;
            }
        }

        // Bei vorhandener Szene wird ein angegebener Name übernommen.
        if (!$Result['created'] && $HasSlot && $HasName) {
            if (($SceneData[$SceneIndex]['scene_name'] ?? '') !== $SceneName) {
                $SceneData[$SceneIndex]['scene_name'] = $SceneName;
                $Result['renamed'] = true;
            }
        }

        if (
            !isset($SceneData[$SceneIndex]['participants'])
            || !is_array($SceneData[$SceneIndex]['participants'])
        ) {
            $Result['error'] = 'Die ausgewählte Szene enthält keine gültige Teilnehmerliste.';
            return $Result;
        }

        $Result['ok'] = true;
        $Result['scene_data'] = $SceneData;
        $Result['scene'] = [
            'index' => $SceneIndex,
            'slot' => (int)$SceneData[$SceneIndex]['slot'],
            'scene_name' => (string)($SceneData[$SceneIndex]['scene_name'] ?? ''),
            'created' => $Result['created'],
            'renamed' => $Result['renamed']
        ];

        return $Result;
    }

    /**
     * Liest die aktuellen Hue-Zustände für die vorbereiteten Teach-Teilnehmer.
     *
     * Zonen:
     *   Ein/Aus und Helligkeit kommen ausschließlich aus grouped_light der Zone.
     *   XY-Farbe und Farbtemperatur kommen ausschließlich von der Referenzleuchte.
     *
     * Einzelne Leuchten:
     *   Alle unterstützten Zustandswerte kommen aus der light-Ressource selbst.
     *
     * @param array $GroupIDs Symcon-IDs der ausgewählten HW20-Gruppen
     * @return array
     */
    public function ReadTeachStates(array $GroupIDs): array
    {
        if ($this->HueApi === null) {
            return [
                'ok' => false,
                'error' => 'HueApi wurde dem TeachManager nicht übergeben.'
            ];
        }

        $Result = $this->PrepareTeachParticipants($GroupIDs);
        if (empty($Result['ok'])) {
            return $Result;
        }

        $Result['state_errors'] = [];

        foreach ($Result['hue_participants'] as &$Participant) {
            try {
                $BridgeKey = $Participant['bridge_key'];
                $ResourceType = $Participant['resource_type'];

                if ($ResourceType === 'light') {
                    $LightResult = $this->ReadResource(
                        $BridgeKey,
                        'light',
                        $Participant['uniqueid']
                    );

                    $Participant['state'] = $this->ExtractLightState(
                        $LightResult['resource']
                    );
                    continue;
                }

                if ($ResourceType === 'zone') {
                    // Zone: Ein/Aus und Helligkeit ausschließlich aus grouped_light.
                    $GroupResult = $this->ReadResource(
                        $BridgeKey,
                        'grouped_light',
                        $Participant['grouped_light_id']
                    );

                    $GroupResource = $GroupResult['resource'];
                    $On = $GroupResource['on']['on'] ?? null;
                    $Brightness = $GroupResource['dimming']['brightness'] ?? null;

                    if (!is_bool($On)) {
                        throw new RuntimeException('Die Zone lieferte keinen gültigen Ein/Aus-Status.');
                    }
                    if (!is_numeric($Brightness) || (float)$Brightness < 0 || (float)$Brightness > 100) {
                        throw new RuntimeException('Die Zone lieferte keine gültige Helligkeit (0 bis 100).');
                    }

                    $State = [
                        'on' => $On,
                        'brightness' => (float)$Brightness
                    ];

                    // Referenzleuchte nur für Farbe und Farbtemperatur verwenden.
                    $ReferenceRID = trim((string)($Participant['uniqueRefId'] ?? ''));
                    if ($ReferenceRID === '') {
                        throw new RuntimeException('Für die Zone ist keine Referenzleuchte hinterlegt.');
                    }

                    $ReferenceResult = $this->ReadResource(
                        $BridgeKey,
                        'light',
                        $ReferenceRID
                    );
                    $Reference = $ReferenceResult['resource'];

                    if (isset($Reference['color']['xy']) && is_array($Reference['color']['xy'])) {
                        $State['color'] = [
                            'xy' => $Reference['color']['xy']
                        ];
                    }
                    if (isset($Reference['color_temperature']['mirek'])
                        && is_numeric($Reference['color_temperature']['mirek'])) {
                        $State['color_temperature'] = [
                            'mirek' => (int)$Reference['color_temperature']['mirek']
                        ];
                    }

                    $Participant['state'] = $State;
                    $Participant['state_source'] = [
                        'on' => 'zone.grouped_light',
                        'brightness' => 'zone.grouped_light',
                        'color' => 'reference_light',
                        'color_temperature' => 'reference_light'
                    ];
                    continue;
                }

                if ($ResourceType === 'grouped_light') {
                    // Räume bleiben beim bisherigen gruppierten Zustandsmodell.
                    $GroupResult = $this->ReadResource(
                        $BridgeKey,
                        'grouped_light',
                        $Participant['grouped_light_id']
                    );
                    $Participant['state'] = $this->ExtractGroupedLightState(
                        $GroupResult['resource']
                    );
                    continue;
                }

                throw new RuntimeException('Nicht unterstützter Hue-Ressourcentyp: ' . $ResourceType);

            } catch (Throwable $Exception) {
                $Result['state_errors'][] = [
                    'object_id' => $Participant['object_id'],
                    'name' => $Participant['name'],
                    'error' => $Exception->getMessage()
                ];
            }
        }
        unset($Participant);

        $Result['ok'] = count($Result['state_errors']) === 0;
        $Result['partial'] = count($Result['state_errors']) > 0
            || !empty($Result['deferred_participants']);

        return $Result;
    }

    /**
     * Liest genau eine Hue-Ressource und prüft die API-Antwort.
     */
    private function ReadResource(string $BridgeKey, string $ResourceType, string $ResourceID): array
    {
        $ResourceID = trim($ResourceID);
        if ($ResourceID === '') {
            throw new InvalidArgumentException('Hue-Resource-ID fehlt für ' . $ResourceType . '.');
        }

        $Result = $this->HueApi->HueRequest(
            $BridgeKey,
            'GET',
            $ResourceType . '/' . rawurlencode($ResourceID)
        );

        if (empty($Result['ok'])) {
            throw new RuntimeException(
                'Hue-Abfrage ' . $ResourceType . '/' . $ResourceID . ' fehlgeschlagen: '
                . (string)($Result['error'] ?? 'Unbekannter API-Fehler')
            );
        }

        if (!isset($Result['data'][0]) || !is_array($Result['data'][0])) {
            throw new RuntimeException(
                'Hue-Abfrage ' . $ResourceType . '/' . $ResourceID . ' lieferte keine Ressource.'
            );
        }

        return ['resource' => $Result['data'][0]];
    }

    /**
     * Extrahiert Zustandswerte einer einzelnen Leuchte.
     */
    private function ExtractLightState(array $Resource): array
    {
        $State = [];
        if (isset($Resource['on']['on']) && is_bool($Resource['on']['on'])) {
            $State['on'] = $Resource['on']['on'];
        }
        if (isset($Resource['dimming']['brightness']) && is_numeric($Resource['dimming']['brightness'])) {
            $State['brightness'] = (float)$Resource['dimming']['brightness'];
        }
        if (isset($Resource['color']['xy']) && is_array($Resource['color']['xy'])) {
            $State['color'] = ['xy' => $Resource['color']['xy']];
        }
        if (isset($Resource['color_temperature']['mirek'])
            && is_numeric($Resource['color_temperature']['mirek'])) {
            $State['color_temperature'] = ['mirek' => (int)$Resource['color_temperature']['mirek']];
        }
        return $State;
    }

    /**
     * Extrahiert den gruppierten Zustand eines Hue-Raums.
     */
    private function ExtractGroupedLightState(array $Resource): array
    {
        $State = [];
        if (isset($Resource['on']['on']) && is_bool($Resource['on']['on'])) {
            $State['on'] = $Resource['on']['on'];
        }
        if (isset($Resource['dimming']['brightness']) && is_numeric($Resource['dimming']['brightness'])) {
            $State['brightness'] = (float)$Resource['dimming']['brightness'];
        }
        return $State;
    }

    /**
     * Bereitet die aufgelösten HW20-Gruppenteilnehmer für den Teach vor.
     *
     * Es werden ausschließlich vorhandene Symcon-Stammdaten gelesen.
     * Es erfolgen keine Hue-API-Aufrufe und keine Änderungen an Szenendaten.
     * Für Live-Zustände ist ReadTeachStates() zuständig.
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
