<?php

/**
 * HW20_HueEventReceiver-----HW20_HueEventReceiver-----HW20_HueEventReceiver-----HW20_HueEventReceiver-----HW20_HueEventReceiver-----HW20_HueEventReceiver-----HW20_HueEventReceiver-----
 *
 * Ueberwacht Aenderungstelegramme der Hue Bridges
 *
 *
 *
 * @version 1.0
 */


declare(strict_types=1);

class HW20_HueEventReceiver extends IPSModule
{
    public function Create()
    {
        //Never delete this line!
        parent::Create();

        $this->RegisterPropertyString('BridgeKey', 'PENTHAUS');
        $this->RegisterPropertyBoolean('ReceiverEnabled', false);
        $this->RegisterPropertyInteger('CoreInstanceID', 0);
    }

    public function Destroy()
    {
        //Never delete this line!
        parent::Destroy();
    }



    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();

        // Core-Instanz prüfen
        $coreInstanceID = $this->ReadPropertyInteger('CoreInstanceID');

        if ($coreInstanceID <= 0) {
            $this->SendDebug(
                'HW20 Core',
                'FEHLER: Keine Core-Instanz ausgewählt',
                0
            );
            return;
        }

        try {
            $coreInstance = IPS_GetInstance($coreInstanceID);

            $validCore =
                $coreInstance['ModuleInfo']['ModuleID'] ===
                    '{9B403F7F-29CA-4EF8-263E-DD8F896F56E8}' &&
                $coreInstance['InstanceStatus'] === 102;

        } catch (Throwable $e) {
            $validCore = false;

            $this->SendDebug(
                'HW20 Core',
                'Prüfung fehlgeschlagen: ' . $e->getMessage(),
                0
            );
        }

        if (!$validCore) {
            $this->SendDebug(
                'HW20 Core',
                'FEHLER: Core-Instanz ungültig oder nicht aktiv',
                0
            );
            return;
        }

        $this->SendDebug(
            'HW20 Core',
            'Core-Instanz ' . $coreInstanceID . ' erfolgreich validiert',
            0
        );

        // Bestehende Konfiguration
        $bridgeKey = $this->ReadPropertyString('BridgeKey');
        $receiverEnabled = $this->ReadPropertyBoolean('ReceiverEnabled');

        $this->SendDebug(
            'HW20 Hue Event Receiver',
            'ApplyChanges ausgeführt',
            0
        );

        $this->SendDebug('BridgeKey', $bridgeKey, 0);

        $this->SendDebug(
            'ReceiverEnabled',
            $receiverEnabled ? 'TRUE' : 'FALSE',
            0
        );

        $this->SendDebug(
            'SSE-Verbindung',
            'Noch kein Verbindungsaufbau',
            0
        );
    }



    /**
     * Prüft, ob die zentralen HW20-Definitionen verfügbar sind.
     *
     * Sucht das Definitionsskript anhand seines Idents,
     * bindet es ein und prüft anschließend die benötigten Konstanten.
     *
     * @return bool TRUE bei erfolgreicher Bereitstellung,
     *              andernfalls FALSE.
     */
    private function LoadHW20Definitions(): bool
    {
        if (defined('HW20_HUE_BRIDGES')) {
            return true;//falls bereits vorhanden sofort raus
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

        $form['elements'][1]['options'] = $options;

        return json_encode($form);
    }
}
