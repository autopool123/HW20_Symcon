<?php
//require_once IPS_GetScriptFile(41957);

//Falls die Daten aus der Konfiguration Form, zB die uniqueID (hue Resource ID) benötigt wird, kann diese so ermittelt werden:
//print_r(IPS_GetConfiguration(21591));

/**
 * Wendet eine Szene auf alle Teilnehmer an und speichert optional die Szenen- und Objektdaten in Datei $filename
 * Beschreibung:
 * Diese Funktion durchsucht das Szenen-Array nach der Szene mit dem $sceneName. 
 * Für jeden Teilnehmer der Szene wird die korrespondierende Hue-Geräte-Definition im Objekt-Array gesucht.
 * Anschließend werden die Werte (Status, Helligkeit, Farbe, Transition) an die IP-Symcon-Variablen geschickt.
 * So wird im IPS-System die Szene auf die entsprechenden Geräte angewendet.
 *
 * @param string $sceneJson JSON-String mit Szenen (enthält scene_name und participants)
 * @param string $objectJson JSON-String mit Hue-Geräten (uniqueid → id_symcon, id_knxSwitch)
 * @param string $sceneName Name der anzuwendenden Szene (muss in sceneJson existieren)
 * @param ?string $filename [optional] Pfad zur Datei für Backup von objectData
 * 
 * @return bool true bei Erfolg, false wenn Szene nicht gefunden
 */


function CreateTempVar($parentId, $ident) {
    $varId = IPS_CreateVariable(3); // String
    IPS_SetParent($varId, $parentId);
    IPS_SetIdent($varId, $ident);
    IPS_SetName($varId, $ident);
    IPS_ApplyChanges($varId);  // ← IMMER aktivieren!
    return $varId;
}




function ApplySceneByNameSaveTest($sceneJson, $objectJson, $sceneName, ?string $filename = null) {
    $sceneData  = json_decode($sceneJson, true); // Szenen JSON
    $objectData = json_decode($objectJson, true); // Hue-Objekte-JSON

    // === Szene per Name finden (einmalig, sauber) ===
    $sceneIdx = null;
    foreach ($sceneData as $idx => $scene) {
        if (isset($scene['scene_name']) && $scene['scene_name'] === $sceneName) {
            $sceneIdx = $idx;
            break;
        }
    }
    if ($sceneIdx === null) {
        return false; // Szene nicht gefunden
    }

    $devices = []; // Caching für Instanzen

//---------------------------------------------------------------------------------------------------------------------------------------------------------
    // Nach Szene-Finder, vor Phase 1
    //Ist ein Eintrag einer individuellen Skript ID vorhanden. Die ID des Condition-Skripts muss in Json unter dem Szenen-Namen eingetragen sein $sceneData[$sceneIdx]['scriptId'] zB:
    //        "slot": 6,
    //        "scene_name": "Schwimmen",
    //        "scriptId": 15964 oder null,

    $scriptId = $sceneData[$sceneIdx]['scriptId'] ?? null;//Script ID speichern
    if ($scriptId !== null && IPS_ScriptExists($scriptId)) {//Gibt es das Script auch tatsächlich und ist nicht null
        
        // participants-block + hue data + Szenenname übergeben ★★★  + otherObjects, + music, + notTeachable
        $inputData = [
            'sceneName' => $sceneName,
            'participants' => &$sceneData[$sceneIdx]['participants'],  // REFERENZ!
            'otherObjects' => &$sceneData[$sceneIdx]['otherObjects'],  // REFERENZ!
            'music'        => &$sceneData[$sceneIdx]['music'],         // REFERENZ!
            'notTeachable' => &$sceneData[$sceneIdx]['notTeachable'],  // REFERENZ!
            'objectData' => $objectData//Hue Objekdaten
        ];

        $json_inputID = IPS_GetVariableIDByName('SceneInput', $scriptId) ?: CreateTempVar($scriptId, 'SceneInput'); //Anlegen der Input Variable falls fehlt und speichern der ID in $json_inputID
        IPS_SetIdent($json_inputID, 'SceneInput');  // ← IDENT setzen!
        $json_resultID = IPS_GetVariableIDByName('SceneResult', $scriptId) ?: CreateTempVar($scriptId, 'SceneResult');//Anlegen der Rueckgabe Variable falls fehlt und speichern der ID in $json_resultID
        IPS_SetIdent($json_resultID, 'SceneResult');  // ← IDENT setzen!
        
        SetValueString($json_inputID, json_encode($inputData));//uebergeben aktuellen json-string zur Verarbeitung im spezfischen script 
        IPS_RunScript($scriptId);
        IPS_Sleep(100);

        $result = json_decode(GetValue($json_resultID), true);//geaenderten oder nicht veränderten json-string laden
        if ($result && isset($result['participants'])) {  // ← json_decode NULL abfangen
            $sceneData[$sceneIdx]['participants'] = $result['participants'];
        }
        if (isset($result['skipScene']) && $result['skipScene']) {//spez. Szenenscript fordert bei true das ueberspringen der Szene an 
            return false;//falls ueberspringen gefordert, raus
        }
    }


    // Phase 1+2 unverändert mit modifiziertem participants!





//-----------------------------------------------------------------------------------------------------------------------------







    // === PHASE 1: Alle Transitions zuerst ===
    foreach ($sceneData[$sceneIdx]["participants"] as $attributes) {
        if (!isset($attributes["uniqueid"])) continue;
        $uniqueid = $attributes["uniqueid"];

        // NEU: Teilnehmer mit status == 0 bekommen KEINE Transition
        if (isset($attributes['status']) && (int)$attributes['status'] === 0) {
            continue;   // komplett überspringen für Phase 1
        }
        
        
        if (!isset($objectData['devices'][$uniqueid])) continue;
        $obj = $objectData['devices'][$uniqueid];
        
        if (isset($obj["id_symcon"]) && isset($attributes["transition"])) {
            $hueInst = $obj["id_symcon"];
            if (!isset($devices[$hueInst])) {
                $devices[$hueInst] = ['vars' => [], 'transition' => null];
                $devices[$hueInst]['vars']['transition'] = GetChildVariableByIdent($hueInst, 'transition');
            }
            $devices[$hueInst]['transition'] = $attributes["transition"];
        }
    }

    // Transitions feuern
    foreach ($devices as $hueInst => $data) {
        if ($data['transition'] !== null && $data['vars']['transition']) {
            RequestAction($data['vars']['transition'], $data['transition']);
        }
    }
    
    IPS_Sleep(50); // Bridge verteilt Transitions


// === PHASE 2: KNX + Hue Zielwerte + andere Objekte ===
foreach ($sceneData[$sceneIdx]["participants"] as $attributes) {
    if (!isset($attributes["uniqueid"])) continue;
    $uniqueid = $attributes["uniqueid"];
    if (!isset($objectData['devices'][$uniqueid])) continue;     

/*

//------------------------------------------------------start condition check   
    $conditionId = $attributes["conditionRef"] ?? null;
    $status      = ($attributes['status'] == 1 || $attributes['status'] === true);

    if ($status === false) {
        // Gerät wird auf jeden Fall ausgeschaltet
    } else {
        if (!CheckConditionFromSceneNew($sceneData[$sceneIdx], $sceneData['globalConditions'] ?? [], $conditionId)) {
            IPS_LogMessage("ApplyScene", "Teilnehmer $uniqueid übersprungen wegen ConditionRef=$conditionId");
            continue;
        }
    }

//------------------------------------------------------end condition check        

*/
        $status      = ($attributes['status'] == 1 || $attributes['status'] === true);

        // Referenz auf Gerät im Objekt-Array
        $obj = &$objectData['devices'][$uniqueid];



        // KNX: Value-Variable setzen (unverändert)
        if (isset($obj["id_knxSwitch"]) && $status) {
            $knxInst = $obj["id_knxSwitch"];
            $varID = GetChildVariableByIdent($knxInst, "Value");
            if ($varID && IPS_ObjectExists($varID) && isset($attributes["status"])) {
                if(!GetValueBoolean($varID)){//Falls Netz noch nicht zugeschaltet
                    RequestAction($varID, $attributes["status"]);//Netztspannung zuschalten... Ausgescchaltet wird über die Aus-Szene über other-Objects, nie über die participiants 
                    IPS_Sleep(150);
                }
            }
        }
        

        // Hue: Mapping OHNE transition (die kommt in Phase 1)
        if (isset($obj["id_symcon"])) {
            $hueInst = $obj["id_symcon"];
            
            if (!$status) {
                // ★★★ Status=0 → HART AUS + Schleife verlassen ★★★
                $varID = GetChildVariableByIdent($hueInst, 'on');
                if ($varID && IPS_ObjectExists($varID)) {
                    RequestAction($varID, 0);  // ← STATUS AUF 0!
                }
                continue;  // brightness/color überspringen!
            }


            $mapping = [
                "status"     => "on",
                "brightness" => "brightness", 
                "color"      => "color"
                // transition entfernt!
            ];

            // Status vorbereiten
            //$status = ($attributes['status'] == 1 || $attributes['status'] === true);
            
            foreach ($mapping as $attr => $ident) {
                $varID = GetChildVariableByIdent($hueInst, $ident);
                if (!$varID || !IPS_ObjectExists($varID)) continue;
                
                if ($status && array_key_exists($attr, $attributes)) {
                    RequestAction($varID, $attributes[$attr]);
                    // usleep(200000); <-- ENTFERNT für Geschwindigkeit!
                }

                //if (!$status && ($attr === "status")) {
                    //RequestAction($varID, $attributes[$attr]);
                    // usleep(200000); <-- ENTFERNT für Geschwindigkeit!
                //}
                
                // Letzten aus Szene gesetzten Wert im Geräte-JSON ablegen
                $obj[$attr] = $attributes[$attr] ?? null;
            }

            // Zusätzlich den Namen der letzten Szene am Gerät merken
            $obj['last_scene_name'] = $sceneName;
            $obj['last_modified']   = date('Y-m-d H:i:s');
        }   
            
    }

    // OtherObjects: normale KNX/Schalter-Variablen (unverändert)
    if (isset($sceneData[$sceneIdx]["otherObjects"])) {
        foreach ($sceneData[$sceneIdx]["otherObjects"] as $o) {
            $varID = (int)$o["id_Symcon"];
            if (IPS_VariableExists($varID) && isset($o["status"])) {
                RequestAction($varID, $o["status"]);
            }
        }
    }

    // NotTeachable: Konstanten (unverändert)
    if (isset($sceneData[$sceneIdx]["notTeachable"])) {
        foreach ($sceneData[$sceneIdx]["notTeachable"] as $n) {
            $varID = (int)$n["id_Symcon"];
            if (IPS_VariableExists($varID) && isset($n["status"])) {
                RequestAction($varID, $n["status"]);
            }
        }
    }

    // Musiksteuerung (unverändert)
    if (isset($sceneData[$sceneIdx]['music']) && is_array($sceneData[$sceneIdx]['music'])) {
        $music = $sceneData[$sceneIdx]['music'];
        if (isset($music['id'], $music['keyInListe'], $music['deviceNo'])) {
            $musicId    = (int)$music['id'];
            $keyInListe = (int)$music['keyInListe'];
            $deviceNo   = (int)$music['deviceNo'];
            $musicCode  = $deviceNo * 100 + $keyInListe;
            //zum Test eingefügt: 

            IPS_LogMessage(
                "ApplySceneByNameSave",
                "CheckPoint: musicId: " . print_r($musicId, true) .
                " * musicCode: " . print_r($musicCode, true) .
                " * keyInListe: " . print_r($keyInListe, true)
            );
            //Testende
            
            if (IPS_VariableExists($musicId)) {
                RequestAction($musicId, $musicCode);
                IPS_LogMessage(
                "ApplySceneByNameSave",
                    sprintf(
                        "Musik gestartet: Code=%s | Titel=%s | Gerät=%s",
                        json_encode($musicCode),
                        json_encode($music['title'] ?? 'unbekannt'),
                        json_encode($music['deviceName'] ?? 'unbekannt')
                    )
                );
            }
        } else {
            IPS_LogMessage("ApplySceneByNameSave", "Szene $sceneName enthält kein vollständiges Musik-Setup");
        }
    }

    // Aktualisierte hue-Objekte optional zurück in Datei schreiben (unverändert)
    if ($filename !== null) {
        $maxBackups = 5;
        if (multiBackupFileCopy($filename, $maxBackups)) {
            file_put_contents($filename, json_encode($objectData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            IPS_LogMessage("function: ApplySceneByNameSave", "Backup-Datei erstellt");
        }
    }
    return true;
}




function ApplySceneByNameSave_old($sceneJson, $objectJson, $sceneName, ?string $filename = null) {
    $sceneData  = json_decode($sceneJson, true); // Szenen JSON
    $objectData = json_decode($objectJson, true); // Hue-Objekte-JSON

    // Szene per Name finden
    $sceneIdx = null;
    foreach ($sceneData as $idx => $scene) {
        if (isset($scene['scene_name']) && $scene['scene_name'] === $sceneName) {
            $sceneIdx = $idx;
            break; // Szene mit Namen $sceneName gefunden
        }
    }
    if ($sceneIdx === null) {
        return false; // Szene nicht gefunden
    }

    foreach ($sceneData[$sceneIdx]["participants"] as $attributes) {
        if (!isset($attributes["uniqueid"])) continue;
        $uniqueid = $attributes["uniqueid"];

        if (!isset($objectData['devices'][$uniqueid])) continue;

        // Referenz auf Gerät im Objekt-Array
        $obj = &$objectData['devices'][$uniqueid];

        // KNX: Value-Variable setzen
        if (isset($obj["id_knxSwitch"])) {
            $knxInst = $obj["id_knxSwitch"];
            $varID = GetChildVariableByIdent($knxInst, "Value");
            if ($varID && IPS_ObjectExists($varID) && isset($attributes["status"])) {
                RequestAction($varID, $attributes["status"]);
            }
        }


        // Hue: Mapping Idents
        if (isset($obj["id_symcon"])) {
            $hueInst = $obj["id_symcon"];
            $mapping = [
                "status"     => "on",                 
                "transition" => "transition",                                  
                "brightness" => "brightness",                                       
                "color"      => "color",
                                                 
            ];
                //"colortemp"      => "color_temperature",   
      

            // Status vorbereiten
            $status = ($attributes['status'] == 1 || $attributes['status'] === true);
            //$attributes['status'] = $status;
            foreach ($mapping as $attr => $ident) {
                //if ($attr === 'color') continue; // Color überspringen
                $varID = GetChildVariableByIdent($hueInst, $ident);
                if (!$varID || !IPS_ObjectExists($varID)) continue;      
                if ($status && array_key_exists($attr, $attributes)) { //Ueberspringen, alsok eine Attribute setzen wenn Status off, macht keinen Sinn
                    RequestAction($varID,$attributes[$attr]);  
                    usleep(200000);         
                    //SetValue($varID, $attributes[$attr]);                                
                }

                if (!$status && ($attr === "status")) {
                    RequestAction($varID, $attributes[$attr]);
                    usleep(200000);
                }
    
                // Letzten aus Szene gesetzten Wert im Geräte-JSON ablegen
                $obj[$attr] = $attributes[$attr] ?? null;                
            }


            // Zusätzlich den Namen der letzten Szene am Gerät merken
            $obj['last_scene_name'] = $sceneName;
            $obj['last_modified']   = date('Y-m-d H:i:s');
        }
    }









    // OtherObjects: normale KNX/Schalter-Variablen
    if (isset($sceneData[$sceneIdx]["otherObjects"])) {
        foreach ($sceneData[$sceneIdx]["otherObjects"] as $o) {
            $varID = (int)$o["id_Symcon"];
            if (IPS_VariableExists($varID) && isset($o["status"])) {
                RequestAction($varID, $o["status"]);
            }
        }
    }

    // NotTeachable: Konstanten
    if (isset($sceneData[$sceneIdx]["notTeachable"])) {
        foreach ($sceneData[$sceneIdx]["notTeachable"] as $n) {
            $varID = (int)$n["id_Symcon"];
            if (IPS_VariableExists($varID) && isset($n["status"])) {
                RequestAction($varID, $n["status"]);
            }
        }
    }

    // Musiksteuerung
    if (isset($sceneData[$sceneIdx]['music']) && is_array($sceneData[$sceneIdx]['music'])) {
        $music = $sceneData[$sceneIdx]['music'];
        if (isset($music['id'], $music['keyInListe'], $music['deviceNo'])) {
            $musicId    = (int)$music['id'];
            $keyInListe = (int)$music['keyInListe'];
            $deviceNo   = (int)$music['deviceNo'];
            $musicCode  = $deviceNo * 100 + $keyInListe;

            if (IPS_VariableExists($musicId)) {
                RequestAction($musicId, $musicCode);
                IPS_LogMessage(
                    "ApplySceneByNameSave",
                    "Musik gestartet: Code=$musicCode, Titel=" . ($music['title'] ?? 'unbekannt') .
                    ", Gerät=" . ($music['deviceName'] ?? 'unbekannt')
                );
            }
        } else {
            IPS_LogMessage("ApplySceneByNameSave", "Szene $sceneName enthält kein vollständiges Musik-Setup");
        }
    }

    // Aktualisierte hue-Objekte optional zurück in Datei schreiben
    if ($filename !== null) {
        $maxBackups = 5;
        if (multiBackupFileCopy($filename, $maxBackups)) {
            file_put_contents($filename, json_encode($objectData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            IPS_LogMessage("function: ApplySceneByNameSave", "Backup-Datei erstellt");
        }
    }
    return true;
}

function EvaluateCondition(array $cond) {
    $varID = (int)$cond['id_Symcon'];
    if (!IPS_VariableExists($varID)) {
        IPS_LogMessage("ApplyScene", "Condition-ID $varID existiert nicht");
        return false;
    }
    $currentValue = GetValue($varID);
    $operator = $cond['operator'] ?? '=';
    $target   = $cond['value'] ?? 1;

    switch ($operator) {
        case '<':  return $currentValue <  $target;
        case '>':  return $currentValue >  $target;
        case '=':  return $currentValue == $target;
        case '!=': return $currentValue != $target;
        default:   return ($currentValue != 0);
    }
}


function CheckConditionFromSceneNew(array $sceneData, array $globalConditions, $conditionId) {
    if ($conditionId === null || $conditionId === 0) {
        return true; // keine Bedingung -> immer schalten
    }

    // Zuerst globale Conditions durchsuchen
    foreach ($globalConditions as $cond) {
        if ((int)$cond['id_Symcon'] === (int)$conditionId) {
            return EvaluateCondition($cond);
        }
    }

    // Dann szenenspezifische Conditions durchsuchen
    if (isset($sceneData['conditions'])) {
        foreach ($sceneData['conditions'] as $cond) {
            if ((int)$cond['id_Symcon'] === (int)$conditionId) {
                return EvaluateCondition($cond);
            }
        }
    }

    // Falls keine passende Condition gefunden
    return true;
}



/**
 * Prüft eine Condition anhand der Szene-Definition.
 * Unterstützt Operatoren: <, >, =, !=
 */
function CheckConditionFromScene(array $sceneData, $conditionId) {
    if ($conditionId === null || $conditionId === 0) {
        return true; // keine Bedingung -> immer schalten
    }

    // Conditions-Block durchsuchen
    if (!isset($sceneData['conditions'])) {
        return true; // keine Bedingungen definiert
    }

    foreach ($sceneData['conditions'] as $cond) {
        if ((int)$cond['id_Symcon'] === (int)$conditionId) {
            $varID = (int)$cond['id_Symcon'];
            if (!IPS_VariableExists($varID)) {
                IPS_LogMessage("ApplyScene", "Condition-ID $conditionId existiert nicht");
                return false;
            }
            $currentValue = GetValue($varID);

            $operator = $cond['operator'] ?? '=';
            $target    = $cond['value'] ?? 1;

            switch ($operator) {
                case '<':  return $currentValue <  $target;
                case '>':  return $currentValue >  $target;
                case '=':  return $currentValue == $target;
                case '!=': return $currentValue != $target;
                default:   return ($currentValue != 0); // Fallback
            }
        }
    }

    // Falls keine passende Condition gefunden
    return true;
}




/**
 * Teacht alle Teilnehmer einer Szene mit aktuellen Live-Werten aus IP-Symcon

 * uniqueid → Haupt-Objekt (für status, transition)
 * uniqueRefId → Referenz-Objekt (für color, brightness bei Zonen)
 * 
 * Liest status/transition aus uniqueid-Objekt, color/brightness aus UniqueRefId-Objekt (falls vorhanden).
 * Speichert die Werte für brightness, color und transition in einer Szene/Participant-Struktur.
 *
 * Nicht übergebene Werte werden als null gesetzt.
 * Optional wird die Datenstruktur ins JSON konvertiert und in eine Datei geschrieben.
 * 
 * @param array &$sceneData    PHP-Array der Szenen (referenziert, wird direkt modifiziert)
 *                             Struktur: [
 *                                 0 => ['scene_name' => 'YogaStart', 'participants' => [...]],
 *                                 1 => ['scene_name' => 'Shavasana', 'participants' => [...]]
 *                             ]
 * @param string $sceneName    Name der zu teachenden Szene (z.B. "YogaStart")
 * @param string $hueDevicesJson JSON-String der Hue-Geräte (aus hue_devices.json geladen)
 *                             Muss "devices" mit uniqueid-indizierten Objekten enthalten
 * @param ?string $filename    Optionaler Dateipfad zum Speichern der aktualisierten Szenen
 *                             Falls null, wird nicht gespeichert (Default: null)
 * 
 * @return string|false        Aktualisierter JSON-String bei Erfolg, false bei Fehler
 * 
 * @example
 * $sceneData = loadJsonArray($fileSPAScenen);
 * $hueJson = file_get_contents('/var/lib/symcon/user/hue_devices.json');
 * teachAllSceneParticipants($sceneData, 'YogaStart', $hueJson, $fileSPAScenen);
 
 */
/**
 * Prüft ob ein Szenenname existiert und gibt die Slotnummer zurück
 *
 * @param array $sceneData  Array mit allen Szenen
 * @param string $sceneName Name der gesuchten Szene
 * @return int|null         Slotnummer oder null, wenn nicht gefunden
 */
function teachAllSceneParticipants(array &$sceneData, ?string $sceneName, ?int $slot, string $hueDevicesJson, ?string $filename = null): string|false {
    // Szene per Name oder Slot finden/erstellen
    $sceneIdx = findOrCreateSceneIndex($sceneData, $sceneName, $slot);
    if ($sceneIdx === null) {
        return false; // Szene nicht gefunden/angelegt
    }

    $hueDevices = json_decode($hueDevicesJson, true);
    if (!isset($hueDevices['devices'])) {
        return false; // Hue-Geräte-JSON ungültig
    }

    // Für jeden Teilnehmer aktuelle Werte auslesen
    foreach ($sceneData[$sceneIdx]['participants'] as $idx => $participant) {
        if (!isset($participant['uniqueid'])) continue;

        $uniqueid = $participant['uniqueid'];
        if (!isset($hueDevices['devices'][$uniqueid])) continue;

        $device = $hueDevices['devices'][$uniqueid];
        $instId = $device['id_symcon'] ?? null;

        if (!$instId || !IPS_ObjectExists($instId)) continue;

        // Status und Transition
        $status = 1;
        $transition = null;
        $statusVar = GetChildVariableByIdent($instId, 'on');
        if ($statusVar) $status = GetValue($statusVar) ? 1 : 0;

        $transVar = GetChildVariableByIdent($instId, 'transition');
        if ($transVar) $transition = GetValue($transVar);

        // Brightness und Color
        $brightness = null;
        $color = null;
        if (isset($participant['uniqueRefId']) && $participant['uniqueRefId'] !== $uniqueid) {
            $refUniqueid = $participant['uniqueRefId'];
            if (isset($hueDevices['devices'][$refUniqueid])) {
                $refDevice = $hueDevices['devices'][$refUniqueid];
                $refInstId = $refDevice['id_symcon'] ?? null;
                if ($refInstId && IPS_ObjectExists($refInstId)) {
                    $briVar = GetChildVariableByIdent($refInstId, 'brightness');
                    if ($briVar) $brightness = GetValue($briVar);
                    $colVar = GetChildVariableByIdent($refInstId, 'color');
                    if ($colVar) $color = GetValue($colVar);
                }
            }
        } else {
            $briVar = GetChildVariableByIdent($instId, 'brightness');
            if ($briVar) $brightness = GetValue($briVar);
            $colVar = GetChildVariableByIdent($instId, 'color');
            if ($colVar) $color = GetValue($colVar);
        }

        // Update vorbereiten
        $update = ['status' => $status];
        if ($status) {
            $update['brightness'] = $brightness;
            $update['color']      = $color;
            $update['transition'] = $transition;
        }

        $sceneData[$sceneIdx]['participants'][$idx] = array_merge($participant, $update);
    }

    // OTHER OBJECTS aktualisieren
    if (isset($sceneData[$sceneIdx]['otherObjects'])) {
        foreach ($sceneData[$sceneIdx]['otherObjects'] as $idx => $obj) {
            $varID = (int)$obj['id_Symcon'];
            if (!IPS_VariableExists($varID)) continue;
            $status = GetValue($varID);
            $update = ['status' => $status];
            $sceneData[$sceneIdx]['otherObjects'][$idx] = array_merge($obj, $update);
        }
        $sceneData[$sceneIdx]['otherObjects'] = array_values($sceneData[$sceneIdx]['otherObjects']);
    }

    // Teilnehmer-Array neu indizieren
    $sceneData[$sceneIdx]['participants'] = array_values($sceneData[$sceneIdx]['participants']);

    // Speicherdatum setzen
    $sceneData[$sceneIdx]['last_save'] = date('Y-m-d H:i:s');

    // JSON zurückgeben/speichern
    $SceneJsonString = json_encode($sceneData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($filename !== null) {
        if (count($sceneData) <= 10) {
            file_put_contents($filename, $SceneJsonString);
        } else {
            return false; // mehr als 10 Szenen → nicht speichern
        }
    }
    return $SceneJsonString;
}


/**
Um eine Datei vor dem Überschreiben als Backup zu sichern, kann mit dieser Funktion die alte Datei unter anderen Namen 
kopiert (mit einem Zeitstempel), bevor die neue Version unter dem Originalnamen gespeichert wird.
*/
function backupFileCopy(string $filePath): bool {
    if (!file_exists($filePath)) {
        // Datei existiert nicht, kein Backup nötig
        return true;
    }
    $backupPath = $filePath . '.' . date('Ymd_His') . '.bak';

    // Kopiere die existierende Datei als Backup
    if (!copy($filePath, $backupPath)) {
        IPS_LogMessage("function: backupFileCopy","Backup konnte nicht erstellt werden" );
        return false;
    }
    return true;
}

function multiBackupFileCopy(string $filePath, int $maxBackups = 5): bool {
    if (!file_exists($filePath)) {
        return true; // Kein Backup nötig
    }

    $backupDir = dirname($filePath) . '/backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);//Unix-Zugriffsrechte (Lesen, Schreiben, Ausführen), Uebergeordnete Verzeichnissse mit anlegen
    }

    // 1. Bestehende Backups zählen und älteste löschen falls Limit erreicht
    $backupPattern = $backupDir . basename($filePath) . '*.bak';
    $backups = glob($backupPattern);
    
    if (count($backups) >= $maxBackups) {
        // Älteste Backup-Datei löschen (sortiert nach Erstellungszeit)
        sort($backups);
        $oldestBackup = array_shift($backups);
        if (unlink($oldestBackup)) {
            IPS_LogMessage("function: multiBackupFileCopy","Ältestes Backup gelöscht: $oldestBackup" );
        }
    }

    // 2. Neues Backup erstellen
    $timestamp = date('Ymd_His');
    $backupPath = $backupDir . basename($filePath) . '.' . $timestamp . '.bak';
    
    if (!copy($filePath, $backupPath)) {
        IPS_LogMessage("function: multiBackupFileCopy","Backup konnte nicht erstellt werden" );
        return false;
    }
    return true;
}



// Umwandlung eines numerischen Array in ein assoziatives nach scene_name um mit dem Namen der Scene zu indexieren
function scenesToAssoc($scenesArray) {
    $result = [];
    foreach ($scenesArray as $scene) {
        if (isset($scene['scene_name'])) {
            $result[$scene['scene_name']] = $scene;
        }
    }
    return $result;
}

//Rueckwandlung in numerisch
function scenesAssocToNumeric(array $assocScenes): array {
    return array_values($assocScenes); // 
}

/**
 * Liest und dekodiert eine JSON-Datei ins Array.
 * @param string $file Pfad zur Datei
 * @return array|null Dekodiertes Array oder null bei Fehler
 */
function loadJsonArray(string $file): ?array {
/**
// Beispiel
$file = '/var/lib/symcon/user/hue_devices.json';
// Daten laden
$data = loadJsonArray($file); // lädt Array aus JSON; gibt null bei Fehlern
if (!is_null($data)) {
    $jsonString = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    SetValueString(35299, $jsonString); // Nur schreiben, wenn $data vorhanden
} else {
   //echo "Fehler: JSON konnte nicht geladen werden oder ist leer\n";
}
*/
    if (!file_exists($file)) return null;
    $data = json_decode(file_get_contents($file), true);//Wandeln in PHP Datenstruktur
    return json_last_error() === JSON_ERROR_NONE ? $data : null;
}


/**
* Funktion zum Setzen/Ändern eines Werts in einem verschachtelten Array
 * und anschließendes Speichern in JSON-Datei
 *
 * @param string $filePath Pfad zur JSON-Datei
 * @param array $keys Pfad als Array der Schlüssel (Beispiel: ['devices', '82', 'name_hue'])
 * @param mixed $value Neuer Wert, der gesetzt wird
 * @return bool true bei Erfolg, false bei Fehler
 */


function setJsonValue(string $filePath, array $keys, $value): bool {
/**
// Beispielaufruf - Wert ändern für Gerät 82, Feld name_symcon
$filePath = '/var/lib/symcon/user/hue_devices.json';
$keys = ['devices', '82', 'name_symcon'];
$newValue = 'SPAOrient_LightRoom';

if (setJsonValue($filePath, $keys, $newValue)) {
   //echo "Wert erfolgreich aktualisiert\n";
} else {
   //echo "Fehler bei der Aktualisierung\n";
}
*/

    if (!file_exists($filePath)) {
       //echo "Datei $filePath nicht gefunden\n";
        return false;
    }

    // JSON laden und dekodieren
    $jsonString = file_get_contents($filePath);
    $data = json_decode($jsonString, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
       //echo "JSON Fehler: " . json_last_error_msg() . "\n";
        return false;
    }

    // Referenz auf das Root-Array
    $ref = &$data;
    // Über die Schlüssel iterieren und verschachtelte Arrays anlegen, falls nötig
    foreach ($keys as $key) {
        if (!isset($ref[$key]) || !is_array($ref[$key])) {
            $ref[$key] = [];
        }
        $ref = &$ref[$key];
    }

    // Wert setzen
    $ref = $value;

    // JSON mit pretty print zurückschreiben
    $newJsonString = json_encode($data, JSON_PRETTY_PRINT);
    if (file_put_contents($filePath, $newJsonString) === false) {
       //echo "Fehler beim Schreiben der Datei\n";
        return false;
    }

    return true;
}


/**
 * Schreibt ein Array als schön formatiertes JSON in eine Datei.
 * @param string $file Pfad zur Datei
 * @param array $arr Die Daten
 * @return bool Erfolg
 */
function saveJsonArray(string $file, array $arr): bool {
    return file_put_contents($file, json_encode($arr, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) !== false;
}

/**
 * Greift sicher auf einen beliebig tiefen Wert im Array zu.
 * @param array $arr Array
 * @param array $keys Schlüssel-Pfad
 * @param mixed $default Defaultwert, falls Pfad nicht existiert
 * @return mixed
 */
function getNestedHueObject(array $arr, array $keys, $default=null) {
/**    
// Wert sauber auslesen (z.B. brightness Wert vom ersten Participant der ersten Szene)
$hersteller = getNestedHueObject($data, ['devices', '3', 'manufacturername'], 'nicht gefunden');
echo "Hersteller: $hersteller\n";
*/
    foreach ($keys as $k) {
        if (!is_array($arr) || !array_key_exists($k, $arr)) return $default;
        $arr = $arr[$k];
    }
    return $arr;
}



/**
 * Setzt einen Wert auf beliebiger Array-Tiefe (legt Pfad ggf. an).
 * @param array &$arr Array (per Referenz)
 * @param array $keys Schlüssel-Pfad (z.B. ['devices', '82', 'status'])
 * @param mixed $value Neuer Wert
 */
function setNestedHueObject(array &$arr, array $keys, $value) {
/**
// Wert gezielt setzen und wieder abspeichern
setNestedHueObject($data, ['scenes', 0, 'participants', 0, 'brightness'], 99);
*/
    $ref = &$arr;
    foreach ($keys as $i=>$key) {
        if ($i === count($keys)-1) {
            $ref[$key] = $value; // final
        } else {
            if (!isset($ref[$key]) || !is_array($ref[$key])) $ref[$key] = [];
            $ref = &$ref[$key];
        }
    }
}

/**
 * Hilfsfunktionen zur Funktion: teachAllSceneParticipants
    Erstellen des $sceneData Arrays
    $sceneIdx ist der numerische Array‑Index innerhalb von $sceneData.
    $sceneData ist ein Array, das die Basis-Daten der Szenen enthält, z. B.:

    $sceneData = [
        0 => [ 'slot' => 0, 'scene_name' => 'YogaStart', ... ],
        1 => [ 'slot' => 1, 'scene_name' => 'Shavasana', ... ],
        2 => [ 'slot' => 2, 'scene_name' => 'YogaAus', ... ]
    ];
    Aus diesem Array erhaelt man den Index also 0, 1, 2 (wird genutzt, um die Szene direkt anzusprechen))

    $sceneData[$sceneIdx]
    Wichtig:
    $sceneIdx ist eine numerische Indexsuche im Array.
    Er zeigt auf die Position der Szene im $sceneData‑Array.
    Der Slot ist wie auch der Name ein Feld innerhalb der Szene und bleibt unabhängig vom Index bestehen. Der Name kann sich aendern die Slot-Nr 0-9 sollte nicht geaendert werden

 * Szene per Name oder Slot finden/erstellen
 */
function sceneNameInStructure(array $sceneData, string $sceneName): ?int {
    foreach ($sceneData as $scene) {
        if (isset($scene['scene_name']) && $scene['scene_name'] === $sceneName) {
            return $scene['slot'] ?? null; // Slot zurückgeben
        }
    }
    return null; // Name nicht gefunden
}


function findOrCreateSceneIndex(array &$sceneData, ?string $sceneName, ?int $slot): ?int {
    // 1. Falls Name existiert → Slot zurückgeben
    if ($sceneName !== null) {
        $existingSlot = sceneNameInStructure($sceneData, $sceneName);
        if ($existingSlot !== null) {
            foreach ($sceneData as $sceneIdx => $scene) {
                if ($scene['slot'] === $existingSlot) {
                    return $sceneIdx;
                }
            }
        }
    }

    // 2. Falls Slot angegeben → Szene über Slot finden
    if ($slot !== null) {
        foreach ($sceneData as $sceneIdx => $scene) {
            if (isset($scene['slot']) && (int)$scene['slot'] === $slot) {
                // Falls ein neuer Name mitgegeben wurde → aktualisieren
                if ($sceneName !== null) {
                    $sceneData[$sceneIdx]['scene_name'] = $sceneName;
                }
                return $sceneIdx;
            }
        }

        // 3. Falls Slot noch nicht belegt → neue Szene anlegen
        if (count($sceneData) < 10) {
            $sceneData[] = [
                'slot' => $slot,
                'scene_name' => $sceneName ?? "NeueSzene",
                'participants' => [],
                'otherObjects' => [],
                'notTeachable' => [],
                'last_save' => date('Y-m-d H:i:s')
            ];
            return array_key_last($sceneData);
        }
    }

    // 4. Kein Treffer → null zurück
    return null;
}




function GetChildVariableByIdent($instanceID, $ident) {
    $children = IPS_GetChildrenIDs($instanceID);
    foreach ($children as $childID) {
        $obj = IPS_GetObject($childID);
        if ($obj['ObjectType'] == 2 && $obj['ObjectIdent'] == $ident) { // 2 = Variable
            return $childID;
        }
    }
    return null;
}




/**
 * Lädt eine Szene aus einem JSON-String.
 */
function LoadScene($sceneJson, $sceneID) {
    $sceneData = json_decode($sceneJson, true);
    return $sceneData[$sceneID] ?? null;
}


/**
 * Lädt ein Objekt aus einem JSON-String.
 */
function LoadObject($objectJson, $objectName) {
    $objectData = json_decode($objectJson, true);
    return $objectData[$objectName] ?? null;
}


/**
 * Speichert oder aktualisiert ein Objekt im Objekt-JSON.
 *
 * @param string $objectJson   Aktueller JSON-String mit Objektdaten
 * @param string $objectName   Name des Objekts
 * @param array  $objectData   Assoziatives Array mit Stammdaten (IDs, Typ, Raum, etc.)
 * @return string              Neuer JSON-String
 */
function SaveObject($objectJson, $objectName, $objectData) {
    $data = $objectJson ? json_decode($objectJson, true) : [];
    $data[$objectName] = $objectData;
    return json_encode($data, JSON_PRETTY_PRINT);
}

/**
 * Speichert oder aktualisiert eine Szene im Szenen-JSON.
 *
 * @param string $sceneJson     Aktueller JSON-String mit Szenendaten
 * @param int    $sceneID       ID der Szene
 * @param string $sceneName     Name der Szene
 * @param array  $participants  Assoziatives Array mit Zuständen pro Objekt
 * @return string               Neuer JSON-String
 */
function SaveScene($sceneJson, $sceneID, $sceneName, $participants) {
    $data = $sceneJson ? json_decode($sceneJson, true) : [];
    $data[$sceneID] = [
        "scene_name"   => $sceneName,
        "participants" => $participants
    ];
    return json_encode($data, JSON_PRETTY_PRINT);
}

function sceneNameExists(array $sceneArray, string $sceneName): bool {
    foreach ($sceneArray as $scene) {       
        if (isset($scene['scene_name']) && $scene['scene_name'] === $sceneName) {
            return true;
        }
    }
    return false;
}


function UpdateSceneNameVariables(string $sceneJson, int $parentID) {
    // Prüfen ob Parent existiert
    if (!IPS_ObjectExists($parentID)) {
        IPS_LogMessage("UpdateSceneNameVariables", "ParentID $parentID existiert nicht!");
        return false;
    }
    $sceneData = json_decode($sceneJson, true);
    if (!is_array($sceneData)) {
        IPS_LogMessage("UpdateSceneNameVariables", "Ungültiges Szenen-JSON");
        return false;
    }

    // 10 Slots durchlaufen
    for ($slot = 0; $slot < 10; $slot++) {
        // Variable mit Ident "SceneX" suchen
        $varID = @IPS_GetObjectIDByIdent("Scene_" . $slot, $parentID);
        if ($varID === false) {
            IPS_LogMessage("UpdateSceneNameVariables", "Variable Scene$slot nicht gefunden");
            continue;
        }

        // Szene mit diesem Slot suchen
        $sceneName = "-"; // Default wenn keine Szene existiert
        foreach ($sceneData as $scene) {
            if (isset($scene['slot']) && (int)$scene['slot'] === $slot) {
                $sceneName = $scene['scene_name'] ?? "-";
                break;
            }
        }

        // Wert setzen
        if (IPS_VariableExists($varID)) {
            SetValueString($varID, $sceneName);
        }
    }

    return true;
}




//Informationen aus der Hue-Instanz Konfigurationform laden
/**
 * Liest ein Property aus der Instanz-Konfiguration
 *
 * @param int $instanceID   Die ID der Instanz
 * @param string $property  Der gesuchte Schlüssel (z.B. "ResourceID")
 * @return mixed|null       Gibt den Wert zurück oder null, falls nicht vorhanden
 * So sieht das array der Instanz-Konfig aus:
 Array
    (
        [DeviceID] => 
        [ResourceID] => 006161f8-f064-4212-b081-440a5ce6c604
        [RoomZoneID] => f03f95c1-7c5a-4a83-b9c0-1a863846c6c1
        [Variables] => [{"Ident":"on","Name":"Status","VarType":0,"Profile":"~Switch","Action":true,"Pos":1,"Keep":true},
            {"Ident":"brightness","Name":"Helligkeit","VarType":1,"Profile":"~Intensity.100","Action":true,"Pos":2,"Keep":true},
            {"Ident":"color","Name":"Farbe","VarType":1,"Profile":"~HexColor","Action":true,"Pos":3,"Keep":true},
            {"Ident":"color_temperature","Name":"Farbtemperatur","VarType":1,"Profile":"PhilipsHUE.ColorTemperature",
            "Action":true,"Pos":4,"Keep":true},{"Ident":"transition","Name":"\u00dcbergang","VarType":1,"Profile":"PhilipsHUE.Transition",
            "Action":true,"Pos":5,"Keep":true},{"Ident":"scene","Name":"Szene","VarType":3,"Profile":"","Action":true,"Pos":6,"Keep":true}]
        [stausColorColorTemperature] => 
    )
 * Beispielaufruf:
    *$instanceID = 12345; // deine Hue-Instanz
    *$resourceID = GetInstanceProperty($instanceID, "ResourceID");

    *echo "Resource ID: " . $resourceID;
 */
function GetInstanceProperty(int $instanceID, string $property) {
    // Konfiguration als JSON holen
    $configJSON = IPS_GetConfiguration($instanceID);

    // JSON in Array umwandeln
    $config = json_decode($configJSON, true);
    print_r($config);

    // Prüfen ob Property existiert
    if (isset($config[$property])) {
        return $config[$property];
    }

    // Falls nicht vorhanden, null zurückgeben
    return null;
}

/**
 * Lädt die KNX-Schalteradresse aus dem Hue-Objekt-JSON-String.
 // KNX-ID, nur wenn > 0
$knxId = LoadDeviceField($json, $uuid, 'id_knxSwitch', 0);

// Symcon-ID (ohne Mindestwertprüfung)
$symconId = LoadDeviceField($json, $uuid, 'id_symcon');

// Hue-ID (mit > 0)
$hueId = LoadDeviceField($json, $uuid, 'id_hue', 0);
 */
function LoadHueDeviceField($json, $uuid, $fieldName, $minValue = null) {
    // JSON in Array wandeln
    $data = json_decode($json, true);
    if (!is_array($data) || !isset($data['devices']) || !isset($data['devices'][$uuid])) {
        return null;
    }

    $device = $data['devices'][$uuid];

    if (!array_key_exists($fieldName, $device)) {
        return null;
    }

    $value = $device[$fieldName];

    // Optional: Mindestwertprüfung für numerische Werte
    if ($minValue !== null && is_numeric($value) && $value <= $minValue) {
        return null;
    }

    return $value;
}








/**
Hier noch einige Beispielanwendungen
// Dateinamen festlegen
$file = '/var/lib/symcon/user/scenen_SPA.json';
// Szen-Daten laden
$sceneData = loadJsonArray($file); // lädt ein Array aus JSON; gibt null bei Fehlern
if (!is_null($sceneData)) {
    $jsonString = json_encode($sceneData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} else {
   //echo "Fehler: JSON konnte nicht geladen werden oder ist leer\n";
}


$jsonString = teachSceneValues($sceneData, "YogaStart", 'z-yogaSpots', 77, 17088000, 2222, null); // Werte für Szene 0, Teilnehmer YogaDecke
SetValueString(11298, $jsonString); // Nur schreiben, wenn $data vorhanden



// Bei Nutzung des Scenenamen als Index muss das numerische Array in ein assoziatives nach Szenennamen gewandelt werden:
$scenesAssoc = scenesToAssoc($sceneData);
// Jetzt direkter Zugriff nach Name:
$jsonString = teachSceneValues($scenesAssoc, "YogaStart", 'YogaDecke', 66, 17088111, 2333, null); // Werte für Szene YogaStart, Teilnehmer YogaDecke
SetValueString(11298, $jsonString); // Nur schreiben, wenn $data vorhanden


$jsonString = teachSceneValues($sceneData, 0, 'YogaDecke', 77, 17088000, 2222, null); // Werte für Szene 0, Teilnehmer YogaDecke
SetValueString(11298, $jsonString); // Nur schreiben, wenn $data vorhanden

// Beispielaufruf mit gleichzeitigem speichern in Datei
$jsonString = teachSceneValues($sceneData, 1, 1, 20, null, 1000, $file);


*/