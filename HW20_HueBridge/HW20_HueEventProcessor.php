<?php
/**
 * ============================================================================
 * HW20_HueEventProcessor.php
 *
 * Klasse zur Verarbeitung und Normalisierung von Hue-Ereignissen.
 *
 * Bestandteil des IP-Symcon-Moduls HW20_HueBridge.
 *
 * Version: 1.0
 * ============================================================================
 */

declare(strict_types=1);

class HW20_HueEventProcessor
{
    
    /**
     * Normalisiert ein einzelnes Hue-SSE-Ressourcenereignis.
     *
     * Unterstützte Ressourcen:
     * - light
     * - grouped_light (Room / Zone)
     *
     * SSE-Ereignisse enthalten nur tatsächlich geänderte
     * Eigenschaften. Nicht enthaltene Werte werden nicht ergänzt.
     *
     * @param string $BridgeKey Bridge-Kennung
     * @param array  $Event     Einzelne Hue-Ressource aus dem SSE-Event
     *
     * @return array Normalisierte Ressource oder Fehler
     */
    public function NormalizeEvent(
        string $BridgeKey,
        array $Event
    ): array {

        $BridgeKey = strtoupper(trim($BridgeKey));

        // --------------------------------------------------
        // 1. Bridge prüfen
        // --------------------------------------------------

        if ($BridgeKey === '') {
            return [
                'ok' => false,
                'error' => 'BridgeKey darf nicht leer sein.'
            ];
        }

        // --------------------------------------------------
        // 2. Ressourcentyp und Identifikation ermitteln
        // --------------------------------------------------

        $EventType = strtolower(
            trim((string)($Event['type'] ?? ''))
        );

        $ResourceType = $EventType;
        $ResourceID = '';
        $LightRID = null;
        $GroupedLightID = null;

        switch ($EventType) {

            // ----------------------------------------------
            // Einzellicht
            // ----------------------------------------------

            case 'light':

                $ResourceID = trim(
                    (string)($Event['id'] ?? '')
                );

                $LightRID = $ResourceID;

                break;

            // ----------------------------------------------
            // Gruppenlicht einer Room-/Zone-Ressource
            // ----------------------------------------------

            case 'grouped_light':

                $GroupedLightID = trim(
                    (string)($Event['id'] ?? '')
                );

                $Owner = $Event['owner'] ?? [];

                if (!is_array($Owner)) {
                    return [
                        'ok' => false,
                        'error' => 'Ungültige Owner-Daten im Gruppenereignis.'
                    ];
                }

                $ResourceType = strtolower(
                    trim((string)($Owner['rtype'] ?? ''))
                );
                
                // Bridge-Home-Ereignisse werden nicht verarbeitet.
                if ($ResourceType === 'bridge_home') {
                    return [
                        'ok' => true,
                        'ignored' => true,
                        'reason' => 'Bridge-Home-Ereignis wird ignoriert.'
                    ];
                }

                if (!in_array(
                    $ResourceType,
                    ['room', 'zone'],
                    true
                )) {
                    return [
                        'ok' => false,
                        'error' => 'Ungültiger Ressourcentyp im Gruppenereignis.'
                    ];
                }

                $ResourceID = trim(
                    (string)($Owner['rid'] ?? '')
                );

                break;

            default:

                return [
                    'ok' => false,
                    'error' => 'Nicht unterstützter SSE-Ressourcentyp: '
                        . $EventType
                ];
        }

        // --------------------------------------------------
        // 3. Identifikationsdaten prüfen
        // --------------------------------------------------

        if ($ResourceID === '') {
            return [
                'ok' => false,
                'error' => 'Resource-ID fehlt im SSE-Ereignis.'
            ];
        }

        if (
            $EventType === 'grouped_light'
            && $GroupedLightID === ''
        ) {
            return [
                'ok' => false,
                'error' => 'Grouped-Light-ID fehlt im SSE-Ereignis.'
            ];
        }

        // --------------------------------------------------
        // 4. Nur tatsächlich enthaltene Zustandsänderungen
        //    in die HW20-Struktur übernehmen
        // --------------------------------------------------

        $State = [];

        // Ein/Aus
        if (
            isset($Event['on'])
            && is_array($Event['on'])
            && array_key_exists('on', $Event['on'])
        ) {
            $State['on'] = $Event['on']['on'];
        }

        // Helligkeit
        if (
            isset($Event['dimming'])
            && is_array($Event['dimming'])
            && array_key_exists('brightness', $Event['dimming'])
        ) {
            $Brightness = $Event['dimming']['brightness'];

            $State['brightness'] = is_numeric($Brightness)
                ? (float)$Brightness
                : null;
        }

        // XY-Farbe
        if (
            isset($Event['color'])
            && is_array($Event['color'])
            && array_key_exists('xy', $Event['color'])
        ) {
            $State['color'] = [
                'xy' => $Event['color']['xy']
            ];
        }

        // Farbtemperatur
        if (
            isset($Event['color_temperature'])
            && is_array($Event['color_temperature'])
            && array_key_exists('mirek', $Event['color_temperature'])
        ) {
            $State['color_temperature'] = [
                'mirek' => $Event['color_temperature']['mirek']
            ];
        }

        // --------------------------------------------------
        // 5. Einheitliche Rückgabestruktur
        // --------------------------------------------------

        return [
            'ok' => true,
            'bridge' => $BridgeKey,

            'resource_type' => $ResourceType,
            'resource_id' => $ResourceID,

            'light_rid' => $LightRID,
            'grouped_light_id' => $GroupedLightID,

            'name' => $Event['metadata']['name'] ?? null,

            'state' => $State,

            'raw' => $Event
        ];
    }

}//end class