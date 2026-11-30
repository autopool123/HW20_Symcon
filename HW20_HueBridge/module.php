<?php
/**
 * HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----HW20_HueBridge----
 *
 * Verwaltet die Verbindung zu einer Hue Bridge.
 *
 * @version 1.0
 */

declare(strict_types=1);

class HW20_HueBridge extends IPSModule
{
    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('BridgeKey', 'PENTHAUS');
        $this->RegisterPropertyBoolean('BridgeEnabled', false);
    }

    public function Destroy()
    {
        parent::Destroy();
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $bridgeKey = $this->ReadPropertyString('BridgeKey');
        $bridgeEnabled = $this->ReadPropertyBoolean('BridgeEnabled');

        if (!$this->LoadHW20Definitions()) {
            $this->SendDebug(
                'ApplyChanges',
                'HW20_Definitions konnten nicht geladen werden.',
                0
            );
            return;
        }

        if (!isset(HW20_HUE_BRIDGES[$bridgeKey])) {
            $this->SendDebug(
                'ApplyChanges',
                'Ungültiger BridgeKey: ' . $bridgeKey,
                0
            );
            return;
        }

        $bridgeName = HW20_HUE_BRIDGES[$bridgeKey]['name'] ?? $bridgeKey;

        $this->SendDebug(
            'ApplyChanges',
            'Hue Bridge: ' . $bridgeName . ' (' . $bridgeKey . ')',
            0
        );

        if (!$bridgeEnabled) {
            $this->SendDebug(
                'ApplyChanges',
                'Hue Bridge ist deaktiviert.',
                0
            );
            return;
        }


    }

    private function LoadHW20Definitions(): bool
    {
        if (defined('HW20_HUE_BRIDGES')) {
            return true;
        }

        $categoryID = 32396;

        $scriptID = @IPS_GetObjectIDByIdent(
            'HW20_Definitions',
            $categoryID
        );

        if ($scriptID === false) {
            return false;
        }

        $scriptFile = IPS_GetScriptFile($scriptID);

        if (!is_string($scriptFile) || $scriptFile === '') {
            return false;
        }

        include_once $scriptFile;

        return defined('HW20_HUE_BRIDGES');
    }



    /**
     * Empfängt und dekodiert SSE-Ereignisse der Hue Bridge.
     */


    public function ReceiveData($JSONString)
    {
        // Keine Events verarbeiten, wenn die Bridge deaktiviert ist
        if (!$this->ReadPropertyBoolean('BridgeEnabled')) {
            return;
        }

        // Äußere Symcon-Nachricht dekodieren
        $message = json_decode($JSONString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'Äußerer JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        // Data muss ein JSON-String sein
        if (!isset($message['Data']) || !is_string($message['Data'])) {
            $this->SendDebug(
                'ReceiveData',
                'Data fehlt oder ist kein String.',
                0
            );
            return;
        }

        // Inhalt von Data nochmals dekodieren
        $events = json_decode($message['Data'], true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'Data-JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        if (!is_array($events)) {
            return;
        }

        // Einzelne SSE-Ereignisse verarbeiten
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $creationTime = $event['creationtime'] ?? '';
            $resources = $event['data'] ?? [];

            if (!is_array($resources)) {
                continue;
            }

            foreach ($resources as $resource) {
                if (!is_array($resource)) {
                    continue;
                }

                // Ressourcentyp ermitteln
                $resourceType = (string)($resource['type'] ?? '');

                // Passendes Symcon-Objekt suchen
                $target = $this->FindHueSymconObject(
                    $resourceType,
                    $resource
                );

                if ($target !== null) {

                    $this->SendDebug(
                        'Hue Event Zuordnung',
                        'Typ: ' . $target['resource_type'] .
                        "\nResourceID: " . $target['resource_id'] .
                        "\nSymcon-ID: " . $target['symcon_id'] .
                        "\nName: " . $target['name'],
                        0
                    );

                } else {

                    $this->SendDebug(
                        'Hue Event Zuordnung',
                        'Kein Ziel gefunden für Typ: ' . $resourceType,
                        0
                    );
                }

                // Vollständiges Ressourcen-Event weiterhin protokollieren
                $this->SendDebug(
                    'Hue Resource Event',
                    'CreationTime: ' . $creationTime .
                    "\n" . print_r($resource, true),
                    0
                );
            }
        }
    }

    private function FindHueSymconObject(
        string $ResourceType,
        array $Resource
    ): ?array {

        $ParentID = 35328; // PENTHAUS

        $BridgeKey = strtoupper(
            $this->ReadPropertyString('BridgeKey')
        );

        $ResourceID = '';

        if ($ResourceType === 'light') {
            $ResourceID = (string)($Resource['id'] ?? '');
        } elseif ($ResourceType === 'grouped_light') {
            $ResourceID = (string)(
                $Resource['owner']['rid'] ?? ''
            );

            $ResourceType = strtolower(
                (string)($Resource['owner']['rtype'] ?? '')
            );
        } else {
            return null;
        }

        if ($ResourceID === '') {
            return null;
        }

        foreach (IPS_GetChildrenIDs($ParentID) as $ChildID) {

            if (
                IPS_GetObject($ChildID)['ObjectType']
                !== OBJECTTYPE_CATEGORY
            ) {
                continue;
            }

            $HueDataID = @IPS_GetObjectIDByIdent(
                'HueData',
                $ChildID
            );

            if ($HueDataID === false) {
                continue;
            }

            $HueData = json_decode(
                GetValueString($HueDataID),
                true
            );

            if (!is_array($HueData)) {
                continue;
            }

            if (
                strtoupper((string)($HueData['bridge'] ?? ''))
                !== $BridgeKey
            ) {
                continue;
            }

            if ($ResourceType === 'light') {

                $Match = (
                    (string)($HueData['light_rid'] ?? '')
                    === $ResourceID
                );

            } else {

                $Match = (
                    strtolower((string)($HueData['resource_type'] ?? ''))
                    === $ResourceType
                    &&
                    (string)($HueData['resource_id'] ?? '')
                    === $ResourceID
                );
            }

            if ($Match) {
                return [
                    'symcon_id' => (int)(
                        $HueData['symcon_id'] ?? $ChildID
                    ),
                    'name' => $HueData['name'] ?? IPS_GetName($ChildID),
                    'resource_id' => $ResourceID,
                    'resource_type' => $ResourceType
                ];
            }
        }

        return null;
    }



    public function GetConfigurationForm()
    {
        $form = json_decode(
            file_get_contents(__DIR__ . '/form.json'),
            true
        );

        if (!is_array($form)) {
            return '{}';
        }

        $options = [];

        if ($this->LoadHW20Definitions()) {
            foreach (HW20_HUE_BRIDGES as $key => $bridge) {
                $options[] = [
                    'label' => $bridge['name'] ?? $key,
                    'value' => $key
                ];
            }
        }

        $form['elements'][0]['options'] = $options;

        return json_encode($form);
    }
}
