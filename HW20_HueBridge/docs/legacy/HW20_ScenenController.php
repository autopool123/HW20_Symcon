<?php

/**
 * Teacht Szenenteilnehmer über die vorhandenen HW20-Modulfunktionen.
 *
 * Die Teachfunktion übernimmt die Master-Steuerung.
 * HueAPI und DeviceManager werden als Clients aufgerufen.
 *
 * @param array       $sceneData Szenendaten
 * @param string|null $sceneName Name der Zielszene
 * @param int|null    $slot      Slot der Zielszene
 * @param string|null $testFile  Optionale Testdatei
 *
 * @return array Ergebnis des Teach-Vorgangs
 */
function HW20_TeachSceneParticipantsV3(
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

    // --------------------------------------------------
    // 1. Szene bestimmen
    // --------------------------------------------------

    $sceneName = $sceneName !== null
        ? trim($sceneName)
        : null;

    $sceneIdx = null;
    $renameScene = false;

    // Zuerst nach dem Szenennamen suchen.
    if ($sceneName !== null && $sceneName !== '') {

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

    // Wenn der Name nicht existiert:
    // Szene über den Slot suchen und später umbenennen.
    if ($sceneIdx === null && $slot !== null) {

        foreach ($sceneData as $idx => $scene) {

            if (
                isset($scene['slot'])
                && (int)$scene['slot'] === $slot
            ) {
                $sceneIdx = $idx;
                $renameScene = (
                    $sceneName !== null
                    && $sceneName !== ''
                );
                break;
            }
        }
    }

    // Keine passende Szene gefunden.
    if ($sceneIdx === null) {

        $result['message'] =
            'Keine passende Szene anhand von Name oder Slot gefunden.';

        return $result;
    }

    // Teilnehmerliste prüfen.
    if (
        !isset($sceneData[$sceneIdx]['participants'])
        || !is_array($sceneData[$sceneIdx]['participants'])
    ) {

        $result['message'] =
            'Die ausgewählte Szene enthält keine gültige Teilnehmerliste.';

        return $result;
    }

    // --------------------------------------------------
    // 2. Transaktionale Arbeitskopie
    // --------------------------------------------------

    $work = $sceneData[$sceneIdx];

    // Umbenennung zunächst nur in der Arbeitskopie.
    if ($renameScene) {
        $work['scene_name'] = $sceneName;
    }

    $result['scene'] = [
        'index'      => $sceneIdx,
        'slot'       => $work['slot'] ?? null,
        'scene_name' => $work['scene_name'] ?? ''
    ];

    $result['ok'] = true;
    $result['message'] =
        'Szenenauswahl erfolgreich. Teilnehmerverarbeitung folgt.';

    // Die Arbeitskopie wird in den nächsten Schritten
    // durch die Aufrufe der Modulfunktionen verarbeitet.
    // Erst nach erfolgreichem Abschluss wird sie übernommen.

    return $result;
}
