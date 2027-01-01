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
    private ?\Closure $CapabilityProvider;

    public function __construct(
        ?HW20_HueApi $HueApi = null,
        ?callable $CapabilityProvider = null
    ) {
        $this->GroupManager = new HW20_GroupManager();
        $this->HueApi = $HueApi;
        $this->CapabilityProvider = $CapabilityProvider !== null
            ? \Closure::fromCallable($CapabilityProvider)
            : null;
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
     * - Slot 0 ist als reservierter Sonder-Slot in bestehenden Daten erlaubt.
     * - Reguläre Teach-Slots bleiben 1 bis HW20_MAX_SCENE_SLOTS.
     * - Slot hat Vorrang, wenn Slot und Name angegeben sind.
     * - Ein nicht vorhandener Slot wird bis HW20_MAX_SCENE_SLOTS neu angelegt.
     * - Ohne Namen erhält ein neuer Slot den Namen Slot_XX.
     * - Nur ein Name: ausschließlich eine exakt passende bestehende Szene.
     * - Weder Slot noch Name: Abbruch.
     *
     * @param array       $SceneData Bestehende Szenendaten
     * @param string|null $SceneName Optionaler Szenenname
     * @param int|null    $Slot Optionaler regulärer Slot (1 bis HW20_MAX_SCENE_SLOTS)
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
            // Slot 0 ist reserviert und darf in der Szenendatei bestehen.
            if ($ExistingSlot < 0 || $ExistingSlot > HW20_MAX_SCENE_SLOTS) {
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
                // Der reservierte Slot 0 zählt nicht zum Limit der regulären Slots.
                $RegularSlotCount = count($SlotIndexes) - (isset($SlotIndexes[0]) ? 1 : 0);
                if ($RegularSlotCount >= HW20_MAX_SCENE_SLOTS) {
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
        $Result = $this->PrepareTeachParticipants($GroupIDs);
        if (empty($Result['ok'])) {
            return $Result;
        }

        $Result['state_errors'] = [];
        $Result['other_object_states'] = [];

        foreach ($Result['other_object_participants'] as $OtherObject) {
            try {
                $VariableID = (int)$OtherObject['object_id'];
                $Result['other_object_states'][] = [
                    'object_id' => $VariableID,
                    'name' => $OtherObject['name'],
                    'type' => $OtherObject['variable_type'],
                    'status' => GetValue($VariableID),
                    'group_ids' => $OtherObject['group_ids']
                ];
            } catch (Throwable $Exception) {
                $Result['state_errors'][] = [
                    'object_id' => $OtherObject['object_id'],
                    'name' => $OtherObject['name'],
                    'error' => $Exception->getMessage()
                ];
            }
        }

        if ($Result['hue_participants'] !== [] && $this->HueApi === null) {
            $Result['state_errors'][] = [
                'error' => 'HueApi wurde dem TeachManager nicht übergeben.'
            ];
        }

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
     * Führt den Teach ausschließlich für Hue-Lichtobjekte aus.
     *
     * Die Szene wird lokal vorbereitet. Hue-Zustände werden über die
     * vorhandenen ReadTeachStates()- und PrepareTeachScene()-Methoden
     * gelesen und anschließend anhand der Symcon-Objekt-ID zugeordnet.
     * Die Symcon-Variable wird zuerst aktualisiert; die Szenendatei wird anschließend
     * als nachgelagerte Spiegelung mit Backup und begrenzter Backup-Rotation gespeichert.
     *
     * @param int $SceneVariableID ID der vorhandenen Symcon-Stringvariable
     * @param string|null $SceneName Optionaler Szenenname
     * @param int|null $Slot Optionaler Szenen-Slot
     * @param array $GroupIDs Ausgewählte HW20-Gruppen
     * @return array Ergebnis inklusive JSON-Arbeitsstand
     */
    public function TeachHueScene(
        int $SceneVariableID,
        ?string $SceneName,
        ?int $Slot,
        array $GroupIDs
    ): array {
        $Result = [
            'ok' => false,
            'partial' => false,
            'message' => '',
            'scene' => null,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [],
            'json' => null,
            'variable_saved' => false,
            'backup_saved' => null,
            'file_saved' => false,
            'persistence' => [
                'variable_saved' => false,
                'backup_saved' => null,
                'file_saved' => false
            ],
            'warnings' => []
        ];

        // 1. Szenenvariable prüfen und vorhandene Szenendaten einlesen.
        if (
            $SceneVariableID <= 0
            || !IPS_ObjectExists($SceneVariableID)
        ) {
            $Result['message'] = 'Die angegebene Szenenvariable existiert nicht.';
            return $Result;
        }

        $VariableInfo = IPS_GetVariable($SceneVariableID);
        if (
            !is_array($VariableInfo)
            || ($VariableInfo['VariableType'] ?? null) !== VARIABLETYPE_STRING
        ) {
            $Result['message'] = 'Die Szenenvariable muss eine vorhandene String-Variable sein.';
            return $Result;
        }

        $StoredJSON = GetValueString($SceneVariableID);
        if (trim($StoredJSON) === '') {
            // Eine leere Szenenvariable ist beim ersten Teach ein gültiger Zustand.
            $SceneData = [];
        } else {
            $SceneData = json_decode($StoredJSON, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($SceneData)) {
                $Result['message'] = 'Die Szenenvariable enthält kein gültiges JSON-Array: '
                    . json_last_error_msg();
                return $Result;
            }
        }

        // 2. Zielszene bestimmen und Arbeitskopie vorbereiten.
        $PreparedScene = $this->PrepareTeachScene($SceneData, $SceneName, $Slot);
        if (empty($PreparedScene['ok'])) {
            $Result['message'] = (string)($PreparedScene['error'] ?? 'Szenenvorbereitung fehlgeschlagen.');
            return $Result;
        }

        $WorkData = $PreparedScene['scene_data'];
        $SceneIndex = $PreparedScene['scene']['index'];

        // 2. Live-Zustände der ausgewählten Gruppen lesen.
        $TeachData = $this->ReadTeachStates($GroupIDs);
        if (
            empty($TeachData['ok'])
            && empty($TeachData['hue_participants'])
            && empty($TeachData['other_object_states'])
        ) {
            $Result['message'] = (string)($TeachData['error'] ?? 'Hue-Zustände konnten nicht gelesen werden.');
            $Result['errors'] = $TeachData['state_errors'] ?? $TeachData['errors'] ?? [];
            return $Result;
        }

        $HueParticipants = $TeachData['hue_participants'] ?? [];
        $OtherObjectStates = $TeachData['other_object_states'] ?? [];
        $StateErrors = $TeachData['state_errors'] ?? [];
        $PrepareErrors = $TeachData['errors'] ?? [];

        // 3. Die ausgewählten HW20-Gruppen sind die maßgebliche Teilnehmerquelle.
        // Gruppen-IDs und Namen werden zusätzlich am SzenenSlot dokumentiert.
        $WorkData[$SceneIndex]['hw20_groups'] = [];
        foreach (($TeachData['groups'] ?? []) as $Group) {
            $WorkData[$SceneIndex]['hw20_groups'][] = [
                'group_id' => (int)$Group['group_id'],
                'group_name' => (string)$Group['group_name']
            ];
        }

        // Bestehende Hue-Datensätze nur zur Übernahme zusätzlicher Slot-Felder
        // (z. B. individueller Einstellungen) indizieren. Sie bestimmen NICHT
        // mehr, welche Teilnehmer zur Szene gehören.
        $ExistingParticipants = [];
        foreach ($WorkData[$SceneIndex]['participants'] as $SceneParticipant) {
            if (!is_array($SceneParticipant)) {
                continue;
            }

            $ExistingObjectID = (int)($SceneParticipant['id_Symcon'] ?? 0);
            if ($ExistingObjectID > 0) {
                $ExistingParticipants[$ExistingObjectID] = $SceneParticipant;
            }
        }

        // Die neue Teilnehmerliste wird vollständig aus den Hue-Objekten
        // der ausgewählten HW20-Gruppen aufgebaut.
        $NewParticipants = [];

        foreach ($HueParticipants as $HueParticipant) {
            $ObjectID = (int)($HueParticipant['object_id'] ?? 0);
            $State = $HueParticipant['state'] ?? null;

            if ($ObjectID <= 0 || !is_array($State)) {
                $Result['skipped']++;
                $Result['errors'][] = [
                    'object_id' => $ObjectID,
                    'error' => 'Hue-Teilnehmer oder gelesener Zustand ist ungültig.'
                ];
                continue;
            }

            $Participant = $ExistingParticipants[$ObjectID] ?? [];

            // Technische Zuordnung aus der aktuellen HueData übernehmen.
            $Participant['name'] = (string)($HueParticipant['name'] ?? ($Participant['name'] ?? ''));
            $Participant['id_Symcon'] = $ObjectID;
            $Participant['bridge_key'] = $HueParticipant['bridge_key'];
            $Participant['resource_type'] = $HueParticipant['resource_type'];
            $Participant['uniqueid'] = $HueParticipant['uniqueid'];
            $Participant['uniqueRefId'] = $HueParticipant['uniqueRefId'];

            if (array_key_exists('on', $State) && is_bool($State['on'])) {
                $Participant['status'] = $State['on'] ? 1 : 0;
            }

            if (($State['on'] ?? null) === false) {
                // AUS-Szenen speichern ausschließlich den Schaltzustand.
                // Eventuell vorhandene Einstellwerte aus älteren Szenen entfernen.
                unset(
                    $Participant['brightness'],
                    $Participant['color_mode'],
                    $Participant['colortemp'],
                    $Participant['color'],
                    $Participant['xy'],
                    $Participant['transition']
                );
            } else {
                if (array_key_exists('brightness', $State) && is_numeric($State['brightness'])) {
                    $Brightness = (float)$State['brightness'];
                    if ($Brightness < 0 || $Brightness > 100) {
                        $Result['skipped']++;
                        $Result['errors'][] = [
                            'object_id' => $ObjectID,
                            'error' => 'Ungültige Helligkeit außerhalb 0 bis 100.'
                        ];
                        continue;
                    }
                    $Participant['brightness'] = (int)round($Brightness);
                }

                $XY = $State['color']['xy'] ?? null;
                $Mirek = $State['color_temperature']['mirek'] ?? null;
                $HasXY = is_array($XY)
                    && is_numeric($XY['x'] ?? null)
                    && is_numeric($XY['y'] ?? null)
                    && (float)$XY['x'] > 0
                    && (float)$XY['y'] > 0
                    && ((float)$XY['x'] + (float)$XY['y']) <= 1.0001;
                $HasMirek = is_numeric($Mirek) && (int)$Mirek > 0;

                if ($HasMirek) {
                    $Participant['color_mode'] = 'mirek';
                    $Participant['colortemp'] = (int)$Mirek;
                    $Participant['color'] = null;
                    $Participant['xy'] = null;
                } elseif ($HasXY) {
                    $X = (float)$XY['x'];
                    $Y = (float)$XY['y'];
                    $ColorBrightness = (float)($Participant['brightness'] ?? 100);
                    $RGB = $this->XYToRGB($X, $Y, $ColorBrightness);

                    $Participant['color_mode'] = 'xy';
                    $Participant['xy'] = [
                        'x' => round($X, 4),
                        'y' => round($Y, 4)
                    ];
                    $Participant['color'] = $RGB;
                    $Participant['colortemp'] = 0;
                } else {
                    $Participant['color_mode'] = 'none';
                    $Participant['colortemp'] = 0;
                    $Participant['xy'] = null;
                    $Participant['color'] = null;
                }

                // Transition bleibt eine Symcon-Einstellung des Hue-Objekts.
                if (
                    function_exists('GetChildVariableByIdent')
                    && function_exists('IPS_ObjectExists')
                    && IPS_ObjectExists($ObjectID)
                ) {
                    $TransitionID = GetChildVariableByIdent($ObjectID, 'transition');
                    if ($TransitionID) {
                        $Participant['transition'] = GetValue($TransitionID);
                    }
                }
            }

            $NewParticipants[] = $Participant;
            $Result['updated']++;
        }

        $WorkData[$SceneIndex]['participants'] = $NewParticipants;

        // OtherObjects werden vollständig aus den ausgewählten Gruppen aufgebaut.
        $NewOtherObjects = [];
        foreach ($OtherObjectStates as $OtherObject) {
            $VariableID = (int)($OtherObject['object_id'] ?? 0);
            if ($VariableID <= 0 || !array_key_exists('status', $OtherObject)) {
                $Result['skipped']++;
                $Result['errors'][] = [
                    'object_id' => $VariableID,
                    'error' => 'OtherObject oder gelesener Variablenwert ist ungültig.'
                ];
                continue;
            }

            $NewOtherObjects[] = [
                'name' => (string)$OtherObject['name'],
                'id_Symcon' => $VariableID,
                'status' => $OtherObject['status']
            ];
            $Result['updated']++;
        }
        $WorkData[$SceneIndex]['otherObjects'] = $NewOtherObjects;

        $Result['errors'] = array_merge($Result['errors'], $PrepareErrors, $StateErrors);
        $Result['skipped'] += count($StateErrors) + count($PrepareErrors);

        if ($Result['updated'] === 0) {
            $Result['message'] = 'Kein Teilnehmer konnte aktualisiert werden. Die Szenendaten wurden nicht verändert.';
            return $Result;
        }

        // 5. Szenen-JSON erzeugen und validieren.
        $WorkData[$SceneIndex]['participants'] = array_values($WorkData[$SceneIndex]['participants']);
        $WorkData[$SceneIndex]['last_save'] = date('Y-m-d H:i:s');

        $JSON = json_encode(
            $WorkData,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($JSON === false) {
            $Result['errors'][] = ['error' => 'JSON-Kodierung fehlgeschlagen: ' . json_last_error_msg()];
            $Result['message'] = 'Die aktualisierten Szenendaten konnten nicht als JSON kodiert werden.';
            return $Result;
        }

        // 6. Die Symcon-Variable ist die maßgebliche Datenquelle.
        // Dateipersistenz und Backup erfolgen erst nach erfolgreichem Variablenupdate.
        try {
            SetValueString($SceneVariableID, $JSON);
        } catch (Throwable $Exception) {
            $Result['errors'][] = [
                'error' => 'Szenenvariable konnte nicht aktualisiert werden: ' . $Exception->getMessage()
            ];
            $Result['message'] = 'Die Szenenvariable konnte nicht aktualisiert werden. Der Teach ist fehlgeschlagen.';
            return $Result;
        }

        $Result['json'] = $JSON;
        $Result['scene_variable_id'] = $SceneVariableID;
        $Result['scene'] = $PreparedScene['scene'];
        $Result['variable_saved'] = true;
        $Result['persistence']['variable_saved'] = true;
        $Result['partial'] = count($Result['errors']) > 0;
        $Result['ok'] = true;
        $Result['message'] = $Result['partial']
            ? 'Hue-Teach gespeichert: ' . $Result['updated'] . ' Teilnehmer aktualisiert, '
                . $Result['skipped'] . ' übersprungen.'
            : 'Hue-Teach erfolgreich abgeschlossen: ' . $Result['updated'] . ' Teilnehmer aktualisiert.';

        // 7. Szenendatei als nachgelagerte Spiegelung aktualisieren.
        // Fehler in diesem Abschnitt ändern den erfolgreichen Teach nicht.
        try {
            $SceneDirectory = '/var/lib/symcon/user/MyScenes/';
            $BackupDirectory = '/var/lib/symcon/user/backups/';
            $VariableName = IPS_GetName($SceneVariableID);
            $SafeVariableName = preg_replace('/[^A-Za-z0-9._-]+/u', '_', $VariableName);

            if (!is_string($SafeVariableName) || trim($SafeVariableName, '._-') === '') {
                throw new RuntimeException('Der Variablenname ergibt keinen gültigen Dateinamen.');
            }

            $FileName = $SafeVariableName . '_' . $SceneVariableID . '.json';
            $FilePath = $SceneDirectory . $FileName;
            $Result['file'] = $FilePath;

            if (!is_dir($SceneDirectory) || !is_writable($SceneDirectory)) {
                throw new RuntimeException('Das Szenenverzeichnis fehlt oder ist nicht beschreibbar.');
            }

            $Now = date('Y-m-d H:i:s');
            $Created = $Now;
            $HadPreviousFile = file_exists($FilePath);
            $BackupPath = null;

            if ($HadPreviousFile) {
                $Result['backup_saved'] = false;
                $Result['persistence']['backup_saved'] = false;

                $PreviousFileJSON = @file_get_contents($FilePath);
                $PreviousFileData = is_string($PreviousFileJSON)
                    ? json_decode($PreviousFileJSON, true)
                    : null;

                if (
                    !is_array($PreviousFileData)
                    || json_last_error() !== JSON_ERROR_NONE
                    || !is_array($PreviousFileData['meta'] ?? null)
                    || !is_array($PreviousFileData['meta']['symconScene_variable'] ?? null)
                    || (int)($PreviousFileData['meta']['symconScene_variable']['symcon_variable_id'] ?? 0) !== $SceneVariableID
                    || !is_array($PreviousFileData['scene'] ?? null)
                ) {
                    throw new RuntimeException(
                        'Die vorhandene Szenendatei ist ungültig oder gehört nicht zu dieser Symcon-Variable. Sie wurde nicht verändert.'
                    );
                }

                $Created = (string)($PreviousFileData['meta']['created'] ?? $Now);

                if (!is_dir($BackupDirectory) || !is_writable($BackupDirectory)) {
                    throw new RuntimeException(
                        'Das Backup-Verzeichnis fehlt oder ist nicht beschreibbar. Die vorhandene Szenendatei blieb unverändert.'
                    );
                }

                $BackupBase = pathinfo($FileName, PATHINFO_FILENAME) . '_' . date('Ymd_His');
                $BackupPath = $BackupDirectory . $BackupBase . '.bak';
                $Suffix = 1;
                while (file_exists($BackupPath)) {
                    $BackupPath = $BackupDirectory . $BackupBase . '_' . $Suffix . '.bak';
                    $Suffix++;
                }

                if (!@copy($FilePath, $BackupPath)) {
                    throw new RuntimeException(
                        'Die vorhandene Szenendatei konnte nicht gesichert werden. Sie blieb unverändert.'
                    );
                }

                $Result['backup'] = $BackupPath;
                $Result['backup_saved'] = true;
                $Result['persistence']['backup_saved'] = true;
            }

            $FileData = [
                'meta' => [
                    'format_version' => 1,
                    'symconScene_variable' => [
                        'symcon_variable_id' => $SceneVariableID,
                        'symcon_variable_name' => $VariableName
                    ],
                    'created' => $Created,
                    'last_modified' => $Now
                ],
                'scene' => $WorkData
            ];

            $FileJSON = json_encode(
                $FileData,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            if ($FileJSON === false) {
                throw new RuntimeException('Die Szenendatei konnte nicht kodiert werden: ' . json_last_error_msg());
            }

            $TempPath = $FilePath . '.tmp';
            $Written = @file_put_contents($TempPath, $FileJSON, LOCK_EX);

            if ($Written === false || $Written !== strlen($FileJSON) || !@rename($TempPath, $FilePath)) {
                @unlink($TempPath);
                throw new RuntimeException(
                    'Die Szenendatei konnte nicht sicher geschrieben werden. Die bisherige Datei blieb unverändert.'
                );
            }

            $Result['file_saved'] = true;
            $Result['persistence']['file_saved'] = true;

            // Erst nach erfolgreicher Dateispeicherung auf höchstens fünf
            // Backups dieser Szenenvariable begrenzen.
            if ($HadPreviousFile) {
                $BackupPrefix = pathinfo($FileName, PATHINFO_FILENAME) . '_';
                $Backups = glob($BackupDirectory . $BackupPrefix . '*.bak') ?: [];
                usort($Backups, static function (string $A, string $B): int {
                    return filemtime($A) <=> filemtime($B);
                });

                while (count($Backups) > 5) {
                    $OldestBackup = array_shift($Backups);
                    if (!@unlink($OldestBackup)) {
                        $Result['warnings'][] = 'Ein überzähliges altes Backup konnte nicht gelöscht werden.';
                        break;
                    }
                }
            }
        } catch (Throwable $Exception) {
            $Result['warnings'][] = $Exception->getMessage();
        }

        if (!empty($Result['warnings'])) {
            $Result['message'] .= ' Die Symcon-Variable ist gespeichert; die Dateisicherung ist jedoch nicht vollständig: '
                . implode(' ', $Result['warnings']);
        }

        return $Result;
    }

    /**
     * Wandelt Hue-XY unter Verwendung der Szenenhelligkeit in RGB um.
     * XY bleibt dabei der maßgebliche Originalfarbwert.
     */
    private function XYToRGB(float $X, float $Y, float $Brightness): ?int
    {
        if ($X <= 0 || $Y <= 0 || $X + $Y > 1.0001) {
            return null;
        }

        $Luminance = max(0.0, min(1.0, $Brightness / 100.0));
        $XYZ_X = ($Luminance / $Y) * $X;
        $XYZ_Y = $Luminance;
        $XYZ_Z = ($Luminance / $Y) * (1.0 - $X - $Y);

        $R = 1.656492 * $XYZ_X - 0.354851 * $XYZ_Y - 0.255038 * $XYZ_Z;
        $G = -0.707196 * $XYZ_X + 1.655397 * $XYZ_Y + 0.036152 * $XYZ_Z;
        $B = 0.051713 * $XYZ_X - 0.121364 * $XYZ_Y + 1.011530 * $XYZ_Z;

        $Gamma = static function (float $Value): int {
            $Value = max(0.0, min(1.0, $Value));
            $Value = ($Value <= 0.0031308)
                ? 12.92 * $Value
                : 1.055 * pow($Value, 1.0 / 2.4) - 0.055;
            return (int)round(max(0.0, min(1.0, $Value)) * 255);
        };

        return ($Gamma($R) << 16) | ($Gamma($G) << 8) | $Gamma($B);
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
     * HUE_SENSOR:
     *   Bleibt bis zur Festlegung der Sensor-Szenenrolle zurückgestellt.
     *
     * KNX_SWITCH:
     *   Verweist auf eine konkrete Symcon-Variable. Boolean, Integer und
     *   Float werden als OtherObjects vorbereitet; die Herkunftskennung
     *   bleibt dabei KNX_SWITCH.
     *
     * @param array $GroupIDs Symcon-IDs der ausgewählten HW20-Gruppen
     * @return array
     */
    /**
     * Validiert und verarbeitet eine gespeicherte Szene im Dry-Run- oder Execute-Modus.
     *
     * Die Sollwerte stammen ausschließlich aus dem Szenen-Slot. Aktuelle
     * HueData wird nur zur technischen Zuordnung und Versorgungsprüfung gelesen.
     * dry_run sendet keine Befehle. execute führt einen vollständig validierten
     * Plan über HueControlManager und RequestAction aus.
     *
     * @param int         $SceneVariableID Symcon-ID der Szenen-Stringvariable
     * @param string|null $SceneName       Optionaler exakter Szenenname
     * @param int|null    $Slot            Optionaler Szenen-Slot
     * @param string      $Mode            dry_run oder execute
     */
    public function ApplyScene(
        int $SceneVariableID,
        ?string $SceneName,
        ?int $Slot,
        string $Mode
    ): array {
        $ApplyStarted = hrtime(true);
        $PrepareStarted = $ApplyStarted;
        $Result = [
            'ok' => false,
            'saved' => false,
            'valid' => false,
            'message' => '',
            'errors' => [],
            'warnings' => [],
            'plan' => null
        ];

        if (!in_array($Mode, ['dry_run', 'execute'], true)) {
            $Result['message'] = 'mode muss dry_run oder execute sein.';
            return $Result;
        }

        if ($SceneVariableID <= 0 || !IPS_ObjectExists($SceneVariableID)) {
            $Result['message'] = 'Die angegebene Szenenvariable existiert nicht.';
            return $Result;
        }

        $SceneVariableInfo = IPS_GetVariable($SceneVariableID);
        if (
            !is_array($SceneVariableInfo)
            || ($SceneVariableInfo['VariableType'] ?? null) !== VARIABLETYPE_STRING
        ) {
            $Result['message'] = 'Die Szenenvariable muss eine vorhandene String-Variable sein.';
            return $Result;
        }

        $HasName = $SceneName !== null;
        $HasSlot = $Slot !== null;

        if ($HasName && trim($SceneName) === '') {
            $Result['message'] = 'scene_name darf nicht leer sein.';
            return $Result;
        }

        if (!$HasName && !$HasSlot) {
            $Result['message'] = 'Für Apply muss scene_name oder slot angegeben werden.';
            return $Result;
        }

        if (!$HasName && $HasSlot && $Slot <= 0) {
            $Result['message'] = 'slot muss eine positive Integer-Zahl sein.';
            return $Result;
        }

        $StoredJSON = GetValueString($SceneVariableID);
        $SceneData = json_decode($StoredJSON, true);
        if (
            trim($StoredJSON) === ''
            || json_last_error() !== JSON_ERROR_NONE
            || !is_array($SceneData)
            || !array_is_list($SceneData)
        ) {
            $Result['message'] = 'Die Szenenvariable enthält kein gültiges Szenen-JSON-Array.';
            $Result['errors'][] = ['error' => json_last_error_msg()];
            return $Result;
        }

        // Wenn ein Name angegeben ist, hat er Vorrang. Ein falscher oder
        // mehrdeutiger Name führt ausdrücklich nicht zum Rückgriff auf den Slot.
        $Matches = [];
        foreach ($SceneData as $Index => $Scene) {
            if (!is_array($Scene)) {
                continue;
            }

            if ($HasName) {
                if (
                    isset($Scene['scene_name'])
                    && is_string($Scene['scene_name'])
                    && $Scene['scene_name'] === (string)$SceneName
                ) {
                    $Matches[] = ['index' => $Index, 'scene' => $Scene];
                }
            } elseif (
                array_key_exists('slot', $Scene)
                && (is_int($Scene['slot']) || (is_string($Scene['slot']) && ctype_digit($Scene['slot'])))
                && (int)$Scene['slot'] === $Slot
            ) {
                $Matches[] = ['index' => $Index, 'scene' => $Scene];
            }
        }

        if (count($Matches) !== 1) {
            $Result['message'] = $HasName
                ? (count($Matches) === 0
                    ? 'Der angegebene Szenenname wurde nicht gefunden.'
                    : 'Der angegebene Szenenname ist mehrfach vorhanden und daher nicht eindeutig.')
                : (count($Matches) === 0
                    ? 'Der angegebene Szenen-Slot wurde nicht gefunden.'
                    : 'Der angegebene Szenen-Slot ist mehrfach vorhanden und daher nicht eindeutig.');
            return $Result;
        }

        $Scene = $Matches[0]['scene'];
        $SelectedSlot = (int)($Scene['slot'] ?? 0);
        $SelectedName = (string)($Scene['scene_name'] ?? '');

        if ($SelectedSlot <= 0 || $SelectedName === '') {
            $Result['message'] = 'Der ausgewählte Szenen-Slot besitzt keinen gültigen Slot oder Szenennamen.';
            return $Result;
        }

        // InstructionJson wird bei Bedarf direkt unter der Szenenvariable angelegt.
        $InstructionVariableID = @IPS_GetObjectIDByIdent('InstructionJson', $SceneVariableID);
        if ($InstructionVariableID === false) {
            try {
                $InstructionVariableID = IPS_CreateVariable(VARIABLETYPE_STRING);
                IPS_SetParent($InstructionVariableID, $SceneVariableID);
                IPS_SetIdent($InstructionVariableID, 'InstructionJson');
                IPS_SetName($InstructionVariableID, 'Last Scene Apply Instructions');
                IPS_SetVariableCustomProfile($InstructionVariableID, '~TextBox');
            } catch (Throwable $Exception) {
                $Result['message'] = 'InstructionJson konnte nicht angelegt werden: ' . $Exception->getMessage();
                return $Result;
            }
        } else {
            $InstructionInfo = @IPS_GetVariable($InstructionVariableID);
            if (
                !is_array($InstructionInfo)
                || ($InstructionInfo['VariableType'] ?? null) !== VARIABLETYPE_STRING
            ) {
                $Result['message'] = 'Das Objekt mit Ident InstructionJson ist keine String-Variable.';
                return $Result;
            }
        }

        $Errors = [];
        $Warnings = [];
        $HueInstructions = [];
        $OtherInstructions = [];

        $Participants = $Scene['participants'] ?? [];
        if (!is_array($Participants) || !array_is_list($Participants)) {
            $Errors[] = ['section' => 'participants', 'error' => 'participants muss eine Liste sein.'];
            $Participants = [];
        }

        foreach ($Participants as $Index => $Participant) {
            $EntryErrors = [];
            $EntryWarnings = [];
            if (!is_array($Participant)) {
                $HueInstructions[] = [
                    'index' => $Index,
                    'validation' => ['valid' => false, 'errors' => ['Teilnehmereintrag ist kein Objekt.'], 'warnings' => []]
                ];
                $Errors[] = ['section' => 'participants', 'index' => $Index, 'error' => 'Teilnehmereintrag ist kein Objekt.'];
                continue;
            }

            $ObjectID = $Participant['id_Symcon'] ?? null;
            if (!is_int($ObjectID) || $ObjectID <= 0 || !IPS_ObjectExists($ObjectID)) {
                $EntryErrors[] = 'id_Symcon fehlt, ist ungültig oder das Symcon-Objekt existiert nicht.';
            }

            $DesiredState = [];
            $Status = $Participant['status'] ?? null;
            if (!is_int($Status) || !in_array($Status, [0, 1], true)) {
                $EntryErrors[] = 'status muss im Szenen-Slot als Integer 0 oder 1 gespeichert sein.';
            } else {
                $DesiredState['status'] = $Status;
            }

            // Zusatzwerte sind nur bei eingeschaltetem Teilnehmer relevant.
            // Bei OFF werden auch Altwerte aus bestehenden Szenen-JSONs ignoriert.
            if ($Status === 1) {
                if (array_key_exists('brightness', $Participant)) {
                    $Brightness = $Participant['brightness'];
                    if (
                        (!is_int($Brightness) && !is_float($Brightness))
                        || !is_finite((float)$Brightness)
                        || $Brightness < 0
                        || $Brightness > 100
                    ) {
                        $EntryErrors[] = 'brightness muss zwischen 0 und 100 liegen.';
                    } else {
                        $DesiredState['brightness'] = $Brightness;
                    }
                }

                $ColorMode = $Participant['color_mode'] ?? 'none';
                if (!in_array($ColorMode, ['none', 'xy', 'mirek'], true)) {
                    $EntryErrors[] = 'color_mode muss none, xy oder mirek sein.';
                } else {
                    $DesiredState['color_mode'] = $ColorMode;
                }

                if ($ColorMode === 'xy') {
                    $XY = $Participant['xy'] ?? null;
                    if (
                        !is_array($XY)
                        || !is_numeric($XY['x'] ?? null)
                        || !is_numeric($XY['y'] ?? null)
                        || !is_finite((float)$XY['x'])
                        || !is_finite((float)$XY['y'])
                        || (float)$XY['x'] < 0
                        || (float)$XY['x'] > 1
                        || (float)$XY['y'] < 0
                        || (float)$XY['y'] > 1
                    ) {
                        $EntryErrors[] = 'color_mode xy benötigt gültige x- und y-Werte zwischen 0 und 1.';
                    } else {
                        $DesiredState['xy'] = [
                            'x' => (float)$XY['x'],
                            'y' => (float)$XY['y']
                        ];
                    }
                } elseif ($ColorMode === 'mirek') {
                    $Mirek = $Participant['colortemp'] ?? null;
                    if (!is_int($Mirek) || $Mirek < 153 || $Mirek > 500) {
                        $EntryErrors[] = 'color_mode mirek benötigt colortemp zwischen 153 und 500.';
                    } else {
                        $DesiredState['mirek'] = $Mirek;
                    }
                }

                // Transition wird in Millisekunden direkt an die Hue Bridge übergeben.
                if (array_key_exists('transition', $Participant)) {
                    $Transition = $Participant['transition'];
                    if (!is_int($Transition) || $Transition < 0) {
                        $EntryErrors[] = 'transition muss eine nichtnegative Integer-Dauer in Millisekunden sein.';
                    } else {
                        $DesiredState['transition'] = $Transition;
                    }
                }
            }

            $HueData = null;
            $BridgeKey = '';
            $ResourceType = '';
            $ResourceID = '';
            $GroupedLightID = null;
            $UniqueID = '';
            $UniqueRefID = '';
            $PowerSupplies = [];

            if (is_int($ObjectID) && $ObjectID > 0 && IPS_ObjectExists($ObjectID)) {
                $HueDataID = @IPS_GetObjectIDByIdent('HueData', $ObjectID);
                if ($HueDataID === false) {
                    $EntryErrors[] = 'HueData fehlt am Symcon-Objekt.';
                } else {
                    $HueData = json_decode(GetValueString($HueDataID), true);
                    if (!is_array($HueData)) {
                        $EntryErrors[] = 'HueData enthält kein gültiges JSON-Objekt.';
                    }
                }
            }

            if (is_array($HueData)) {
                $BridgeKey = strtoupper(trim((string)($HueData['bridge'] ?? '')));
                $LightRID = trim((string)($HueData['light_rid'] ?? ''));

                if ($BridgeKey === '') {
                    $EntryErrors[] = 'bridge fehlt in HueData.';
                }

                if ($LightRID !== '') {
                    $ResourceType = 'light';
                    $ResourceID = $LightRID;
                    $UniqueID = $LightRID;
                    $UniqueRefID = $LightRID;
                    // Einzellicht: keine grouped_light-Ressource vorhanden.
                } elseif (strtolower(trim((string)($HueData['resource_type'] ?? ''))) === 'zone') {
                    $ResourceType = 'zone';
                    // resource_id identifiziert die Zone selbst; grouped_light_id ist ihr Steuerungsdienst.
                    $ResourceID = trim((string)($HueData['resource_id'] ?? ''));
                    $GroupedLightID = trim((string)($HueData['grouped_light_id'] ?? ''));
                    $Reference = $HueData['reference'] ?? [];
                    $UniqueRefID = is_array($Reference)
                        ? trim((string)($Reference['light_rid'] ?? ''))
                        : '';
                    $UniqueID = $ResourceID;

                    if ($ResourceID === '') {
                        $EntryErrors[] = 'resource_id der Hue-Zone fehlt.';
                    }
                    if ($GroupedLightID === '') {
                        $EntryErrors[] = 'grouped_light_id der Hue-Zone fehlt.';
                    }
                    if ($UniqueRefID === '') {
                        $EntryWarnings[] = 'reference.light_rid fehlt in HueData; uniqueRefId bleibt leer.';
                    }
                } else {
                    $EntryErrors[] = 'HueData beschreibt weder ein unterstütztes Einzellicht noch eine Hue-Zone.';
                }

                $Supplies = $HueData['power_supplies'] ?? [];
                if (!is_array($Supplies) || !array_is_list($Supplies)) {
                    $EntryErrors[] = 'power_supplies muss eine Liste sein.';
                } else {
                    foreach ($Supplies as $SupplyIndex => $Supply) {
                        if (!is_array($Supply)) {
                            $EntryErrors[] = 'power_supplies[' . $SupplyIndex . '] ist kein Objekt.';
                            continue;
                        }
                        $SupplyID = $Supply['symcon_id'] ?? null;
                        $Allowed = $Supply['switch_allowed'] ?? 0;
                        if (
                            (!is_int($SupplyID) && !(is_string($SupplyID) && ctype_digit($SupplyID)))
                            || (int)$SupplyID <= 0
                        ) {
                            $EntryErrors[] = 'power_supplies[' . $SupplyIndex . '].symcon_id ist ungültig.';
                            continue;
                        }
                        if (
                            (!is_int($Allowed) && !(is_string($Allowed) && ctype_digit($Allowed)))
                            || (int)$Allowed < 0
                            || (int)$Allowed > 3
                        ) {
                            $EntryErrors[] = 'power_supplies[' . $SupplyIndex . '].switch_allowed muss eine Bitmaske von 0 bis 3 sein.';
                            continue;
                        }
                        $Allowed = (int)$Allowed;
                        $PowerSupplies[] = [
                            'id_Symcon' => (int)$SupplyID,
                            'switch_on_allowed' => ($Allowed & 1) === 1,
                            'switch_off_allowed' => ($Allowed & 2) === 2,
                            'permission_text' => match ($Allowed) {
                                0 => 'EIN und AUS nicht freigegeben',
                                1 => 'Nur EIN freigegeben',
                                2 => 'Nur AUS freigegeben',
                                3 => 'EIN und AUS freigegeben'
                            }
                        ];
                    }
                }
            }

            $EntryWarnings = $EntryWarnings ?? [];
            $HueInstructions[] = [
                'id_Symcon' => is_int($ObjectID) ? $ObjectID : null,
                'name' => (string)($Participant['name'] ?? ''),
                'bridge_key' => $BridgeKey,
                'resource_type' => $ResourceType,
                // resource_id = Einzellicht-RID oder Zonen-ID; bei Zone separat grouped_light_id.
                'resource_id' => $ResourceID,
                'grouped_light_id' => $GroupedLightID,
                'uniqueid' => $UniqueID,
                'uniqueRefId' => $UniqueRefID,
                'desired_state' => $DesiredState,
                'power' => [
                    // Ohne zugeordnete Versorgung wird ausdrücklich keine Versorgungsaktion geplant.
                    'supply_action' => $PowerSupplies === []
                        ? 'no_supplies'
                        : ((($Status ?? null) === 1) ? 'ensure_on' : 'ensure_off'),
                    'supply_action_text' => $PowerSupplies === []
                        ? 'Keine Versorgung zugeordnet – es wird nichts geschaltet.'
                        : ((($Status ?? null) === 1)
                            ? 'Versorgung bei Hue EIN einschalten, sofern freigegeben.'
                            : 'Versorgung nach erfolgreichem Hue AUS ausschalten, sofern freigegeben.'),
                    'supplies' => $PowerSupplies
                ],
                'validation' => [
                    'valid' => $EntryErrors === [],
                    'errors' => $EntryErrors,
                    'warnings' => $EntryWarnings
                ]
            ];

            foreach ($EntryErrors as $Error) {
                $Errors[] = [
                    'section' => 'participants',
                    'id_Symcon' => $ObjectID,
                    'error' => $Error
                ];
            }
            foreach ($EntryWarnings as $Warning) {
                $Warnings[] = [
                    'section' => 'participants',
                    'id_Symcon' => $ObjectID,
                    'warning' => $Warning
                ];
            }
        }

        $SceneOtherObjects = $Scene['otherObjects'] ?? [];
        if (!is_array($SceneOtherObjects) || !array_is_list($SceneOtherObjects)) {
            $Errors[] = ['section' => 'otherObjects', 'error' => 'otherObjects muss eine Liste sein.'];
            $SceneOtherObjects = [];
        }

        foreach ($SceneOtherObjects as $Index => $OtherObject) {
            $EntryErrors = [];
            if (!is_array($OtherObject)) {
                $OtherInstructions[] = [
                    'index' => $Index,
                    'validation' => ['valid' => false, 'errors' => ['OtherObject-Eintrag ist kein Objekt.'], 'warnings' => []]
                ];
                $Errors[] = ['section' => 'otherObjects', 'index' => $Index, 'error' => 'OtherObject-Eintrag ist kein Objekt.'];
                continue;
            }

            $ObjectID = $OtherObject['id_Symcon'] ?? null;
            if (
                !is_int($ObjectID)
                || $ObjectID <= 0
                || !IPS_ObjectExists($ObjectID)
            ) {
                $EntryErrors[] = 'id_Symcon fehlt, ist ungültig oder das Symcon-Objekt existiert nicht.';
            } else {
                $Object = IPS_GetObject($ObjectID);
                $VariableInfo = ($Object['ObjectType'] ?? null) === OBJECTTYPE_VARIABLE
                    ? @IPS_GetVariable($ObjectID)
                    : false;
                if (
                    !is_array($VariableInfo)
                    || !in_array(
                        $VariableInfo['VariableType'] ?? null,
                        [VARIABLETYPE_BOOLEAN, VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT],
                        true
                    )
                ) {
                    $EntryErrors[] = 'OtherObject muss eine Boolean-, Integer- oder Float-Variable sein.';
                }
            }

            $Status = $OtherObject['status'] ?? null;
            if (!is_bool($Status) && !($Status === 0 || $Status === 1)) {
                $EntryErrors[] = 'OtherObject.status muss einen Ein-/Aus-Zustand (Boolean oder 0/1) enthalten.';
            } else {
                $Status = (bool)$Status;
            }

            $OtherInstructions[] = [
                'id_Symcon' => is_int($ObjectID) ? $ObjectID : null,
                'name' => (string)($OtherObject['name'] ?? ''),
                'desired_state' => $Status,
                'validation' => [
                    'valid' => $EntryErrors === [],
                    'errors' => $EntryErrors,
                    'warnings' => []
                ]
            ];

            foreach ($EntryErrors as $Error) {
                $Errors[] = [
                    'section' => 'otherObjects',
                    'id_Symcon' => $ObjectID,
                    'error' => $Error
                ];
            }
        }

        $Plan = [
            'meta' => [
                'scene_variable_id' => $SceneVariableID,
                'slot' => $SelectedSlot,
                'scene_name' => $SelectedName,
                'scene_last_save' => (string)($Scene['last_save'] ?? ''),
                'plan_created_at' => date('Y-m-d H:i:s'),
                'mode' => $Mode
            ],
            'hue_instructions' => $HueInstructions,
            'other_instructions' => $OtherInstructions,
            'validation' => [
                'valid' => $Errors === [],
                'errors' => $Errors,
                'warnings' => $Warnings
            ],
            'timing' => [
                'prepare_duration_ms' => null,
                'initial_save_ms' => null,
                'participant_execution_ms' => 0.0,
                'progress_save_ms' => 0.0
            ],
            'execution' => [
                'executed' => false,
                'executed_at' => null,
                'completed_at' => null,
                'success_count' => 0,
                'failure_count' => 0,
                'results' => []
            ]
        ];

        // Vorbereitung und initiales Speichern getrennt messen.
        $Plan['timing']['prepare_duration_ms'] = round(
            (hrtime(true) - $PrepareStarted) / 1_000_000,
            2
        );

        // Der validierte Plan wird vor jeder möglichen Aktion dauerhaft abgelegt.
        $PlanJSON = json_encode(
            $Plan,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($PlanJSON === false) {
            $Result['message'] = 'Apply-Plan konnte nicht als JSON kodiert werden: ' . json_last_error_msg();
            return $Result;
        }

        try {
            $InitialSaveStarted = hrtime(true);
            SetValueString($InstructionVariableID, $PlanJSON);
            $Plan['timing']['initial_save_ms'] = round(
                (hrtime(true) - $InitialSaveStarted) / 1_000_000,
                2
            );
        } catch (Throwable $Exception) {
            $Result['message'] = 'Apply-Plan konnte nicht in InstructionJson gespeichert werden: ' . $Exception->getMessage();
            return $Result;
        }

        $Result['saved'] = true;
        $Result['valid'] = $Errors === [];
        $Result['instruction_variable_id'] = $InstructionVariableID;
        $Result['errors'] = $Errors;
        $Result['warnings'] = $Warnings;

        // Ein ungültiger Plan wird niemals teilweise ausgeführt.
        if ($Errors !== []) {
            $Result['ok'] = false;
            $Result['plan'] = $Plan;
            $Result['message'] = 'Apply-Plan wurde mit Validierungsfehlern gespeichert. Es wurden keine Schaltbefehle ausgeführt.';
            return $Result;
        }

        if ($Mode === 'execute') {
            $HueApi = $this->HueApi;
            if ($Plan['hue_instructions'] !== [] && $HueApi === null) {
                $Result['ok'] = false;
                $Result['plan'] = $Plan;
                $Result['message'] = 'Für die Hue-Teilnehmer ist keine initialisierte Hue API verfügbar. Es wurde kein Teilnehmer geschaltet.';
                return $Result;
            }
            $ControlManager = $HueApi !== null
                ? new HW20_HueControlManager($HueApi, null, $this->CapabilityProvider)
                : null;
            $Plan['execution']['executed'] = true;
            $Plan['execution']['executed_at'] = date('Y-m-d H:i:s');

            // Andere HW20-Teilnehmer (insbesondere KNX) vor den Hue-Teilnehmern ausführen.
            // Fehler einzelner OtherObjects werden protokolliert; die übrigen Teilnehmer laufen weiter.
            foreach ($Plan['other_instructions'] as $Instruction) {
                $ParticipantStarted = hrtime(true);
                try {
                    if (!function_exists('RequestAction')) {
                        throw new RuntimeException('RequestAction() ist in dieser Symcon-Umgebung nicht verfügbar.');
                    }

                    $ActionResult = RequestAction(
                        (int)$Instruction['id_Symcon'],
                        (bool)$Instruction['desired_state']
                    );
                    $Success = $ActionResult !== false;
                    $Plan['execution']['results'][] = [
                        'type' => 'other',
                        'id_Symcon' => $Instruction['id_Symcon'],
                        'name' => $Instruction['name'],
                        'ok' => $Success,
                        'result' => $ActionResult
                    ];
                    if ($Success) {
                        $Plan['execution']['success_count']++;
                    } else {
                        $Plan['execution']['failure_count']++;
                    }
                } catch (Throwable $Exception) {
                    $Plan['execution']['failure_count']++;
                    $Plan['execution']['results'][] = [
                        'type' => 'other',
                        'id_Symcon' => $Instruction['id_Symcon'],
                        'name' => $Instruction['name'],
                        'ok' => false,
                        'error' => $Exception->getMessage()
                    ];
                }

                $LastResultIndex = array_key_last($Plan['execution']['results']);
                if ($LastResultIndex !== null) {
                    $ParticipantDuration = round((hrtime(true) - $ParticipantStarted) / 1_000_000, 2);
                    $Plan['execution']['results'][$LastResultIndex]['duration_ms'] = $ParticipantDuration;
                    $Plan['timing']['participant_execution_ms'] += $ParticipantDuration;
                }

                $ProgressSaveStarted = hrtime(true);
                SetValueString(
                    $InstructionVariableID,
                    json_encode($Plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
                $Plan['timing']['progress_save_ms'] += round(
                    (hrtime(true) - $ProgressSaveStarted) / 1_000_000,
                    2
                );
            }

            // Scene Apply wird in gemeinsame Phasen aufgeteilt:
            // 1. benötigte Versorgungen einschalten (noch ohne Wartezeit),
            // 2. alle OFF-Ziele ausschalten und deren nicht gemeinsam genutzte
            //    Versorgungen nach erfolgreichem Hue-OFF abschalten,
            // 3. einmalige Stabilisierung, falls mindestens eine Versorgung
            //    neu eingeschaltet wurde,
            // 4. ON-Ziele mit vollständigen Szenenparametern einschalten.
            $HueStageResults = [];
            $HueDurationMs = [];
            $OnInstructions = [];
            $OffInstructions = [];
            $KeepOnSupplyIDs = [];
            $NewlyPoweredSupplyIDs = [];
            $PreparedSupplyIDs = [];

            foreach ($Plan['hue_instructions'] as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $DesiredOn = (int)$Instruction['desired_state']['status'] === 1;
                if ($DesiredOn) {
                    $OnInstructions[] = $Instruction;
                    foreach ($ControlManager->GetPowerSupplyIDs($ObjectID) as $SupplyID) {
                        $KeepOnSupplyIDs[$SupplyID] = true;
                    }
                } else {
                    $OffInstructions[] = $Instruction;
                }

                $HueDurationMs[$ObjectID] = 0.0;
                $HueStageResults[$ObjectID] = [
                    'type' => 'hue',
                    'id_Symcon' => $Instruction['id_Symcon'],
                    'name' => $Instruction['name'],
                    'ok' => false,
                    'power_on' => null,
                    'hue_off' => null,
                    'power_off' => null,
                    'stabilization' => null,
                    'post_stabilization_off' => null,
                    'pre_power_on_off' => null,
                    'hue_on' => null
                ];
            }

            // Phase 1: Versorgungen aller ON-Ziele einschalten. Die
            // ControlManager-Prüfung verhindert unnötige Schaltanforderungen.
            foreach ($OnInstructions as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $PhaseStarted = hrtime(true);
                try {
                    $PowerResult = $ControlManager->PreparePowerOn(
                        $ObjectID,
                        array_map('intval', array_keys($PreparedSupplyIDs))
                    );
                    $HueStageResults[$ObjectID]['power_on'] = $PowerResult;
                    foreach (($PowerResult['items'] ?? []) as $PowerItem) {
                        $SupplyID = (int)($PowerItem['symcon_id'] ?? 0);
                        $SupplyStatus = (string)($PowerItem['status'] ?? '');
                        if ($SupplyID > 0 && $SupplyStatus === 'switch_requested') {
                            $NewlyPoweredSupplyIDs[$SupplyID] = true;
                            $PreparedSupplyIDs[$SupplyID] = true;
                        } elseif ($SupplyID > 0 && $SupplyStatus === 'already_in_state') {
                            $PreparedSupplyIDs[$SupplyID] = true;
                        }
                    }
                } catch (Throwable $Exception) {
                    $HueStageResults[$ObjectID]['power_on'] = [
                        'ok' => false,
                        'error' => $Exception->getMessage()
                    ];
                }
                $HueDurationMs[$ObjectID] += round((hrtime(true) - $PhaseStarted) / 1_000_000, 2);
            }

            // Phase 2: OFF-Ziele sofort ausschalten. Gemeinsame Versorgungen,
            // die ein ON-Ziel benötigt, bleiben dabei eingeschaltet.
            foreach ($OffInstructions as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $PhaseStarted = hrtime(true);
                try {
                    $HueOffResult = $ControlManager->SetHueOnly($ObjectID, ['on' => false]);
                    $HueStageResults[$ObjectID]['hue_off'] = $HueOffResult;
                    if (!empty($HueOffResult['ok'])) {
                        $HueStageResults[$ObjectID]['power_off'] =
                            $ControlManager->PowerOffAfterHue(
                                $ObjectID,
                                array_map('intval', array_keys($KeepOnSupplyIDs))
                            );
                    } else {
                        $HueStageResults[$ObjectID]['power_off'] = [
                            'ok' => true,
                            'skipped' => true,
                            'reason' => 'Hue-OFF war nicht erfolgreich; Versorgungen bleiben unverändert.'
                        ];
                    }
                } catch (Throwable $Exception) {
                    $HueStageResults[$ObjectID]['hue_off'] = [
                        'ok' => false,
                        'error' => $Exception->getMessage()
                    ];
                    $HueStageResults[$ObjectID]['power_off'] = [
                        'ok' => true,
                        'skipped' => true,
                        'reason' => 'Hue-OFF konnte nicht bestätigt werden; Versorgungen bleiben unverändert.'
                    ];
                }
                $HueDurationMs[$ObjectID] += round((hrtime(true) - $PhaseStarted) / 1_000_000, 2);
            }

            // Phase 3: genau eine gemeinsame Wartezeit, nur wenn eine
            // Versorgung tatsächlich neu eingeschaltet wurde.
            $StabilizationResult = [
                'ok' => true,
                'skipped' => true,
                'stabilization_ms' => 0.0
            ];
            if ($NewlyPoweredSupplyIDs !== []) {
                $StabilizationResult = $ControlManager->WaitForPowerStabilization();
            }

            foreach ($OnInstructions as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $UsesNewSupply = array_intersect(
                    $ControlManager->GetPowerSupplyIDs($ObjectID),
                    array_map('intval', array_keys($NewlyPoweredSupplyIDs))
                ) !== [];
                if ($UsesNewSupply) {
                    $HueStageResults[$ObjectID]['stabilization'] = $StabilizationResult;
                }
            }

            // OFF-Ziele, deren Versorgung durch ein anderes ON-Ziel neu
            // eingeschaltet wurde, erhalten nach dem Hochfahren einen zweiten
            // OFF-Befehl. So bleibt auch eine zuvor stromlose OFF-Lampe dunkel.
            if ($NewlyPoweredSupplyIDs !== []) {
                foreach ($OffInstructions as $Instruction) {
                    $ObjectID = (int)$Instruction['id_Symcon'];
                    $SharedNewSupply = array_intersect(
                        $ControlManager->GetPowerSupplyIDs($ObjectID),
                        array_map('intval', array_keys($NewlyPoweredSupplyIDs))
                    ) !== [];

                    if (!$SharedNewSupply) {
                        continue;
                    }

                    $PhaseStarted = hrtime(true);
                    try {
                        $RetryOffResult = $ControlManager->SetHueOnly($ObjectID, ['on' => false]);
                        $HueStageResults[$ObjectID]['post_stabilization_off'] = $RetryOffResult;

                        // War der erste OFF-Versuch erfolglos, wird die
                        // Versorgung erst nach dem nun bestätigten OFF beendet.
                        if (
                            !empty($RetryOffResult['ok'])
                            && !empty($HueStageResults[$ObjectID]['power_off']['skipped'])
                        ) {
                            $HueStageResults[$ObjectID]['power_off'] =
                                $ControlManager->PowerOffAfterHue(
                                    $ObjectID,
                                    array_map('intval', array_keys($KeepOnSupplyIDs))
                                );
                        }
                    } catch (Throwable $Exception) {
                        $HueStageResults[$ObjectID]['post_stabilization_off'] = [
                            'ok' => false,
                            'error' => $Exception->getMessage()
                        ];
                    }
                    $HueDurationMs[$ObjectID] += round((hrtime(true) - $PhaseStarted) / 1_000_000, 2);
                }
            }

            // Phase 4: ON-Ziele mit vollständigen Parametern einschalten.
            foreach ($OnInstructions as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $PhaseStarted = hrtime(true);
                $Desired = $Instruction['desired_state'];
                $Settings = ['on' => true];
                if (array_key_exists('brightness', $Desired)) {
                    $Settings['brightness'] = $Desired['brightness'];
                }
                if (($Desired['color_mode'] ?? 'none') === 'xy') {
                    $Settings['xy'] = $Desired['xy'];
                } elseif (($Desired['color_mode'] ?? 'none') === 'mirek') {
                    $Settings['mirek'] = $Desired['mirek'];
                }
                if (array_key_exists('transition', $Desired)) {
                    $Settings['transition'] = $Desired['transition'];
                }

                $UsesNewSupply = array_intersect(
                    $ControlManager->GetPowerSupplyIDs($ObjectID),
                    array_map('intval', array_keys($NewlyPoweredSupplyIDs))
                ) !== [];
                if ($UsesNewSupply) {
                    try {
                        $HueStageResults[$ObjectID]['pre_power_on_off'] =
                            $ControlManager->SetPrePowerOnOffIfSingleLight($ObjectID);
                    } catch (Throwable $Exception) {
                        $HueStageResults[$ObjectID]['pre_power_on_off'] = [
                            'ok' => false,
                            'error' => $Exception->getMessage()
                        ];
                    }
                }

                try {
                    $HueStageResults[$ObjectID]['hue_on'] =
                        $ControlManager->SetHueOnly($ObjectID, $Settings);
                } catch (Throwable $Exception) {
                    $HueStageResults[$ObjectID]['hue_on'] = [
                        'ok' => false,
                        'error' => $Exception->getMessage()
                    ];
                }
                $HueDurationMs[$ObjectID] += round((hrtime(true) - $PhaseStarted) / 1_000_000, 2);
            }

            // Teilnehmerergebnisse in ursprünglicher Planreihenfolge sichern.
            foreach ($Plan['hue_instructions'] as $Instruction) {
                $ObjectID = (int)$Instruction['id_Symcon'];
                $Stage = $HueStageResults[$ObjectID];
                $DesiredOn = (int)$Instruction['desired_state']['status'] === 1;

                if ($DesiredOn) {
                    $HueOK = is_array($Stage['hue_on']) && !empty($Stage['hue_on']['ok']);
                    $PowerOK = is_array($Stage['power_on']) && !empty($Stage['power_on']['ok']);
                    $StabilizationOK = $Stage['stabilization'] === null
                        || !empty($Stage['stabilization']['ok']);
                    $Stage['ok'] = $HueOK && $PowerOK && $StabilizationOK;
                } else {
                    $InitialOffOK = is_array($Stage['hue_off']) && !empty($Stage['hue_off']['ok']);
                    $RetryWasRun = $Stage['post_stabilization_off'] !== null;
                    $RetryOK = !$RetryWasRun
                        || (is_array($Stage['post_stabilization_off'])
                            && !empty($Stage['post_stabilization_off']['ok']));
                    $EffectiveOffOK = $RetryWasRun ? $RetryOK : $InitialOffOK;
                    $PowerOffOK = is_array($Stage['power_off']) && !empty($Stage['power_off']['ok']);
                    $Stage['ok'] = $EffectiveOffOK && $PowerOffOK;
                }

                $Stage['duration_ms'] = round($HueDurationMs[$ObjectID] ?? 0.0, 2);
                $Plan['execution']['results'][] = $Stage;
                if ($Stage['ok']) {
                    $Plan['execution']['success_count']++;
                } else {
                    $Plan['execution']['failure_count']++;
                }
                $Plan['timing']['participant_execution_ms'] += $Stage['duration_ms'];

                $ProgressSaveStarted = hrtime(true);
                SetValueString(
                    $InstructionVariableID,
                    json_encode($Plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
                $Plan['timing']['progress_save_ms'] += round(
                    (hrtime(true) - $ProgressSaveStarted) / 1_000_000,
                    2
                );
            }


            $Plan['execution']['completed_at'] = date('Y-m-d H:i:s');
            $Plan['execution']['duration_ms'] = round((hrtime(true) - $ApplyStarted) / 1_000_000, 2);
        }

        $FinalJSON = json_encode(
            $Plan,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($FinalJSON === false) {
            $Result['ok'] = false;
            $Result['message'] = 'Ausführung abgeschlossen, aber der finale Apply-Plan konnte nicht kodiert werden.';
            $Result['plan'] = $Plan;
            return $Result;
        }

        try {
            $FinalSaveStarted = hrtime(true);
            SetValueString($InstructionVariableID, $FinalJSON);
            $FinalSaveDurationMs = round(
                (hrtime(true) - $FinalSaveStarted) / 1_000_000,
                2
            );
        } catch (Throwable $Exception) {
            $Result['ok'] = false;
            $Result['message'] = 'Ausführung abgeschlossen, aber InstructionJson konnte nicht final gespeichert werden: ' . $Exception->getMessage();
            $Result['plan'] = $Plan;
            return $Result;
        }

        $Result['plan'] = $Plan;
        $Result['timing'] = [
            'final_save_ms' => $FinalSaveDurationMs ?? null
        ];
        $Result['ok'] = $Mode === 'dry_run'
            || $Plan['execution']['failure_count'] === 0;
        $Result['message'] = $Mode === 'dry_run'
            ? 'Dry-Run-Plan wurde erstellt und gespeichert. Es wurden keine Schaltbefehle ausgeführt.'
            : ($Plan['execution']['failure_count'] === 0
                ? 'Apply erfolgreich abgeschlossen: ' . $Plan['execution']['success_count'] . ' Teilnehmer ausgeführt.'
                : 'Apply mit Teilfehlern abgeschlossen: ' . $Plan['execution']['success_count']
                    . ' erfolgreich, ' . $Plan['execution']['failure_count'] . ' fehlgeschlagen.');

        return $Result;
    }

    public function PrepareTeachParticipants(array $GroupIDs): array
    {
        $Result = $this->TeachGroups($GroupIDs);

        if (empty($Result['ok'])) {
            return $Result;
        }

        $Result['hue_participants'] = [];
        $Result['other_object_participants'] = [];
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

                    // Im Teach-Pfad sind ausschließlich Hue-Zonen zulässig.
                    // Hue-Räume werden ausdrücklich nicht als Szenenteilnehmer übernommen.
                    $GroupResourceType = strtolower(
                        trim((string)($HueData['resource_type'] ?? ''))
                    );

                    if ($GroupResourceType === 'room') {
                        throw new RuntimeException(
                            'Hue-Räume werden derzeit nicht geteacht. Unterstützt werden einzelne Hue-Leuchten und Hue-Zonen.'
                        );
                    }

                    if ($GroupResourceType === 'zone') {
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

                        $SceneResourceType = 'zone';
                        $UniqueID = $ResourceID;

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
                    if (($Object['ObjectType'] ?? null) !== OBJECTTYPE_VARIABLE) {
                        throw new RuntimeException(
                            'KNX_SWITCH muss auf eine Symcon-Variable zeigen.'
                        );
                    }

                    $VariableInfo = @IPS_GetVariable($ObjectID);
                    if (!is_array($VariableInfo)) {
                        throw new RuntimeException(
                            'Die Variableninformationen konnten nicht gelesen werden.'
                        );
                    }

                    $VariableType = $VariableInfo['VariableType'] ?? null;
                    if (!in_array($VariableType, [VARIABLETYPE_BOOLEAN, VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT], true)) {
                        throw new RuntimeException(
                            'Nicht unterstützter Variablentyp für KNX_SWITCH. Erlaubt sind Boolean, Integer und Float.'
                        );
                    }

                    $Result['other_object_participants'][] = [
                        'object_id' => $ObjectID,
                        'type' => $Type,
                        'variable_type' => $VariableType,
                        'group_ids' => $Participant['group_ids'],
                        'name' => IPS_GetName($ObjectID)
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
