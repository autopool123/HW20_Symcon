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
     * Empfängt Daten vom übergeordneten SSE Client.
     */
    public function ReceiveData(string $JSONString): void
    {
        $this->SendDebug(
            'ReceiveData RAW',
            $JSONString,
            0
        );

        $data = json_decode($JSONString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->SendDebug(
                'ReceiveData',
                'JSON-Fehler: ' . json_last_error_msg(),
                0
            );
            return;
        }

        $this->SendDebug(
            'ReceiveData DECODED',
            print_r($data, true),
            0
        );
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
