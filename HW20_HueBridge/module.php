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

        $this->SendDebug(
            'ApplyChanges',
            'Hue Bridge aktiviert. Verbindungsaufbau noch nicht implementiert.',
            0
        );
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
        if (!$this->ReadPropertyBoolean('BridgeEnabled')) {
            return;
        }

    // Ab hier bisherige Verarbeitung
        // 1. Äußere Symcon-Nachricht dekodieren
        $message = json_decode($JSONString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'Äußerer JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        // 2. Data muss ein JSON-String sein
        if (!isset($message['Data']) || !is_string($message['Data'])) {
            $this->SendDebug(
                'ReceiveData',
                'Data fehlt oder ist kein String.',
                0
            );
            return;
        }

        // 3. Inhalt von Data nochmals dekodieren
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

        // 4. Einzelne SSE-Ereignisse verarbeiten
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

                $this->SendDebug(
                    'Hue Resource Event',
                    'CreationTime: ' . $creationTime .
                    "\n" . print_r($resource, true),
                    0
                );
            }
        }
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
