<?php
declare(strict_types=1);

/**
 * Zentrale fachliche Verarbeitung statischer Hue-Light-Capabilities.
 *
 * Laufzeitwerte (z. B. mirek_valid, aktueller Mirek-Wert, Helligkeit und
 * Farbmodus) sind ausdrücklich nicht Bestandteil dieses Modells.
 */
class HW20_HueCapabilityManager
{
    public const SCHEMA_VERSION = 1;

    /**
     * Extrahiert ausschließlich statische Fähigkeiten einer Hue-Light-Ressource.
     *
     * @return array<string,mixed>
     */
    public function ExtractCapabilities(
        string $BridgeKey,
        string $ResourceID,
        array $Light
    ): array {
        $BridgeKey = strtoupper(trim($BridgeKey));
        $ResourceID = trim($ResourceID);

        if ($BridgeKey === '' || $ResourceID === '') {
            throw new InvalidArgumentException('BridgeKey und Hue-Resource-ID dürfen nicht leer sein.');
        }

        if (($Light['id'] ?? null) !== $ResourceID) {
            throw new InvalidArgumentException('Die Light-Ressource passt nicht zur angeforderten Hue-ID.');
        }

        $Dimming = is_array($Light['dimming'] ?? null) ? $Light['dimming'] : [];
        $Color = is_array($Light['color'] ?? null) ? $Light['color'] : [];
        $XY = is_array($Color['xy'] ?? null) ? $Color['xy'] : [];
        $Gamut = is_array($Color['gamut'] ?? null) ? $Color['gamut'] : [];
        $Temperature = is_array($Light['color_temperature'] ?? null)
            ? $Light['color_temperature']
            : [];
        $Schema = is_array($Temperature['mirek_schema'] ?? null)
            ? $Temperature['mirek_schema']
            : [];

        $HasMirekRange =
            isset($Schema['mirek_minimum'], $Schema['mirek_maximum'])
            && is_numeric($Schema['mirek_minimum'])
            && is_numeric($Schema['mirek_maximum']);

        $Minimum = $HasMirekRange ? (float)$Schema['mirek_minimum'] : null;
        $Maximum = $HasMirekRange ? (float)$Schema['mirek_maximum'] : null;
        $Plausible = $HasMirekRange
            && $Minimum >= 153
            && $Maximum <= 500
            && $Minimum <= $Maximum;

        $GamutType = $Color['gamut_type'] ?? null;
        if (!is_string($GamutType) || trim($GamutType) === '') {
            $GamutType = null;
        }

        $ValidGamut = $this->ValidateGamut($Gamut) ? $Gamut : null;

        return [
            'ok' => true,
            'bridge_key' => $BridgeKey,
            'resource_id' => $ResourceID,
            'name' => (string)($Light['metadata']['name'] ?? ''),
            'on_off' => array_key_exists('on', $Light)
                && is_array($Light['on'])
                && array_key_exists('on', $Light['on']),
            'dimming' => array_key_exists('brightness', $Dimming),
            'min_dim_level' => isset($Dimming['min_dim_level'])
                && is_numeric($Dimming['min_dim_level'])
                    ? (float)$Dimming['min_dim_level']
                    : null,
            'xy_color' => isset($XY['x'], $XY['y'])
                && is_numeric($XY['x'])
                && is_numeric($XY['y']),
            'gamut_type' => $GamutType,
            'gamut' => $ValidGamut,
            'color_temperature' => $HasMirekRange,
            'mirek_minimum' => $Minimum,
            'mirek_maximum' => $Maximum,
            'mirek_range_plausible' => $Plausible,
            'color_temperature_usable' => $Plausible
        ];
    }

    /**
     * Ermittelt gemeinsame Bedienfähigkeiten; jeder Teilnehmer muss die Funktion unterstützen.
     * @return array{on_off:bool,dimming:bool,xy_color:bool,color_temperature:bool}
     */
    public function GetCommonFeatures(array $Capabilities): array
    {
        $Features = ['on_off' => false, 'dimming' => false, 'xy_color' => false, 'color_temperature' => false];
        if ($Capabilities === []) {
            return $Features;
        }
        foreach ($Features as $Key => $_) {
            $Features[$Key] = true;
        }
        foreach ($Capabilities as $ResourceID => $Capability) {
            if (!is_array($Capability)) {
                throw new InvalidArgumentException('Ungültiger Capability-Datensatz für Light ' . (string)$ResourceID . '.');
            }
            $Features['on_off'] = $Features['on_off'] && !empty($Capability['on_off']);
            $Features['dimming'] = $Features['dimming'] && !empty($Capability['dimming']);
            $Features['xy_color'] = $Features['xy_color'] && !empty($Capability['xy_color']);
            $Features['color_temperature'] = $Features['color_temperature']
                && !empty($Capability['color_temperature'])
                && !empty($Capability['color_temperature_usable']);
        }
        return $Features;
    }

    /**
     * Prüft, ob die übergebenen Einstellungen von allen Teilnehmern unterstützt
     * werden. Der Schlüssel des Capabilities-Arrays ist jeweils die Hue-Resource-ID.
     *
     * @return array<int,array<string,mixed>>
     */
    public function ValidateSettings(array $Settings, array $Capabilities): array
    {
        $Problems = [];

        foreach ($Capabilities as $ResourceID => $Capability) {
            $Name = (string)($Capability['name'] ?? '');
            if ($Name === '') {
                $Name = (string)$ResourceID;
            }

            $Checks = [
                'on' => ['on_off', 'Ein/Aus'],
                'brightness' => ['dimming', 'Dimmen'],
                'xy' => ['xy_color', 'XY-Farbe']
            ];

            foreach ($Checks as $Setting => [$Field, $Label]) {
                if (
                    array_key_exists($Setting, $Settings)
                    && empty($Capability[$Field])
                ) {
                    $Problems[] = [
                        'resource_id' => (string)$ResourceID,
                        'name' => $Name,
                        'reason' => $Label . ' wird nicht unterstützt.'
                    ];
                }
            }

            if (
                array_key_exists('mirek', $Settings)
                && (
                    empty($Capability['color_temperature'])
                    || empty($Capability['color_temperature_usable'])
                )
            ) {
                $Problems[] = [
                    'resource_id' => (string)$ResourceID,
                    'name' => $Name,
                    'reason' => 'Kein zuverlässig nutzbarer Farbtemperaturbereich.'
                ];
            }
        }

        return $Problems;
    }

    /**
     * Erstellt den Capability-Bestand einer Bridge. Bereits bekannte Light-IDs
     * werden unverändert übernommen; nur neue IDs werden live abgefragt.
     *
     * @param callable(string):array $FetchLight Liefert die Hue-Light-Ressource.
     * @return array{ok:bool,bridge?:array,errors?:array}
     */
    public function BuildBridgeCapabilities(
        string $BridgeKey,
        array $InventoryBridge,
        array $ExistingBridge,
        callable $FetchLight
    ): array {
        $BridgeKey = strtoupper(trim($BridgeKey));
        $Devices = $InventoryBridge['devices'] ?? null;
        if ($BridgeKey === '' || !is_array($Devices)) {
            return ['ok' => false, 'errors' => ['Ungültige Bridge- oder Inventory-Daten für Capabilities.']];
        }

        $ExistingLights = $ExistingBridge['lights'] ?? [];
        if (!is_array($ExistingLights)) {
            return ['ok' => false, 'errors' => ['Vorhandener Capability-Bestand ist ungültig.']];
        }

        $LightIDs = [];
        foreach ($Devices as $Device) {
            foreach (($Device['services'] ?? []) as $Service) {
                if (
                    is_array($Service)
                    && ($Service['rtype'] ?? null) === 'light'
                    && is_string($Service['rid'] ?? null)
                    && trim($Service['rid']) !== ''
                ) {
                    $LightIDs[trim($Service['rid'])] = true;
                }
            }
        }

        $Lights = [];
        foreach (array_keys($LightIDs) as $ResourceID) {
            if (isset($ExistingLights[$ResourceID]) && is_array($ExistingLights[$ResourceID])) {
                $Lights[$ResourceID] = $ExistingLights[$ResourceID];
                continue;
            }

            try {
                $Result = $FetchLight($ResourceID);
                if (
                    empty($Result['ok'])
                    || !isset($Result['data'][0])
                ) {
                    return [
                        'ok' => false,
                        'errors' => ['Capability-Abfrage fehlgeschlagen für Light ' . $ResourceID . '.']
                    ];
                }

                $Lights[$ResourceID] = $this->ExtractCapabilities(
                    $BridgeKey,
                    $ResourceID,
                    $Result['data'][0]
                );
            } catch (Throwable $Exception) {
                return [
                    'ok' => false,
                    'errors' => ['Capability-Abfrage für ' . $ResourceID . ': ' . $Exception->getMessage()]
                ];
            }
        }

        return [
            'ok' => true,
            'bridge' => [
                'generated_at' => date('c'),
                'light_count' => count($Lights),
                'lights' => $Lights
            ]
        ];
    }

    /**
     * Berechnet sichere gemeinsame Grenzwerte für eine oder mehrere Lampen.
     * Werte außerhalb des gemeinsamen Bereichs werden begrenzt.
     *
     * @return array<string,mixed>
     */
    public function ApplyLimits(
        array $Settings,
        array $Capabilities,
        bool $AllowMissingBrightnessMinimum = false
    ): array {
        $Adjustments = [];

        if (array_key_exists('brightness', $Settings)) {
            $Minimums = [];
            foreach ($Capabilities as $ResourceID => $Cap) {
                $Minimum = $Cap['min_dim_level'] ?? null;
                if (
                    !is_numeric($Minimum)
                    || !is_finite((float)$Minimum)
                    || (float)$Minimum < 0
                    || (float)$Minimum > 100
                ) {
                    if ($AllowMissingBrightnessMinimum && $Minimum === null) {
                        continue;
                    }
                    return [
                        'ok' => false,
                        'error' => 'Mindesthelligkeit fehlt oder ist ungültig; Helligkeitsgrenze nicht bestimmbar.',
                        'resource_id' => $ResourceID
                    ];
                }
                $Minimums[] = (float)$Minimum;
            }

            if ($Minimums !== []) {
                $CommonMinimum = max($Minimums);
                $Requested = (float)$Settings['brightness'];
                $Effective = max($CommonMinimum, min(100.0, $Requested));
                if ($Effective !== $Requested) {
                    $Settings['brightness'] = $Effective;
                    $Adjustments['brightness'] = [
                        'requested' => $Requested,
                        'effective' => $Effective,
                        'common_minimum' => $CommonMinimum,
                        'common_maximum' => 100.0
                    ];
                }
            }
        }

        if (array_key_exists('mirek', $Settings)) {
            $Minimums = [];
            $Maximums = [];
            foreach ($Capabilities as $ResourceID => $Cap) {
                if (!is_numeric($Cap['mirek_minimum'] ?? null) || !is_numeric($Cap['mirek_maximum'] ?? null)) {
                    return [
                        'ok' => false,
                        'error' => 'Mirek-Grenzen fehlen; gemeinsamer Farbtemperaturbereich nicht bestimmbar.',
                        'resource_id' => $ResourceID
                    ];
                }
                $Minimums[] = (float)$Cap['mirek_minimum'];
                $Maximums[] = (float)$Cap['mirek_maximum'];
            }

            $CommonMinimum = max($Minimums);
            $CommonMaximum = min($Maximums);
            if ($CommonMinimum > $CommonMaximum) {
                return [
                    'ok' => false,
                    'error' => 'Die Lampen des Raums/der Zone besitzen keinen gemeinsamen Mirek-Bereich.',
                    'common_minimum' => $CommonMinimum,
                    'common_maximum' => $CommonMaximum
                ];
            }

            $Requested = (float)$Settings['mirek'];
            $Effective = max($CommonMinimum, min($CommonMaximum, $Requested));
            if ($Effective !== $Requested) {
                $Settings['mirek'] = (int)round($Effective);
                $Adjustments['mirek'] = [
                    'requested' => $Requested,
                    'effective' => $Settings['mirek'],
                    'common_minimum' => $CommonMinimum,
                    'common_maximum' => $CommonMaximum
                ];
            }
        }

        return ['ok' => true, 'settings' => $Settings, 'adjustments' => $Adjustments];
    }

    /**
     * Validiert ein Hue-Gamut mit den drei RGB-Eckpunkten.
     */
    private function ValidateGamut(array $Gamut): bool
    {
        foreach (['red', 'green', 'blue'] as $Color) {
            if (
                !isset($Gamut[$Color]['x'], $Gamut[$Color]['y'])
                || !is_numeric($Gamut[$Color]['x'])
                || !is_numeric($Gamut[$Color]['y'])
            ) {
                return false;
            }

            $X = (float)$Gamut[$Color]['x'];
            $Y = (float)$Gamut[$Color]['y'];
            if (
                !is_finite($X)
                || !is_finite($Y)
                || $X < 0 || $X > 1
                || $Y < 0 || $Y > 1
            ) {
                return false;
            }
        }

        return true;
    }
}
