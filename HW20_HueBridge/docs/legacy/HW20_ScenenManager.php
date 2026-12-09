<?php

/**
 * Teacht eine vorhandene Szene anhand der aktuellen Hue API V2.
 *
 * Bridge und Ressourcentyp werden ausschließlich aus der
 * Szenen-JSON übernommen.
 *
 * bridge_key:
 *   Bridge der Haupt- und Referenzressource.
 *
 * resource_type:
 *   Ressourcentyp von uniqueid:
 *   light, grouped_light oder zone.
 *
 * uniqueRefId:
 *   Ressource für Helligkeit, Farbe und Farbtemperatur.
 *
 * Ist uniqueRefId identisch mit uniqueid, wird die bereits
 * gelesene Hauptressource wiederverwendet.
 *
 * Geschrieben wird ausschließlich in die Testdatei.
 */
function HW20_TeachSceneParticipantsV2(
    array &$sceneData,
    ?string $sceneName,
    ?int $slot,
    ?string $testFile = null
): array {

    $result = [
        'ok'       => false,
        'message'  => '',
        'scene'    => null,
        'updated'  => 0,
        'skipped'  => 0,
        'errors'   => [],
        'testFile' => $testFile
    ];

    if (
        !function_exists('HW20_HueReadLight')
        || !function_exists('HW20_HueRequest')
        || !function_exists('HW20_HueResolveRoomOrZoneState')
    ) {
        $result['message'] =
            'Benötigte HW20-Hue-API-Funktionen sind nicht verfügbar.';
        return $result;
    }

    // --------------------------------------------------
    // 1. Szene bestimmen
    // --------------------------------------------------

    $sceneIdx = null;

    if ($sceneName !== null && trim($sceneName) !== '') {
        foreach ($sceneData as $idx => $scene) {
            if (
                isset($scene['scene_name'])
                && $scene['scene_name'] === $sceneName
            ) {
                $sceneIdx = $idx;
                break;
            }
        }
    }

    if ($sceneIdx === null && $slot !== null) {
        foreach ($sceneData as $idx => $scene) {
            if (
                isset($scene['slot'])
                && (int)$scene['slot'] === $slot
            ) {
                $sceneIdx = $idx;

                if ($sceneName !== null && trim($sceneName) !== '') {
                    $sceneData[$sceneIdx]['scene_name'] = $sceneName;
                }

                break;
            }
        }
    }

    if ($sceneIdx === null) {
        $result['message'] =
            'Keine passende Szene anhand von Name oder Slot gefunden.';
        return $result;
    }

    if (
        !isset($sceneData[$sceneIdx]['participants'])
        || !is_array($sceneData[$sceneIdx]['participants'])
    ) {
        $result['message'] =
            'Die ausgewählte Szene enthält keine gültige Teilnehmerliste.';
        return $result;
    }

    $result['scene'] = [
        'index'      => $sceneIdx,
        'slot'       => $sceneData[$sceneIdx]['slot'] ?? null,
        'scene_name' => $sceneData[$sceneIdx]['scene_name'] ?? ''
    ];

    // --------------------------------------------------
    // 2. Teilnehmer aktualisieren
    // --------------------------------------------------

    foreach ($sceneData[$sceneIdx]['participants'] as $idx => &$participant) {

        $uniqueid = trim((string)($participant['uniqueid'] ?? ''));
        $refID = trim((string)($participant['uniqueRefId'] ?? ''));
        $bridgeKey = strtoupper(trim((string)($participant['bridge_key'] ?? '')));
        $resourceType = strtolower(trim((string)($participant['resource_type'] ?? '')));

        // Grunddaten prüfen

        if ($uniqueid === '' || $bridgeKey === '') {
            $result['skipped']++;
            $result['errors'][] = [
                'participant' => $idx,
                'error' => 'uniqueid oder bridge_key fehlt.'
            ];
            continue;
        }

        if (!in_array(
            $resourceType,
            ['light', 'grouped_light', 'zone'],
            true
        )) {
            $result['skipped']++;
            $result['errors'][] = [
                'participant' => $idx,
                'resource' => $uniqueid,
                'error' => 'Ungültiger resource_type: ' . $resourceType
            ];
            continue;
        }

        // Fehlende Referenz bei einer Zone automatisch ergänzen

        if ($refID === '' && $resourceType === 'zone') {

            try {

                $Inventory = HW20_HueInventoryLoad();

                $Zones = $Inventory['bridges'][$bridgeKey]['zones'] ?? [];

                foreach ($Zones as $Zone) {

                    if (($Zone['id'] ?? '') !== $uniqueid) {
                        continue;
                    }

                    foreach (($Zone['children'] ?? []) as $Child) {

                        if (
                            strtolower((string)($Child['rtype'] ?? ''))
                            === 'light'
                            && !empty($Child['rid'])
                        ) {
                            $refID = trim((string)$Child['rid']);
                            $participant['uniqueRefId'] = $refID;
                            break 2;
                        }
                    }
                }

            } catch (Throwable $e) {

                $result['errors'][] = [
                    'participant' => $idx,
                    'resource' => $uniqueid,
                    'error' => 'Hue-Inventar konnte nicht gelesen werden: '
                        . $e->getMessage()
                ];
            }
        }

        // Referenz abschließend prüfen

        if ($refID === '') {
            $result['skipped']++;
            $result['errors'][] = [
                'participant' => $idx,
                'resource' => $uniqueid,
                'error' => 'Keine gültige uniqueRefId vorhanden. '
                    . 'Bei Zonen konnte auch im Inventar keine '
                    . 'Referenzlampe gefunden werden.'
            ];
            continue;
        }

        // --------------------------------------------------
        // 2.1 Hauptressource lesen
        // --------------------------------------------------

        $mainResource = null;
        $mainResult = null;

        switch ($resourceType) {

            case 'light':

                $mainResult = HW20_HueReadLight(
                    $bridgeKey,
                    $uniqueid
                );

                if (
                    !empty($mainResult['ok'])
                    && isset($mainResult['light'])
                    && is_array($mainResult['light'])
                ) {
                    $mainResource = $mainResult['light'];
                }

                break;

            case 'grouped_light':

                $mainResult = HW20_HueRequest(
                    $bridgeKey,
                    'GET',
                    'grouped_light/' . rawurlencode($uniqueid)
                );

                if (
                    !empty($mainResult['ok'])
                    && isset($mainResult['data'][0])
                    && is_array($mainResult['data'][0])
                ) {
                    $mainResource = $mainResult['data'][0];
                }

                break;

            case 'zone':

                $mainResult = HW20_HueResolveRoomOrZoneState(
                    $bridgeKey,
                    'zone',
                    $uniqueid
                );

                if (!empty($mainResult['ok'])) {
                    $mainResource = [
                        'on' => [
                            'on' => $mainResult['on'] ?? null
                        ]
                    ];
                }

                break;
        }

        if ($mainResource === null) {
            $result['skipped']++;
            $result['errors'][] = [
                'participant' => $idx,
                'resource' => $uniqueid,
                'bridge_key' => $bridgeKey,
                'resource_type' => $resourceType,
                'error' => $mainResult['error']
                    ?? 'Hauptressource konnte nicht gelesen werden.'
            ];
            continue;
        }

        // --------------------------------------------------
        // 2.2 Referenzressource lesen
        // --------------------------------------------------

        $refResource = null;
        $refResult = null;

        if ($refID === $uniqueid) {

            // Identische ID: bereits gelesene Ressource verwenden

            $refResource = $mainResource;

        } else {

            // Abweichende Referenz-ID ist laut Inventar eine light

            $refResult = HW20_HueReadLight(
                $bridgeKey,
                $refID
            );

            if (
                !empty($refResult['ok'])
                && isset($refResult['light'])
                && is_array($refResult['light'])
            ) {
                $refResource = $refResult['light'];
            } else {
                $result['errors'][] = [
                    'participant' => $idx,
                    'resource' => $refID,
                    'bridge_key' => $bridgeKey,
                    'error' => $refResult['error']
                        ?? 'Referenzressource konnte nicht gelesen werden.'
                ];
            }
        }

        // --------------------------------------------------
        // 2.3 Status aus Hauptressource übernehmen
        // --------------------------------------------------

        if (isset($mainResource['on']['on'])) {
            $participant['status'] =
                $mainResource['on']['on'] ? 1 : 0;
        }

        // --------------------------------------------------
        // 2.4 Helligkeit aus Referenzressource übernehmen
        // --------------------------------------------------

        if (
            $refResource !== null
            && isset($refResource['dimming']['brightness'])
            && is_numeric($refResource['dimming']['brightness'])
        ) {
            $brightness = (float)$refResource['dimming']['brightness'];

            $participant['brightness'] =
                (int)round(max(0, min(100, $brightness)));
        }

        // --------------------------------------------------
        // 2.5 Farbtemperatur oder XY-Farbe übernehmen
        // --------------------------------------------------

        if ($refResource !== null) {

            $hasValidMirek =
                isset($refResource['color_temperature']['mirek_valid'])
                && $refResource['color_temperature']['mirek_valid'] === true
                && isset($refResource['color_temperature']['mirek'])
                && is_numeric($refResource['color_temperature']['mirek'])
                && (int)$refResource['color_temperature']['mirek'] > 0;

            $hasValidXY =
                isset(
                    $refResource['color']['xy']['x'],
                    $refResource['color']['xy']['y']
                )
                && is_numeric($refResource['color']['xy']['x'])
                && is_numeric($refResource['color']['xy']['y']);

            /*
             * Farbtemperatur hat Vorrang vor XY-Farbe.
             */

            if ($hasValidMirek) {

                $participant['colortemp'] =
                    (int)$refResource['color_temperature']['mirek'];

                // Keine alten Farbwerte einer vorherigen Teach-Aktion behalten.
                $participant['color'] = null;
                $participant['xy'] = null;

            } elseif ($hasValidXY) {

                // Originale Hue-XY-Koordinaten übernehmen.
                $X = (float)$refResource['color']['xy']['x'];
                $Y = (float)$refResource['color']['xy']['y'];

                // Helligkeit für die RGB-Konvertierung bestimmen.
                $colorBrightness =
                    (float)($refResource['dimming']['brightness'] ?? 100);

                // RGB zusätzlich aus den originalen XY-Werten berechnen.
                $rgb = HW20_HueXYToRGBV2(
                    $X,
                    $Y,
                    $colorBrightness
                );

                // Bestehendes Feld bleibt RGB-Integer.
                $participant['color'] = $rgb;

                // Neue zusätzliche Eigenschaft mit den Hue-Originalwerten.
                $participant['xy'] = [
                    'x' => $X,
                    'y' => $Y
                ];

                $participant['colortemp'] = 0;
            }
        }

        // --------------------------------------------------
        // 2.6 Transition weiterhin aus IP-Symcon
        // --------------------------------------------------

        $instId = (int)($participant['id_Symcon'] ?? 0);

        if ($instId > 0 && IPS_ObjectExists($instId)) {

            $transitionVar = GetChildVariableByIdent(
                $instId,
                'transition'
            );

            if ($transitionVar) {
                $participant['transition'] = GetValue($transitionVar);
            }
        }

        $result['updated']++;
    }

    unset($participant);

    // --------------------------------------------------
    // 3. otherObjects aus IP-Symcon aktualisieren
    // --------------------------------------------------

    if (
        isset($sceneData[$sceneIdx]['otherObjects'])
        && is_array($sceneData[$sceneIdx]['otherObjects'])
    ) {
        foreach ($sceneData[$sceneIdx]['otherObjects'] as &$otherObject) {

            $varID = (int)($otherObject['id_Symcon'] ?? 0);

            if ($varID > 0 && IPS_VariableExists($varID)) {
                $otherObject['status'] = GetValue($varID);
            }
        }

        unset($otherObject);

        $sceneData[$sceneIdx]['otherObjects'] =
            array_values($sceneData[$sceneIdx]['otherObjects']);
    }

    // --------------------------------------------------
    // 4. JSON für die Rückgabe vorbereiten
    // --------------------------------------------------

    $sceneData[$sceneIdx]['participants'] =
        array_values($sceneData[$sceneIdx]['participants']);

    $sceneData[$sceneIdx]['last_save'] = date('Y-m-d H:i:s');

    $json = json_encode(
        $sceneData,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        $result['ok'] = false;
        $result['message'] =
            'Die Szenendaten konnten nicht als JSON kodiert werden.';
        $result['errors'][] = [
            'error' => json_last_error_msg()
        ];
        return $result;
    }

    // JSON für das aufrufende Skript bereitstellen
    $result['ok'] = true;
    $result['message'] =
        'Szene wurde aktualisiert. JSON steht zur Rückgabe bereit.';
    $result['json'] = $json;

    return $result;
}






function HW20_TeachSceneParticipantsClaude(
    array &$sceneData,
    ?string $sceneName,
    ?int $slot,
    ?string $testFile = null
): array {

    $result = [
        'ok'       => false,
        'partial'  => false,
        'message'  => '',
        'scene'    => null,
        'updated'  => 0,
        'skipped'  => 0,
        'errors'   => [],
        'testFile' => $testFile
    ];

    foreach (
        [
            'HW20_HueRequest',
            'HW20_HueResolveRoomOrZoneState',
            'HW20_HueInventoryLoad'
        ] as $Required
    ) {
        if (!function_exists($Required)) {
            $result['message'] =
                'Benötigte Funktion nicht verfügbar: ' . $Required;
            return $result;
        }
    }

    // --------------------------------------------------
    // 1. Szene bestimmen (kein stilles Umbenennen)
    // --------------------------------------------------

    $sceneName = trim((string)$sceneName);
    $sceneIdx  = null;

    if ($sceneName !== '') {

        foreach ($sceneData as $idx => $scene) {
            if (($scene['scene_name'] ?? null) === $sceneName) {
                $sceneIdx = $idx;
                break;
            }
        }

        if ($sceneIdx === null) {
            $result['message'] =
                'Keine Szene mit dem Namen gefunden: ' . $sceneName;
            return $result;
        }

        $foundSlot = $sceneData[$sceneIdx]['slot'] ?? null;

        if ($slot !== null && (int)$foundSlot !== $slot) {
            $result['message'] =
                'Name und Slot passen nicht zusammen: "' . $sceneName
                . '" hat Slot ' . var_export($foundSlot, true)
                . ', angegeben wurde Slot ' . $slot . '.';
            return $result;
        }

    } elseif ($slot !== null) {

        foreach ($sceneData as $idx => $scene) {
            if (isset($scene['slot']) && (int)$scene['slot'] === $slot) {
                $sceneIdx = $idx;
                break;
            }
        }

        if ($sceneIdx === null) {
            $result['message'] = 'Keine Szene mit Slot ' . $slot . ' gefunden.';
            return $result;
        }

    } else {
        $result['message'] = 'Weder Szenenname noch Slot angegeben.';
        return $result;
    }

    // Arbeitskopie nur der betroffenen Szene
    $work = $sceneData[$sceneIdx];

    if (!isset($work['participants']) || !is_array($work['participants'])) {
        $result['message'] =
            'Die Szene enthält keine gültige Teilnehmerliste.';
        return $result;
    }

    $result['scene'] = [
        'index'      => $sceneIdx,
        'slot'       => $work['slot'] ?? null,
        'scene_name' => $work['scene_name'] ?? ''
    ];

    // --------------------------------------------------
    // Hilfen: Lazy-Index pro Bridge/Typ, Fehlerprotokoll
    // --------------------------------------------------

    $index = [];

    $fetch = static function (
        string $bridge,
        string $type,
        string $rid
    ) use (&$index): array {

        $key = $bridge . '|' . $type;

        if (!isset($index[$key])) {

            $index[$key] = ['error' => '', 'items' => []];

            $res = HW20_HueRequest($bridge, 'GET', $type);

            if (empty($res['ok'])) {
                $msg = (string)($res['error'] ?? '');
                $index[$key]['error'] = ($msg !== '')
                    ? $msg
                    : 'Lesen von "' . $type . '" fehlgeschlagen.';
            } else {
                foreach (($res['data'] ?? []) as $item) {
                    if (is_array($item) && !empty($item['id'])) {
                        $index[$key]['items'][strtolower((string)$item['id'])] = $item;
                    }
                }
            }
        }

        if ($index[$key]['error'] !== '') {
            return [null, $index[$key]['error']];
        }

        $item = $index[$key]['items'][$rid] ?? null;

        return ($item === null)
            ? [null, 'Ressource nicht auf der Bridge gefunden: ' . $rid]
            : [$item, ''];
    };

    $fail = static function (
        array &$result,
        $idx,
        string $bridge,
        string $resource,
        string $message
    ): void {
        $result['skipped']++;
        $result['errors'][] = [
            'participant' => $idx,
            'bridge_key'  => $bridge,
            'resource'    => $resource,
            'error'       => $message
        ];
    };

    // --------------------------------------------------
    // 2. Teilnehmer aktualisieren
    // --------------------------------------------------

    $inventory = null;

    foreach ($work['participants'] as $idx => $participant) {

        if (!is_array($participant)) {
            $fail($result, $idx, '', '', 'Teilnehmer ist kein Objekt.');
            continue;
        }

        $uid    = strtolower(trim((string)($participant['uniqueid'] ?? '')));
        $ref    = strtolower(trim((string)($participant['uniqueRefId'] ?? '')));
        $bridge = strtoupper(trim((string)($participant['bridge_key'] ?? '')));
        $type   = strtolower(trim((string)($participant['resource_type'] ?? '')));

        if ($uid === '' || $bridge === '') {
            $fail($result, $idx, $bridge, $uid, 'uniqueid oder bridge_key fehlt.');
            continue;
        }

        if (!in_array($type, ['light', 'grouped_light', 'zone'], true)) {
            $fail($result, $idx, $bridge, $uid, 'Ungültiger resource_type: ' . $type);
            continue;
        }

        // Zone ohne Referenz: erste Lampe der Zone aus dem Inventar

        $refNote = '';

        if ($ref === '' && $type === 'zone') {
            try {
                if ($inventory === null) {
                    $inventory = HW20_HueInventoryLoad();
                }

                foreach (($inventory['bridges'][$bridge]['zones'] ?? []) as $zone) {

                    if (strtolower((string)($zone['id'] ?? '')) !== $uid) {
                        continue;
                    }

                    foreach (($zone['children'] ?? []) as $child) {
                        if (
                            strtolower((string)($child['rtype'] ?? '')) === 'light'
                            && !empty($child['rid'])
                        ) {
                            $ref = strtolower(trim((string)$child['rid']));
                            $participant['uniqueRefId'] = $ref;
                            break 2;
                        }
                    }
                }
            } catch (Throwable $e) {
                $refNote = ' Inventar: ' . $e->getMessage();
            }
        }

        if ($ref === '') {
            $fail(
                $result, $idx, $bridge, $uid,
                'Keine uniqueRefId vorhanden und keine Referenzlampe '
                . 'im Inventar gefunden.' . $refNote
            );
            continue;
        }

        // 2.1 Hauptressource (liefert den Status)

        $main = null;
        $err  = '';

        if ($type === 'zone') {

            $zs = HW20_HueResolveRoomOrZoneState($bridge, 'zone', $uid);

            if (!empty($zs['ok'])) {
                $main = ['on' => ['on' => $zs['on'] ?? null]];
            } else {
                $err = (string)($zs['error'] ?? 'Zonenstatus konnte nicht gelesen werden.');
            }

        } else {
            [$main, $err] = $fetch($bridge, $type, $uid);
        }

        if ($main === null) {
            $fail($result, $idx, $bridge, $uid, 'Hauptressource: ' . $err);
            continue;
        }

        // 2.2 Referenzressource (liefert Helligkeit und Farbe)

        if ($ref === $uid) {
            $refResource = $main;
        } else {
            [$refResource, $err] = $fetch($bridge, 'light', $ref);

            if ($refResource === null) {
                $fail($result, $idx, $bridge, $uid, 'Referenzlampe: ' . $err);
                continue;
            }
        }

        // 2.3 Status

        if (isset($main['on']['on'])) {
            $participant['status'] = $main['on']['on'] ? 1 : 0;
        }

        // 2.4 Helligkeit

        if (
            isset($refResource['dimming']['brightness'])
            && is_numeric($refResource['dimming']['brightness'])
        ) {
            $participant['brightness'] =
                (int)round(max(0, min(100, (float)$refResource['dimming']['brightness'])));
        }

        // 2.5 Farbe: ausschließlich XY bzw. Mirek

        $ct = $refResource['color_temperature'] ?? [];
        $xy = $refResource['color']['xy'] ?? [];

        $hasMirek =
            ($ct['mirek_valid'] ?? false) === true
            && is_numeric($ct['mirek'] ?? null)
            && (int)$ct['mirek'] > 0;

        $hasXY =
            is_numeric($xy['x'] ?? null)
            && is_numeric($xy['y'] ?? null);

        // Neutralzustand: nie Werte eines früheren Teach behalten
        $participant['color_mode'] = 'none';
        $participant['colortemp']  = 0;
        $participant['xy']         = null;
        unset($participant['color']);

        if ($hasMirek) {
            $participant['color_mode'] = 'mirek';
            $participant['colortemp']  = (int)$ct['mirek'];
        } elseif ($hasXY) {
            $participant['color_mode'] = 'xy';
            $participant['xy'] = [
                'x' => round((float)$xy['x'], 4),
                'y' => round((float)$xy['y'], 4)
            ];
        }

        // 2.6 Transition weiterhin aus IP-Symcon

        $instId = (int)($participant['id_Symcon'] ?? 0);

        if (
            $instId > 0
            && function_exists('GetChildVariableByIdent')
            && IPS_ObjectExists($instId)
        ) {
            $transitionVar = GetChildVariableByIdent($instId, 'transition');

            if ($transitionVar) {
                $participant['transition'] = GetValue($transitionVar);
            }
        }

        $work['participants'][$idx] = $participant;
        $result['updated']++;
    }

    if ($result['updated'] === 0) {
        $result['message'] =
            'Kein Teilnehmer konnte aktualisiert werden. '
            . 'Die Szenendaten wurden nicht verändert.';
        return $result;
    }

    // --------------------------------------------------
    // 3. otherObjects aus IP-Symcon aktualisieren
    // --------------------------------------------------

    if (isset($work['otherObjects']) && is_array($work['otherObjects'])) {

        foreach ($work['otherObjects'] as $i => $other) {

            $varID = (int)($other['id_Symcon'] ?? 0);

            if ($varID > 0 && IPS_VariableExists($varID)) {
                $work['otherObjects'][$i]['status'] = GetValue($varID);
            }
        }

        $work['otherObjects'] = array_values($work['otherObjects']);
    }

    // --------------------------------------------------
    // 4. JSON erzeugen; $sceneData erst bei Erfolg ändern
    // --------------------------------------------------

    $work['participants'] = array_values($work['participants']);
    $work['last_save']    = date('Y-m-d H:i:s');

    $all = $sceneData;
    $all[$sceneIdx] = $work;

    $json = json_encode(
        $all,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        $result['message'] =
            'Die Szenendaten konnten nicht als JSON kodiert werden. '
            . 'Die Szenendaten wurden nicht verändert.';
        $result['errors'][] = [
            'participant' => null,
            'bridge_key'  => '',
            'resource'    => '',
            'error'       => json_last_error_msg()
        ];
        return $result;
    }

    $sceneData = $all;

    $result['json']    = $json;
    $result['ok']      = (count($result['errors']) === 0);
    $result['partial'] = !$result['ok'];
    $result['message'] = $result['ok']
        ? 'Szene wurde aktualisiert.'
        : 'Szene teilweise aktualisiert: ' . $result['updated']
            . ' aktualisiert, ' . $result['skipped'] . ' übersprungen.';

    return $result;
}