<?php
/**
 * ============================================================================
 * HW20_GroupManager.php
 *
 * Verwaltung systemübergreifender HW20-Funktionsgruppen.
 *
 * Eine HW20-Gruppe ist ein frei im Symcon-Objektbaum platzierbares
 * Kategorieobjekt. Die Gruppeninformationen liegen als JSON in einer
 * String-Variable unterhalb des Kategorieobjekts.
 * Gruppenmitglieder werden über Symcon-Objekt-IDs und HW20-Mitgliedertypen
 * referenziert. Es werden keine Geräte- oder Hue-Daten kopiert.
 *
 * Version: 1.1
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/HW20_Definitions.php';

class HW20_GroupManager
{
    private const GROUP_DATA_IDENT = 'HW20_GroupData';
    private const GROUP_DATA_NAME  = 'GroupData';

    /**
     * Erstellt eine HW20-Gruppe unterhalb des angegebenen Elternobjekts.
     *
     * Die Position im Objektbaum wird ausschließlich durch $ParentID
     * bestimmt. Der Manager verwendet keinen festgelegten Ablageort.
     *
     * @param int    $ParentID  Symcon-ID einer Kategorie
     * @param string $GroupName Anzeigename der Gruppe
     * @param array  $Members   Mitgliederdatensätze mit object_id und type
     *
     * @return int Symcon-ID des neu angelegten Gruppen-Kategorieobjekts
     */

    
    public function CreateGroup(
        int $ParentID,
        string $GroupName,
        array $Members = []
    ): int {
        $GroupName = trim($GroupName);

        if ($GroupName === '') {
            throw new InvalidArgumentException(
                'Der Gruppenname darf nicht leer sein.'
            );
        }

        $Parent = @IPS_GetObject($ParentID);

        if (!is_array($Parent) || ($Parent['ObjectType'] ?? null) !== 0) {
            throw new InvalidArgumentException(
                'ParentID muss auf ein vorhandenes Symcon-Kategorieobjekt zeigen.'
            );
        }

        $Members = $this->NormalizeMembers($Members);

        $GroupObjectID = 0;

        try {
            $GroupObjectID = IPS_CreateCategory();

            IPS_SetParent($GroupObjectID, $ParentID);
            IPS_SetName($GroupObjectID, $GroupName);

            $DataID = IPS_CreateVariable(VARIABLETYPE_STRING);
            IPS_SetParent($DataID, $GroupObjectID);
            IPS_SetIdent($DataID, self::GROUP_DATA_IDENT);
            IPS_SetName($DataID, self::GROUP_DATA_NAME);

            $Data = [
                'group_name' => $GroupName,
                'members'    => $Members
            ];

            SetValueString($DataID, $this->EncodeGroupData($Data));

        } catch (Throwable $Exception) {
            if ($GroupObjectID > 0) {
                @IPS_DeleteObject($GroupObjectID);
            }

            throw $Exception;
        }

        return $GroupObjectID;
    }


    /**
     * Liest und validiert die Gruppendaten.
     */
    public function GetGroupData(int $GroupObjectID): array
    {
        $DataID = $this->GetGroupDataVariableID($GroupObjectID);
        $Data = json_decode(GetValueString($DataID), true);

        if (!is_array($Data)) {
            throw new RuntimeException('Die GroupData-Variable enthält kein gültiges JSON.');
        }

        return $this->ValidateGroupData($Data);
    }

    /**
     * Ändert den Gruppennamen. Die Mitgliederliste bleibt erhalten.
     */
    
    
    public function SetGroupName(int $GroupObjectID, string $GroupName): void
    {
        $GroupName = trim($GroupName);

        if ($GroupName === '') {
            throw new InvalidArgumentException(
                'Der Gruppenname darf nicht leer sein.'
            );
        }

        $Data = $this->GetGroupData($GroupObjectID);
        $OldName = IPS_GetName($GroupObjectID);

        $Data['group_name'] = $GroupName;

        try {
            $this->SaveGroupData($GroupObjectID, $Data);
            IPS_SetName($GroupObjectID, $GroupName);
        } catch (Throwable $Exception) {
            try {
                IPS_SetName($GroupObjectID, $OldName);
            } catch (Throwable $RollbackException) {
                // Ursprünglichen Fehler weitergeben.
            }

            throw $Exception;
        }
    }


    /**
     * Fügt ein Symcon-Objekt mit HW20-Typ als Gruppenmitglied hinzu.
     * Bereits vorhandene Mitglieder werden nicht doppelt eingetragen.
     */
    public function AddMember(
        int $GroupObjectID,
        int $MemberObjectID,
        string $MemberType
    ): bool {
        $Member = $this->NormalizeMember([
            'object_id' => $MemberObjectID,
            'type'      => $MemberType
        ], true);

        $Data = $this->GetGroupData($GroupObjectID);

        foreach ($Data['members'] as $ExistingMember) {
            if ($ExistingMember['object_id'] === $MemberObjectID) {
                if ($ExistingMember['type'] !== $MemberType) {
                    throw new InvalidArgumentException(
                        'Das Gruppenmitglied ist bereits mit einem anderen Typ eingetragen.'
                    );
                }
                return false;
            }
        }

        $Data['members'][] = $Member;
        $this->SaveGroupData($GroupObjectID, $Data);

        return true;
    }

    /**
     * Entfernt ein Symcon-Objekt aus der Gruppe.
     */
    public function RemoveMember(int $GroupObjectID, int $MemberObjectID): bool
    {
        $Data = $this->GetGroupData($GroupObjectID);
        $Index = null;
        foreach ($Data['members'] as $Key => $Member) {
            if ($Member['object_id'] === $MemberObjectID) {
                $Index = $Key;
                break;
            }
        }

        if ($Index === null) {
            return false;
        }

        unset($Data['members'][$Index]);
        $Data['members'] = array_values($Data['members']);
        $this->SaveGroupData($GroupObjectID, $Data);

        return true;
    }

    /**
     * Ersetzt die Mitgliederliste vollständig.
     */
    public function SetMembers(int $GroupObjectID, array $Members): void
    {
        $Data = $this->GetGroupData($GroupObjectID);
        $Data['members'] = $this->NormalizeMembers($Members);
        $this->SaveGroupData($GroupObjectID, $Data);
    }

    /**
     * Ermittelt alle HW20-Gruppen im Symcon-Objektbaum.
     *
     * Die Gruppen werden anhand ihrer GroupData-Variable erkannt.
     * Der Array-Schlüssel ist jeweils die Symcon-ObjectID der Gruppe.
     *
     * @return array<int, array>
     */
    public function GetAllGroups(): array
    {
        $Groups = [];

        $Walk = function (int $ParentID) use (&$Walk, &$Groups): void {
            foreach (IPS_GetChildrenIDs($ParentID) as $ObjectID) {
                $Object = IPS_GetObject($ObjectID);

                if (($Object['ObjectType'] ?? null) === 0) {
                    $DataID = @IPS_GetObjectIDByIdent(
                        self::GROUP_DATA_IDENT,
                        $ObjectID
                    );

                    if ($DataID !== false) {
                        $Groups[$ObjectID] = $this->GetGroupData($ObjectID);
                    }
                }

                $Walk($ObjectID);
            }
        };

        $Walk(0);

        return $Groups;
    }

    /**
     * Prüft, ob eine gültige HW20-Gruppe existiert.
     */
    public function GroupExists(int $GroupObjectID): bool
    {
        try {
            $this->GetGroupData($GroupObjectID);
            return true;
        } catch (Throwable $Exception) {
            return false;
        }
    }


    /**
     * Prüft, ob unterhalb eines Parents bereits eine HW20-Gruppe
     * mit dem angegebenen Namen existiert.
     *
     * Der Vergleich erfolgt ohne Beachtung der Groß-/Kleinschreibung.
     *
     * @param int    $ParentID  Symcon-ID des Elternobjekts
     * @param string $GroupName Zu prüfender Gruppenname
     * @return int|false ObjectID der Gruppe oder false, wenn nicht vorhanden
     */
    public function GroupNameExists(
        int $ParentID,
        string $GroupName
    ): int|false{
        $GroupName = trim($GroupName);

        if ($GroupName === '') {
            throw new InvalidArgumentException(
                'Der Gruppenname darf nicht leer sein.'
            );
        }

        $Parent = @IPS_GetObject($ParentID);

        if (!is_array($Parent) || ($Parent['ObjectType'] ?? null) !== 0) {
            throw new InvalidArgumentException(
                'ParentID muss auf ein vorhandenes Symcon-Kategorieobjekt zeigen.'
            );
        }

        $SearchName = function_exists('mb_strtolower')
            ? mb_strtolower($GroupName, 'UTF-8')
            : strtolower($GroupName);

        foreach (IPS_GetChildrenIDs($ParentID) as $ObjectID) {
            $Object = IPS_GetObject($ObjectID);

            // Nur Kategorieobjekte berücksichtigen.
            if (($Object['ObjectType'] ?? null) !== 0) {
                continue;
            }

            // Nur echte HW20-Gruppen berücksichtigen.
            $DataID = @IPS_GetObjectIDByIdent(
                self::GROUP_DATA_IDENT,
                $ObjectID
            );

            if ($DataID === false) {
                continue;
            }

            $Data = $this->GetGroupData($ObjectID);

            $ExistingName = function_exists('mb_strtolower')
                ? mb_strtolower($Data['group_name'], 'UTF-8')
                : strtolower($Data['group_name']);

            if ($ExistingName === $SearchName) {
                return $ObjectID;
            }
        }
        return false;
    }



    /**
     * Löscht eine HW20-Gruppe anhand ihrer Symcon-ObjectID.
     *
     * Es werden nur Gruppen gelöscht, deren Kategorie ausschließlich
     * die zugehörige GroupData-Variable enthält.
     */
    public function DeleteGroup(int $GroupObjectID): bool
    {
        // Existenz der Gruppe prüfen.
        if (!$this->GroupExists($GroupObjectID)) {
            return false;
        }

        // Gruppendaten und Gruppenstruktur prüfen.
        $this->GetGroupData($GroupObjectID);

        $DataID = $this->GetGroupDataVariableID($GroupObjectID);
        $Children = IPS_GetChildrenIDs($GroupObjectID);

        // Keine zusätzlichen Objekte versehentlich löschen.
        if (count($Children) !== 1 || $Children[0] !== $DataID) {
            throw new RuntimeException(
                'Die Gruppe enthält weitere Objekte und kann nicht gelöscht werden.'
            );
        }

        IPS_DeleteVariable($DataID);
        IPS_DeleteCategory($GroupObjectID);

        return !IPS_ObjectExists($GroupObjectID);
    }

    /**
     * Ermittelt die GroupData-Variable einer Gruppe.
     */
    private function GetGroupDataVariableID(int $GroupObjectID): int
    {
        $Object = @IPS_GetObject($GroupObjectID);
        if (!is_array($Object) || ($Object['ObjectType'] ?? null) !== 0) {
            throw new InvalidArgumentException(
                'Die angegebene Gruppen-ID ist kein vorhandenes Kategorieobjekt.'
            );
        }

        $DataID = @IPS_GetObjectIDByIdent(self::GROUP_DATA_IDENT, $GroupObjectID);
        if ($DataID === false) {
            throw new RuntimeException('Die GroupData-Variable wurde nicht gefunden.');
        }

        $Variable = @IPS_GetObject($DataID);
        if (!is_array($Variable) || ($Variable['ObjectType'] ?? null) !== 2) {
            throw new RuntimeException('GroupData ist keine Symcon-Variable.');
        }

        $VariableInfo = @IPS_GetVariable($DataID);
        if (!is_array($VariableInfo) || ($VariableInfo['VariableType'] ?? null) !== VARIABLETYPE_STRING) {
            throw new RuntimeException('GroupData muss eine String-Variable sein.');
        }

        return $DataID;
    }

    /**
     * Speichert die validierten Gruppendaten.
     */
    private function SaveGroupData(int $GroupObjectID, array $Data): void
    {
        $Data = $this->ValidateGroupData($Data);
        $DataID = $this->GetGroupDataVariableID($GroupObjectID);
        SetValueString($DataID, $this->EncodeGroupData($Data));
    }

    private function EncodeGroupData(array $Data): string
    {
        return json_encode(
            $this->ValidateGroupData($Data),
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
        );
    }

    
    private function ValidateGroupData(array $Data): array
    {
        foreach (['group_name', 'members'] as $Key) {
            if (!array_key_exists($Key, $Data)) {
                throw new RuntimeException(
                    'In den Gruppendaten fehlt das Feld: ' . $Key
                );
            }
        }

        if (!is_string($Data['group_name']) || trim($Data['group_name']) === '') {
            throw new RuntimeException(
                'group_name muss eine nicht-leere Zeichenkette sein.'
            );
        }

        if (!is_array($Data['members'])) {
            throw new RuntimeException('members muss ein Array sein.');
        }

        $Members = [];
        $SeenIDs = [];

        foreach ($Data['members'] as $Member) {
            $NormalizedMember = $this->NormalizeMember($Member, false);
            $MemberID = $NormalizedMember['object_id'];

            if (isset($SeenIDs[$MemberID])) {
                throw new RuntimeException(
                    'Die Objekt-ID ' . $MemberID . ' ist mehrfach in members enthalten.'
                );
            }

            $SeenIDs[$MemberID] = true;
            $Members[] = $NormalizedMember;
        }

        return [
            'group_name' => trim($Data['group_name']),
            'members'    => $Members
        ];
    }


    /**
     * Prüft einen Mitgliederdatensatz und normalisiert seine Werte.
     * Bei $CheckObjectExists=false bleiben veraltete Symcon-Referenzen lesbar,
     * damit sie aus einer Gruppe entfernt werden können.
     */
    private function NormalizeMember($Member, bool $CheckObjectExists): array
    {
        if (!is_array($Member)) {
            throw new InvalidArgumentException(
                'Jedes Gruppenmitglied muss ein Datensatz aus object_id und type sein.'
            );
        }

        if (
            !array_key_exists('object_id', $Member) ||
            !is_int($Member['object_id']) ||
            $Member['object_id'] <= 0
        ) {
            throw new InvalidArgumentException(
                'object_id muss eine positive Symcon-Objekt-ID als Integer sein.'
            );
        }

        if (!array_key_exists('type', $Member) || !is_string($Member['type'])) {
            throw new InvalidArgumentException(
                'type muss eine gültige HW20-Typkennung als Zeichenkette sein.'
            );
        }

        if (
            !defined('HW20_MEMBER_TYPES_VALID') ||
            !defined('HW20_MEMBER_SYMCON_OBJECT_TYPES')
        ) {
            throw new RuntimeException(
                'Die zentralen HW20-Member-Typdefinitionen wurden nicht geladen.'
            );
        }

        $ValidTypes = constant('HW20_MEMBER_TYPES_VALID');
        $ObjectTypes = constant('HW20_MEMBER_SYMCON_OBJECT_TYPES');

        if (!is_array($ValidTypes) || !in_array($Member['type'], $ValidTypes, true)) {
            throw new InvalidArgumentException(
                'Ungültiger HW20-Mitgliedertyp: ' . $Member['type']
            );
        }

        if (!is_array($ObjectTypes) || !array_key_exists($Member['type'], $ObjectTypes)) {
            throw new RuntimeException(
                'Für den HW20-Mitgliedertyp ist kein Symcon-Objekttyp definiert: ' .
                $Member['type']
            );
        }

        if ($CheckObjectExists) {
            $Object = @IPS_GetObject($Member['object_id']);

            if (!is_array($Object)) {
                throw new InvalidArgumentException(
                    'Das Symcon-Objekt mit der ID ' . $Member['object_id'] . ' existiert nicht.'
                );
            }

            $ExpectedObjectType = $ObjectTypes[$Member['type']];
            $ActualObjectType = $Object['ObjectType'] ?? null;

            if ($ActualObjectType !== $ExpectedObjectType) {
                throw new InvalidArgumentException(
                    'Falscher Symcon-Objekttyp für ' . $Member['type'] .
                    '. Erwartet: ' . $ExpectedObjectType .
                    ', vorhanden: ' . var_export($ActualObjectType, true)
                );
            }
        }

        return [
            'object_id' => $Member['object_id'],
            'type'      => $Member['type']
        ];
    }


    /**
     * Prüft und normalisiert eine vollständige Mitgliederliste.
     */
    private function NormalizeMembers(array $Members): array
    {
        $Result = [];
        $SeenIDs = [];

        foreach ($Members as $Member) {
            $NormalizedMember = $this->NormalizeMember($Member, true);
            $MemberID = $NormalizedMember['object_id'];

            if (isset($SeenIDs[$MemberID])) {
                throw new InvalidArgumentException(
                    'Die Objekt-ID ' . $MemberID . ' ist mehrfach in members enthalten.'
                );
            }

            $SeenIDs[$MemberID] = true;
            $Result[] = $NormalizedMember;
        }

        return $Result;
    }


    private function AssertObjectExists(int $ObjectID): void
    {
        $Object = @IPS_GetObject($ObjectID);
        if (!is_array($Object)) {
            throw new InvalidArgumentException(
                'Das Symcon-Objekt mit der ID ' . $ObjectID . ' existiert nicht.'
            );
        }
    }


}
