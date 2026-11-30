<?php

declare(strict_types=1);

/**
 * HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core
 *
 * Zentrale Basiskomponente des HW20-Frameworks.
 *
 * In Version 1.0 zunächst zuständig für:
 * - Laden der vertraulichen Hue-Konfiguration
 * - Bereitstellung der Hue-Bridge-Konfiguration
 *
 * @version 1.0
 */
class HW20_Core extends IPSModule
{
    /**
     * Initialisiert die Core-Instanz.
     */
    public function Create()
    {
        //Never delete this line!
        parent::Create();
    }

    /**
     * Übernimmt Änderungen und initialisiert den Core.
     */
    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();


		

		$result = $this->ValidateCoreInstance($this->InstanceID);

		$this->SendDebug(
			'Core-Validierung',
			$result ? 'ERFOLGREICH' : 'FEHLGESCHLAGEN',
			0
		);




        if ($this->LoadSecrets()) {
            $this->SendDebug(
                'HW20_Core',
                'Hue Environment erfolgreich geladen',
                0
            );
        } else {
            $this->SendDebug(
                'HW20_Core',
                'Hue Environment konnte nicht geladen werden',
                0
            );
        }
    }

    /**
     * Wird beim Entfernen der Instanz aufgerufen.
     */
    public function Destroy()
    {
        //Never delete this line!
        parent::Destroy();
    }

    /**
     * Lädt das zentrale HW20_Secrets-Skript.
     *
     * Die Zugangsdaten werden ausschließlich im Secrets-Skript
     * verwaltet und nicht im Core gespeichert.
     *
     * Die Suche erfolgt dynamisch über die Objekt-Idents:
     * HW20 -> globalObjects -> HW20_Secrets
     *
     * @return bool TRUE bei erfolgreichem Laden
     */
    private function LoadSecrets(): bool
    {
        // Prüfen, ob alle benötigten Konstanten bereits existieren.
        if (
            defined('HW20_HUE_SPA_BRIDGE_IP') &&
            defined('HW20_HUE_SPA_API_USER') &&
            defined('HW20_HUE_PH_BRIDGE_IP') &&
            defined('HW20_HUE_PH_API_USER')
        ) {
            return true;
        }


		// Wichtig: globalObjects liegt direkt unterhalb der Symcon-Wurzel (ID 0).
		$categoryID = @IPS_GetObjectIDByIdent(
			'globalObjects',
			0
		);

		if ($categoryID === false) {
			$this->SendDebug(
				'HW20_Core',
				'Kategorie globalObjects nicht gefunden',
				0
			);

			return false;
		}



        // Secrets-Skript innerhalb von globalObjects suchen.
        $scriptID = @IPS_GetObjectIDByIdent(
            'HW20_Secrets',
            $categoryID
        );

        if ($scriptID === false) {
            $this->SendDebug(
                'HW20_Core',
                'HW20_Secrets wurde nicht gefunden',
                0
            );

            return false;
        }

        // Relativen Dateinamen des Skripts ermitteln.
        $scriptFile = IPS_GetScriptFile($scriptID);

        if (!is_string($scriptFile) || $scriptFile === '') {
            $this->SendDebug(
                'HW20_Core',
                'Dateiname von HW20_Secrets konnte nicht ermittelt werden',
                0
            );

            return false;
        }

        // Vollständigen Dateipfad zusammensetzen.
        $scriptFilePath =
            rtrim(IPS_GetKernelDir(), '/\\') .
            DIRECTORY_SEPARATOR . 'scripts' .
            DIRECTORY_SEPARATOR . $scriptFile;

        // Prüfen, ob die Skriptdatei vorhanden ist.
        if (!is_file($scriptFilePath)) {
            $this->SendDebug(
                'HW20_Core',
                'Datei von HW20_Secrets nicht gefunden',
                0
            );

            return false;
        }

        // Secrets-Skript laden.
        try {
            include_once $scriptFilePath;
        } catch (Throwable $e) {
            $this->SendDebug(
                'HW20_Core',
                'Fehler beim Laden von HW20_Secrets: ' .
                $e->getMessage(),
                0
            );

            return false;
        }

        // Prüfen, ob alle benötigten Konstanten definiert wurden.
        return
            defined('HW20_HUE_SPA_BRIDGE_IP') &&
            defined('HW20_HUE_SPA_API_USER') &&
            defined('HW20_HUE_PH_BRIDGE_IP') &&
            defined('HW20_HUE_PH_API_USER');
    }


    /**
     * Verarbeitet Aktionen aus der Modulkonfiguration.
     *
     * @param string $Ident Aktionskennung
     * @param mixed $Value Übergebener Wert
     */

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'TestHueEnvironment':

                $this->SendDebug(
                    'HW20_Core',
                    'Hue Environment Test gestartet',
                    0
                );

                if (!$this->LoadSecrets()) {
                    $this->SendDebug(
                        'HW20_Core',
                        'FEHLER: Hue Secrets konnten nicht geladen werden',
                        0
                    );
                    return;
                }

                $this->SendDebug(
                    'HW20_Core',
                    'Hue Secrets erfolgreich geladen',
                    0
                );

                // Beide Bridge-Konfigurationen prüfen.
                foreach (['SPA', 'PENTHAUS'] as $bridgeKey) {

                    $config = $this->GetBridgeConfig($bridgeKey);

                    if ($config === null) {
                        $this->SendDebug(
                            'HW20_Core',
                            'FEHLER: Bridge ' . $bridgeKey .
                            ' konnte nicht geladen werden',
                            0
                        );
                        continue;
                    }

                    // Pflichtangaben prüfen, Zugangsdaten nicht ausgeben.
                    $valid =
                        !empty($config['name']) &&
                        !empty($config['ip']) &&
                        !empty($config['api_user']);

                    if ($valid) {
                        $this->SendDebug(
                            'HW20_Core',
                            'Bridge ' . $bridgeKey .
                            ' erfolgreich konfiguriert: ' .
                            $config['name'] . ' (' . $config['ip'] . ')',
                            0
                        );
                    } else {
                        $this->SendDebug(
                            'HW20_Core',
                            'FEHLER: Bridge ' . $bridgeKey .
                            ' hat unvollständige Konfigurationsdaten',
                            0
                        );
                    }
                }

                $this->SendDebug(
                    'HW20_Core',
                    'Hue Environment Test abgeschlossen',
                    0
                );

                break;

            default:
                throw new InvalidArgumentException(
                    'Unbekannte Aktion: ' . $Ident
                );
        }
    }


    /**
     * Liefert die Konfiguration einer Hue Bridge.
     *
     * @param string $bridgeKey Bridge-Schlüssel: SPA oder PENTHAUS
     *
     * @return array|null Bridge-Konfiguration oder NULL
     */
	public function GetBridgeConfig(string $bridgeKey): ?array
    {
        if (!$this->LoadSecrets()) {
            return null;
        }

        switch (strtoupper($bridgeKey)) {
            case 'SPA':
                return [
                    'key'      => 'SPA',
                    'name'     => 'Hue-SPA-002-66',
                    'ip'       => HW20_HUE_SPA_BRIDGE_IP,
                    'api_user' => HW20_HUE_SPA_API_USER
                ];

            case 'PENTHAUS':
                return [
                    'key'      => 'PENTHAUS',
                    'name'     => 'Hue-Penthaus-40',
                    'ip'       => HW20_HUE_PH_BRIDGE_IP,
                    'api_user' => HW20_HUE_PH_API_USER
                ];

            default:
                return null;
        }
    }

    /**
     * Liefert die Schlüssel aller konfigurierten Hue Bridges.
     *
     * @return array Liste der Bridge-Schlüssel
     */
    public function GetAvailableBridges(): array
    {
        return [
            'SPA',
            'PENTHAUS'
        ];
    }

	/**
	 * Prüft eine HW20_Core-Instanz auf Gültigkeit und Betriebsbereitschaft.
	 *
	 * @param int $instanceID Zu prüfende Instanz-ID
	 * @return bool TRUE bei gültiger und aktiver Core-Instanz
	 */
	public function ValidateCoreInstance(int $instanceID): bool
	{
		if ($instanceID <= 0) {
			return false;
		}

		try {
			$instance = IPS_GetInstance($instanceID);

			return
				$instance['ModuleInfo']['ModuleID'] ===
					'{9B403F7F-29CA-4EF8-263E-DD8F896F56E8}' &&
				$instance['InstanceStatus'] === 102;

		} catch (Throwable $e) {
			return false;
		}
	}
}