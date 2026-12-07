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
        // 2. Ressourcentyp ermitteln
        // --------------------------------------------------

        $EventType = strtolower(
            trim((string)($Event['type'] ?? ''))
        );

        // --------------------------------------------------
        // 3. Einzellicht
        // --------------------------------------------------

        if ($EventType === 'light') {

            $ResourceID = trim(
                (string)($Event['id'] ?? '')
            );

            if ($ResourceID === '') {
                return [
                    'ok' => false,
                    'error' => 'Light Resource-ID fehlt.'
                ];
            }

            $State = [];

            if (
                isset($Event['on'])
                && is_array($Event['on'])
                && array_key_exists('on', $Event['on'])
            ) {
                $State['on'] = $Event['on']['on'];
            }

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

            if (
                isset($Event['color'])
                && is_array($Event['color'])
                && array_key_exists('xy', $Event['color'])
            ) {
                $State['color'] = [
                    'xy' => $Event['color']['xy']
                ];
            }

            if (
                isset($Event['color_temperature'])
                && is_array($Event['color_temperature'])
                && array_key_exists('mirek', $Event['color_temperature'])
            ) {
                $State['color_temperature'] = [
                    'mirek' => $Event['color_temperature']['mirek']
                ];
            }

            return [
                'ok' => true,
                'bridge' => $BridgeKey,
                'resource_type' => 'light',
                'resource_id' => $ResourceID,
                'light_rid' => $ResourceID,
                'grouped_light_id' => null,
                'name' => $Event['metadata']['name'] ?? null,
                'state' => $State,
                'raw' => $Event
            ];
        }

        // --------------------------------------------------
        // 4. Gruppenlicht (Room / Zone)
        // --------------------------------------------------

        if ($EventType === 'grouped_light') {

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

            if ($ResourceType === 'bridge_home') {
                return [
                    'ok' => true,
                    'ignored' => true,
                    'reason' => 'Bridge-Home-Ereignis wird ignoriert.'
                ];
            }

            if (!in_array($ResourceType, ['room', 'zone'], true)) {
                return [
                    'ok' => false,
                    'error' => 'Ungültiger Ressourcentyp im Gruppenereignis.'
                ];
            }

            $ResourceID = trim(
                (string)($Owner['rid'] ?? '')
            );

            if ($ResourceID === '' || $GroupedLightID === '') {
                return [
                    'ok' => false,
                    'error' => 'Resource-ID oder Grouped-Light-ID fehlt.'
                ];
            }

            $State = [];

            if (
                isset($Event['on'])
                && is_array($Event['on'])
                && array_key_exists('on', $Event['on'])
            ) {
                $State['on'] = $Event['on']['on'];
            }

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

            if (
                isset($Event['color'])
                && is_array($Event['color'])
                && array_key_exists('xy', $Event['color'])
            ) {
                $State['color'] = [
                    'xy' => $Event['color']['xy']
                ];
            }

            if (
                isset($Event['color_temperature'])
                && is_array($Event['color_temperature'])
                && array_key_exists('mirek', $Event['color_temperature'])
            ) {
                $State['color_temperature'] = [
                    'mirek' => $Event['color_temperature']['mirek']
                ];
            }

            return [
                'ok' => true,
                'bridge' => $BridgeKey,
                'resource_type' => $ResourceType,
                'resource_id' => $ResourceID,
                'light_rid' => null,
                'grouped_light_id' => $GroupedLightID,
                'name' => $Event['metadata']['name'] ?? null,
                'state' => $State,
                'raw' => $Event
            ];
        }

        // --------------------------------------------------
        // 5. Geräteverfügbarkeit
        // --------------------------------------------------

        if ($EventType === 'zigbee_connectivity') {

            $Owner = $Event['owner'] ?? [];

            if (!is_array($Owner)) {
                return [
                    'ok' => false,
                    'error' => 'Ungültige Owner-Daten im Connectivity-Ereignis.'
                ];
            }

            $DeviceID = trim(
                (string)($Owner['rid'] ?? '')
            );

            if (
                strtolower((string)($Owner['rtype'] ?? ''))
                !== 'device'
                || $DeviceID === ''
            ) {
                return [
                    'ok' => false,
                    'error' => 'Ungültige Geräteidentifikation im Connectivity-Ereignis.'
                ];
            }

            $Status = strtolower(
                trim((string)($Event['status'] ?? ''))
            );

            if (!in_array(
                $Status,
                ['connected', 'disconnected', 'connectivity_issue'],
                true
            )) {
                return [
                    'ok' => false,
                    'error' => 'Unbekannter Connectivity-Status: ' . $Status
                ];
            }

            return [
                'ok' => true,
                'bridge' => $BridgeKey,
                'resource_type' => 'zigbee_connectivity',
                'device_id' => $DeviceID,
                'presence_status' => $Status,
                'raw' => $Event
            ];
        }

        // --------------------------------------------------
        // 6. Nicht benötigte Ressourcentypen ignorieren
        // --------------------------------------------------

        return [
            'ok' => true,
            'ignored' => true,
            'reason' => 'Nicht benötigter Ressourcentyp: ' . $EventType
        ];
    }


}//end class