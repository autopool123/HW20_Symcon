<?php
/**
 * ============================================================================
 * HW20_TeachManager.php
 *
 * Koordiniert den Teach-Ablauf für HW20-Szenen.
 *
 * Der erste Implementierungsschritt liest ausschließlich die ausgewählten
 * HW20-Gruppen und ermittelt daraus die beteiligten Symcon-Objekte.
 * Hue-Abfragen und Änderungen an Szenendaten sind hier noch nicht enthalten.
 *
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/../libs/HW20_GroupManager.php';

class HW20_TeachManager
{
    private HW20_GroupManager $GroupManager;

    public function __construct()
    {
        $this->GroupManager = new HW20_GroupManager();
    }

    /**
     * Liest die ausgewählten Gruppen und erstellt eine eindeutige
     * Teilnehmerliste.
     *
     * @param array $GroupIDs Positive Symcon-Objekt-IDs der HW20-Gruppen
     * @return array Strukturierte Gruppen- und Teilnehmerdaten
     */
    public function TeachGroups(array $GroupIDs): array
    {
        $Result = [
            'ok' => false,
            'groups' => [],
            'participants' => []
        ];

        if ($GroupIDs === []) {
            $Result['error'] = 'Es wurde keine Gruppen-ID übergeben.';
            return $Result;
        }

        $SeenGroupIDs = [];
        $Participants = [];

        try {
            foreach ($GroupIDs as $GroupObjectID) {
                if (!is_int($GroupObjectID) || $GroupObjectID <= 0) {
                    throw new InvalidArgumentException(
                        'Jede Gruppen-ID muss eine positive Integer-Objekt-ID sein.'
                    );
                }

                if (isset($SeenGroupIDs[$GroupObjectID])) {
                    throw new InvalidArgumentException(
                        'Die Gruppen-ID ' . $GroupObjectID . ' wurde mehrfach übergeben.'
                    );
                }

                $SeenGroupIDs[$GroupObjectID] = true;

                $GroupData = $this->GroupManager->GetGroupData($GroupObjectID);

                $Result['groups'][] = [
                    'group_id' => $GroupObjectID,
                    'group_name' => $GroupData['group_name'],
                    'members' => $GroupData['members']
                ];

                foreach ($GroupData['members'] as $Member) {
                    $MemberObjectID = $Member['object_id'];

                    if (isset($Participants[$MemberObjectID])) {
                        if ($Participants[$MemberObjectID]['type'] !== $Member['type']) {
                            throw new RuntimeException(
                                'Das Objekt ' . $MemberObjectID .
                                ' ist in den ausgewählten Gruppen mit unterschiedlichen Typen eingetragen.'
                            );
                        }

                        $Participants[$MemberObjectID]['group_ids'][] = $GroupObjectID;
                        continue;
                    }

                    $Participants[$MemberObjectID] = [
                        'object_id' => $MemberObjectID,
                        'type' => $Member['type'],
                        'group_ids' => [$GroupObjectID]
                    ];
                }
            }

            $Result['participants'] = array_values($Participants);
            $Result['ok'] = true;

        } catch (Throwable $Exception) {
            $Result['groups'] = [];
            $Result['participants'] = [];
            $Result['error'] = $Exception->getMessage();
        }

        return $Result;
    }
}
