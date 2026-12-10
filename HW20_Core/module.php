<?php

declare(strict_types=1);
require_once __DIR__ . '/../libs/HW20_GroupManager.php';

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
        // Prüfen, ob die zentrale Bridge-Konfiguration bereits geladen ist.
        if (
            defined('HW20_HUE_BRIDGES')
            && is_array(HW20_HUE_BRIDGES)
            && count(HW20_HUE_BRIDGES) > 0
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

        // Prüfen, ob die zentrale Bridge-Konfiguration gültig geladen wurde.
        return
            defined('HW20_HUE_BRIDGES')
            && is_array(HW20_HUE_BRIDGES)
            && count(HW20_HUE_BRIDGES) > 0;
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

                // Alle in HW20_HUE_BRIDGES konfigurierten Bridges prüfen.
                foreach ($this->GetAvailableBridges() as $bridgeKey) {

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

        if (
            !defined('HW20_HUE_BRIDGES')
            || !is_array(HW20_HUE_BRIDGES)
        ) {
            return null;
        }

        $bridgeKey = strtoupper(trim($bridgeKey));

        if (
            $bridgeKey === ''
            || !isset(HW20_HUE_BRIDGES[$bridgeKey])
            || !is_array(HW20_HUE_BRIDGES[$bridgeKey])
        ) {
            return null;
        }

        $config = HW20_HUE_BRIDGES[$bridgeKey];

        $ip = trim((string)($config['ip'] ?? ''));
        $apiUser = trim((string)($config['api_user'] ?? ''));
        $name = trim((string)($config['name'] ?? ''));

        if ($ip === '' || $apiUser === '' || $name === '') {
            return null;
        }

        return [
            'key'      => $bridgeKey,
            'name'     => $name,
            'ip'       => $ip,
            'api_user' => $apiUser
        ];
    }

    /**
     * Liefert die Schlüssel aller konfigurierten Hue Bridges.
     *
     * @return array Liste der Bridge-Schlüssel
     */
    public function GetAvailableBridges(): array
    {
        if (
            !$this->LoadSecrets()
            || !defined('HW20_HUE_BRIDGES')
            || !is_array(HW20_HUE_BRIDGES)
        ) {
            return [];
        }

        return array_keys(HW20_HUE_BRIDGES);
    }

	/**
	 * Prüft eine HW20_Core-Instanz auf Gültigkeit und Betriebsbereitschaft.
	 *
	 * @param int $instanceID Zu prüfende Instanz-ID
	 * @return bool TRUE bei gültiger und aktiver Core-Instanz
	 */

}