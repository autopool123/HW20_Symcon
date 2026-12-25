<?php

declare(strict_types=1);
require_once __DIR__ . '/../libs/HW20_GroupManager.php';

/**
 * HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core-----HW20 Core
 *
 * Zentrale Basiskomponente des HW20-Frameworks.
 *
 * Allgemeine Basisfunktionen des HW20-Frameworks.
 *
 * Hue-spezifische Konfiguration und Kommunikation liegen vollständig
 * im Modul HW20_HueBridge.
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

        // Frameworkweite Hue-Daten werden zentral durch HW20_Core verwaltet.
        $this->RegisterVariableString(
            'HueInventory',
            'Hue Inventory',
            '~TextBox',
            90
        );

        $this->RegisterVariableString(
            'HueCapabilities',
            'Hue Capabilities',
            '~TextBox',
            91
        );

        $this->RegisterVariableString(
            'HueProvisioningOverview',
            'Hue Provisioning Overview',
            '~TextBox',
            92
        );
    }

    /**
     * Übernimmt Änderungen und initialisiert den Core.
     */
    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();

        // Auch bei bereits vorhandenen Core-Instanzen nach einem Modulupdate
        // sicherstellen, dass die zentralen Datenvariablen registriert sind.
        $this->RegisterVariableString(
            'HueInventory',
            'Hue Inventory',
            '~TextBox',
            90
        );

        $this->RegisterVariableString(
            'HueCapabilities',
            'Hue Capabilities',
            '~TextBox',
            91
        );

        $this->RegisterVariableString(
            'HueProvisioningOverview',
            'Hue Provisioning Overview',
            '~TextBox',
            92
        );







    }

    /**
     * Wird beim Entfernen der Instanz aufgerufen.
     */
    public function Destroy()
    {
        //Never delete this line!
        parent::Destroy();
    }


}