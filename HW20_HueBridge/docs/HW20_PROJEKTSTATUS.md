# HW20 – Projektstatus

**Stand:** 01.01.2027  
**Status:** Arbeitsgrundlage für die weitere Entwicklung

> Diese Datei ist der zentrale Einstiegspunkt für den aktuellen Entwicklungsstand.
> Besprochenes gilt nicht automatisch als umgesetzt. Eine Umsetzung wird erst als
> abgeschlossen eingetragen, wenn sie anhand des Quellcodes und – soweit sinnvoll –
> eines Tests bestätigt wurde.

## 1. Aktueller Projektstand

### 1.0 Letzte Arbeitssitzung – 28.12.2026

**Apply-Zeitmessung ausgewertet; vorberechnete Zone-Capabilities als nächster Architekturpunkt.**

- Die Apply-Zeitinstrumentierung wurde auf `feature/dev-environment` eingecheckt. Sie erfasst die Gesamtdauer, Vorbereitungs- und Speicherzeiten, Teilnehmerlaufzeiten, Hue-API-Zeiten einschließlich cURL-Phasen sowie die vorhandenen Stabilisierungspausen.
- Zusätzlich werden beim Zonenpfad die Zeiten für Gruppen-/Gerätelisten- und Capability-Lesevorgänge sowie die Anzahl der Capability-Abfragen erfasst.
- Die Instrumentierung verändert weder die bestehende Ausführungsreihenfolge noch die API-Aufrufe oder Wartezeiten.
- Der Symbox-Test vom 28.12.2026 für `HW20_PH-Wzi-complete`, Slot 2, Szenenvariable 59210, ergab eine Gesamtdauer von ca. 12.648 ms. Es wurden 11 Teilnehmer erfolgreich ausgeführt; 3 Teilnehmer meldeten Fehler.
- Die Vorbereitung dauerte ca. 1,9 ms, das initiale Speichern ca. 1,1 ms und die Fortschrittsspeicherung insgesamt ca. 40,1 ms. Die Laufzeit entsteht somit überwiegend während der Teilnehmerausführung, nicht durch die Protokollierung.
- Zwei Teilnehmer enthielten jeweils die bereits vorhandene Stabilisierungspause von ca. 2 Sekunden.
- Für die Zone `Z-WziDeckeQLights` wurden vier Leuchten-Capabilities einzeln gelesen. Die Zonenverarbeitung dauerte ca. 3.408 ms, davon ca. 2.000 ms Stabilisierung und ca. 1.228 ms Gruppen-/Capability-Lesevorgänge. Die anschließende Validierung scheiterte wegen einer fehlenden bzw. ungültigen minimalen Helligkeitsgrenze.
- Zwei Hue-Teilnehmer meldeten HTTP 207 mit `communication_error`; die übrigen Teilnehmer wurden weiterverarbeitet.
- Die detaillierten Messwerte sind im Apply-Ergebnis des Symbox-Laufs vom 28.12.2026 dokumentiert. Die Zeitmessung ist damit praktisch ausgewertet; eine Optimierung der Apply-Ausführung wurde noch nicht vorgenommen.

**Aktueller Architektur-Schwerpunkt – vorberechnete Zone-Capabilities:**

- Da nicht alle Leuchten einer Hue-Zone als Symcon-Objekte vorhanden sind, müssen die Capabilities der vollständigen Zonenmitgliedschaft berücksichtigt werden.
- Es soll geprüft werden, die Capabilities aller Zonenmitglieder bereits beim Inventory-/Capability-Update auszulesen und daraus aggregierte Zone-Capabilities zu bilden.
- Apply könnte anschließend direkt auf diese vorbereiteten Daten zugreifen, statt die einzelnen Leuchten bei jedem Apply erneut von der Hue Bridge zu lesen.
- Die Datenstruktur und die fachlichen Aggregationsregeln sind noch festzulegen. Grenzwerte dürfen nicht pauschal arithmetisch gemittelt werden.
- Die bestehende Trennung zwischen statischen Capabilities und dynamischem Laufzeitstatus bleibt verbindlich.

**Nächster konkreter Einstieg:**
1. Bestehende Capability-Datenstruktur und den aktuellen Zonen-Verarbeitungspfad auf `feature/dev-environment` prüfen.
2. Speicherstruktur für aggregierte Zone-Capabilities gemeinsam festlegen.
3. Aggregationsregeln für Helligkeitsgrenzen, Farbtemperatur, Farbraum und unterstützte Funktionen fachlich definieren.
4. Aktualisierungs- und Neuberechnungszeitpunkt bei Änderungen der Zonenmitgliedschaft festlegen.
5. Erst nach gemeinsamer Freigabe die Implementierung planen.

---

### 1.0a Vorherige Arbeitssitzung – 27.12.2026

**HueInventory – manueller und zyklischer Start neu aufgestellt; abschließender Symbox-Test noch offen.**

- Die Integer-Trigger-Variable **Hue Inventory aktualisieren** hat die Objekt-ID `43587`.
- Die bisherige Custom-Action-Zuordnung an dieser Variable wurde entfernt.
- Stattdessen wurde ein aktiviertes ausgelöstes Ereignis angelegt:
  - Auslösende Variable: `43587`
  - Auslöser: **Bei bestimmtem Wert = 1**
  - Aktion: PHP-Aufruf `IPS_RunScript(44113);`
  - Ereignis-ID laut Symcon-Objektbaum: `32653`
- Der Nutzer hat den manuellen Start über die Variable praktisch ausgelöst. Im Objektbaum war das Ereignis als ausgeführt erkennbar; anschließend wurden `HueInventory`, `HueCapabilities` und `HueProvisioningOverview` aktualisiert. Dabei trat keine sichtbare Fehlermeldung auf.
- Das Ereignis wurde anschließend auf **Bei bestimmtem Wert = 1** umgestellt. Damit startet das Zurücksetzen der Variable auf 0 keinen zweiten Inventory-Lauf.
- Das vorhandene zyklische Ereignis soll künftig direkt dasselbe Worker-Skript `HW20_Event_InventoryUpdate` (ID `44113`) starten. Die geplante Uhrzeit ist täglich 03:00 Uhr. Die endgültige Konfiguration und ein eigener Test des zyklischen Aufrufs sind noch zu bestätigen.
- Das Worker-Skript wurde nach vorheriger GitHub-Prüfung auf Version 1.3 aktualisiert und auf `feature/dev-environment` eingecheckt (Commit `a8649f49011c3f5cf71735c862a118459a8e9e77`). Es setzt die Trigger-Variable `43587` in `finally` auf 0 zurück. Ein direkter zyklischer Aufruf funktioniert unabhängig vom vorherigen Wert der Trigger-Variable.
- Der Nutzer berichtet, die nicht mehr benötigten Skripte `HW20_Action_InventoryUpdate.php` und `HW20_Event_InventoryDaily.php` im lokalen Git-Klon gelöscht zu haben. Ob diese Löschungen bereits committed und auf den Remote-Branch übertragen wurden, ist in dieser Sitzung nicht verifiziert. Die Löschungen daher nicht als auf GitHub abgeschlossen dokumentieren, bis der aktuelle Git-Stand geprüft wurde.
- Der abschließende Symbox-Test der Version 1.3 steht noch aus. Insbesondere ist zu prüfen, dass ein manueller Start die Variable 43587 nach Abschluss automatisch auf 0 setzt. Erst danach die alten Symcon-Skriptobjekte löschen.

**Nächster konkreter Einstieg:**
1. Version 1.3 des Workers aus dem Branch `feature/dev-environment` auf die Symbox übertragen.
2. Prüfen, dass das ausgelöste Ereignis weiterhin auf Wert 1 reagiert und direkt Script 44113 startet.
3. Manuellen Start auslösen und kontrollieren: vollständiges Inventory-Ergebnis, Trigger-Variable danach 0, kein zweiter Lauf durch das Zurücksetzen.
4. Zyklisches Ereignis so konfigurieren, dass es Script 44113 direkt täglich um 03:00 Uhr startet; anschließend separat testen.
5. Erst nach erfolgreichem Test die nicht mehr benötigten Symcon-Skriptobjekte und die dazugehörigen Dateien im Repository endgültig bereinigen bzw. deren Löschungen verifizieren.


### 1.1 Umgesetzt und praktisch bestätigt

- Die gemeinsame Gruppenverwaltung über `libs/HW20_GroupManager.php` ist abgeschlossen und im Symcon-Kontext getestet.
- `HW20_HueApi` ist in `HW20_HueBridge` integriert; die Kommunikation wird über die Modulinstanz orchestriert.
- `HW20_TeachManager` ist als eigenständige Klasse eingebunden. Gruppenauflösung, Teach-Vorbereitung und Live-Zustandsabfrage sind vorhanden.
- Der Gruppen-/Teach-/Apply-Lebenszyklus wurde mit der neu angelegten HW20-Gruppe `HW20_PH-Wohnzimmer` (Objekt-ID 22130, 14 Teilnehmer) praktisch erfolgreich durchlaufen. Teach speicherte 14 Teilnehmer in Szenenvariable 59210, Slot 1.
- Apply-Dry-Run wurde für die neu geteachte Szene erfolgreich validiert und gespeichert.
- Apply-Execute wurde separat für Szenenvariable 25905, Slot 1 (`WohnzimmerEin`) erfolgreich auf der Symbox getestet: zwei Teilnehmer ausgeführt, zwei erfolgreich, keine Fehler oder Warnungen.
- Die Korrektur zur Initialisierung der Hue-API vor `apply_scene` im Execute-Modus ist in `module.php` eingecheckt.
- Die Gruppen-/Teach-Workflow-Datei und ihre Dry-Run-Erweiterung sind im Repository dokumentiert (siehe Abschnitte 72–75).

### 1.2 Beschlossenes Bedienkonzept – Szenen-Button

- Eine Integer-Statusvariable soll Play und Teach über denselben Button auslösen.
- Werte 1–20 stehen für Apply/Play des gleich nummerierten Szenenslots.
- Werte 101–120 stehen für Teach des Slots `Wert - 100`.
- Wert 0 ist der Ruhezustand; nach einer Aktion wird die Statusvariable zurückgesetzt.
- Das Aktionsskript erhält Bridge-Instanz-ID, Szenenvariable-ID und Teach-Gruppen-IDs als explizite Konfiguration.
- Bei mehreren Hue Bridges darf keine automatische Bridge-Auswahl erfolgen.
- Das Aktionsskript ruft ausschließlich die vorhandenen Modulbefehle `teach_hue_scene` bzw. `apply_scene` auf. TeachManager, Apply-Logik und ControlManager werden dadurch nicht ersetzt oder verändert.

### 1.3 Noch nicht umgesetzt / zu verifizieren

- Das separate Szenen-Button-Aktionsskript liegt noch nicht als Datei im Repository vor und ist noch nicht in IP-Symcon eingebunden.
- Die Statusvariable und das Aktionsskript wurden noch nicht auf der Symbox getestet.
- Die historischen Test-IDs (Bridge 51040, Szenenvariable 25905, Gruppe 58879) müssen vor Verwendung in der aktuellen Installation geprüft und ausdrücklich konfiguriert werden.
- Die gemeinsame `APIResponse`-Variable kann bei parallelen API-Aufrufen überschrieben werden. Vor dem produktiven Einsatz ist eine belastbare Serialisierung bzw. Zuordnung von Request und Response zu prüfen.
- Fehlerbehandlung, Rückmeldung an die Visu und das Zurücksetzen der Statusvariable sind praktisch zu testen.
- Einheitliche Objekt-/Gruppendetail-Aggregator-Schnittstelle und IPSView-Detailseiten bleiben separate nächste Arbeitspakete.

## 2. Architekturüberblick

| Komponente | Zuständigkeit / Rolle |
|---|---|
| `HW20_HueBridge` | IP-Symcon-Modul und Orchestrierung der Hue-Bridge-Kommunikation |
| `HW20_HueApi` | Kapselt die HTTP-Kommunikation mit der Hue Bridge |
| `HW20_GroupManager` | Bestehende Gruppenverwaltung; gilt als abgeschlossen |
| `HW20_HueDeviceManager` | Verwaltung bzw. Zuordnung der Symcon-Geräte und ihrer Zustände |
| `HW20_TeachManager` | Eigenständige Klasse für Teach, Szenenaufbau und Apply; Gruppen-/Teach-/Apply-Ablauf praktisch bestätigt |

Die genaue Aufgabenteilung und die Methoden-Schnittstellen sind vor der Implementierung
anhand des aktuellen Quellcodes zu prüfen. Die Tabelle beschreibt die vorgesehene
Rollenverteilung, nicht den Nachweis bereits vorhandener Methoden.



### Architekturentscheidung – gemeinsame Gruppenverwaltung

- `HW20_GroupManager` ist herstellerneutral und liegt deshalb in der gemeinsamen Bibliothek `libs/`, nicht im Verzeichnis eines einzelnen Moduls.
- `libs/HW20_Definitions.php` enthält zunächst nur die Definitionen, die der GroupManager benötigt. Weitere gemeinsame Definitionen werden bei konkretem Bedarf schrittweise ergänzt.
- `HW20_Core/module.php` bindet die gemeinsame Klasse über `../libs/HW20_GroupManager.php` ein. `HW20_HueBridge` bindet die gemeinsame Bibliothek ebenfalls ein. Die bisherige Definitionsquelle wird derzeit noch über den bestehenden Mechanismus `LoadHW20Definitions()` eingebunden. Diese Einbindung bleibt während der schrittweisen Migration zunächst bestehen; Definitionen werden bei konkretem Bedarf nach `libs` oder `HW20_Core` übertragen. Die Include-Reihenfolge ist anhand des jeweils aktuellen Modul-Quellcodes zu prüfen.
- Die alte Datei `HW20_Core/HW20_GroupManager.php` wurde nach der Verlagerung entfernt. Die Legacy-Dateien unter `docs/legacy/` blieben unverändert.
- Zwei Symbox-Tests waren erfolgreich: der direkte lesende Aufruf aus einem Symcon-Skript und anschließend der Aufruf über `APIRequest` / `RequestAction()` im laufenden `HW20_HueBridge`-Modul. Der zweite Test bestätigte das Laden der Klasse im Modulkontext und das Lesen der Gruppe 58879.

## 3. Nächste Arbeitspakete

Der grundlegende Gruppen-/Teach-/Apply-Lebenszyklus ist praktisch bestätigt. Als nächster kleiner Schritt ist das separate Szenen-Button-Aktionsskript fertigzustellen und kontrolliert zu testen.

Geplante Reihenfolge:

1. Den dokumentierten Entwurf des Szenen-Button-Aktionsskripts nochmals gegen den aktuellen GitHub-Quellcode prüfen.
2. Die konkrete Bridge-Instanz, Szenenvariable und Teach-Gruppen explizit konfigurieren; keine automatische Bridge-Ermittlung verwenden.
3. Request-/Response-Synchronisierung für die gemeinsame `APIResponse`-Variable klären.
4. Erst danach das separate Aktionsskript als Datei anlegen und die Statusvariable in IP-Symcon zuordnen.
5. Zunächst Teach eines Testslots auslösen und Szenen-JSON sowie Rückmeldung prüfen.
6. Danach Apply/Play eines bereits gespeicherten Testslots kontrolliert testen.
7. Im Anschluss die geplanten IPSView-Detailseiten und eine gemeinsame Objekt-/Gruppendetail-Abfrage bearbeiten.

Es wurden für dieses Arbeitspaket noch keine Laufzeitdateien geändert und keine Symbox-Aktionen ausgeführt.

## 4. Sicherheitsanforderung für Szenendaten

Vor einer Änderung am bestehenden Szenen-JSON soll eine Sicherung erstellt werden.
Als vorgesehenes Zeitstempelformat wurde `YYYY-MM-DD_HH-MM-SS` besprochen.
Wenn die Sicherung fehlschlägt, darf die Änderung am ursprünglichen JSON nicht
fortgesetzt werden.

Die konkrete Backup-Implementierung und der Umgang mit Wiederherstellung bzw.
Fehlerfällen sind noch festzulegen und zu testen.

## 5. Arbeitsregeln für den Projektstatus

- **Umgesetzt und getestet:** durch Quellcode und/oder dokumentierten Test bestätigt.
- **Beschlossen, aber nicht umgesetzt:** Architektur- oder Funktionsentscheidung,
  für die noch kein fertiger Code vorliegt.
- **Offen / zu prüfen:** noch nicht entschieden, nicht geprüft oder nicht getestet.
- Keine Funktion wird allein deshalb als umgesetzt geführt, weil sie im Chat
  besprochen oder vorgeschlagen wurde.
- Nach jeder Arbeitssitzung werden Änderungen, Testergebnisse und der nächste
  konkrete Arbeitsschritt hier aktualisiert.
- Bei Unsicherheit wird der Status als „zu prüfen“ markiert, statt eine Umsetzung
  zu unterstellen.

## 6. Letzter dokumentierter Stand

**10.12.2026 – nach Commit `e7ba9051f4f5969edfb7686330b67db0a275870d`**

- Gruppenverwaltung: in `libs/` ausgelagert und im Symcon-Kontext getestet.
- `HW20_HueApi`: integriert; der dokumentierte GET-Einzeltest war erfolgreich.
- `HW20_TeachManager.php`: angelegt; `TeachGroups()` liest Gruppen und
  erstellt eine eindeutige Teilnehmerliste.
- `HW20_TeachManager.php` und `HW20_GroupManager.php` werden im
  Modul-Header von `HW20_HueBridge/module.php` eingebunden.
- Die Include-Verlagerung aus `LoadSecrets()` in den Modul-Header ist
  im aktuellen GitHub-Quellcode bestätigt.
- Ein Syntaxcheck und ein Symbox-Laufzeittest des TeachManagers sind noch
  nicht als durchgeführt dokumentiert.
- Hue-Zustandsabfrage und Szenen-JSON-Verarbeitung sind noch nicht Bestandteil
  des neuen TeachManager-Bausteins.

**Nächster konkreter Schritt:** Lokalen Syntaxcheck und lesenden Symbox-
Laufzeittest von `TeachGroups()` durchführen. Danach Schnittstellen und
Legacy-Funktionsvergleich klären, bevor Hue-Abfragen oder Änderungen am
Szenen-JSON ergänzt werden.


## 7. Arbeitssitzung – 09.12.2026: Bestandsaufnahme GroupManager und Legacy-Skripte

### 7.1 Geprüfte Quellcodedateien

- `HW20_Core/HW20_GroupManager.php` wurde im aktuellen GitHub-Stand gelesen.
- `HW20_HueBridge/HW20_HueDeviceManager.php` wurde im aktuellen GitHub-Stand gelesen.
- Die Einbindung in `HW20_Core/module.php` und der auskommentierte Include in
  `HW20_HueBridge/module.php` wurden im Zusammenhang betrachtet.

### 7.2 Ergebnis zur Aufgabenverteilung

**`HW20_GroupManager` – allgemeine HW20-Gruppenverwaltung**

- Die Klasse ist herstellerneutral angelegt und liegt deshalb in der gemeinsamen Bibliothek `libs/`.
- Sie verwaltet Symcon-Gruppenobjekte und deren allgemeine Mitgliederdaten.
- Die allgemeinen Mitgliederdaten liegen in der String-Variable
  `HW20_GroupData` unter dem jeweiligen Gruppenobjekt.
- Die Mitglieder werden über Symcon-Objekt-IDs und Mitgliedertypen referenziert.
  Hue-spezifische Zustands- oder Bridge-Daten gehören nicht in diese allgemeine
  Gruppenstruktur.
- Die vorhandenen Gruppenfunktionen gelten weiterhin als abgeschlossen und
  sollen für die nächsten Schritte grundsätzlich unverändert bleiben.

**`HW20_HueDeviceManager` – Hue-spezifische Gruppendaten**

- Die Klasse ergänzt die Gruppenobjekte um Hue-spezifische Informationen.
- Dazu gehören unter anderem Bridge-Zuordnung, Resource-Typ und Resource-ID
  sowie die ID des zugehörigen Grouped-Light-Objekts und Hue-Zustände.
- Diese Informationen werden getrennt von den allgemeinen Gruppendaten in
  einer eigenen `HueData`-Variable gehalten.
- Damit sind allgemeine Gruppenstruktur und Hue-spezifische Gruppenergänzung
  konzeptionell voneinander getrennt.

### 7.3 Modulgrenze und Klassenverfügbarkeit

- `HW20_Core` und `HW20_HueBridge` sind eigenständige IP-Symcon-Module.
- Die Klasse wird von `HW20_Core` und `HW20_HueBridge` unabhängig aus der gemeinsamen Bibliothek `libs/` eingebunden.
- Der Integrationstest über `HW20_HueBridge` hat bestätigt, dass die Klasse im Modulkontext geladen und aufgerufen werden kann.
- Eine zusätzliche Modul-zu-Modul-RPC-Schnittstelle ist für den GroupManager daher nicht erforderlich.

### 7.4 Legacy-Dateien

Der Nutzer hat die bisherigen Skriptdateien inzwischen im Repository unter
`HW20_HueBridge/docs/legacy/` abgelegt. Der Ordner wurde im aktuellen GitHub-
Stand geprüft. Vorhanden sind:

- `HW20_HueApi.php`
- `HW20_HueDeviceManager.php`
- `HW20_HueInventorySave.php`
- `HW20_ScenenController.php`
- `HW20_ScenenManager.php`
- `HW20_Visu_Definitions.php`
- `HW20_Visu_framework.php`

Die Dateien sind als Legacy-/Vergleichsbestand abgelegt und nicht als aktive
Laufzeitdateien zu behandeln. Der Nutzer hat bestätigt, dass dort nun die
aktuellen Stände der bisherigen Skripte liegen. Die inhaltliche Prüfung und
der Funktionsvergleich mit den aktuellen Klassen stehen noch aus.

### 7.5 Stand Teach

- Die separate Klasse `HW20_TeachManager.php` bleibt die beschlossene
  Architekturentscheidung.
- Sie soll den Teach-Ablauf koordinieren und vorhandene Funktionen der
  Gruppenverwaltung, Hue-Geräteverwaltung und Hue-Kommunikation nutzen.
- Eine eigene Hue-Verbindung im TeachManager ist nicht vorgesehen.
- Die benötigten Hue-API-Funktionen sollen erst bei konkretem Bedarf
  schrittweise in `HW20_HueApi` übernommen bzw. dort optimiert werden.
- Es wurde weiterhin keine Teach-Implementierung begonnen und kein
  Programmcode geändert.

### 7.6 Nächster konkreter Einstieg am 10.12.2026

1. Die sieben im Ordner `HW20_HueBridge/docs/legacy/` abgelegten Dateien
   im GitHub-Repository öffnen und vollständig prüfen.
2. Die Funktionen der alten Skripte systematisch den aktuellen Klassen
   `HW20_HueApi`, `HW20_HueDeviceManager`, `HW20_HueEventProcessor`
   und `HW20_HueBridge` zuordnen.
3. Eine Funktions-Migrationsmatrix erstellen: bereits übernommen,
   teilweise übernommen, noch benötigt oder nicht mehr benötigt.
4. Dabei insbesondere prüfen, welche Funktionen und Konstanten
   `HW20_GroupManager` voraussetzt und wie er von anderen Komponenten
   aufgerufen werden soll. Die bisherigen Suchtreffer zu den zentralen
   Mitgliedertyp-Konstanten und Aufrufstellen waren noch nicht ausreichend;
   dieser Punkt bleibt offen.
5. Erst nach diesem Vergleich die konkreten Schnittstellen und den
   ersten kleinen Umsetzungsschritt für `HW20_TeachManager.php` festlegen.

**Wichtig für den Wiedereinstieg:** Nicht sofort mit dem Schreiben von
`HW20_TeachManager.php` beginnen. Zuerst Legacy-Funktionsvergleich und
Schnittstellenklärung abschließen. Bestehende Gruppenfunktionen nicht
unnötig verändern.


## 8. Arbeitssitzung – 10.12.2026: GroupManager in gemeinsame Bibliothek migriert

### Änderungen

- `libs/HW20_Definitions.php` ist die gemeinsame Definitionsdatei; ihr Inhalt wird schrittweise erweitert.
- `HW20_GroupManager.php` wurde aus `HW20_Core/` nach `libs/` verschoben. Die bestehende Klassenlogik wurde dabei nicht fachlich verändert.
- `HW20_Core/module.php` und `HW20_HueBridge/module.php` binden die Klasse aus `../libs/` ein.
- Die alte Datei im Core-Verzeichnis wurde entfernt. Der Legacy-Ordner blieb unangetastet.
- Die vier geänderten PHP-Dateien wurden im lokalen Git-Klon mit `php -l` ohne Syntaxfehler geprüft.

### Symbox-Test

Nach der Aktualisierung über die Symcon-Modulverwaltung wurden `HW20_Definitions.php` und `HW20_GroupManager.php` nach `/var/lib/symcon/modules/HW20_Symcon/libs/` übertragen.

Ein lesendes Symcon-Testskript lud den GroupManager direkt aus `libs/`. Ergebnis:

- `GetAllGroups()` lieferte die Gruppen 45474 (`Wohnbereich`) und 58879 (`HW20_Testgruppe2`).
- `GetGroupData(58879)` lieferte den Gruppennamen und beide Mitglieder korrekt.
- `GetGroupData(45474)` lieferte den Gruppennamen und alle drei Mitglieder korrekt.
- Es wurden keine Gruppendaten verändert.

### Noch offen

- Die direkte Verwendung des GroupManagers innerhalb des HueBridge-Modulkontexts ist noch separat zu testen. Der erfolgreiche Test erfolgte aus einem eigenständigen Symcon-Skript.
- Danach folgt der erste Teach-Schritt: Gruppen-IDs validieren, Gruppendaten lesen und eine strukturierte Teilnehmerliste zurückgeben – noch ohne Hue-Abfragen oder Szenenänderungen.


## 9. Arbeitssitzung – 10.12.2026: GroupManager-Integration im HueBridge-Modul bestätigt

### Testergebnis

Der temporäre Testaufruf über `APIRequest` / `RequestAction()` wurde im laufenden `HW20_HueBridge`-Modul mit der Gruppen-ID `58879` ausgeführt.

Rückgabe:

- `ok: true`
- `group_id: 58879`
- Gruppenname: `HW20_Testgruppe2`
- Mitglieder: Objekt-ID `33841` (`KNX_SWITCH`) und Objekt-ID `35301` (`HUE_LIGHT`)

Damit ist nachgewiesen, dass `LoadHW20Definitions()` die benötigten Definitionen und den GroupManager im HueBridge-Modulkontext bereitstellt und `GetGroupData()` die bestehenden Gruppendaten korrekt ausliest. Der Test war rein lesend; Gruppendaten wurden nicht verändert.

### Aufräumarbeiten und nächster Schritt

- Der ausschließlich für diesen Integrationstest ergänzte Zweig `test_group_id` in `HW20_HueBridge/module.php` wurde nach erfolgreichem Test wieder entfernt.
- Die reguläre API-Verarbeitung bleibt bestehen.
- Als nächstes wird der erste Teach-Schritt umgesetzt: Gruppen-IDs validieren, Gruppendaten über den GroupManager lesen und eine strukturierte Teilnehmerliste zurückgeben. In diesem Schritt erfolgen noch keine Hue-Abfragen und keine Szenenänderungen.


## 10. Arbeitssitzung – 10.12.2026: Erster TeachManager-Baustein angelegt

Die Datei `HW20_HueBridge/HW20_TeachManager.php` wurde neu angelegt. Sie lädt den gemeinsamen `HW20_GroupManager` und stellt zunächst `TeachGroups(array $GroupIDs): array` bereit.

Der aktuelle Funktionsumfang:

- Leere Eingabeliste wird als Fehler zurückgegeben.
- Gruppen-IDs müssen positive Integer sein; doppelte Gruppen-IDs werden abgewiesen.
- Die Gruppendaten werden lesend über `HW20_GroupManager::GetGroupData()` eingelesen.
- Die Rückgabe enthält die ausgewählten Gruppen und eine nach Symcon-Objekt-ID eindeutige Teilnehmerliste.
- Ist ein Teilnehmer in mehreren ausgewählten Gruppen enthalten, werden seine `group_ids` gesammelt. Widersprüchliche Mitgliedertypen führen zu einem Fehler.
- Bei einem Fehler werden keine Teilergebnisse als erfolgreich zurückgegeben.

**Historischer Stand zum Zeitpunkt dieses Eintrags:** Die Klasse war angelegt, aber noch nicht im Modul eingebunden und noch nicht auf der Symbox getestet. Es erfolgten keine Hue-Abfragen und keine Szenenänderungen. Die spätere Einbindung im Modul-Header ist in Abschnitt 11 dokumentiert.

**Damals vorgesehener nächster Schritt:** Syntaxcheck und anschließende Einbindung mit lesendem Test im HueBridge-Kontext.


## 11. Arbeitssitzung – 10.12.2026: Klassen-Includes im Modul-Header

Im Commit `e7ba9051f4f5969edfb7686330b67db0a275870d`
(`Move shared class includes to module header`) wurden die Klassen-Includes
in `HW20_HueBridge/module.php` an den Modul-Header verlagert.

Der aktuelle Header bindet `HW20_HueDeviceManager.php`,
`HW20_HueEventProcessor.php`, `HW20_HueApi.php`,
`HW20_TeachManager.php` sowie `../libs/HW20_GroupManager.php` ein.
Die beiden letztgenannten Includes stehen damit nicht mehr innerhalb von
`LoadSecrets()`; die Klassenverfügbarkeit ist nicht an den Aufruf dieser
Methode gekoppelt.

Die Änderung betrifft das Laden der PHP-Klassen. Der SSE-Ereignisweg wurde
dadurch nicht geändert. Die Include-Zeilen sind im GitHub-Quellcode bestätigt;
ein erneuter Symbox-Laufzeittest und ein Lauf von `TeachGroups()` sind
noch nicht dokumentiert.

**Nächster Schritt:** Lokalen Syntaxcheck durchführen und danach
`TeachGroups()` im laufenden `HW20_HueBridge`-Modul rein lesend testen.


## 12. Arbeitssitzung – 10.12.2026: Teach-Teilnehmer, Gruppenarten und Hue-Referenzdaten geklärt

### 12.1 TeachGroups erfolgreich auf der Symbox getestet

Der lesende Aufruf über den temporären `teach_groups`-Zweig in
`HW20_HueBridge/module.php` wurde auf der Symbox erfolgreich ausgeführt.

Test mit:
```json
{
  "teach_groups": [58879]
}
```

Ergebnis:
- `ok: true`
- HW20-Gruppe 58879, Name `HW20_Testgruppe2`
- Teilnehmer 33841 vom Typ `KNX_SWITCH`
- Teilnehmer 35301 vom Typ `HUE_LIGHT`

Damit ist die aktuelle `TeachGroups()`-Funktion im Modulkontext nachgewiesen.
Sie liest ausschließlich HW20-Gruppendaten und löst die Mitglieder auf.
Sie führt noch keine Hue-Abfragen aus und verändert keine Szenendaten.

### 12.2 Verbindliche Unterscheidung der beiden Gruppenarten

**HW20-Funktionsgruppe**
- Wird vom Benutzer händisch oder über die Visu zusammengestellt.
- Der `HW20_GroupManager` verwaltet ausschließlich Gruppenname sowie
  Teilnehmer mit Symcon-Objekt-ID und HW20-Mitgliedertyp.
- Gültige Typen sind aktuell `HUE_LIGHT`, `HUE_SENSOR` und `KNX_SWITCH`.
- Eine HW20-Funktionsgruppe kann Teilnehmer unterschiedlicher Hersteller/
  Systeme enthalten.
- Sie enthält keine Hue-Bridge-Adressen, keine Hue-Zustände und keine
  Referenzlampen.
- `libs/HW20_GroupManager.php` ist herstellerneutral und bleibt unverändert.
  Hue-spezifische Aufgaben dürfen nicht in diese Klasse verschoben werden.

**Hue-Gruppe bzw. Hue-Zone**
- Ist eine echte Ressource der Hue Bridge und wird als eigenes Hue-Objekt
  in Symcon repräsentiert.
- Ihre Hue-spezifischen Stammdaten und Zustände liegen in der eigenen
  `HueData`-Variable dieses Hue-Objekts.
- Dazu gehören insbesondere Bridge-Key, Resource-Typ, Resource-ID und
  `grouped_light_id`.
- Die Referenzlampe einer Zone gehört ausschließlich in die `HueData`
  dieses Hue-Zonenobjekts – niemals in die allgemeine HW20-Funktionsgruppe.

### 12.3 Referenzlampe einer Hue-Zone – bestehende Legacy-Logik

In `docs/legacy/HW20_HueDeviceManager.php` existiert bereits die Funktion
`HW20_HueGetGroupReferenceLight()`. Sie ermittelt aus dem Hue-Inventar
(`BridgeContent`) die erste geeignete Lampe aus den Kindern der Zone:
- direktes `light`-Kind, oder
- `device`-Kind und dessen erster `light`-Service.

Die Funktion liefert `light_rid` und den Namen der Referenzlampe.
Die Legacy-Gruppenanlage speichert diese Information in der `HueData`
des Hue-Zonenobjekts unter `reference`, einschließlich optionaler
Symcon-Objekt-ID.

Die vereinbarte Regel lautet weiterhin: Wenn keine Referenz ausdrücklich
vorgegeben ist, wird die erste geeignete Lampe aus der Zone verwendet.
Diese bestehende Logik soll übernommen/wiederverwendet und nicht neu
erfunden werden.

### 12.4 Datenbasis für die Teachfunktion

- Für die aktuelle Aufbereitung der HW20-Gruppenteilnehmer im Teach ist
  zunächst ausschließlich die vorhandene `HueData` der zugeordneten
  Hue-Objekte maßgeblich.
- Die `HueData` enthält die für die Zuordnung benötigten Hue-Stammdaten,
  beispielsweise Bridge-Key, Resource-Typ, Resource-ID und bei Hue-Zonen
  die Referenzlampe.
- `BridgeContent` ist für diesen ersten Teach-Schritt nicht relevant und
  soll dafür nicht neu eingelesen oder aktualisiert werden.
- Erst wenn sich bei der späteren Prüfung herausstellt, dass benötigte
  Zuordnungsdaten in der `HueData` fehlen, wird gesondert entschieden,
  ob und wie `BridgeContent` ergänzend herangezogen wird.
- Aktuelle Zustände werden in einem späteren Teach-Schritt frisch von der
  Hue Bridge gelesen. Das ist von der jetzt anstehenden Teilnehmer- und
  Adressauflösung zu trennen.

### 12.5 Aktueller Code-Stand zur Referenz-HueData

Commit `bd2dc1188743bff8c49f4c7b1223485a8d408b43`
(`Preserve zone reference data in HueData`) ergänzt
`HW20_HueDeviceManager::CreateGroupData()`:
- Eine bereits in den Gruppendaten vorhandene `reference` wird validiert
  und in der standardisierten HueData erhalten.
- Dadurch kann ein SSE-Zustandsupdate die Referenz-Stammdaten erhalten.
- Die Änderung ermittelt selbst keine Referenzlampe und erzeugt keine
  Hue-Gruppe/-Zone.
- Die Änderung betrifft nicht `HW20_GroupManager`; diese Datei wurde
  nicht verändert.
- Die Änderung ist im GitHub-Quellcode vorhanden, aber noch nicht als
  lokal syntaxgeprüft oder auf der Symbox getestet dokumentiert.

### 12.6 Teach-Architektur und nächster konkreter Schritt

- `TeachGroups()` bleibt der erste Baustein: HW20-Gruppen lesen und
  eindeutige Teilnehmer nach Objekt-ID und Typ aufbereiten.
- Der nächste Arbeitsschritt ist die weitere Aufbereitung dieser
  HW20-Teilnehmer für Teach: Für jeden Typ muss anhand der bestehenden
  Objektstruktur ermittelt werden, welche vorhandenen Hue-/Symcon-
  Stammdaten und Adressen zugeordnet werden können.
- Dabei ist die HW20-Teilnehmerliste mit den tatsächlichen Hue-Objekten
  und deren `HueData` zu verbinden. Die HW20-Gruppe selbst wird dabei
  nicht mit einer Hue-Zone gleichgesetzt.
- Anschließend werden die für Teach benötigten Zustände frisch über die
  vorhandene Hue-API von der Bridge gelesen.
- Vorhandene Legacy-Funktionen und Claude-erstellte Logik sollen geprüft,
  wiederverwendet und bei Bedarf verbessert werden; keine parallele
  Neuentwicklung ohne Vergleich.
- Keine Änderung am Szenen-JSON, bevor die Zustandsauflösung funktioniert,
  validiert ist und das vereinbarte Backup erfolgreich erstellt wurde.

**Wiedereinstieg im nächsten Chat:** Zuerst diesen Abschnitt und den aktuellen
GitHub-Quellcode lesen. Dann mit der Aufbereitung der bereits erfolgreich
aufgelösten HW20-Gruppenteilnehmer im `HW20_TeachManager` fortfahren.
Nicht am `HW20_GroupManager` arbeiten und die Unterscheidung zwischen
HW20-Funktionsgruppe und Hue-Gruppe/-Zone strikt beibehalten.


## 13. Arbeitssitzung – 10.12.2026: Erste Teilnehmer-Stammdatenaufbereitung im TeachManager

### Umsetzung im aktuellen Quellcode

Commit `eee811e6bcbbd004c6fd8e13f4ace946c0174217` ergänzt
`HW20_TeachManager::PrepareTeachParticipants(array $GroupIDs)`.

Die Methode:
- verwendet zuerst `TeachGroups()` und damit weiterhin den herstellerneutralen
  `HW20_GroupManager`;
- liest für `HUE_LIGHT` die vorhandene `HueData` direkt am referenzierten
  Symcon-Kategorieobjekt;
- bildet Einzellichter mit `bridge_key`, `resource_type=light`,
  `uniqueid` und `uniqueRefId` auf das bisherige Szenen-Teilnehmerschema ab;
- erkennt Hue-Räume und Hue-Zonen anhand von `resource_type`,
  `resource_id` und `grouped_light_id` in deren eigener HueData;
- verwendet für Zonen die in der HueData gespeicherte Referenzlampe;
- bildet Räume für die bisherige Szenenlogik als `grouped_light` ab;
- führt `HUE_SENSOR` und `KNX_SWITCH` vorerst typisiert in
  `deferred_participants`, ohne sie fälschlich als Hue-Lampen zu behandeln;
- liefert Fehler pro Teilnehmer zurück, statt die übrigen Teilnehmer
  bei einem einzelnen fehlerhaften Objekt zu verlieren.

Commit `51eccad2a53a9b31f0a629ac73b200ba83544ff5` ergänzt in
`HW20_HueBridge/module.php` den rein lesenden Testaufruf
`prepare_teach_participants`.

### Grenzen und offene Prüfungen

- Die neue Methode liest ausschließlich bestehende Symcon-Stammdaten.
  Sie ruft weder die Hue Bridge auf noch verändert sie Szenen-JSON oder
  andere Objekte.
- Der Code ist in GitHub gespeichert, aber noch nicht lokal mit
  `php -l` geprüft und noch nicht auf der Symbox getestet.
- Für Zonen wird die Referenz aus `HueData.reference.light_rid` gelesen.
  Fehlt sie, wird eine Warnung ausgegeben; es erfolgt absichtlich kein
  Rückgriff auf BridgeContent in diesem Teach-Schritt.
- Bei Räumen wird derzeit `grouped_light_id` als Szenen-`uniqueid`
  verwendet. Ob die vorhandene Legacy-Szenenlogik für Räume ohne
  separate Referenzlampe alle benötigten Farb-/Helligkeitsdaten liefert,
  muss vor dem nächsten Implementierungsschritt anhand der Legacy-API-
  Funktionen geprüft werden.
- Die konkrete Szenenrolle von `HUE_SENSOR` und `KNX_SWITCH` ist noch
  nicht in diese Methode integriert.
- Die Zuordnung setzt voraus, dass ein `HUE_LIGHT`-Teilnehmer auf ein
  Hue-Kategorieobjekt zeigt, dessen `HueData` direkt darunter als
  String-Variable mit Ident `HueData` liegt.

### Nächster konkreter Schritt

1. Lokalen Syntaxcheck von `HW20_TeachManager.php` und
   `module.php` durchführen.
2. Modul auf der Symbox aktualisieren und
   `prepare_teach_participants` mit der bekannten Testgruppe 58879
   rein lesend aufrufen.
3. Rückgabe mit der tatsächlichen HueData des Teilnehmers 35301 abgleichen.
4. Danach die Raum-/Zonenabbildung und die Legacy-Lesewege für die
   Zustandsabfrage präzisieren.

**Wichtig:** Bis zum erfolgreichen Laufzeittest gilt die neue
Teilnehmeraufbereitung als implementiert, aber nicht als getestet.


## 14. Arbeitssitzung – 10.12.2026: Live-Zustandsabfrage im TeachManager

### 14.1 Implementierung

Die Klasse `HW20_TeachManager` wurde um die Live-Zustandsabfrage erweitert.

- Der TeachManager erhält die vorhandene `HW20_HueApi`-Instanz des HueBridge-Moduls. Es wird keine eigene Bridge-Verbindung aufgebaut.
- `ReadTeachStates(array $GroupIDs)` bereitet zunächst die Teilnehmer über `PrepareTeachParticipants()` vor und liest anschließend die Hue-Zustände direkt über GET-Aufrufe von der Bridge.
- Einzelne Hue-Leuchten werden über ihre `light`-Ressource gelesen.
- Hue-Zonen werden nach der festgelegten Zuständigkeitsregel ausgewertet:
  - Ein/Aus ausschließlich aus der `grouped_light`-Ressource der Zone.
  - Helligkeit ausschließlich aus der `grouped_light`-Ressource der Zone.
  - XY-Farbe ausschließlich aus der Referenzleuchte.
  - Farbtemperatur (Mirek) ausschließlich aus der Referenzleuchte.
- Räume werden vorerst über ihre `grouped_light`-Ressource gelesen; derzeit werden daraus Ein/Aus und Helligkeit übernommen.
- `HUE_SENSOR` und `KNX_SWITCH` bleiben in `deferred_participants`, bis ihre Szenenrollen umgesetzt sind.
- Die Zustandsabfrage schreibt keine Szenendaten.

### 14.2 Technische Korrekturen während des Tests

- Die HueApi-Instanz kann im `RequestAction()`-Aufruf fehlen, wenn `ApplyChanges()` im aktuellen Laufzeitkontext noch nicht initialisiert hat. `EnsureHueApi()` lädt deshalb bei Bedarf die Definitionen und initialisiert die API.
- `EnsureHueApi()` wird für `prepare_teach_participants`, `read_teach_states` und `resources` verwendet.
- In `ReadTeachStates()` wurde die Extraktion für einzelne Leuchten korrigiert: `ReadResource()` gibt die gelesene Ressource unter `resource` zurück; genau dieses Array wird an `ExtractLightState()` übergeben.

### 14.3 Symbox-Tests – erfolgreich

**Testgruppe:** `58879` – `HW20_Testgruppe2`

**Teilnehmer:**
- `33841` – `KNX_SWITCH` (zurückgestellt)
- `35301` – `HUE_LIGHT`, Name `wzi-film`, Bridge `PENTHAUS`

**Direkter Bridge-Ressourcentest:**

Die Abfrage von `light/6d9f1b73-d2d3-4a18-a66a-3e1a66d3ac37` lieferte HTTP 200 und unter anderem:
- `on.on = false`
- `dimming.brightness = 31.62`
- `color.xy = {x: 0.4608, y: 0.4139}`
- `color_temperature.mirek = null` (Bridge meldet aktuell keinen Mirek-Wert)

**Teach-Live-Test nach Korrektur der Zustands-Extraktion:**

`read_teach_states: [58879]` lieferte:
- `ok: true`
- Teilnehmer `35301` mit `state.on = false`
- `state.brightness = 31.62`
- `state.color.xy.x = 0.4608`
- `state.color.xy.y = 0.4139`
- kein `color_temperature`-Feld, da Mirek in der Bridge-Antwort `null` war
- `state_errors = []`
- KNX-Teilnehmer `33841` weiterhin unter `deferred_participants`

Die Rückgabe hatte `partial: true`, weil der KNX-Teilnehmer bewusst noch nicht umgesetzt ist. Das ist für diese Testgruppe erwartetes Verhalten und kein Fehler der Hue-Abfrage.

### 14.4 Noch nicht getestet / offen

- Eine Hue-Zone wurde mit `ReadTeachStates()` noch nicht auf der Symbox getestet.
- Damit ist die neue Zuständigkeitsregel für Zonen zwar im Code umgesetzt, aber noch nicht durch einen Live-Test mit einer tatsächlichen Zone bestätigt.
- Die Farbtemperatur mit einem numerischen Mirek-Wert wurde im Testlicht nicht beobachtet; die Bridge lieferte `null`.
- Räume benötigen noch eine Festlegung und Umsetzung ihrer Farbquelle.
- `HUE_SENSOR` und `KNX_SWITCH` sind noch nicht in die Szenenstruktur überführt.
- Es wurden keine Szenendaten geschrieben oder verändert.
- Ein lokaler PHP-Syntaxcheck ist in dieser Sitzung nicht erfolgt und darf nicht als durchgeführt gelten.

### 14.5 Nächster Arbeitsschritt

1. Eine HW20-Funktionsgruppe mit einer Hue-Zone als Teilnehmer auswählen oder vorbereiten.
2. `read_teach_states` für diese Gruppe aufrufen.
3. Prüfen, dass Ein/Aus und Helligkeit aus `grouped_light` kommen und XY/Mirek ausschließlich aus der Referenzleuchte.
4. Danach die Raum-Zustandslogik und die Szenen-Zielstruktur anhand der bestehenden Legacy-Implementierung abgleichen.
5. Erst nach erfolgreicher Zustandsauflösung und dem vereinbarten Backup die Szenen-JSON-Übernahme beginnen.

**Wiedereinstieg:** Mit dem Symbox-Live-Test einer Hue-Zone fortfahren. Die festgelegte Datenquellenregel für Zonen nicht ändern. Keine Szenen schreiben, bevor der Zonentest und die weitere Szenenstrukturprüfung abgeschlossen sind.

## 15. Arbeitssitzung – 11.12.2026: Teach-Szenen-Slots und gemeinsame Definitionen

### 15.1 Gemeinsame Definitionsdatei erweitert

- Die bestehende gemeinsame Datei `libs/HW20_Definitions.php` wurde weiterverwendet; es wurde keine separate Definitionsdatei für den TeachController angelegt.
- Ergänzt wurde:
  - `HW20_MAX_SCENE_SLOTS = 20`
- Die Definition ist mit `defined()` abgesichert, damit sie nicht mehrfach definiert wird.
- Die Datei wird bereits durch `libs/HW20_GroupManager.php` mit `require_once` eingebunden. Sowohl `HW20_Core` als auch `HW20_HueBridge` binden den GroupManager aus `libs/` ein. Die gemeinsame Definitionsdatei steht dadurch in beiden Modulkontexten zur Verfügung; ein zusätzlicher paralleler Include ist aktuell nicht erforderlich.
- GitHub-Commit: `59127008dd7babc98407807d95066ce468d83ad7`.
- Die Änderung ist im GitHub-Quellcode bestätigt. Ein lokaler PHP-Syntaxcheck und ein Symbox-Laufzeittest dieser Ergänzung sind noch nicht dokumentiert.

### 15.2 Beschlossene Regeln für Szenen-Slots

Pro Szenendatei sind zunächst maximal 20 Slots zulässig.

| Eingabe | Beschlossenes Verhalten |
|---|---|
| Slot existiert, Name angegeben | Vorhandenen Slot aktualisieren; bei abweichendem Namen umbenennen |
| Slot existiert, kein Name | Vorhandenen Slot aktualisieren und Namen beibehalten |
| Slot existiert nicht, Name angegeben | Neuen Slot anlegen und den angegebenen Namen verwenden |
| Slot existiert nicht, kein Name | Neuen Slot mit dem Namen `Slot_XX` anlegen |
| Nur Name angegeben | Vorhandene Szene mit exakt diesem Namen aktualisieren; wenn nicht vorhanden, keine neue Szene erzeugen |
| Weder Slot noch Name | Teach abbrechen |
| Slot-Limit erreicht | Keinen weiteren neuen Slot anlegen; bestehende Slots bleiben aktualisierbar |

- Wenn Slot und Name gemeinsam angegeben werden, ist der Slot maßgeblich.
- Die automatische Benennung eines neuen Slots verwendet die Slotnummer im Format `Slot_XX`.
- Neue Slots dürfen nur bis zum festgelegten Limit `HW20_MAX_SCENE_SLOTS` angelegt werden.

### 15.3 Noch nicht umgesetzt

- Die eigentliche Szenen-Teach-Methode im `HW20_TeachManager` ist noch nicht implementiert.
- Die Slot-Auswahl, Namensbehandlung, Neuanlage und Limitprüfung müssen dort auf Basis einer Arbeitskopie der Szenendaten umgesetzt werden.
- Es ist noch zu prüfen, wie die Szenendatei im aktiven Laufzeitkonzept geladen und gespeichert wird. Keine Speicherstelle oder Schreibstrategie voraussetzen, bevor sie im aktuellen Quellcode bestätigt ist.
- Vor Änderungen am Original bleibt die vereinbarte Backup-Anforderung bestehen: Sicherung muss erfolgreich sein, bevor das Original geändert wird.

### 15.4 Nächster konkreter Schritt

1. Lokalen Syntaxcheck von `libs/HW20_Definitions.php` durchführen und die Änderung auf der Symbox verfügbar machen.
2. Die vollständige Legacy-Teach-Implementierung und das aktuelle Szenen-Daten-/Controller-Konzept nochmals am Quellcode abgleichen.
3. Darauf aufbauend die Auswahl- und Slot-Verwaltung im `HW20_TeachManager` als ersten klar abgegrenzten Baustein implementieren – zunächst ohne ungeprüfte Persistenz.
4. Danach die Szenenfelder mit den bereits getesteten Live-Zuständen zusammenführen; den offenen Live-Test mit einer tatsächlichen Hue-Zone und die Raum-Farbquelle weiterhin berücksichtigen.
5. Testergebnisse und den nächsten Einstiegspunkt hier fortschreiben.

**Wiedereinstieg im nächsten Chat:** Bei Abschnitt 15 beginnen. Die gemeinsame Definitionsdatei enthält bereits `HW20_MAX_SCENE_SLOTS = 20`. Als nächstes Legacy-Teach und aktives Szenen-Daten-/Controller-Konzept vollständig prüfen; danach Slot-Auswahl und Neuanlage in `HW20_TeachManager` implementieren. Keine separate Teach-Definitionsdatei anlegen und keine Szenenpersistenz erfinden.

## 16. Arbeitssitzung – 11.12.2026: Erste Szenen-Slot-Vorbereitung im TeachManager

### 16.1 Legacy-Abgleich

- `HW20_TeachSceneParticipantsV2()` enthält die ältere Zustandsübernahme, schreibt aber bei der Szenenauswahl direkt in die übergebene Szenenstruktur und hat noch die alte Zonen-Helligkeitsquelle (Referenzleuchte).
- `HW20_TeachSceneParticipantsClaude()` verwendet eine Arbeitskopie und eine differenziertere Fehlerbehandlung. Die dortige Auswahlregel entspricht jedoch nicht den inzwischen beschlossenen Slot-Regeln.
- `HW20_TeachSceneParticipantsV3()` im Legacy-Controller ist ein schlanker Ansatz für die Szenenauswahl und Arbeitskopie, enthält aber noch keine Neuanlage von Slots.
- Die neue Implementierung folgt deshalb den aktuellen Beschlüssen und übernimmt nicht unverändert eine der Legacy-Auswahlregeln.

### 16.2 Umsetzung

Commit `b34e917f8b20dd9dd7445d44a1a72ebf93648706`
(`Add Teach scene slot preparation`) ergänzt
`HW20_TeachManager::PrepareTeachScene()`.

Die Methode:
- verarbeitet übergebene Szenendaten als lokale Arbeitskopie;
- prüft, ob Name oder Slot angegeben wurde;
- validiert Slotnummern gegen den Bereich 1 bis `HW20_MAX_SCENE_SLOTS`;
- erkennt doppelte bzw. ungültige Slotnummern in den vorhandenen Daten;
- behandelt den Slot als maßgeblich, wenn Slot und Name gemeinsam angegeben sind;
- aktualisiert bei vorhandenem Slot den Namen nur dann, wenn ein Name übergeben wurde;
- legt einen fehlenden Slot innerhalb des Limits mit dem angegebenen Namen oder automatisch als `Slot_XX` an;
- sucht bei alleiniger Namensangabe ausschließlich eine exakt passende vorhandene Szene;
- prüft die Teilnehmerliste der ausgewählten Szene.

Die Methode führt keine Hue-Abfragen, keine Symcon-Zustandsänderungen und keinerlei Dateizugriffe oder Persistenz aus.

### 16.3 Noch offen / nicht getestet

- Die neue Methode ist im GitHub-Quellcode vorhanden; ein lokaler PHP-Syntaxcheck wurde in dieser Sitzung nicht durchgeführt.
- Die Methode ist noch nicht über einen APIRequest-Zweig erreichbar und wurde daher weder isoliert noch auf der Symbox ausgeführt.
- Das vollständige Szenen-Datenmodell für eine neu angelegte Szene ist anhand eines aktiven Beispieldatensatzes noch nicht abschließend bestätigt. Die aktuelle Minimalstruktur verwendet `slot`, `scene_name`, `participants` und `otherObjects`; vor dem produktiven Teach muss diese Struktur mit einer realen Szenendatei abgeglichen werden.
- Ein aktiver Szenencontroller bzw. eine aktive Speicher-/Laderoutine ist im aktuellen Repository-Baum nicht vorhanden. Die Legacy-Dateien liegen ausschließlich unter `docs/legacy`. Deshalb wurde bewusst keine Speicherstelle angenommen und keine Persistenz ergänzt.
- Der Live-Test einer Hue-Zone bleibt offen. Es wurden weiterhin keine Szenendaten gespeichert oder verändert.

### 16.4 Nächster Schritt

1. Einen realen, aktuellen Szenendatensatz und dessen tatsächliche Herkunft/Laderoutine identifizieren.
2. Das vollständige Schema einer bestehenden Szene prüfen, bevor die Minimalstruktur für neue Slots als endgültig gilt.
3. Danach einen rein lesenden bzw. rückgabebasierten Testzugang für `PrepareTeachScene()` ergänzen und die beschlossenen Fälle auf der Symbox testen.
4. Erst anschließend die Live-Zustände in die Arbeitskopie übernehmen. Persistenz und Backup bleiben ein separater, späterer Schritt.

**Wiedereinstieg:** `PrepareTeachScene()` ist als erster Slot-Baustein im TeachManager angelegt, aber noch nicht getestet. Als Nächstes das aktive Szenen-Datenmodell bzw. eine reale Szenendatei identifizieren; keine Persistenz ergänzen, solange die tatsächliche Speicherstelle und Backup-Strategie nicht geklärt sind.


## 17. Arbeitssitzung – 11.12.2026: HW20-Gruppen als Teilnehmerquelle und Slot-Information

### 17.1 Verbindliche Teilnehmerquelle

- Die bei einem Teach-Aufruf übergebenen HW20-Gruppen bestimmen vollständig,
  welche Objekte Teilnehmer des ausgewählten SzenenSlots sind.
- Die bisherige Teilnehmerliste im SzenenSlot darf nicht als Filter dienen.
  Ein Hue-Objekt aus den ausgewählten Gruppen wird auch dann aufgenommen,
  wenn es vorher noch nicht in der Szene stand.
- Die Teilnehmerliste wird aus den aufgelösten Hue-Teilnehmern der
  ausgewählten Gruppen neu aufgebaut. Hue-Teilnehmer, die nicht mehr in
  den ausgewählten Gruppen enthalten sind, werden aus dieser Liste entfernt.
- Bereits vorhandene Datensatzfelder eines Teilnehmers werden für dieselbe
  Symcon-Objekt-ID zunächst übernommen; die aktuellen technischen Hue-Daten
  und gelesenen Zustände werden anschließend aktualisiert.
- Der aktuelle Arbeitsumfang bleibt ausschließlich bei Hue-Objekten.
  Andere Mitgliedertypen werden weiterhin nicht in die Szenen-Teilnehmerliste
  übernommen.

### 17.2 Gruppeninformation im SzenenSlot

Jeder Teach-Vorgang legt zusätzlich im ausgewählten SzenenSlot das Feld
`hw20_groups` ab. Es enthält die tatsächlich verwendeten HW20-Gruppen mit
deren Objekt-ID und Namen, beispielsweise:

```json
"hw20_groups": [
    {
        "group_id": 58879,
        "group_name": "HW20_Testgruppe2"
    }
]
```

Damit bleibt am Slot nachvollziehbar, welche HW20-Gruppen die
Teilnehmerzusammenstellung bestimmt haben. Die Gruppeninformation ist
getrennt von der eigentlichen Hue-Teilnehmerliste.

### 17.3 Umsetzung und Prüfstatus

- Commit `08a9a8e8321ce8bf14a285fc864a29ca5d59819a`
  (`Build scene participants from selected HW20 groups`) ändert
  `HW20_TeachManager::TeachHueScene()`.
- Die bisherige Prüfung, ob ein Hue-Objekt bereits in der alten
  Szenen-Teilnehmerliste existiert, wurde entfernt.
- `hw20_groups` wird aus den von `ReadTeachStates()` gelieferten
  Gruppeninformationen gebildet.
- Die Hue-Teilnehmerliste wird aus den aktuellen Hue-Teilnehmern der
  ausgewählten Gruppen aufgebaut.
- Die Änderung ist im GitHub-Quellcode nach dem Commit erneut abgerufen
  und bestätigt.
- Ein lokaler PHP-Syntaxcheck und ein Symbox-Laufzeittest sind noch nicht
  durchgeführt bzw. dokumentiert.
- Die Änderung erzeugt weiterhin nur das JSON-Testergebnis; es erfolgt
  keine Dateipersistenz und keine Änderung am Original-Szenenbestand.

**Nächster Schritt:** Die neue Gruppeninformation und die vollständig aus
den gewählten HW20-Gruppen aufgebaute Hue-Teilnehmerliste über den
bestehenden JSON-In/Out-Testweg prüfen. Dabei insbesondere einen Slot
testen, dessen bisherige Teilnehmerliste von den ausgewählten Gruppen
abweicht.


## 18. Arbeitssitzung – 11.12.2026: API-Testzugang für TeachHueScene

### Umsetzung

Commit `25883933d22f0de48d1457dbfd98b9ec4e9fa392`
(`Expose read-only Hue scene teach test API`) ergänzt in
`HW20_HueBridge/module.php` den APIRequest-Befehl
`teach_hue_scene`.

Der Aufruf erwartet unter `teach_hue_scene` ein Objekt mit:
- `scene_data`: vollständig dekodierte bestehende Szenendaten,
- `group_ids`: Array der ausgewählten HW20-Gruppen-IDs,
- `scene_name`: Szenenname oder `null`,
- `slot`: Slotnummer oder `null`.

Der Aufruf initialisiert die vorhandene HueApi-Instanz und ruft
`HW20_TeachManager::TeachHueScene()` auf. Das Ergebnis wird wie bei den
anderen APIRequest-Befehlen in `APIResponse` zurückgegeben.

### Sicherheitsgrenze

- Es wird nur eine Arbeitskopie der übergebenen Szenendaten verarbeitet.
- Das Ergebnis enthält das erzeugte JSON, schreibt aber keine Szenendatei.
- Die Eingabe wird nicht überschrieben.
- Die Änderung ist im GitHub-Quellcode nach dem Commit erneut abgerufen
  und bestätigt.
- Ein PHP-Syntaxcheck der geänderten `module.php` sowie ein Symbox-Test
  dieses neuen APIRequest-Befehls stehen noch aus.

**Nächster Schritt:** `module.php` auf die Symbox übernehmen, danach
`APIRequest` mit einem vollständigen JSON-Testauftrag aufrufen und
`APIResponse` prüfen. Erst nach Sichtung der Rückgabe weitere Änderungen
vornehmen.

## 19. Reservierter Szenen-Slot 0

- Slot 0 ist als reservierter Sonder-Slot in bestehenden Szenendaten zulässig.
- Reguläre Teach-Aufrufe akzeptieren weiterhin ausschließlich Slot 1 bis `HW20_MAX_SCENE_SLOTS`.
- Slot 0 bleibt bei normalen Teach-Aufrufen unangetastet, solange er nicht ausdrücklich als Ziel ausgewählt wird.
- Slot 0 zählt nicht zum Limit der 20 regulären Slots.
- Die Validierung prüft weiterhin doppelte Slotnummern, auch für Slot 0.
- Umsetzung in `HW20_TeachManager.php`, Commit `5549fe6626ce5ab613d329da41887f6d51ba3a63`.
- Noch nicht auf Symbox getestet.



## 20. Arbeitssitzung – 11.12.2026: Erfolgreicher Teach-Test mit Hue-Zone

### 20.1 Testaufbau

Der APIRequest-Aufruf `teach_hue_scene` wurde mit der HW20-Gruppe

- ID: `58879`
- Name: `HW20_Testgruppe2`

und der darin enthaltenen Hue-Zone getestet:

- Symcon-ID: `20904`
- Name: `Z-WziDeckeQLights`
- Bridge: `PENTHAUS`
- Resource-Typ: `zone`
- Resource-ID: `d48835aa-435e-495e-af5c-aa482549c895`
- `uniqueRefId`: `3fab7114-5cf4-4748-9ae9-7bfe6d15a35e`

### 20.2 Erfolgreiche Rückgabe

Die Teach-Rückgabe enthielt Slot 1 mit dem Namen `WohnzimmerEin` und genau diesen Zonen-Teilnehmer:

- `status = 1`
- `brightness = 25`
- `color_mode = xy`
- `xy = { x: 0.4278, y: 0.4011 }`
- `color = 10191957`
- `colortemp = 0`

Der Teilnehmername und die Symcon-ID wurden korrekt ausgegeben. Zusätzlich wurde die verwendete HW20-Gruppe als `hw20_groups` im Slot abgelegt. Der Rückgabe-Zeitstempel lautet `2026-12-11 10:47:16`.

**Testergebnis:** Die Übernahme einer Hue-Zone in die Teach-Szenen-JSON über den bestehenden APIRequest-Testweg ist erfolgreich bestätigt.

### 20.3 JSON-Datei in VS Code

Die JSON-Ausgabe wurde nach erneutem Laden der Originalausgabe und erneutem Einfügen in `lastOutputScene.json` korrekt angezeigt. VS Code meldete anschließend keine Probleme. Die zwischenzeitlichen Meldungen `Expected comma` betrafen den fehlerhaften Dateiinhalt bzw. Einfügevorgang; die hier getestete JSON-Rückgabe ist gültig. Eingeklappte Bereiche wie `{ ... 31 lines ... }` sind lediglich die Editor-Code-Faltung.

### 20.4 Sicherheits- und Testgrenzen

- Der Test bestätigt die zurückgegebene Szenen-JSON, nicht die dauerhafte Speicherung in einer produktiven Szenendatei.
- Der APIRequest-Test verarbeitet weiterhin eine Arbeitskopie; es wurde keine Original-Szenendatei geschrieben.
- Die Neuanlage aus einer leeren JSON-Liste `[]` ist noch nicht praktisch getestet.
- Die vollständige Feldinitialisierung einer neu angelegten Szene muss vor produktiver Nutzung noch mit dem tatsächlichen Szenenschema abgeglichen werden.
- Speicher- und Backup-Routine bleiben offen.
- Räume, Sensoren und KNX-Teilnehmer sind durch diesen Test nicht abgedeckt.

### 20.5 Nächster konkreter Schritt

1. Die Neuanlage aus `scene_data: []` separat testen, mit regulärem Slot und Szenennamen.
2. Dabei die vollständige Struktur des erzeugten Szeneneintrags prüfen; insbesondere klären, welche optionalen bzw. legacy-seitigen Felder beim Neuanlegen initialisiert werden müssen.
3. Danach den Teach-Ablauf für einen Hue-Raum testen und die Farbquelle festlegen.
4. Erst anschließend die produktive Lade-, Backup- und Speicherstrategie planen und implementieren.

**Wiedereinstieg:** Der Hue-Zonen-Teach ist im JSON-Rückgabetest erfolgreich. Als nächstes die Neuanlage aus `[]` prüfen. Weiterhin keine produktive Szenenpersistenz ergänzen, bevor Schema, Backup und Speicherziel geklärt sind.


## 21. Arbeitssitzung – 11.12.2026: Teach-Ergebnis mit OtherObjects und Vorbereitung Szenen-Playback

### 21.1 Teach-Teststand

Der bestehende rückgabebasierte APIRequest-Test für `teach_hue_scene` wurde
mit einer Hue-Zone und einem zusätzlichen OtherObject betrachtet.

Der zuletzt vom Nutzer bereitgestellte Szenenausschnitt enthält:

- Slot: `1`
- Szenenname: `WohnzimmerEin`
- Hue-Zone: Symcon-ID `20904`, Name `Z-WziDeckeQLights`
- HW20-Gruppe: ID `58879`, Name `HW20_Testgruppe2`
- OtherObject: Symcon-Variablen-ID `16972`, Name `Wert`, Wert `true`

Die Hue-Zone enthält den zuvor ermittelten Zustand (Ein, Helligkeit 25,
XY-Farbe 0.4278 / 0.4011). Die Rückgabe enthält außerdem `hw20_groups`
mit der ausgewählten HW20-Gruppe.

Wichtig für OtherObjects:
- `otherObjects[].id_Symcon` bezeichnet die direkte Symcon-Variablen-ID.
- Der gespeicherte Wert wird typgerecht übernommen (z. B. Boolean, Integer
  oder Float); er darf nicht pauschal in Boolean umgewandelt werden.
- `KNX_SWITCH` bleibt vorerst Herkunfts-/Quellmetadatum und soll die
  spätere generische Ausführung über die Symcon-Variable nicht einschränken.

### 21.2 Legacy-Szenenskript – für Playback relevante Erkenntnisse

Die Datei
`docs/legacy/scenenScriptsActuell.php` enthält nun den vom Nutzer
bereitgestellten Legacy-Code und wurde als fachliche Referenz betrachtet.
Sie ist keine Implementierungsgrundlage zum direkten Übernehmen.

Für den zunächst vereinbarten Playback-Umfang sind diese Verhaltensweisen
relevant:

1. Transition-Werte werden in einer eigenen ersten Phase gesetzt.
2. Erst danach folgen die eigentlichen Zielwerte der Hue-Teilnehmer.
3. Bei ausgeschalteten Hue-Teilnehmern wird hart ausgeschaltet; Helligkeit
   und Farbe werden für diesen Teilnehmer übersprungen.
4. OtherObjects werden über ihre direkte Symcon-Variablen-ID mit
   `RequestAction()` gesetzt.
5. Das Legacy-Skript schrieb zusätzlich zuletzt gesetzte Werte und
   Szenenmetadaten in ein separates Hue-Objekt-JSON. Diese alte Struktur
   stammt aus dem damals verwendeten Hue-Modul und wird nicht ungeprüft
   in HW20 übernommen.

Musik und `notTeachable` sind ausdrücklich nicht Bestandteil des
derzeitigen Playback-Arbeitsumfangs.

### 21.3 Abgleich mit der aktuellen HW20-SSE- und DeviceManager-Architektur

Der aktuelle Quellcode wurde geprüft:

- `HW20_HueBridge::ReceiveData()` nimmt SSE-Ereignisse entgegen und
  übergibt sie an den `HW20_HueEventProcessor`.
- Für einzelne Lichter ruft die Bridge
  `HW20_HueDeviceManager::ApplyDeviceState()` auf.
- Für Raum-/Zonen-Gruppen ruft sie
  `HW20_HueDeviceManager::ApplyGroupState()` auf.
- Beide DeviceManager-Methoden übernehmen normalisierte Zustände in
  HueData und die vorhandenen nativen Symcon-Variablen. Sie führen selbst
  keinen Hue-HTTP-Aufruf aus.
- `HW20_HueApi::HueRequest()` stellt den allgemeinen HTTP-Transport
  bereit. Eine fertige szenenspezifische Playback-Funktion wurde in den
  geprüften Dateien nicht gefunden.
- `HW20_TeachManager::ReadTeachStates()` liest aktuelle Zustände für
  Teach; es ist keine Playback-Funktion.

Daraus folgt die vorläufige Architekturentscheidung:
- Playback sendet die Szenen-Sollwerte über die vorhandene HueApi.
- Der SSE-Weg bleibt für die Rückmeldung der tatsächlichen Hue-Zustände
  und die Aktualisierung von HueData/native Variablen zuständig.
- Playback soll HueData nicht zusätzlich mit den Szenen-Sollwerten
  überschreiben. Soll- und Ist-Zustand bleiben getrennt.
- Die SSE-Rückmeldung erfolgt ereignisgesteuert; sie ist nicht als
  synchrone Bestätigung eines Playback-Befehls zu behandeln.

### 21.4 Noch nicht umgesetzt

- Kein PlaybackManager angelegt.
- Kein Szenen-Lade- oder Slot-Suchablauf implementiert.
- Keine Transition- oder Zielwertbefehle aus einer Szenen-JSON gesendet.
- Keine Ausführung der OtherObjects aus einer Szene.
- Keine neue HueData-Persistenzroutine für Playback ergänzt.
- Kein Playback-Symbox-Test durchgeführt.

### 21.5 Vereinbarter Wiedereinstieg

Die weitere Arbeit erfolgt schrittweise und zunächst ohne Codeänderung:

1. Szenendaten einlesen und den gewünschten Slot eindeutig finden.
2. Eingelesene Struktur und Teilnehmer validieren.
3. Danach den Playback-Ablauf und die vorhandenen HueApi-Aufrufmöglichkeiten
   festlegen.
4. Erst anschließend die Ausführung der Transition- und Zielwerte ergänzen.
5. OtherObjects separat und typgerecht über die direkte Variablen-ID
   behandeln.

Musik und `notTeachable` bleiben bis auf Weiteres ausgeklammert.


## 22. Arbeitssitzung – 11.12.2026: Szenenpersistenz und Backup-Konzept beschlossen

### 22.1 Verzeichnisse auf der Symbox

Der Nutzer hat die Verzeichnisse bereits auf der Symbox angelegt:

- Szenendateien: `/var/lib/symcon/user/MyScenes/`
- Sicherungskopien: `/var/lib/symcon/user/backups/`

Diese vorhandenen Verzeichnisse sollen verwendet werden. Es sollen keine zusätzlichen Szenen- oder Backup-Verzeichnisse angelegt werden.

### 22.2 Eindeutige Dateizuordnung

Der TeachController bzw. TeachManager soll künftig die ID der Szenenvariable übergeben. Der zentrale Szenenmanager ermittelt den Variablennamen und bildet daraus den Dateinamen. Da Variablennamen im Symcon-Objektbaum theoretisch mehrfach vorkommen können, wird die Variablen-ID zwingend in den Dateinamen aufgenommen.

Beschlossenes Schema:

- Szenendatei: `<Variablenname>_<VariablenID>.json`
- Beispiel: `WohnzimmerEin_12345.json`
- Backup: gleicher Basisname mit Zeitstempel, beispielsweise `WohnzimmerEin_12345_20261211_153000.bak`

Der Variablenname dient der Lesbarkeit; die Symcon-Variablen-ID ist der eindeutige Schlüssel. Bei einem späteren Einlesen lässt sich die Zielvariable damit eindeutig zuordnen.

Zusätzlich sollen die JSON-Daten selbst Metadaten zur Szenenvariablen enthalten, mindestens deren ID und Namen. Beim Einlesen sind Dateiname, Metadaten und tatsächlich vorhandene Symcon-Variable gegeneinander zu prüfen.

### 22.3 Backup-Regel

- Maximal fünf Sicherungskopien je Szenenvariable.
- Vor jeder Änderung wird der bisherige Stand gesichert.
- Bei erfolgreicher Sicherung darf der neue Stand geschrieben werden; bei fehlgeschlagener Sicherung wird die Änderung abgebrochen.
- Bei Überschreiten der Höchstzahl wird die älteste Sicherung derselben Szenenvariable gelöscht.
- Backups liegen zentral in `/var/lib/symcon/user/backups/`.

### 22.4 Zuständigkeit des geplanten SceneManagers

Eine neue gemeinsame Klasse `libs/HW20_SceneManager.php` ist als Architekturvorschlag vorgesehen. Sie soll zentral die Szenenvariable anhand ihrer ID prüfen und lesen, Dateinamen bilden, Szenendateien schreiben bzw. lesen und Backups verwalten. Der TeachManager bleibt für den Teach-Ablauf und die Erzeugung der Szenendaten zuständig und übergibt die Variablen-ID an den SceneManager.

Nach erfolgreichem Teach soll die Szenendatei als vollständige Kopie des aktuellen Variableninhalts aktualisiert werden. Die Szenenvariable bleibt die maßgebliche Datenquelle; die Datei ist deren persistente Spiegelung. Ein späteres Zurücklesen muss anhand der Variablen-ID eindeutig erfolgen.

### 22.5 Status und nächste Schritte

**Beschlossen, aber noch nicht umgesetzt:** Verzeichnisse, Dateinamensschema, JSON-Metadaten, Backup-Regel und grundsätzliche Zuständigkeit des SceneManagers.

**Noch offen:** Vor der Implementierung die tatsächlichen Verzeichnisrechte und die Pfadkonvention auf der Symbox prüfen; JSON-Metadaten-Schema im Detail festlegen; vorhandene Szenenvariable auf Typ und Inhalt prüfen; danach den SceneManager in einem kleinen ersten Schritt implementieren.

Es wurde in dieser Arbeitssitzung kein PHP-Code geändert und keine Szenendatei geschrieben oder getestet.


## 23. Meilenstein – Teach-Szenenvariable und dateibasierte Persistenz

**Stand:** 11.12.2026  
**Code-Commit:** `b1a39014e9437a5e6a053372c7805118b4ddde6d`

### 23.1 Erreichter Teach-Meilenstein

Die Teach-Schnittstelle wurde von einer übergebenen JSON-Arbeitskopie auf eine direkte Symcon-Szenenvariable umgestellt.

Der Aufruf `teach_hue_scene` erwartet jetzt:

- `scene_variable_id`: ID einer vorhandenen Symcon-String-Variable
- `group_ids`: ausgewählte HW20-Gruppen
- `scene_name`: optionaler Szenenname
- `slot`: optionaler Szenenslot

Eine leere String-Variable wird als leere Szenenliste `[]` behandelt. Vorhandenes JSON wird eingelesen und weiterverarbeitet. Ungültiges JSON führt zum Abbruch, ohne den bisherigen Variableninhalt zu überschreiben.

### 23.2 Erfolgreicher Symbox-Teach-Test

Der Nutzer hat den Teach-Aufruf auf der Symbox ausgeführt. Gemeldetes Ergebnis:

- Szenenvariable: ID `25905` (`HW20_Szenen_Test`)
- HW20-Gruppe: ID `58879` (`HW20_Testgruppe2`)
- Szenenname: `WohnzimmerEin`
- Slot: `1`
- Ergebnis: `OK`
- Zwei Teilnehmer aktualisiert, keiner übersprungen.

Der zurückgemeldete Szeneninhalt enthielt:
- die Hue-Zone `Z-WziDeckeQLights` (Symcon-ID `20904`);
- das OtherObject `Wert` (Variablen-ID `16972`);
- die HW20-Gruppenreferenz `58879`;
- Szenenname, Slot und `last_save`.

Damit ist der Teach-Aufbau aus einer echten Symcon-Szenenvariable auf der Symbox erfolgreich nachgewiesen. Dieser Test erfolgte vor der jetzt ergänzten Dateipersistenz.

### 23.3 Beschlossene Szenenpersistenz

Die Symcon-String-Variable bleibt die maßgebliche Datenquelle. Die JSON-Datei ist eine persistente Spiegelung des Szenenarrays.

Verzeichnisse:
- Szenendateien: `/var/lib/symcon/user/MyScenes/`
- Backups: `/var/lib/symcon/user/backups/`

Dateinamen:
- Szene: `<Variablenname>_<VariablenID>.json`
- Backup: gleicher Basisname mit Zeitstempel und Endung `.bak`

Die Datei enthält einen Metadatenkopf und das Szenenarray:

```json
{
  "meta": {
    "format_version": 1,
    "symconScene_variable": {
      "symcon_variable_id": 25905,
      "symcon_variable_name": "HW20_Szenen_Test"
    },
    "created": "YYYY-MM-DD HH:MM:SS",
    "last_modified": "YYYY-MM-DD HH:MM:SS"
  },
  "scene": []
}
```

Der konkrete Szeneninhalt steht in `scene`; die Symcon-Variable selbst enthält weiterhin direkt das JSON-Szenenarray ohne diesen Datei-Metadatenwrapper.

### 23.4 Implementierter Dateischreib- und Backup-Ablauf

Im Commit `b1a3901` wurde die Dateipersistenz in `HW20_TeachManager.php` ergänzt:

1. Szenen- und Backup-Verzeichnis sowie Schreibbarkeit prüfen.
2. Dateinamen aus dem bereinigten Variablennamen und der Variablen-ID bilden.
3. Bei vorhandener Datei deren JSON-Struktur und gespeicherte Variablen-ID prüfen.
4. Vor dem Ersetzen eine bytegetreue Backup-Kopie anlegen.
5. Die neue Datei zunächst als temporäre Datei schreiben und anschließend umbenennen.
6. Erst nach erfolgreichem Dateischreiben die Symcon-Szenenvariable aktualisieren.
7. Bei fehlgeschlagener Variablenaktualisierung die vorherige Datei aus dem Backup zurückspielen bzw. eine neu angelegte Datei entfernen.
8. Nach erfolgreicher Aktualisierung höchstens fünf Backups dieser Szenenvariable behalten.

Beim ersten Anlegen einer Szenendatei existiert naturgemäß noch keine vorherige Datei, die gesichert werden könnte. Bei späteren Änderungen wird vor dem Ersetzen gesichert.

### 23.5 Architekturentscheidung – keine separate SceneManager-Klasse

Die zuvor dokumentierte Idee einer separaten `HW20_SceneManager`-Klasse wird für den aktuellen Entwicklungsstand nicht umgesetzt.

Die Szenenfunktionen bleiben zunächst im bestehenden `HW20_TeachManager`. Eine Umbenennung in `HW20_SceneManager` wird erst am Ende erwogen, wenn die Szenenfunktionen vollständig sind. Es wird keine zusätzliche parallele Managerklasse angelegt.

### 23.6 Aktueller Umsetzungs- und Teststatus

**Auf der Symbox erfolgreich getestet und vom Nutzer bestätigt:**
- Teach-Aufruf mit Szenenvariablen-ID.
- Einlesen einer leeren Szenenvariable und Erzeugen des Szenenarrays.
- Aktualisierung des Szenenslots mit Hue- und OtherObject-Teilnehmern.
- Erstanlage der JSON-Szenendatei im vereinbarten Verzeichnis mit Metadaten.
- Erneuter Teach-Aufruf erzeugt eine Backup-Datei im Verzeichnis `/var/lib/symcon/user/backups/`.
- Die Aufbewahrungsregel wurde durch wiederholte Teach-Aufrufe geprüft: Es werden fünf Backups je Szenenvariable vorgehalten; beim nächsten Backup wird das älteste entfernt, sodass die Anzahl bei fünf bleibt.

**Ergebnis:** Die Szenenpersistenz einschließlich Backup-Erstellung und Begrenzung auf fünf Sicherungen ist auf der Symbox erfolgreich getestet.


### 23.7 Abschluss des Persistenztests – 11.12.2026

Der Nutzer hat die Tests auf der Symbox abgeschlossen und bestätigt:

- Die Szenendatei wurde beim ersten Teach angelegt.
- Beim erneuten Teach wurde eine Backup-Datei erzeugt. Der Nutzer zeigte das Verzeichnis `/var/lib/symcon/user/backups/` in WinSCP; die neue Datei zur Szenenvariable war sichtbar.
- Die Backup-Rotation wurde anschließend durch weitere Teach-Aufrufe geprüft.
- Es werden fünf Backups vorgehalten. Beim Erzeugen eines weiteren Backups wird das älteste Backup entfernt; die Zahl bleibt damit auf fünf begrenzt.

Damit ist der Persistenz-Meilenstein einschließlich der Backup-Aufbewahrungsregel auf der Symbox erfolgreich bestätigt.

**Sitzungsabschluss:** 11.12.2026. Nächster Arbeitsschritt wird in einer neuen Sitzung festgelegt; der aktuelle Stand ist in diesem Dokument und in der Gesamtdokumentation festgehalten.


## 24. Legacy-Abgleich – bisherige HW20_HueApi gegenüber aktueller Architektur

**Stand der Prüfung:** 11.12.2026  
**Geprüfte Legacy-Datei:** `HW20_HueBridge/docs/legacy/HW20_HueApi.php`  
**Geprüfte aktive Dateien:** `HW20_HueBridge/HW20_HueApi.php`, `HW20_HueBridge/HW20_HueDeviceManager.php`, `HW20_HueBridge/HW20_TeachManager.php`, `HW20_HueBridge/HW20_HueEventProcessor.php` und `HW20_HueBridge/module.php`.

### 24.1 Kernergebnis

Die neue `HW20_HueApi::HueRequest()` hat **nicht** die fachlichen Aufgaben der bisherigen Legacy-HueApi übernommen. Sie ersetzt ausschließlich den generischen Transportpfad: Bridge-Konfiguration auflösen, HTTP-Aufruf an die Hue-API v2 senden und Antwort-/Fehlerdaten zurückgeben. `HueRequestMultiple()` ergänzt Mehrfachabfragen.

Die aktuelle `HW20_HueApi.php` enthält nur den Konstruktor sowie `ResolveBridgeConfig()`, `HueRequest()` und `HueRequestMultiple()`. Die Legacy-Datei enthält 30 eigenständige Funktionen. Ein großer Teil dieser Fachfunktionen ist in den aktiven Klassen noch nicht als gleichwertige, allgemein nutzbare Funktion vorhanden. Einige Teilaufgaben werden inzwischen in TeachManager, HueDeviceManager, HueEventProcessor oder im Modul ausgeführt.

**Wichtig:** „Über HueRequest technisch möglich“ ist nicht gleichbedeutend mit „fachlich übernommen“. Ein direkter Request an einen Endpoint ersetzt weder Validierung noch Capability-Prüfung, Cache-Verwaltung, Zustandsnormalisierung oder eine sichere Schreibstrategie.

### 24.2 Methodischer Einzelabgleich

| Legacy-Methode | Aktueller Stand | Ergebnis / Abgrenzung |
|---|---|---|
| `HW20_HueResolveBridgeConfig()` | `HW20_HueApi::ResolveBridgeConfig()` | **Übernommen.** Bridge-Konfiguration wird über den Resolver-Callback aufgelöst. |
| `HW20_HueRequest()` | `HW20_HueApi::HueRequest()` | **Ersetzt.** Generischer HTTP-Transport einschließlich Antwort- und Fehlerbehandlung. Dies ist die eigentliche Aufgabe der neuen HueApi. |
| `HW20_HueReadLight()` | `HW20_TeachManager::ReadResource()` plus `ExtractLightState()` | **Teilweise abgedeckt.** Teach kann die benötigte Lichtressource frisch lesen und auswerten. Ein allgemeiner ReadLight-Wrapper mit identischer Rückgabestruktur fehlt. |
| `HW20_HueWriteLight()` | Kein gleichwertiger aktiver Wrapper gefunden | **Fehlt als Fach-Wrapper.** Ein PUT ist über HueRequest möglich; Resource-ID-Prüfung und Changes-Prüfung des Legacy-Wrappers sind damit nicht automatisch vorhanden. |
| `HW20_HueReadLights()` | Kein gleichwertiger aktiver Wrapper gefunden | **Fehlt als Komfortfunktion.** GET auf `light` ist über HueRequest möglich. |
| `HW20_HueSetLight()` | Kein gleichwertiger aktiver Wrapper gefunden | **Fehlt.** Insbesondere fehlt die Legacy-Verknüpfung aus `BuildChanges()` und `WriteLight()`. |
| `HW20_HueSetLightSafe()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Die geprüfte Legacy-Funktion validiert Einstellungen, prüft die individuellen Lampenfähigkeiten aus dem Cache, berücksichtigt Mirek-Grenzen und Mindesthelligkeit und verhindert unsichere Schreibvorgänge. Diese Schutzlogik darf nicht mit HueRequest gleichgesetzt werden. |
| `HW20_HueReadRooms()` | Kein eigener Wrapper; generischer Request möglich | **Fehlt als Komfortfunktion.** GET auf `room` ist technisch möglich. |
| `HW20_HueReadZones()` | Kein eigener Wrapper; generischer Request möglich | **Fehlt als Komfortfunktion.** GET auf `zone` ist technisch möglich. |
| `HW20_HueReadRoomOrZone()` | Kein gleichwertiger allgemeiner Wrapper | **Fehlt als Fach-Wrapper.** Teach verarbeitet bereits vorbereitete Room-/Zone-Metadaten, führt aber nicht dieselbe allgemeine Ressourcen-Leseoperation als HueApi-Funktion bereit. |
| `HW20_HueReadRoomOrZoneState()` | `HW20_TeachManager::ReadTeachStates()`, `ReadResource()`, `ExtractGroupedLightState()` | **Teilweise abgedeckt.** Teach liest Gruppenzustände frisch über `grouped_light`; dies ist auf den Teach-Ablauf zugeschnitten und kein allgemeiner Room-/Zone-State-Wrapper. |
| `HW20_HueWriteRoomOrZone()` | Kein gleichwertiger aktiver Wrapper | **Fehlt.** Die Legacy-Auflösung von Room-/Zone-ID auf `grouped_light` und der anschließende PUT sind nicht als allgemeine Methode vorhanden. |
| `HW20_HueResolveRoomOrZoneState()` | `HW20_TeachManager::ExtractGroupedLightState()` | **Teilweise abgedeckt.** Teach extrahiert Ein/Aus und Helligkeit aus dem Gruppenstatus; eine allgemeine Resolve-Funktion mit Legacy-Rückgabevertrag fehlt. |
| `HW20_HueSetRoomOrZone()` | Kein gleichwertiger aktiver Wrapper | **Fehlt.** Weder der allgemeine Changes-Aufbau noch der Room-/Zone-Schreibwrapper sind aktuell vorhanden. |
| `HW20_HueSetRoomOrZoneSafe()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Die Legacy-Funktion enthält umfangreiche Sicherheits- und Capability-Logik für Gruppen-/Zonenänderungen. Ein generischer Request bietet diese Prüfungen nicht. |
| `HW20_HueReadDevices()` | Kein eigener Wrapper; generischer Request möglich | **Fehlt als Komfortfunktion.** GET auf `device` ist technisch möglich. |
| `HW20_HueReadRoomDetails()` | Kein gleichwertiger aktiver Ersatz | **Fehlt.** Das Zusammenführen von Raum-, Geräte- und Serviceinformationen ist nicht als aktuelle Funktion nachgewiesen. |
| `HW20_HueReadScenes()` | Kein eigener Wrapper; generischer Request möglich | **Fehlt als Komfortfunktion.** GET auf `scene` ist technisch möglich. |
| `HW20_HueActivateScene()` | Kein gleichwertiger aktiver Ersatz | **Fehlt.** Eine Hue-Szene kann technisch über einen passenden Request adressiert werden; ein geprüfter Aktivierungswrapper mit Legacy-Verhalten existiert nicht. |
| `HW20_HueReadLightCapabilities()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Die individuelle Ermittlung von On/Off, Dimming, XY, Mirek-Schema und Mindesthelligkeit ist aktuell nicht in einer aktiven Funktion vorhanden. |
| `HW20_HueRefreshCapabilitiesCache()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Der vollständige, bridgebezogene Cache-Aufbau einschließlich Abbruch bei unvollständiger Ermittlung ist nicht übernommen. |
| `HW20_HueGetCachedLightCapabilities()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Der lesende Zugriff auf den Capability-Cache je Bridge und Lampe ist nicht vorhanden. |
| `HW20_HueInventoryLoad()` | Aktuelle HueData-/Objektstruktur und Modulauflösung | **Nicht gleichwertig ersetzt.** Aktive Klassen lesen und aktualisieren HueData an Symcon-Objekten; ein Loader für das Legacy-Inventar-JSON mit dessen Schema ist nicht vorhanden. |
| `HW20_HueFindDevice()` | `HW20_HueBridge::FindHueDeviceByDeviceID()` | **Teilweise/funktional verlagert.** Das Modul sucht ein Symcon-Hue-Objekt anhand Bridge und Device-ID. Es liest nicht das Legacy-Inventar und hat einen anderen Datenbestand/Rückgabevertrag. |
| `HW20_HueFindService()` | Kein gleichwertiger aktiver Ersatz | **Fehlt.** Die Suche eines Service-RIDs innerhalb eines Geräts ist nicht als allgemeine Methode vorhanden. |
| `HW20_HueBuildChanges()` | Kein gleichwertiger aktiver Ersatz | **Fehlt – wichtig.** Validierung und Übersetzung der Settings (`on`, `brightness`, `xy`, `mirek`) in Hue-Payloads ist aktuell nicht als gemeinsame Funktion vorhanden. |
| `HW20_HueGetLightState()` | `HW20_TeachManager::ReadResource()` | **Teilweise abgedeckt.** Teach liest die Ressource frisch; die Legacy-Funktion mit eigenem Fehler-/Rückgabevertrag ist nicht als allgemeine API-Methode vorhanden. |
| `HW20_HueGetLightStateNormalized()` | `HW20_HueDeviceManager::NormalizeHueState()` und Teach-Extraktion | **Teilweise abgedeckt.** Die aktuelle Normalisierung validiert/vereinheitlicht Zustandsfelder für die Übernahme in HueData. Sie bildet nicht vollständig den Legacy-Wrapper mit Bridge, RID, Name, Rohdaten und verschachtelter Rückgabestruktur nach. |
| `HW20_HueXYToRGBV2()` | `HW20_TeachManager::XYToRGB()` | **Funktional übernommen, aber verlagert/dupliziert.** Die mathematische Umrechnung ist in TeachManager vorhanden; sie ist nicht Teil der HueApi. Die beiden Implementierungen sollten später auf eine gemeinsame Stelle geprüft werden. |
| `HW20_HueNormalizeEvent()` | `HW20_HueEventProcessor::NormalizeEvent()` | **Funktional verlagert und erweitert.** Der EventProcessor normalisiert Light- und grouped_light-Ereignisse einschließlich Room-/Zone-Zuordnung. Er ist der aktive SSE-Fachbaustein. |

### 24.3 Konsequenzen und noch zu sichernde Funktionalität

Aus dem Vergleich ergeben sich insbesondere folgende Funktionsbereiche, die nicht als durch HueRequest erledigt betrachtet werden dürfen:

1. **Sichere Schreiboperationen:** `BuildChanges`, `SetLightSafe` und `SetRoomOrZoneSafe` einschließlich Capability-Prüfung, individuellem Mirek-Bereich und Mindesthelligkeit.
2. **Capability-Verwaltung:** Einzelermittlung, vollständiger Cache-Aufbau, bridgebezogene Cache-Struktur und Cache-Lesezugriff.
3. **Allgemeine Ressourcen-Wrapper:** Read-/Write-Funktionen für Light, Room, Zone, Device und Scene sowie Room-/Zone-Auflösung auf `grouped_light`.
4. **Inventar-/Servicezugriff:** Legacy-Inventar laden und Service-RIDs auflösen. Die heutige Symcon-HueData-Struktur ist ein anderer Datenbestand und darf nicht stillschweigend als identisch behandelt werden.
5. **Szenenaktivierung:** Die alte Hue-Szene-Aktivierung ist nicht mit dem aktuellen Teach-Szenenaufbau oder der dateibasierten HW20-Szenenpersistenz gleichzusetzen.

### 24.4 Architekturzuordnung für die weitere Entwicklung

Die bisher vereinbarte Trennung bleibt bestehen:

- `HW20_HueApi`: ausschließlich technische Hue-Kommunikation (Bridge-Konfiguration, HTTP, Payload-Transport, Antwort und Transportfehler). Fachliche Sicherheits- und Szenenlogik wird nicht in die API-Klasse verschoben.
- `HW20_HueDeviceManager`: HueData-Strukturen, Geräte-/Gruppenzustände und deren Normalisierung/Übernahme.
- `HW20_HueEventProcessor`: Normalisierung eingehender SSE-Ereignisse.
- `HW20_TeachManager`: Teach-Orchestrierung, frisches Auslesen der Teach-Teilnehmer und Szenenpersistenz.
- Weitere fachliche Funktionen sind nach ihrem Zweck einer passenden bestehenden Klasse zuzuordnen. Eine neue Managerklasse wird nicht allein wegen des Legacy-Vergleichs angelegt.

### 24.5 Status und Prüfgrenze

Dies ist ein **Quellcode-Abgleich**, kein vollständiger Symbox-Funktionstest. Die Einstufung „fehlt“ bedeutet: In den geprüften aktiven Dateien wurde keine gleichwertige Implementierung gefunden. Dass ein Endpoint mit einem direkten `HueRequest()` erreichbar ist, gilt nicht als Ersatz der Legacy-Fachfunktion.

Es wurde bei diesem Abgleich kein PHP-Code geändert. Die Legacy-Datei unter `docs/legacy/` bleibt unverändert. Vor einer Wiederaufnahme einzelner Funktionen sind die damaligen Tests und Randbedingungen aus der Legacy-Implementierung zu berücksichtigen. Insbesondere die Safe-/Capability-Funktionen haben Priorität vor einer späteren allgemeinen Schreibschnittstelle.

**Ergebnis:** Die frühere HueApi-Funktionalität ist nur teilweise in die neue Architektur überführt. HueRequest ersetzt den Transport, nicht die fachlichen Funktionen. Die fehlenden Funktionen sind damit nicht automatisch obsolet.


## 25. Architekturplanung – HueData, Teilnehmersteuerung und SSE-Zuständigkeiten

**Besprechungsstand:** 11.12.2026  
**Status:** Architekturüberlegungen für die nächsten Entwicklungsschritte; noch keine Umsetzung und noch keine abschließende Freigabe aller vorgeschlagenen Zuständigkeiten.

### 25.1 Bereits vorhandene SSE-Verarbeitung – ausdrücklich beibehalten

Die Verarbeitung eingehender Hue-SSE-Ereignisse ist bereits in einer eigenen Klasse gekapselt und soll nicht neu aufgebaut oder in eine andere Klasse verschoben werden:

- `HW20_HueEventProcessor` normalisiert eingehende SSE-Ereignisse.
- `HW20_HueDeviceManager` übernimmt die daraus resultierenden Zustandsänderungen in die nativen Symcon-Variablen. HueData enthält dabei keinen parallelen laufenden Zustand. Dafür bestehen unter anderem `ApplyDeviceState()` und `ApplyGroupState()`.
- `HW20_HueApi` bleibt für die technische Kommunikation mit der Hue Bridge zuständig.

Damit ist die Trennung zwischen Ereignisaufbereitung und Übernahme der Zustände festgehalten. Eine zusätzliche SSE- oder Event-Manager-Klasse ist nicht vorgesehen.

### 25.2 HueData-Erstellung und -Initialisierung

Der aktuelle Quellcode des `HW20_HueDeviceManager` enthält bereits Funktionen zum Erzeugen und Normalisieren von HueData-Datenstrukturen sowie zum Aktualisieren vorhandener Datensätze:

- `CreateDeviceData()` erstellt bzw. normalisiert ein Geräte-Datenarray.
- `CreateGroupData()` erstellt bzw. normalisiert ein Gruppen-Datenarray.
- `MergeDeviceData()` führt Gerätedaten zusammen.
- `ApplyDeviceState()` und `ApplyGroupState()` aktualisieren die HueData-Stammdaten bzw. Aktualisierungsinformationen und schreiben die normalisierten laufenden Zustände in die zugehörigen nativen Symcon-Variablen.

**Wichtige Abgrenzung:** `CreateDeviceData()` und `CreateGroupData()` legen nach dem bisher geprüften Quellcode nicht selbst die Symcon-Objekte oder HueData-Variablen an. Eine vollständige Provisionierung – also das Anlegen bzw. Initialisieren fehlender Symcon-HueData-Objekte und Variablen – ist damit noch nicht nachgewiesen.

Vor einer Implementierung ist zu klären, wo diese Provisionierung hingehört und welche vorhandenen Modul-/Objektfunktionen dafür wiederverwendet werden können. Eine neue Klasse ist dafür nicht automatisch erforderlich.

### 25.3 Geplante Teilnehmersteuerung

Für das künftige Schalten und Steuern einzelner Hue-Teilnehmer sowie von Gruppen/Zonen wurde eine eigenständige Klasse als möglicher Zuschnitt vorgeschlagen:

`HW20_HueControlManager`

Als mögliche Aufgaben wurden besprochen:

- Teilnehmer und ihre Hue-Ressourcen auflösen;
- gewünschte Zustandsänderungen validieren;
- Fähigkeiten des jeweiligen Teilnehmers berücksichtigen;
- passende Hue-Payloads aufbauen;
- Schreibaufrufe über `HW20_HueApi` ausführen;
- Ergebnisse und Fehler je Teilnehmer zurückgeben.

Der ControlManager würde damit die fachliche Steuerungslogik bündeln. Die HueApi bliebe der technische Transportweg und würde nicht um fachliche Safe-/Capability- oder Szenenlogik erweitert.

**Status:** Vorschlag, noch nicht abschließend beschlossen und nicht implementiert. Vor dem Anlegen der Klasse sind die vorhandenen Funktionen und Aufrufwege erneut im aktuellen Quellcode zu prüfen. Insbesondere die Legacy-Funktionen `BuildChanges`, `SetLightSafe` und `SetRoomOrZoneSafe` sowie die Capability-Funktionen aus Abschnitt 24 sind dabei zu berücksichtigen.

### 25.4 Capability-Verwaltung

Die individuelle Ermittlung und Bereitstellung der Hue-Gerätefähigkeiten ist im aktuellen aktiven Code nach dem Legacy-Abgleich noch nicht gleichwertig vorhanden.

Als erster Vorschlag wurde besprochen, die Capability-Daten und deren Cache-Verwaltung dem `HW20_HueDeviceManager` zuzuordnen, da sie gerätebezogene Informationen darstellen. Die endgültige Zuordnung ist noch offen und muss anhand des Datenmodells und der späteren Nutzung festgelegt werden.

### 25.5 Teach und spätere Szenenausführung

- `HW20_TeachManager` bleibt für den Teach-Ablauf, das frische Auslesen der Teach-Teilnehmer und die Erstellung bzw. Persistierung der Szenendaten zuständig.
- Teach und das spätere Ausführen einer gespeicherten Szene sind unterschiedliche Aufgaben.
- Für die spätere Szenenausführung wurde ein möglicher `HW20_PlaybackManager` angesprochen. Er könnte eine gespeicherte Szene koordinieren und die eigentliche Steuerung an einen ControlManager delegieren.
- Ein PlaybackManager wird jetzt ausdrücklich noch nicht angelegt. Seine Notwendigkeit und Schnittstelle sind erst zu klären, wenn die Teilnehmersteuerung steht.

### 25.6 Vorgeschlagene Reihenfolge der nächsten Entwicklungsschritte

Die folgende Reihenfolge ist eine Arbeitsplanung, keine bereits erfolgte Umsetzung:

1. **HueData-Provisionierung klären und vervollständigen:** feststellen, wie fehlende Symcon-Objekte und HueData-Variablen angelegt und initialisiert werden; vorhandene Funktionen wiederverwenden.
2. **Capability-Verwaltung wiederherstellen:** benötigte Fähigkeiten je Hue-Teilnehmer ermitteln und verlässlich bereitstellen.
3. **Teilnehmersteuerung entwickeln:** zunächst einen einzelnen Teilnehmer sicher schalten; danach weitere Zustandsfelder, Farbe/Farbtemperatur und Gruppen-/Zonensteuerung ergänzen.
4. **Szenenausführung später betrachten:** erst nach einer belastbaren Steuerung entscheiden, ob ein eigener PlaybackManager erforderlich ist.

### 25.7 Prüf- und Umsetzungsgrenze

In dieser Besprechung wurden Architekturrollen und mögliche nächste Schritte geklärt. Es wurde kein PHP-Code geändert, keine neue Klasse angelegt und kein zusätzlicher Symbox-Test durchgeführt.

Vor jeder Umsetzung gilt weiterhin: aktuelle Dateien und Aufrufstellen im Repository prüfen, vorhandene Funktionalität nicht duplizieren und die Zuständigkeiten vor dem Programmieren festlegen. Die in diesem Abschnitt als Vorschläge gekennzeichneten Punkte dürfen nicht als bereits beschlossene oder implementierte Funktionen behandelt werden.


## 26. Festlegung – InhibitLimits für Hue-Zonen

**Besprechungsstand:** 11.12.2026  
**Status:** Fachliche Festlegung; erste Zonensteuerung ist im Repository implementiert. PHP-Syntax-/Symbox-Laufzeittest steht noch aus.

### 26.1 Ablageort des Parameters

`InhibitLimits` ist eine Eigenschaft der jeweiligen Hue-Zone und wird deshalb in den **HueData-Daten dieser Zone** gespeichert.

Der Parameter gehört ausdrücklich:
- nicht in die HW20-Gruppendaten;
- nicht in den Datensatz eines Gruppenmitglieds;
- nicht in die Szenen-/Teach-Daten.

Eine Zone kann über ein Gruppenmitglied vom Typ `HUE_LIGHT` referenziert werden. `HUE_ZONE` ist kein definierter HW20-Mitgliedertyp und wird nicht eingeführt. Ob das durch `HUE_LIGHT` referenzierte Hue-Objekt tatsächlich eine Zone ist, ergibt sich aus den HueData-Angaben, insbesondere `resource_type = zone`.

### 26.2 Bedeutung von InhibitLimits

Der Parameter steuert, ob angeforderte Werte automatisch an die gemeinsamen zulässigen Grenzen der Teilnehmer einer Zone angepasst werden:

- `InhibitLimits = true`: Keine automatische Anpassung/Begrenzung der angeforderten Werte anhand der ermittelten Min-/Max-Grenzen.
- `InhibitLimits = false`: Die automatische Anpassung an die gemeinsamen zulässigen Min-/Max-Grenzen wird angewendet.
- `InhibitLimits` fehlt in HueData: Verhalten wie `true`; es erfolgt **keine automatische Anpassung**.

Der fehlende Parameter erhält damit bewusst dieselbe Wirkung wie „Inhibit“ (keine Anpassung). Bestehende HueData-Datensätze werden durch die neue Funktion nicht stillschweigend auf eine automatische Begrenzung umgestellt.

### 26.3 Unabhängige Capability-Prüfung

`InhibitLimits` setzt ausschließlich die automatische Werteanpassung außer Kraft. Die Prüfung, ob die beteiligten Hue-Ressourcen die angeforderte Funktion überhaupt unterstützen, bleibt davon unberührt.

Nicht unterstützte Funktionen dürfen weiterhin nicht an die Hue Bridge gesendet werden. Die Capability-Prüfung und die Min-/Max-Werteanpassung sind zwei getrennte Prüfungen.

### 26.4 Konsequenz für die spätere Implementierung

Die Steuerungslogik muss bei einer Zonensteuerung den Parameter aus den HueData-Daten genau dieser Zone lesen. Die HW20-Gruppenverwaltung muss dafür nicht erweitert werden. Fehlt der Parameter, ist standardmäßig keine Min-/Max-Anpassung vorzunehmen.

### 26.5 Erste technische Umsetzung

Die erste Implementierung liegt in `HW20_HueBridge/HW20_HueControlManager.php`:

- `SetZoneSafe(int $ZoneObjectID, array $Settings)` erhält die Symcon-Objekt-ID der Zone und die anzuwendenden Einstellungen.
- Die Methode liest `HueData` der Zone und prüft Bridge, `resource_type = zone`, `resource_id` und `grouped_light_id`.
- `InhibitLimits` wird aus genau dieser HueData gelesen. Fehlt der Schlüssel, gilt `true`. Ein vorhandener Wert muss boolesch sein.
- Die Zonenressource wird live über `HW20_HueApi::HueRequest()` gelesen. Die enthaltenen Light-Referenzen werden aufgelöst; gegebenenfalls vorhandene Device-Referenzen werden über die Device-Services auf Light-Ressourcen abgebildet.
- Die Fähigkeiten jeder einzelnen Lampe werden live aus deren Light-Ressource gelesen. Die Implementierung ist damit zunächst nicht von einem vorhandenen Legacy-Capability-Cache abhängig.
- Ein/Aus, Dimmen, XY-Farbe und Farbtemperatur werden gegen die Fähigkeiten aller Teilnehmer geprüft. Bei einem nicht unterstützten oder nicht zuverlässig prüfbaren Feature wird vor dem Schreibzugriff abgebrochen.
- Bei `InhibitLimits = false` wird die gemeinsame Mindesthelligkeit als Maximum der individuellen `min_dim_level`-Werte bestimmt. Der Mirek-Bereich wird als Schnittmenge berechnet: gemeinsames Minimum = Maximum der individuellen Minima; gemeinsames Maximum = Minimum der individuellen Maxima. Ohne Überschneidung wird abgebrochen.
- Bei `InhibitLimits = true` findet keine automatische Werteanpassung statt. Ein angeforderter Mirek-Wert wird dennoch gegen jeden individuellen Lampenbereich geprüft; liegt er außerhalb eines Bereichs, wird ohne Anpassung abgebrochen.
- Der Schreibzugriff erfolgt erst nach allen Prüfungen über `PUT grouped_light/{grouped_light_id}`.

Die Modul-API ist über den neuen Befehl `set_zone_safe` angebunden. Request-Form:

```json
{
  "bridge": "PENTHAUS",
  "set_zone_safe": {
    "zone_object_id": 20904,
    "settings": {
      "on": true,
      "brightness": 35,
      "mirek": 300
    }
  }
}
```

Die neue Klasse ist in `module.php` eingebunden. Der bestehende Teach-Ablauf und die SSE-Verarbeitung wurden nicht verändert. `HW20_HueDeviceManager::CreateGroupData()` erhält einen vorhandenen booleschen `InhibitLimits`-Wert beim Normalisieren der Gruppen-HueData, sodass SSE-Zustandsupdates die Einstellung nicht verlieren.

**Noch offen:** Einzellichtsteuerung, Räume, Szenen-Playback und Capability-Cache-Aufbau sind nicht Bestandteil dieser ersten Implementierung. Vor Nutzung sind PHP-Syntaxprüfung, Installation/Synchronisierung auf Symbox und gezielte Funktionstests erforderlich. Es wurde noch kein realer Hue-Schreibzugriff getestet.

Es wurde mit dieser Festlegung kein PHP-Code geändert und kein Symbox-Test durchgeführt.


---

## 27. Architekturprüfung – Default-Strukturen und Erhalt zusätzlicher HueData-Felder

**Stand: 12.12.2026 – erste Umsetzung auf `main`; Codeprüfung und Symbox-Tests noch offen**

### 27.1 Verbindliche Grundentscheidung

`HW20_HUE_DEVICE_DATA_DEFAULT` und `HW20_HUE_GROUP_DATA_DEFAULT` beschreiben vollständig die aktuell vorgesehenen Standardfelder der HueData. Optionale Werte werden mit `null` vorbelegt, wenn dies fachlich „nicht gesetzt“ bedeutet. Die Defaults sind **keine abschließenden Whitelists**: zusätzliche, noch nicht standardisierte Felder müssen bei der Normalisierung erhalten bleiben. Laufende Zustände bleiben ausdrücklich außerhalb der HueData.

Daraus folgt:
- Vorhandene zusätzliche Top-Level-Felder müssen bei einer Normalisierung erhalten bleiben.
- Zusätzliche Felder innerhalb von Datenbereichen müssen ebenfalls erhalten bleiben, sofern der jeweilige Bereich nicht ausdrücklich als geschlossene Struktur definiert ist.
- Fehlende Standardfelder werden mit ihren Default-Werten ergänzt.
- Bekannte Felder können weiterhin gezielt validiert und normalisiert werden.
- Ein SSE-Zustandsupdate darf keine unabhängigen Stammdaten oder Erweiterungsfelder entfernen.
- `InhibitLimits` bleibt eine Eigenschaft in der HueData der jeweiligen Zone. Es gehört weder in GroupData noch in einen Member-Datensatz.

### 27.2 Ursprünglicher Befund vor der Umsetzung

Die folgenden Punkte dokumentieren den Befund, der zur Umsetzung geführt hat. Sie beschreiben nicht mehr den aktuellen Quellcode.

**CreateDeviceData()**
- Baut aktuell ein neues Ergebnis ausschließlich aus den Schlüsseln von `HW20_HUE_DEVICE_DATA_DEFAULT` auf.
- Zusätzliche Top-Level-Felder aus `$Data` gehen dadurch verloren.
- Die Bereiche `groups`, `state`, `presence`, `last_update` und `power_supply` werden anhand der jeweiligen Defaults rekursiv zusammengeführt.
- Innerhalb dieser Bereiche kann `MergeDeviceData()` zusätzliche Schlüssel erhalten; die Top-Level-Auswahl davor verhindert aber, dass unbekannte Top-Level-Bereiche überhaupt ins Ergebnis gelangen.

**CreateGroupData()**
- Baut ebenfalls zunächst nur die Schlüssel aus `HW20_HUE_GROUP_DATA_DEFAULT` auf.
- Zusätzliche Top-Level-Felder gehen grundsätzlich verloren.
- `InhibitLimits` und `reference` werden derzeit als Sonderfälle ausdrücklich erhalten.
- Diese Sonderbehandlung ist ein Symptom der zu engen Ergebnisbildung und sollte durch ein allgemeines Erhaltungsprinzip ersetzt werden.
- Die Gruppen-HueData umfasst sowohl Hue-Räume als auch Hue-Zonen; die Sonderregel für `InhibitLimits` muss dennoch auf Zonen begrenzt bleiben.

**Zustandsupdates**
- `ApplyDeviceState()` und `ApplyGroupState()` lesen zuerst den bestehenden vollständigen JSON-Datensatz ein und aktualisieren gezielt Zustandsfelder.
- Danach rufen sie die jeweilige Create-Funktion auf. Der mögliche Datenverlust entsteht daher in der Normalisierung, nicht dadurch, dass das SSE-Ereignis selbst die Stammdaten überschreibt.
- `ApplyDevicePresence()` nutzt ebenfalls `CreateDeviceData()` und ist daher gleichermaßen betroffen.

**MergeDeviceData()**
- Führt assoziative Arrays rekursiv zusammen.
- Listen werden ersetzt.
- Neue Schlüssel im Incoming-Array bleiben erhalten.
- Diese Funktion unterstützt bereits das gewünschte Erweiterungsprinzip für verschachtelte Bereiche; die vorgelagerte Top-Level-Ergebnisbildung muss dazu passen.

### 27.3 Verbindlich beschlossene Normalisierungsregel

Für beide Create-Funktionen gilt dasselbe Grundmuster:

1. Mit den übergebenen vollständigen Daten beginnen, statt ein leeres Ergebnis anzulegen.
2. Alle fehlenden Schlüssel aus der jeweiligen Default-Struktur ergänzen.
3. Definierte verschachtelte Bereiche weiterhin mit `MergeDeviceData(Default, Incoming)` zusammenführen.
4. Bekannte Pflichtfelder und bekannte optionale Felder gezielt validieren.
5. Zusätzliche, nicht ausdrücklich verbotene Felder erhalten.
6. Bei gruppenbezogenen Feldern zwischen `room` und `zone` unterscheiden, insbesondere `InhibitLimits` nur für `resource_type = zone` zulassen bzw. anwenden.

Die Entscheidung ist getroffen: Zusätzliche Felder bleiben grundsätzlich erhalten, sofern sie nicht ausdrücklich ausgeschlossen sind. `state` ist ausdrücklich ausgeschlossen, weil laufende Zustände ausschließlich in nativen Symcon-Variablen liegen.

### 27.4 Umsetzung – erster Migrationsschritt

Die erste Migration ist in `main` umgesetzt:

- `HW20_HUE_DEVICE_DATA_DEFAULT` und `HW20_HUE_GROUP_DATA_DEFAULT` liegen nun in `libs/HW20_Definitions.php`.
- Die Defaults enthalten die aktuell vorgesehenen HueData-Stammdaten und optionalen Felder. Ein `state`-Bereich ist ausdrücklich nicht enthalten.
- `HW20_HUE_GROUP_DATA_DEFAULT` enthält `InhibitLimits` mit dem Defaultwert `null` sowie die Referenzstruktur mit `light_rid`, `device_object_id` und `name`, jeweils zunächst `null`.
- Die aktuell vom aktiven HueBridge-Code benötigten Hue-Ident-Konstanten sowie die verwendeten Hue-Kategorie-Idents und `HW20_FRAMEWORK_CATEGORY_ID` wurden ebenfalls nach `libs/HW20_Definitions.php` übernommen.
- `HW20_HueBridge/module.php` bindet `../libs/HW20_Definitions.php` jetzt ausdrücklich direkt ein. Es wird kein zusätzlicher Definitionsbereich und keine weitere Definitionsdatei angelegt.
- `CreateDeviceData()` und `CreateGroupData()` beginnen mit den vollständigen übergebenen Daten, ergänzen fehlende Default-Felder und erhalten zusätzliche Top-Level- sowie verschachtelte Felder.
- `state` wird weiterhin konsequent aus HueData entfernt.
- `InhibitLimits` und `reference` werden nur für Zonen geführt. `InhibitLimits = null` entspricht weiterhin einer nicht gesetzten Einstellung; `HW20_HueControlManager` behandelt diesen Wert wie den bisherigen Standard `true`. Eine noch nicht konfigurierte `reference` wird mit den vollständigen Feldern und `null`-Werten geführt; eine ausdrücklich angegebene Referenz wird validiert. Zusätzliche Felder innerhalb von `reference` bleiben erhalten.
- `HW20_GroupManager.php`, die Member-Struktur und die Legacy-Datei wurden nicht geändert.

### 27.5 Noch ausstehende Prüfungen

1. PHP-Syntaxprüfung der geänderten Dateien.
2. Kontrolle der Definitionen und der Include-Reihenfolge auf der Symbox.
3. Symbox-Tests für zusätzliche Top-Level-Felder, zusätzliche verschachtelte Felder, fehlende Defaults, partielle Geräte-/Gruppen-SSE-Updates sowie `InhibitLimits` und `reference` bei Zonen.
4. Prüfung, dass Räume keine Zonenfelder erhalten und alte `state`-Felder weiterhin entfernt werden.

Die Symbox-Tests führt der Nutzer nach dem Git-Pull aus.

### 27.6 Arbeitsstand / Unterbrechungssicherung

- Die erste Codeumsetzung ist auf `main` eingecheckt. Sie ist noch nicht durch PHP-Syntaxprüfung oder Symbox-Tests verifiziert.
- Geänderte PHP-Dateien: `libs/HW20_Definitions.php`, `HW20_HueBridge/module.php`, `HW20_HueBridge/HW20_HueDeviceManager.php` und `HW20_HueBridge/HW20_HueControlManager.php`.
- `HW20_GroupManager.php`, die allgemeine Member-Struktur und die Legacy-Datei wurden nicht geändert.
- Die Dokumentation wird weiterhin direkt auf `main` gepflegt. Weitere PHP-Codeänderungen erfolgen ab jetzt auf einem separaten Arbeits-Branch.
- Nächster Einstieg: aktuellen `main`-Stand prüfen, danach einen Code-Prüfbranch anlegen und die vier geänderten PHP-Dateien vollständig reviewen. Erst nach Review und Abstimmung folgen Syntaxprüfung und Symbox-Tests.
- Vor jeder Änderung die aktuellen Dateien und Blob-SHAs erneut aus GitHub holen.


## 28. Architekturentscheidung – HueData ohne laufende Zustände

**Beschlossen am 11.12.2026**

### 28.1 Ausgangslage und Prüfung

Der aktuelle aktive Repository-Code wurde vollständig geprüft. Außerhalb des DeviceManagers gibt es keinen aktiven HW20-Baustein, der `HueData.state` ausliest.

- `HW20_TeachManager` ermittelt Live-Zustände bei Bedarf direkt über die Hue API. Sein `Participant['state']` ist ein temporäres Ergebnis der Teach-Abfrage und kein Zugriff auf `HueData.state`.
- `HW20_HueControlManager` liest aus HueData ausschließlich technische Zuordnungen und `InhibitLimits`; aktuelle Ressourcenzustände werden über die Hue API gelesen.
- Die Zuordnungsfunktionen in `module.php` verwenden HueData für Bridge-, Geräte- und Ressourcenidentitäten.
- Der Nutzer hat bestätigt, dass es außerhalb des Moduls keine produktiven Verwender der Moduldaten gibt; vorhandene externe Zugriffe beschränken sich auf Testscripte.

### 28.2 Verbindliche Datenverantwortung

HueData ist künftig die technische Objektbeschreibung und Stammdatenhaltung. Sie enthält insbesondere:

- Namen und Symcon-Referenzen,
- Bridge- und Hue-Ressourcenidentitäten,
- Legacy-Kennungen,
- Raum- und Zonenzuordnungen,
- optionale Versorgungsinformationen,
- Presence-/Connectivity-Informationen,
- `last_update` und `last_source`,
- gruppenspezifische Stammdaten wie `reference` und `InhibitLimits`.

Laufende Zustände wie Ein/Aus, Helligkeit, XY-Farbe und Mirek werden ausschließlich in den nativen Symcon-Variablen geführt. Ein paralleler `state`-Bereich in Geräte- oder Gruppen-HueData ist nicht mehr vorgesehen.

### 28.3 Auswirkungen auf die SSE-Verarbeitung

- `ApplyDeviceState()` und `ApplyGroupState()` normalisieren weiterhin partielle SSE-Zustandsänderungen.
- Die normalisierten Werte werden direkt in die jeweils vorhandenen nativen Symcon-Variablen geschrieben.
- Nicht im SSE-Ereignis enthaltene Zustandsvariablen bleiben unverändert.
- Die HueData-Normalisierung entfernt einen gegebenenfalls noch vorhandenen `state`-Bereich aus älteren Datensätzen bzw. älteren Default-Definitionen.
- `last_update` und `last_source` werden weiterhin aktualisiert.
- `presence` bleibt von dieser Entscheidung unberührt und wird weiterhin separat verarbeitet.

### 28.4 Implementierungsstand

Die Umsetzung ist in `main` enthalten:

- Commit `00324b7d685bb2656f83c2c9a4b838e63d7f66e5`: DeviceManager, Legacy-Definitionsvorlage und erste Dokumentationsanpassung.
- Commit `35cdb5dd6cdaec4b1dae02169f7f1def8b28d5b9`: Bereinigung der noch widersprüchlichen Architektur- und Projektstatusdokumentation.
- DeviceManager: keine Zustandsübernahme mehr in HueData; Zustandswerte werden weiterhin in native Variablen geschrieben.
- Device- und Gruppen-Normalisierung: vorhandene `state`-Felder werden entfernt und nicht erneut aus Default-Definitionen übernommen.
- Legacy-Definitionsvorlage: die `state`-Bereiche werden aus den Hue-Default-Strukturen entfernt.
- Die aktive Symcon-Definitionsskriptinstanz `HW20_Visu_Definitions` liegt außerhalb des Repositorys. Ihre Hue-Default-Strukturen müssen noch angepasst werden; der neue DeviceManager entfernt den `state`-Bereich unabhängig davon bereits beim Normalisieren.

### 28.5 Noch ausstehend

- PHP-Syntaxprüfung auf einer PHP-/Symcon-Umgebung; sie konnte hier nicht ausgeführt werden.
- Git-Pull durch den Nutzer.
- Symbox-Tests für partielle Einzelgeräte- und Gruppen-SSE-Updates.
- Symbox-Test: SSE-Änderung nur der Helligkeit, nur Ein/Aus, XY/Mirek sowie Gruppenereignisse.
- Kontrolle, dass vorhandene native Variablen korrekt aktualisiert werden und alte `state`-Felder aus HueData verschwinden.
- Presence bleibt separat zu bewerten; es wird in diesem Schritt nicht entfernt.

## 29. Verbindliche Architekturentscheidung – Definitionsbereiche zunächst nur libs und HW20_Core

**Beschlossen am 12.12.2026**

### 29.1 Grundsatz

Für die weitere Entwicklung werden zunächst ausschließlich zwei Definitionsbereiche verwendet:

- **`libs`** für gemeinsame, modulübergreifende Definitionen.
- **`HW20_Core`** für Definitionen, die zur zentralen HW20-Core-Funktionalität gehören.

Es wird vorerst **kein dritter Definitionsbereich** und insbesondere **keine eigene Definitionsdatei für `HW20_HueBridge`** angelegt.

### 29.2 Schrittweise Zuordnung

Definitionen werden nicht pauschal oder vorsorglich vollständig migriert. Sobald wir im Rahmen einer konkreten Entwicklungsaufgabe auf eine Definition stoßen, prüfen wir ihre fachliche Zuständigkeit und übernehmen sie bei Bedarf schrittweise in einen der beiden bestehenden Bereiche:

- modulübergreifend und allgemein verwendbare Definitionen nach `libs`;
- Definitionen der zentralen HW20-Funktionalität nach `HW20_Core`.

Die Zuordnung erfolgt anhand der tatsächlichen Verwendung und Verantwortung, nicht allein danach, in welchem Modul eine Definition gerade benötigt wird. Die HueBridge verwendet die Definitionen aus diesen bestehenden Bereichen, erhält aber zunächst keinen eigenen Definitionsbereich.

### 29.3 Umgang mit der Legacy-Definitionsdatei

`HW20_HueBridge/docs/legacy/HW20_Visu_Definitions.php` ist eine Repository-Kopie der Definitions-Scriptdatei, die der Nutzer in IP-Symcon weiterhin aktiv verwendet. Die Datei im Repository ist damit nicht bloß eine historische, inaktive Vorlage: Sie bildet den Stand einer parallel zur Modul-Definitionsdatei bestehenden Definitionsquelle ab.

- Die aktive Scriptdatei in IP-Symcon wird ausschließlich vom Nutzer gepflegt; Änderungen daran können nicht durch die Repository-Arbeit vorgenommen werden.
- `HW20_HueBridge/module.php` bindet unabhängig davon `../libs/HW20_Definitions.php` direkt ein.
- Beide Definitionsbestände können sich überschneiden, sind aber nicht identisch. Bei Änderungen an `libs/HW20_Definitions.php` müssen deshalb die gleichnamigen Konstanten, Werte, Datenstrukturen und ihre Verwendungen in der Legacy-Kopie mitgeprüft werden.
- Die Legacy-Datei im Repository bleibt als Abgleichs- und Referenzkopie unverändert. Eine vollständige oder pauschale Migration ist nicht vorgesehen.
- Definitionen werden nur bei konkretem Bedarf und nach Prüfung ihrer Auswirkungen in den passenden aktiven Modul-/Bibliotheksbereich übernommen.

### 29.4 Verbindliche Arbeitsregel

Vor dem Anlegen einer neuen Definitionsdatei oder dem Verschieben von Definitionen ist diese Architekturentscheidung zu beachten. Es dürfen keine zusätzlichen Definitionsbereiche vorgeschlagen oder angelegt werden, ohne die Grundentscheidung zuvor ausdrücklich gemeinsam neu abzustimmen.

Diese Festlegung betrifft die Zielstruktur und die schrittweise Migration von Definitionen. Für die HueBridge werden benötigte Definitionen ab sofort in `libs/HW20_Definitions.php` aufgenommen und von `HW20_HueBridge/module.php` direkt eingebunden. Ein zusätzlicher Definitionsbereich oder eine HueBridge-eigene Definitionsdatei wird nicht angelegt. Die bisherige externe Definitionsquelle wird nicht pauschal eingebunden; benötigte Definitionen werden bei konkretem Bedarf in `libs` übernommen. Jede Änderung erfolgt nach Prüfung des aktuellen Repository-Stands und nach vorheriger Abstimmung.


## 30. Architekturentscheidung – Connectivity statt Presence in HueData

**Beschlossen am 13.12.2026 – Dokumentation aktualisiert; PHP-Umsetzung noch nicht begonnen**

### 30.1 Grundentscheidung

Der bisherige `presence`-Bereich wird vollständig aus HueData entfernt. Wie der bereits entfernte `state`-Bereich beschreibt auch `presence` keinen dauerhaften technischen Objektstamm, sondern den aktuellen Verbindungszustand eines Hue-Geräts.

Die Connectivity-Informationen werden ausschließlich in nativen Symcon-Variablen geführt. Es wird keine zusätzliche Variable nur für `Connectivity Issue` angelegt.

### 30.2 Native Variablen

- `Hue_Connectivity` – Integer mit diesen Werten:
  - `0`: Unbekannt
  - `1`: Connected
  - `2`: Disconnected
  - `3`: Connectivity Issue
- `Hue_LastSeen` – Integer-Zeitstempel der letzten bestätigten Verbindung.

Die bisherige boolesche Variable `Hue_Present` entfällt. `Connectivity Issue` bleibt als eigener Wert in `Hue_Connectivity` erhalten und wird nicht in einen zusätzlichen Variablenwert oder eine separate Variable ausgelagert.

### 30.3 Auswirkungen auf die Verarbeitung

- Die Hue-Zigbee-Connectivity-Ereignisse werden weiterhin verarbeitet.
- Die drei vom EventProcessor gelieferten Statuswerte `connected`, `disconnected` und `connectivity_issue` werden auf die vier Integer-Werte einschließlich `unknown` abgebildet.
- `Hue_LastSeen` wird bei einer bestätigten Verbindung aktualisiert; bei `disconnected` oder `connectivity_issue` bleibt der letzte bestätigte Zeitpunkt erhalten.
- Connectivity-Änderungen schreiben keine Presence-Daten mehr in HueData.
- Die bisherige Trennung zwischen Connectivity-Ereignissen und Licht-/Gruppenzustandsereignissen bleibt bestehen.

### 30.4 Umsetzungs- und Testreihenfolge

1. Der Nutzer hat den aktuellen GitHub-Stand mit den Änderungen aus Abschnitt 27 auf die Symbox übertragen. Das Modul scheint nach seiner Rückmeldung zu laufen. Dies ist zunächst eine Betriebsbeobachtung, noch kein Nachweis der einzelnen Normalisierungs- und SSE-Erhaltungsfälle.
2. Die gezielten Symbox-Prüfungen aus Abschnitt 27.5 bleiben daher offen.
3. Die aktuelle Implementierung und alle betroffenen Aufrufstellen im GitHub-Stand prüfen.
4. Die abgestimmte Connectivity-Änderung auf dem vorgesehenen Feature-Branch umsetzen – erst nach separater Freigabe der konkreten Codeänderung.
5. PHP-Syntaxprüfung durchführen.
6. Erst danach die Symbox mit dem geprüften Feature-Stand aktualisieren und die Connectivity-Ereignisse sowie die nativen Variablen gezielt testen.

**Status:** Architekturentscheidung verbindlich festgelegt. Die Codeänderung, Syntaxprüfung und Symbox-Laufzeittests sind noch offen. Abschnitt 30 präzisiert die frühere Aussage in Abschnitt 28.3/28.5, nach der Presence zunächst unverändert bleiben sollte.


## 31. Symbox-Aktualisierung – Stand nach Abschnitt 27

**Rückmeldung des Nutzers am 13.12.2026**

- Der aktuelle GitHub-Stand wurde auf die Symbox übertragen.
- Nach erster Einschätzung des Nutzers scheint das Modul zu laufen.
- Es liegt damit eine positive erste Betriebsbeobachtung vor.
- Die gezielten Tests aus Abschnitt 27.5 – insbesondere Erhalt zusätzlicher HueData-Felder bei partiellen SSE-Updates sowie Prüfung von `InhibitLimits` und `reference` – sind dadurch noch nicht ersetzt und bleiben offen.
- Die Connectivity-Architektur aus Abschnitt 30 ist weiterhin nur beschlossen und dokumentiert; sie wurde noch nicht programmiert.

**Nächster Schritt:** Die Normalisierungs- und SSE-Fälle aus Abschnitt 27.5 gezielt auf der Symbox prüfen. Danach folgt die abgestimmte Connectivity-Umsetzung auf dem Feature-Branch.


## 32. Nächster Entwicklungsabschnitt – Hue Inventory und DeviceManager-Synchronisierung

**Stand: 13.12.2026 – Projektierung abgestimmt; Implementierung noch nicht begonnen**

### 32.1 Ausgangspunkt und geprüfter Repository-Stand

Der aktuelle Branch `main` wurde vor dieser Projektierung geprüft. HEAD:
`e1ee3546cc8050407b54faa3c1a10619dccd19a8`.

Geprüfte aktive Dateien:

- `HW20_HueBridge/HW20_HueApi.php`
- `HW20_HueBridge/module.php`
- `HW20_HueBridge/HW20_HueDeviceManager.php`
- `HW20_HueBridge/HW20_HueControlManager.php`

Als fachliche Vorlage wurden außerdem die Legacy-Dateien geprüft:

- `HW20_HueBridge/docs/legacy/HW20_HueInventorySave.php`
- `HW20_HueBridge/docs/legacy/HW20_HueDeviceManager.php`

Die Legacy-Dateien bleiben unverändert und werden ausschließlich als historische Vorlage verwendet.

### 32.2 Aktuell vorhandene technische Grundlage

Die zentrale Hue-Kommunikation ist bereits in `HW20_HueApi` gekapselt:

- `HueRequest()` unterstützt GET, PUT, POST und DELETE für beliebige Hue-API-v2-Resource-Pfade.
- `HueRequestMultiple()` führt mehrere GET-Abfragen nacheinander aus und hält die Einzelergebnisse unter dem jeweiligen Resource-Pfad.
- `HW20_HueBridge` stellt diese Funktionen über `APIRequest` / `APIResponse` bereit.
- Der Dispatcher unterstützt den Sammelauftrag `resources`; Sammelabfragen sind auf GET beschränkt.
- Die Ressourcen `device`, `room` und `zone` wurden bereits über die Sammelabfrage abgerufen. Für alle drei wurde HTTP 200 bestätigt.

Damit ist die technische API-Grundlage für den späteren Inventory-Aufbau vorhanden. Die fachliche Inventory-Erstellung und die Übernahme der bisherigen Synchronisierungslogik sind ein geplanter nächster Entwicklungsschritt und keine versehentlich vergessenen Funktionen.

### 32.3 Beschlossene fachliche Richtung

Das Inventory bleibt ein normalisiertes, auf HW20-Anforderungen zugeschnittenes Datenmodell. Die vollständigen unveränderten Hue-API-Rohantworten werden nicht zusätzlich dauerhaft gespeichert.

Je konfigurierter Bridge werden die drei Ressourcenbereiche erfasst:

- `devices`
- `rooms`
- `zones`

Für Devices werden insbesondere Ressourcen-ID, Name, Produkt-/Archetype-Informationen und Services berücksichtigt. Aus den Services wird die RID des Dienstes mit `rtype = light` als `light_rid` ermittelt.

Für Rooms und Zones werden Ressourcen-ID, Name und Children-Referenzen normalisiert übernommen.

Die bisherige Inventory-Grundstruktur mit Versionsangabe, Aktualisierungszeitpunkt und einem Bridge-Bereich je Bridge dient als Vorlage. Das endgültige Feldschema wird vor der Implementierung anhand der aktiven HW20-Definitionen und der tatsächlich benötigten Daten abschließend geprüft.

### 32.4 Vollständigkeits- und Speicherregeln

Die Sicherheitsregeln aus dem bisherigen Inventory-Skript werden beibehalten:

1. Alle konfigurierten Bridges müssen erfolgreich abgefragt werden.
2. Für jede Bridge müssen `devices`, `rooms` und `zones` als gültige Arrays vorliegen.
3. Ressourcen-IDs und Referenzen werden strukturell geprüft; leere bzw. doppelte Identitäten sind als Validierungsfehler zu behandeln.
4. Das vollständige Inventory muss erfolgreich als JSON kodierbar sein.
5. Das bisherige gespeicherte Inventory wird erst ersetzt, wenn die gesamte Abfrage und Validierung erfolgreich abgeschlossen ist.
6. Bei einem Fehler bleibt das zuletzt erfolgreich gespeicherte Inventory unverändert.

### 32.5 Übergabe an den DeviceManager

Die fachliche Synchronisierung orientiert sich an der Legacy-Funktion `HW20_HueDeviceManagerSync()`, wird aber an die aktuelle HW20-Architektur angepasst.

Vorgesehene Verarbeitung:

1. Inventory auf Vollständigkeit prüfen.
2. Geräte je Bridge nach ihrer kanonischen `device_id` indizieren.
3. Pro Gerät den Namen und die zugehörige `light_rid` ermitteln.
4. Bestehende Symcon-Geräteobjekte je Bridge erfassen und deren HueData-Identität prüfen.
5. Vorhandene Geräte mit dem Inventory abgleichen.
6. Room-Zuordnungen anhand von `children[].rtype = device` und Vergleich mit `device_id` ermitteln.
7. Zone-Zuordnungen anhand von `children[].rtype = light` und Vergleich mit `light_rid` ermitteln.
8. HueData-Stammdaten sowie die native Stringvariable `HueGroupRefs` gezielt aktualisieren.
9. Nicht im Inventory gefundene Geräte als fehlend behandeln, ohne Symcon-Objekte automatisch zu löschen.
10. Eine nachvollziehbare Synchronisierungsstatistik zurückgeben.

Hue-Mitgliedschaften werden unabhängig davon ermittelt, ob für den jeweiligen Hue-Raum bzw. die Hue-Zone ein eigenes Symcon-Gruppenobjekt existiert.

### 32.6 Verbindliche Abgrenzung zur aktuellen HueData-/Connectivity-Architektur

Die Legacy-Synchronisierung darf nicht unverändert übernommen werden.

- `HueData` enthält technische Objektbeschreibung und Stammdaten, keine laufenden Zustände.
- Der frühere `presence`-Block wird nicht wieder eingeführt.
- Die Connectivity-Entscheidung aus Abschnitt 30 bleibt maßgeblich: `Hue_Connectivity` und `Hue_LastSeen` sind native Symcon-Variablen; die alte Boolean-Variable `Hue_Present` entfällt.
- Bei einem nicht im Inventory gefundenen Gerät dürfen letzte bestätigte Connectivity- und LastSeen-Informationen nicht überschrieben werden.
- `HueData.groups` und `HueGroupRefs` bleiben die vorgesehenen Ablagen der ermittelten Raum- und Zonenzuordnungen.
- Laufende Licht- und Gruppenzustände werden nicht aus dem Inventory in HueData übernommen.
- Die Behandlung von `last_update` und `last_source` bleibt entsprechend den bereits dokumentierten Architekturentscheidungen gesondert zu prüfen; der Inventory-Lauf darf keine widersprüchlichen SSE-Zustandsinformationen erzeugen.

### 32.7 Vorgesehene Umsetzungsschritte

1. **Datenmodell abschließend prüfen:** normalisierte Inventory-Felder gegen aktive Definitionen und aktuelle HueData-Strukturen abgleichen.
2. **Inventory-Aufbau umsetzen:** vorhandene `HW20_HueApi`-Schnittstelle verwenden; keine zweite Hue-Kommunikationsschicht schaffen.
3. **Validierung und Speicherung umsetzen:** vollständige Prüfung und Schutz des letzten gültigen Inventars sicherstellen.
4. **DeviceManager-Abgleich übertragen:** fachliche Legacy-Logik schrittweise in die aktuelle Klassenarchitektur überführen und die Connectivity-/HueData-Entscheidungen beachten.
5. **Gezielt testen:** zunächst Inventory-Abfragen und Fehlerfälle, danach Gruppenreferenzen und zuletzt den Abgleich bestehender Symcon-Geräte auf der Symbox.

### 32.8 Arbeitsregeln und aktueller Status

- Dieser Abschnitt dokumentiert die abgestimmte Zielrichtung; er ist kein Nachweis einer Implementierung.
- Es wurden für diesen Arbeitsschritt keine PHP-Dateien geändert.
- Vor jeder Codeänderung werden der aktuelle GitHub-Stand und die betroffenen Dateien erneut geprüft.
- Codeänderungen erfolgen erst nach vorheriger Abstimmung des jeweiligen konkreten Umsetzungsschritts.
- Die Legacy-Dateien bleiben unangetastet.
- Die in den Abschnitten 27 und 30 dokumentierten offenen Prüfungen und Connectivity-Arbeiten bleiben bestehen und werden durch diesen Abschnitt nicht stillschweigend als erledigt oder ersetzt.

**Nächster konkreter Schritt:** Die lesende Methode `FetchBridgeInventory()` in `HW20_HueBridge` konkret entwerfen. Vor einer PHP-Änderung werden ihre Eingaben, Rückgabestruktur, Fehlerbehandlung und die Wiederverwendung von `HW20_HueApi` abgestimmt.


### 32.9 Abschließend festgelegtes normalisiertes Inventory-Datenmodell (13.12.2026)

Das Datenmodell wurde nach Abgleich mit den aktiven HueData-Definitionen und den bisherigen Inventory-Anforderungen abschließend festgelegt. Es ist eine eigenständige Inventarbeschreibung und weder HueData noch ein Speicher für Live-Zustände.

#### Top-Level-Struktur

```json
{
  "version": 1,
  "updated": "ISO-8601",
  "definitions": {
    "bridge_mapping_constant": "HW20_HUE_BRIDGES",
    "bridges": []
  },
  "bridges": {
    "BRIDGE_KEY": {
      "name": "Bridge-Name",
      "ip": "Bridge-IP",
      "devices": [],
      "rooms": [],
      "zones": []
    }
  }
}
```

- `version`: Schema-/Datenformatversion.
- `updated`: Zeitpunkt der erfolgreichen Inventory-Aktualisierung im ISO-8601-Format.
- `definitions.bridge_mapping_constant`: Name der verwendeten Bridge-Mapping-Konstante.
- `definitions.bridges`: Liste der berücksichtigten Bridge-Keys.
- `bridges`: Datensätze je Bridge-Key mit Name, IP und den drei Ressourcenbereichen.
- Es wird genau eine gemeinsame Stringvariable `HueInventory` in der HW20_HueBridge-Instanz verwendet. Sie enthält das gesamte Multi-Bridge-Inventory.

#### Device-Datensatz

Pflichtfelder:
- `id`: kanonische Hue-Resource-ID des Device.
- `name`: Gerätename.
- `services`: Array der Service-Referenzen; ein leeres Array ist zulässig.

Optionale Felder:
- `id_v1`
- `archetype`
- `manufacturer`
- `product_name`
- `model_id`
- `product_archetype`
- `software_version`

Jeder Service-Eintrag hat die Felder `rid` und `rtype`. `light_rid` wird nicht zusätzlich gespeichert, sondern bei Bedarf aus dem Service mit `rtype = light` abgeleitet. Devices ohne Light-Service sind gültige Inventory-Einträge. Unbekannte, aber strukturell gültige Service-Typen werden erhalten und nicht vorschnell verworfen.

#### Room- und Zone-Datensatz

Pflichtfelder:
- `id`: kanonische Hue-Resource-ID.
- `name`: Ressourcenname.
- `children`: Array der Child-Referenzen; ein leeres Array ist zulässig.

Optional:
- `id_v1`

Jeder Child-Eintrag enthält `rid` und `rtype`. Unbekannte, aber strukturell gültige Child-Typen werden erhalten. Die spätere Zuordnung verwendet bei Rooms `children[].rtype = device` und bei Zones `children[].rtype = light`.

#### Validierungs- und Aktualisierungsregeln

1. Bei einem vollständigen Lauf müssen alle konfigurierten Bridges erfolgreich abgefragt werden. Bei einem gezielten Lauf gelten diese Regeln für alle ausgewählten Bridges.
2. Für jede ausgewählte Bridge müssen `devices`, `rooms` und `zones` als Arrays vorliegen; leere Arrays sind gültig.
3. Pflicht-IDs und Referenzen müssen nichtleere Zeichenketten sein. Doppelte Ressourcen-IDs innerhalb eines Ressourcenbereichs sowie ungültige Service-/Child-Strukturen führen zu einem Validierungsfehler.
4. Optionale Produkt-/Gerätemetadaten dürfen fehlen oder null sein.
5. Das vollständige Ergebnis muss erfolgreich als JSON kodierbar sein.
6. Erst nach erfolgreicher Abfrage und Validierung aller ausgewählten Bridges wird gespeichert. Bei einem Fehler bleibt das bisherige gültige Inventory unverändert.
7. Bei einer Teilaktualisierung bleiben die nicht ausgewählten Bridge-Datensätze erhalten; nur die ausgewählten Bridge-Datensätze werden ersetzt.

#### Verbindliche Datentrennung

- Inventory: Hue-Bridge-Ressourcen, Geräte-/Produktmetadaten, Services und Raum-/Zonenmitgliedschaften.
- HueData: technische Beschreibung und Stammdaten der Symcon-Hue-Objekte.
- Native Symcon-Variablen: aktuelle Live-Zustände und Connectivity.
- Keine Zustandsfelder und kein `presence`-Block werden in das Inventory übernommen.
- Die Connectivity-Entscheidung aus Abschnitt 30 bleibt bestehen; die noch vorhandenen Presence-Definitionen im aktiven Bestand werden separat im Rahmen dieser Migration behandelt und nicht als neue Inventory-Anforderung interpretiert.

**Status:** Datenmodell fachlich festgelegt; noch nicht implementiert und noch nicht auf der Symbox getestet.


---

## 33. Arbeitssitzung – 13.12.2026: Testdaten-Repository und Inventory-Laufzeittest

### 33.1 Verbindliche Repository-Trennung

Für die weitere HW20-Entwicklung werden zwei getrennte private GitHub-Repositories verwendet:

- **Produktiver Quellcode:** `autopool123/HW20_Symcon`
  - Enthält Module, gemeinsame Bibliotheken und Projektdokumentation.
  - Dieses Repository wird über die Symcon-Modulverwaltung auf die Symbox übertragen.
  - Keine Entwicklungs-Fixtures oder großen API-Testdaten darin ablegen.
- **Entwicklungs-Testdaten:** `autopool123/HW20_Symcon_Testdata`
  - Enthält große JSON-Beispiele, API-Rohantworten, Inventory-Fixtures, HueData-Beispiele und SSE-Testdaten.
  - Wird nicht als Symcon-Modul installiert und nicht auf die Symbox übertragen.
  - Das Repository ist privat.

Der ChatGPT Codex Connector wurde vom Nutzer für das neue private Repository freigegeben. Der Zugriff wurde anschließend über die GitHub-Anbindung erfolgreich bestätigt; Lesen und Schreiben sind möglich.

### 33.2 Testdatenstruktur

Im Repository `HW20_Symcon_Testdata` wurde folgende Struktur eingerichtet:

- `README.md`: Zweck, Trennung und Regeln für Testdaten.
- `api/`: Hue-API-Rohantworten sowie APIRequest-/APIResponse-Beispiele.
- `inventory/`: normalisierte Inventory-Beispiele.
- `huedata/`: HueData-Beispiele für Geräte und Gruppen.
- `sse/`: SSE-Ereignisse und partielle Updates.

Die Kategorien sind mit eigenen kurzen README-Dateien angelegt. Weitere Fixtures werden nur bei Bedarf ergänzt.

### 33.3 Übertragene APIResponse-Fixture

Die vom Nutzer erzeugte Datei `ApiResponse.json` wurde aus dem Feature-Branch des Quellcode-Repositories in das Testdaten-Repository übertragen:

`HW20_Symcon_Testdata/api/ApiResponse.json`

Die Datei wurde nach dem Transfer erneut aus dem privaten Testdaten-Repository gelesen und als gültiges JSON ausgewertet.

Ergebnis der gespeicherten API-Antwort:

- `ok = true`
- Bridge-Key: `PENTHAUS`
- 41 Devices
- 8 Rooms
- 20 Zones
- keine API-Fehler
- keine doppelten Ressourcen-IDs innerhalb der drei Ressourcenbereiche
- ein Device ohne Light-Service; dies ist ein gültiger und ausdrücklich zu berücksichtigender Fall
- 39 Room-Child-Referenzen und 76 Zone-Child-Referenzen

Die Datei enthält die rohe Hue-API-v2-Struktur mit `product_data`, `metadata`, `services` und `children`. Sie ist noch kein normalisiertes Inventory.

### 33.4 Aufräumarbeiten im Quellcode-Repository

Nach erfolgreicher Übertragung wurden die Testdaten-Dateien aus `HW20_Symcon` entfernt:

- `HW20_HueBridge/tests/fixtures/README.md` vom Feature-Branch
- `tests/fixtures/README.md` vom Feature-Branch
- `tests/fixtures/api/ApiResponse.json` vom Feature-Branch
- `tests/fixtures/README.md` von `main`

Damit enthält `main` keine der für diesen Testdatenbereich angelegten Fixture-Dateien mehr. Der Feature-Branch wurde ebenfalls von diesen Dateien bereinigt. Es wurden bei dieser Aufräumarbeit keine PHP-Dateien verändert.

### 33.5 Inventory-Test auf dem Feature-Branch

Der Feature-Branch `feature/hue-inventory-variable` enthält inzwischen:

- die lesende Methode `FetchBridgeInventory()` für die Ressourcen Device, Room und Zone,
- den temporären Dispatcher-Auftrag `test_fetch_inventory`,
- die Erhöhung von `library.json` auf Build 2, damit der geänderte Modulstand über den Symcon-Modulmanager als neuer Stand erkannt werden kann.

Der Nutzer hat den Feature-Branch lokal aktualisiert und den PHP-Syntaxcheck für `HW20_HueBridge/module.php` ohne gemeldeten Fehler durchgeführt. Der lesende Laufzeittest lieferte die oben beschriebene APIResponse.

Der Test ist ausschließlich lesend: Er fragt die Hue-Ressourcen ab und gibt sie über `APIResponse` zurück. Er speichert noch kein normalisiertes Inventory in `HueInventory`, verändert keine HueData und synchronisiert keine Symcon-Geräteobjekte.

### 33.6 Neue verbindliche Arbeitsweise für größere Datenmengen

- Große JSON-Dateien und Testausgaben werden künftig im privaten Repository `HW20_Symcon_Testdata` abgelegt, nicht im Chat und nicht im produktiven Quellcode-Repository.
- Im Chat wird nur noch der exakte Repository-Pfad und die gewünschte Prüfung genannt.
- Bei jeder Analyse wird die konkrete Datei direkt aus dem Testdaten-Repository gelesen; Dateinamen oder frühere Zusammenfassungen ersetzen nicht die aktuelle Datei.
- Vor der Ablage werden Zugangsdaten, Tokens, Passwörter und private Schlüssel entfernt. Reale IP-Adressen und persönliche Gerätenamen werden soweit möglich anonymisiert.
- Testdaten werden nicht in den Modulordner eingecheckt und gelangen dadurch nicht über den Symcon-Modulupdateweg auf die Symbox.
- Der aktuelle Testdatenstand wird nicht automatisch in `HW20_Symcon` gespiegelt.

### 33.7 Verbindliche Arbeitsregeln für neue Chats

1. Zu Beginn eines neuen HW20-Chats zuerst den aktuellen GitHub-Stand prüfen, insbesondere Branch, HEAD, Projektstatus und betroffene Quellcodedateien.
2. Für produktiven Code ausschließlich `autopool123/HW20_Symcon` verwenden.
3. Für größere Testdaten ausschließlich `autopool123/HW20_Symcon_Testdata` verwenden.
4. Vor jeder PHP-Änderung den konkreten Änderungsvorschlag erläutern und die Zustimmung des Nutzers abwarten.
5. Keine Änderungen auf `main`, solange sie nicht ausdrücklich vereinbart sind. Laufende Entwicklung bleibt auf dem dafür vorgesehenen Feature-Branch.
6. Legacy-Dateien bleiben historische Referenz und werden nicht verändert.
7. Änderungen und Tests erst dann als abgeschlossen dokumentieren, wenn sie im aktuellen Quellcode bzw. durch den jeweiligen Test bestätigt sind.
8. Schrittweise vorgehen und jeweils nur den nächsten abgestimmten Arbeitsschritt bearbeiten.

### 33.8 Nächster konkreter Einstieg

Der erfolgreiche lesende Abruf liegt als Fixture im separaten Testdaten-Repository vor. Als nächstes ist die rohe Hue-API-Antwort systematisch gegen das in Abschnitt 32.9 festgelegte normalisierte Inventory-Datenmodell zu prüfen.

Dabei sind insbesondere die Abbildung von `product_data` und `metadata`, die Erhaltung aller Service-Referenzen, Rooms-/Zones-Children und der gültige Fall eines Devices ohne Light-Service zu untersuchen.

Danach wird der erste Schritt zur Normalisierung und Speicherung abgestimmt. Es erfolgt keine weitere PHP-Änderung ohne vorherige Zustimmung des Nutzers.

**Status:** Repository-Trennung eingerichtet und geprüft; APIResponse-Fixture übertragen und ausgewertet; lesender Inventory-Abruf erfolgreich. Normalisierung, persistente Speicherung und DeviceManager-Synchronisierung sind noch nicht implementiert.


---

## 34. Arbeitssitzung – 13.12.2026: HueInventory-Implementierung und Multi-Bridge-Tests

### 34.1 Implementierungsstand

Auf dem Feature-Branch `feature/hue-inventory-variable` wurde die Normalisierung, Validierung und persistente Speicherung des gemeinsamen Multi-Bridge-Inventories implementiert.

Betroffene Dateien:
- `HW20_HueBridge/module.php`
- `library.json` (Build 3)
- diese Projektdokumentation

Die Implementierung umfasst:
- `NormalizeBridgeInventory()`: Überführung der Hue-API-v2-Ressourcen in das festgelegte Inventory-Schema sowie Struktur- und Duplikatprüfung.
- `UpdateHueInventory()`: Abruf, Normalisierung und Validierung aller ausgewählten Bridges; Speicherung erst nach erfolgreichem Abschluss aller ausgewählten Abrufe.
- Dispatcher-Auftrag `update_inventory`:
  - ohne `bridge`: vollständiger Lauf über alle in `HW20_HUE_BRIDGES` konfigurierten Bridges,
  - mit `bridge`: gezieltes Teil-Update dieser Bridge; nicht ausgewählte Bridge-Datensätze bleiben erhalten.

Die Speicherung erfolgt in der Stringvariable `HueInventory`. HueData und Symcon-Geräteobjekte werden durch diesen Schritt nicht synchronisiert oder verändert.

### 34.2 Laufzeittests und bestätigte Ergebnisse

Der Nutzer hat den Feature-Branch auf die Symbox übernommen und den PHP-Syntaxcheck für `HW20_HueBridge/module.php` erfolgreich ausgeführt.

**Test 1 – gezieltes Update PENTHAUS**
- Auftrag mit `bridge = PENTHAUS` und `update_inventory = true`.
- Die Variable `HueInventory` wurde erfolgreich geschrieben.
- Ergebnis: 41 Devices, 8 Rooms, 20 Zones.
- Die gespeicherte Ausgabe wurde in `HW20_Symcon_Testdata/api/ApiResponse.json` abgelegt und strukturell geprüft.

**Test 2 – erstmaliger vollständiger Aufbau beider Bridges**
- Vor dem Lauf wurde die bestehende `HueInventory`-Variable für den Erstaufbau geleert.
- Auftrag ohne Bridge-Angabe:
  ```json
  {
    "update_inventory": true
  }
  ```
- Die aktuelle Datei `HW20_Symcon_Testdata/api/ApiResponse.json` enthält anschließend:
  - `definitions.bridges`: `SPA`, `PENTHAUS`
  - SPA: 21 Devices, 6 Rooms, 15 Zones
  - PENTHAUS: 41 Devices, 8 Rooms, 20 Zones
- Beide Bridge-Datensätze sind vorhanden; die deklarierten Bridge-Keys stimmen mit den tatsächlichen Schlüsseln unter `bridges` überein.
- Keine doppelten Ressourcen-IDs innerhalb der jeweiligen Ressourcenbereiche.
- Keine fehlenden Pflicht-IDs oder Namen und keine strukturell ungültigen Service-/Child-Referenzen.
- Devices ohne Light-Service wurden erhalten (SPA: 2; PENTHAUS: 1), wie im Datenmodell vorgesehen.

**Bewertung:** Der gezielte PENTHAUS-Lauf und der erstmalige vollständige Multi-Bridge-Aufbau sind auf der Symbox erfolgreich durchgeführt und anhand der gespeicherten Inventory-Ausgabe geprüft. Die DeviceManager-Synchronisierung ist damit ausdrücklich noch nicht getestet.

### 34.3 Offene Aufgaben – nächste Arbeitssitzung

1. **Fehlerfall beim vollständigen Update testen (zurückgestellt):**
   - Test erst in einer späteren Arbeitssitzung durchführen; heute Abend ist dafür vorgesehen.
   - Eine der konfigurierten Bridges (vorgesehen: SPA) während des vollständigen Updates vorübergehend unerreichbar machen, während die andere Bridge erreichbar bleibt.
   - Auftrag: `{"update_inventory": true}`.
   - Erwartung: `ok = false`, `saved = false`; die bestehende `HueInventory`-Variable muss vollständig unverändert bleiben.
   - Vor dem Test den aktuellen Inhalt sichern. Nach dem Test die Bridge wieder verbinden und die Variable erneut auslesen.
   - Keine PHP-Änderung für diesen Test vornehmen.

2. **Bisheriges HueInventory-Script außer Betrieb nehmen und später löschen:**
   - Das bisherige/alte HueInventory-Script darf nach Umstellung auf die neue Inventory-Erzeugung nicht mehr ausgeführt werden.
   - In einer späteren Arbeitssitzung zunächst das konkrete alte Script bzw. dessen Aufruf-/Ereignisverknüpfungen in Symcon eindeutig identifizieren.
   - Ausführung und automatische Auslöser deaktivieren bzw. entfernen, sodass es das neue `HueInventory` nicht mehr überschreiben oder anderweitig beeinflussen kann.
   - Erst nach Prüfung, dass die neue `UpdateHueInventory()`-Funktion den benötigten Ersatz bereitstellt und keine Abhängigkeiten mehr bestehen, das alte Script löschen.
   - Vorher keine Löschung und keine Änderungen an produktiven Symcon-Objekten ohne Abstimmung.

3. **Danach:** Konzept und Umfang der späteren DeviceManager-Synchronisierung aus dem Inventory separat abstimmen. Bis dahin bleiben HueData und Symcon-Objekte von der Inventory-Aktualisierung unberührt.

### 34.4 Verbindlicher Wiedereinstieg

Beim nächsten HW20-Termin zuerst den aktuellen GitHub-Stand auf `feature/hue-inventory-variable` prüfen und diese offenen Aufgaben in der oben genannten Reihenfolge bearbeiten. Keine PHP- oder Symcon-Objektänderungen ohne vorherige Abstimmung.


### 34.5 Nachtrag – vollständige Bestandsprüfung bei Teilaktualisierung

Nach dem ersten Inventory-Lauf wurde `UpdateHueInventory()` um eine vollständige Prüfung des bereits gespeicherten Inventory ergänzt.

Die neue private Methode `ValidateHueInventory()` prüft insbesondere:
- JSON-Objekt und unterstützte Version 1,
- ISO-8601-Zeitstempel in `updated`,
- Definition des Bridge-Mapping-Constants,
- eindeutige Bridge-Key-Liste und Übereinstimmung mit den gespeicherten Bridge-Datensätzen,
- Pflichtfelder der Bridge-Datensätze,
- Devices, Rooms und Zones einschließlich eindeutiger Ressourcen-IDs,
- Service- und Child-Referenzen mit nichtleeren `rid`- und `rtype`-Werten.

Bei einer gezielten Teilaktualisierung wird das vollständige vorhandene Inventory geprüft, bevor nicht ausgewählte Bridge-Datensätze übernommen werden. Ein leeres Inventory bleibt für einen initialen gezielten Aufbau zulässig. Ein vollständiger Neuaufbau benötigt den bisherigen Inhalt nicht und kann ein beschädigtes Inventory ersetzen.

Fehlerantworten der Aktualisierung enthalten einheitlich `ok = false` und `saved = false`. Der Erfolg wird nur gemeldet, wenn `SetValueString()` erfolgreich zurückkehrt.

**Laufzeittest nach dieser Änderung – erfolgreicher gezielter PENTHAUS-Lauf**
- Vorhandenes vollständiges Inventory mit SPA und PENTHAUS wurde als Ausgangspunkt verwendet.
- PENTHAUS wurde gezielt aktualisiert.
- Die Ausgabe enthält weiterhin beide Bridges: SPA mit 21 Devices, 6 Rooms und 15 Zones; PENTHAUS mit 41 Devices, 8 Rooms und 20 Zones.
- Die gespeicherte Ausgabe wurde aus `HW20_Symcon_Testdata/api/ApiResponse.json` gelesen und strukturell geprüft. Es wurden keine doppelten Ressourcen-IDs, fehlenden Pflichtfelder oder ungültigen Referenzen festgestellt.
- Damit ist bestätigt, dass die Bestandsprüfung ein gültiges vorhandenes Inventory akzeptiert und die nicht ausgewählte SPA-Bridge erhält.

**Negativtest – fehlerhafter nicht ausgewählter Bridge-Datensatz**
- Im vorhandenen Inventory wurde testweise der Pflichtwert `bridges.SPA.name` auf einen leeren String gesetzt.
- Anschließend wurde ein gezieltes PENTHAUS-Update ausgeführt.
- Ergebnis:
  ```json
  {
    "ok": false,
    "saved": false,
    "errors": [
      "Vorhandenes HueInventory ist ungültig. Es wurde nichts überschrieben.",
      "Bridge SPA: ungültiges Feld name."
    ]
  }
  ```
- Der Nutzer bestätigte, dass die `HueInventory`-Variable nicht verändert wurde.
- Danach wurde der ursprüngliche SPA-Name `Hue-SPA-002-66` wiederhergestellt.

**Bewertung:** Die vollständige Bestandsprüfung bei Teilaktualisierungen ist auf der Symbox sowohl im Positiv- als auch im Negativfall erfolgreich geprüft. Der Schutz vor dem Überschreiben eines fehlerhaften, nicht ausgewählten Bridge-Datensatzes funktioniert wie vorgesehen.

### 34.6 Merge- und Restprüfungsstatus

PR #1 (`feature/hue-inventory-variable` → `main`) ist zum Zeitpunkt dieses Nachtrags offen und von GitHub als mergefähig gemeldet. Die Änderungen betreffen weiterhin die drei vorgesehenen Dateien: `module.php`, `library.json` und diese Projektdokumentation.

Noch offen:
1. Fehlerfall beim vollständigen Update mit einer nicht erreichbaren konfigurierten Bridge; erwartet wird `ok = false`, `saved = false` und eine unveränderte Inventory-Variable.
2. Altes HueInventory-Script und seine Auslöser identifizieren, außer Betrieb nehmen und erst nach Abhängigkeitsprüfung löschen.
3. Konzept und Umfang der späteren DeviceManager-Synchronisierung abstimmen.

Der Merge nach `main` ist noch nicht erfolgt und benötigt die ausdrückliche Freigabe des Nutzers. Bis dahin bleibt die Entwicklung auf dem Feature-Branch.

### 34.7 Merge nach main und lokaler/Symbox-Stand (13.12.2026)

**Pull Request #1 wurde vom Nutzer erfolgreich gemergt.**

- Pull Request: `Implement validated multi-bridge HueInventory` (#1)
- Quelle: `feature/hue-inventory-variable`
- Ziel: `main`
- Merge-Zeitpunkt laut GitHub: 13.12.2026, 20:39:39 UTC
- Merge-Commit: `54c96d804259c53de84fa5c6a7a14abfac6e4d36`
- Merge-Verfahren: Create a merge commit
- GitHub bestätigt: Pull Request erfolgreich gemergt und geschlossen; 22 Commits wurden in `main` übernommen.

Damit ist der in Abschnitt 34.6 noch als offen beschriebene PR-/Merge-Status überholt. Die dort aufgeführten offenen technischen Aufgaben bleiben bestehen, soweit sie nachfolgend nicht ausdrücklich als erledigt markiert sind.

**Lokales Repository**

Der Nutzer hat das lokale Repository erfolgreich auf den Merge-Stand gebracht:

1. `git fetch origin` hat den neuen Stand von `origin/main` abgerufen.
2. Wechsel von `feature/hue-inventory-variable` auf `main` mit `git switch main`.
3. `git pull --ff-only origin main` wurde erfolgreich als Fast-Forward ausgeführt.
4. Lokaler Stand: `main` auf Merge-Commit `54c96d8`, synchron mit `origin/main`.
5. `git status` bestätigt, dass der Branch aktuell ist. Zwei nicht versionierte lokale Legacy-JSON-Dateien blieben unverändert und wurden weder hinzugefügt noch gelöscht:
   - `HW20_HueBridge/docs/legacy/hue_Capabilities (JSON).json`
   - `HW20_HueBridge/docs/legacy/hue_bridges_contents (JSON).json`

**Symbox / Modulverwaltung**

- In der Symcon-Modulverwaltung wurde der Branch des Repositories `HW20_Symcon` von `feature/...` auf `main` umgestellt.
- Angezeigt werden Version 1.0 und Build 3.
- Eine Aktualisierungsprüfung bot kein Update an.
- Die Variable `HueInventory` ist vorhanden; sie war allerdings bereits vor dem Merge vorhanden und ist daher kein Nachweis dafür, dass der neue PHP-Code auf der Symbox geladen wurde.
- **Der tatsächlich installierte Stand von `HW20_HueBridge/module.php` ist noch nicht mit GitHub-`main` verglichen.** Ob die Symbox bereits exakt den Merge-Commit ausführt, bleibt daher offen. Aus der Branch-Einstellung und der Build-Anzeige allein wird dies nicht abgeleitet.

**Nächster konkreter Schritt**

Den installierten PHP-Code auf der Symbox mit `HW20_HueBridge/module.php` aus GitHub-Branch `main` vergleichen. Als gezieltes Merkmal dient unter anderem die Methode `ValidateHueInventory()`. Erst nach diesem Vergleich entscheiden, ob ein Modulupdate oder ein erneutes Laden erforderlich ist. Keine unnötige Aktualisierung auslösen, solange der installierte Stand nicht geprüft ist.

**Weiterhin offene technische Aufgaben**

1. Vollständigen Update-Fehlerfall testen: Bei einer nicht erreichbaren konfigurierten Bridge muss `ok = false`, `saved = false` zurückkommen und die bestehende Inventory-Variable unverändert bleiben. Dieser Test ist weiterhin nicht durchgeführt.
2. Altes HueInventory-Script und seine Auslöser in Symcon eindeutig identifizieren; zunächst deaktivieren und Abhängigkeiten prüfen. Erst danach über eine Löschung entscheiden.
3. Konzept und Umfang der späteren DeviceManager-Synchronisierung separat abstimmen. Die DeviceManager-Synchronisierung ist nicht Bestandteil des gemergten Inventory-Schritts.

**Wiedereinstieg nach einer Unterbrechung**

Zuerst den aktuellen GitHub-Stand auf `main` prüfen. Der letzte bestätigte Merge-Commit ist `54c96d804259c53de84fa5c6a7a14abfac6e4d36`. Danach den installierten `module.php`-Stand auf der Symbox mit GitHub-`main` vergleichen. Anschließend die offenen Aufgaben aus Abschnitt 34.3/34.7 in Abstimmung mit dem Nutzer fortsetzen. Keine PHP- oder Symcon-Objektänderungen ohne vorherige Zustimmung.

### 34.8 Symbox-Codekontrolle nach dem Merge (13.12.2026)

Der Nutzer hat die installierte Datei `HW20_HueBridge/module.php` über WinSCP auf der Symbox im Editor geöffnet und folgende gezielte Suchen durchgeführt:

- `ValidateHueInventory()`: gefunden.
- `UpdateHueInventory()`: gefunden.
- `update_inventory`: im Dispatcher gefunden.

Zusätzlich wurde die installierte `library.json` ausgelesen. Sie enthält:
- Repository-ID: `{C4127120-21D8-CDD0-0B8F-B3A4CE15C8B3}`
- Name: `HW20_Symcon`
- URL: `https://github.com/autopool123/HW20_Symcon`
- Version: `1.0`
- Build: `3`
- Kompatibilität: Symcon `7.1`

**Bewertung und Grenze der Prüfung**

Die gezielten Funktions- und Dispatcher-Merkmale sowie Build 3 sind auf der Symbox vorhanden. Das ist eine positive inhaltliche Plausibilitätskontrolle und stützt die Annahme, dass der neue Inventory-Code installiert ist. Es wurde jedoch kein vollständiger bytegenauer Vergleich bzw. Prüfsummenvergleich der installierten Dateien mit GitHub-`main` durchgeführt. Der exakte Dateistand ist daher nicht kryptografisch verifiziert. Es wurde bei dieser Kontrolle nichts auf der Symbox verändert.

**Nächster Arbeitsschritt – für den nächsten Termin zurückgestellt**

Der Nutzer hat entschieden, den Fehlerfalltest auf den nächsten Tag zu verschieben. Geplant ist der vollständige Inventory-Update-Aufruf bei vorübergehend nicht erreichbarer konfigurierter Bridge. Erwartung: `ok = false`, `saved = false` und die bestehende `HueInventory`-Variable bleibt vollständig unverändert. Vorher den aktuellen Inhalt sichern; nach dem Test die Bridge wieder erreichbar machen und den Variableninhalt erneut kontrollieren. Keine PHP-Änderung für diesen Test.

**Wiedereinstieg für einen neuen Chat**

1. Zuerst aktuellen GitHub-Stand auf `main` prüfen; letzter bekannter Merge-Commit: `54c96d804259c53de84fa5c6a7a14abfac6e4d36`. Die jüngste Dokumentationsänderung liegt zusätzlich auf `main`.
2. Den dokumentierten Symbox-Prüfstand aus Abschnitt 34.8 berücksichtigen; keine erneute Modulaktualisierung ohne neuen Befund.
3. Mit dem abgestimmten Fehlerfalltest für `UpdateHueInventory()` fortfahren.
4. Danach erst das alte HueInventory-Script und seine Auslöser untersuchen. DeviceManager-Synchronisierung bleibt ein separater späterer Planungspunkt.
5. Schrittweise vorgehen; keine PHP- oder Symcon-Objektänderungen ohne vorherige Zustimmung.

### 35. Lokale PHP-Entwicklungsumgebung eingerichtet (14.12.2026)

Für die weitere HW20-Entwicklung wurde eine lokale PHP-Entwicklungsumgebung unter Windows eingerichtet. Die zugehörigen Repository-Änderungen liegen auf dem separaten Feature-Branch `feature/dev-environment`. Der Branch wurde auf den aktuellen Stand von `origin/main` rebased und anschließend erfolgreich nach GitHub gepusht. Es wurde kein Pull Request erstellt und nichts nach `main` übernommen.

**Werkzeuge und Konfiguration**

- PHP 8.5.12 (NTS, VS17 x64) unter `C:\PHP`.
- PHP-Konfiguration: Erweiterungen `curl`, `fileinfo`, `gd`, `mbstring`, `openssl` und `zip`; Zeitzone `Europe/Berlin`; `memory_limit = 512M`.
- Composer 2.11.4.
- PHPUnit 13.5.2 und PHPStan 2.4.0 als Entwicklungsabhängigkeiten in `require-dev`.
- VS Code mit PHP- und Composer-Unterstützung; der PHP-Interpreter ist auf `C:\PHP\php.exe` eingestellt.
- `.gitignore` schließt `/vendor/` und `/.phpunit.cache/` aus.
- `phpstan.neon` führt PHPStan zunächst auf Level 5 für `HW20_HueBridge/HW20_HueApi.php` und `HW20_HueBridge/HW20_HueDeviceManager.php` aus.

**Prüfstand**

- `composer diagnose` und `composer validate` wurden erfolgreich ausgeführt.
- Die PHPStan-Analyse von `HW20_HueApi.php` verlief ohne Fehler.
- Bei `HW20_HueDeviceManager.php` verbleiben PHPStan-Meldungen, überwiegend zu nicht aufgelösten IP-Symcon-Laufzeitfunktionen und -Konstanten. Die Ergänzung entsprechender Symcon-Stubs wurde vorerst zurückgestellt.
- PHPUnit 13.5.2 ist installiert. Der erste HW20-spezifische Unit-Test für `HW20_HueApi.php` wurde erfolgreich ausgeführt: 9 Tests, 32 Assertions, keine Fehler.
- Im Rahmen der Einrichtung wurde nach ausdrücklicher Abstimmung eine redundante Nullprüfung in `HW20_HueDeviceManager.php` entfernt: `$ExistingValue !== null` war nach der vorherigen Verwendung von `?? ''` überflüssig. Darüber hinaus war dies keine funktionale Erweiterung des Moduls.

**Git-Stand**

- Lokaler Arbeitsbranch: `feature/dev-environment`.
- Entwicklungs-Commit nach dem Rebase: `96abf43` – `Add local PHP development environment`.
- Der Branch wurde erfolgreich nach `origin/feature/dev-environment` gepusht; das lokale Tracking ist eingerichtet.
- Der Feature-Branch enthält den damaligen aktuellen Stand von `origin/main` sowie den Entwicklungs-Commit. Der lokale Branch `main` wurde nicht aktualisiert oder verändert.
- Es besteht noch kein Pull Request; ein Merge nach `main` erfolgt erst nach Prüfung und ausdrücklicher Abstimmung.
- Zwei lokale Legacy-JSON-Dateien unter `HW20_HueBridge/docs/legacy/` blieben untracked und wurden nicht übertragen:
  - `hue_Capabilities (JSON).json`
  - `hue_bridges_contents (JSON).json`

**Noch offen / Grenzen**

1. PHPUnit-Tests schrittweise auf weitere geeignete HW20-Komponenten ausweiten.
2. PHPStan-Unterstützung für IP-Symcon-Laufzeitfunktionen bei Bedarf später gezielt ergänzen.
3. Die lokale Installation von PHP, Composer und VS-Code-Erweiterungen ist nicht vollständig durch die Repository-Dateien reproduzierbar; auf einem weiteren Rechner müssen die Werkzeuge separat eingerichtet werden.

**Wiedereinstieg**

Vor weiteren HW20-Änderungen zuerst den aktuellen GitHub-Stand prüfen. Für die lokale Entwicklungsumgebung auf `feature/dev-environment` weiterarbeiten. Änderungen zunächst lokal committen und nach GitHub pushen. Einen Pull Request nach `main` erst nach gemeinsamer Prüfung und ausdrücklicher Zustimmung erstellen bzw. mergen. Die nächste fachliche HW20-Aufgabe bleibt der in Abschnitt 34.8 beschriebene Fehlerfalltest für das vollständige HueInventory-Update bei vorübergehend nicht erreichbarer konfigurierter Bridge. Keine PHP- oder Symcon-Objektänderungen ohne vorherige Zustimmung.

### 36. Projektstand nach Merge der Entwicklungsumgebung und Fortsetzung der Teach-Funktionen (15.12.2026)

Dieser Abschnitt aktualisiert den Wiedereinstieg aus Abschnitt 35. Die dort genannten früheren Branch- und Aufgabenstände sind insoweit historisch; für den aktuellen Stand gelten die folgenden Angaben.

#### 36.1 Merge der Entwicklungsumgebung nach main

Der Pull Request für die lokale PHP-Entwicklungsumgebung und die Hue-API-Tests wurde erfolgreich nach `main` übernommen.

- Merge-Commit auf `main`: `54c22c0eb190e8c16b273dee3bf0cf5a03a074f1`
- Feature-Commit: `1296109806764097cd6f78e7d5c62b40fc4f0636`
- Der Feature-Commit ist Bestandteil des Merge-Commits.
- Der Feature-Branch `feature/dev-environment` bleibt für die weitere abgestimmte Entwicklung bestehen.
- Der lokale Branch `main` wurde anschließend mit `origin/main` synchronisiert.
- Die beiden lokalen, nicht versionierten Legacy-JSON-Dateien unter `HW20_HueBridge/docs/legacy/` bleiben unangetastet und dürfen nicht versehentlich eingecheckt oder gelöscht werden.

Damit ist die in Abschnitt 35 beschriebene Aussage, es gebe noch keinen Pull Request und keinen Merge nach `main`, überholt.

#### 36.2 Entwicklungsumgebung und bisherige Prüfungen

Die in Abschnitt 35 dokumentierte Umgebung bleibt die Grundlage der weiteren Arbeit:

- PHP CLI 8.5.12 unter `C:\PHP\php.exe`
- Composer 2.11.4
- PHPUnit 13.5.2
- PHPStan 2.4.0
- VS Code mit dem Workspace des vollständigen HW20-Projekts
- Symcon-Stubs als Git-Submodul unter `tools/SymconStubs`

Der bisherige PHPUnit-Lauf war erfolgreich: **9 Tests, 32 Assertions**. PHPStan lief für `HW20_HueApi.php` ohne Fehler; bei `HW20_HueDeviceManager.php` bestehen weiterhin Meldungen, überwiegend wegen nicht aufgelöster IP-Symcon-Laufzeitfunktionen und -Konstanten. Die Ergänzung passender Stubs bleibt eine mögliche spätere Verbesserung und ist keine Voraussetzung für den nächsten Teach-Schritt.

Die Entwicklungsumgebung soll bei der weiteren Arbeit aktiv genutzt werden:
- Quellcode lokal in VS Code untersuchen und bearbeiten.
- PHP-Syntaxprüfung sowie PHPStan für die jeweils betroffenen Dateien ausführen.
- Vorhandene PHPUnit-Tests vor und nach einer Änderung ausführen und gezielt erweitern.
- Änderungen nachvollziehbar und schrittweise auf dem Feature-Branch halten.

Die tatsächliche Installation und Aktivierung einzelner VS-Code-Erweiterungen ist bei Bedarf lokal zu prüfen; aus der bloßen Repository-Konfiguration wird keine vollständige Einrichtung abgeleitet.

#### 36.3 Symbox-Kurzprüfung nach der Synchronisierung

Nach der Aktualisierung des Moduls über IP-Symcon Module Control wurde ein gezielter, lesender API-Aufruf ausgeführt:

```json
{
  "bridge": "PENTHAUS",
  "method": "GET",
  "resource": "/clip/v2/resource/bridge"
}
```

Ergebnis:
- `ok = true`
- `http_code = 200`
- Die Bridge-Ressource wurde erfolgreich zurückgegeben.

**Bewertung:** Der Test bestätigt, dass das Modul nach der Synchronisierung grundsätzlich noch mit der Hue Bridge kommuniziert. Es war ausdrücklich nur eine kurze Funktionskontrolle und keine erneute vollständige Testreihe oder ein bytegenauer Vergleich aller installierten Dateien.

#### 36.4 Aktuelle Entwicklungsrichtung: Teach-Funktionen

Der Nutzer hat entschieden, die weitere Arbeit zunächst bei den Teach-Funktionen fortzusetzen und den vollständigen HueInventory-Fehlerfalltest zurückzustellen.

Während der Teach-Entwicklung sollen noch fehlende Funktionen aus den früheren Skripten sukzessive in das Modul übernommen werden. Grundlage bleibt die vorhandene Legacy-Gegenüberstellung in Abschnitt 24. Eine neue vollständige Migrationsmatrix wird nicht erstellt. Es wird jeweils geprüft, welche noch fehlende Legacy-Funktion fachlich zum gerade bearbeiteten Teach-Schritt gehört und in welche bestehende Klasse sie gemäß Architektur gehört.

Die Architekturgrenzen aus Abschnitt 24.4 bleiben verbindlich:

- `HW20_HueApi`: Kommunikation mit der Hue Bridge.
- `HW20_HueDeviceManager`: HueData sowie Geräte- und Gruppenzustände, Normalisierung und Übertragung.
- `HW20_HueEventProcessor`: Normalisierung eingehender SSE-Ereignisse.
- `HW20_TeachManager`: Teach-Orchestrierung, frisches Auslesen der Teilnehmerzustände und Szenenspeicherung.

Funktionen werden in fachlich passende bestehende Klassen integriert. Es werden nicht allein wegen der Legacy-Migration zusätzliche Manager-Klassen angelegt.

#### 36.5 Nächster konkreter Prüfschritt

Als nächstes wird der vollständige Ablauf von `HW20_TeachManager::TeachHueScene()` auf dem aktuellen GitHub-Stand untersucht.

Dabei sind insbesondere zu prüfen:

1. vollständiger Ablauf der Methode und ihrer aufgerufenen Funktionen;
2. Verarbeitung und Übernahme der Hue-Teilnehmerzustände;
3. Verarbeitung der KNX-Teilnehmer und der Struktur `otherObjects`;
4. Fehlerbehandlung und Verhalten bei nur teilweise lesbaren Teilnehmerzuständen;
5. Reihenfolge und Absicherung der Szenenspeicherung einschließlich Datei und Symcon-Stringvariable;
6. Abgleich mit den bereits dokumentierten Entscheidungen in den Abschnitten 12–16 sowie den Architekturvorgaben in Abschnitt 24.4.

Die aktuelle Implementierung ist vor der Bewertung erneut direkt aus GitHub zu lesen. Die bisherige Chat-Zusammenfassung ersetzt keine Prüfung des aktuellen Quellcodes.

**Für diesen ersten Schritt sind ausdrücklich noch keine Codeänderungen vorgesehen.** Nach der Untersuchung wird der Befund dargestellt und ein kleiner, konkreter nächster Entwicklungsschritt vorgeschlagen. Eine Umsetzung erfolgt erst nach ausdrücklicher Zustimmung des Nutzers.

#### 36.6 Zurückgestellte Aufgaben und verbindliche Arbeitsweise

Der vollständige HueInventory-Update-Fehlerfall bei vorübergehend nicht erreichbarer konfigurierter Bridge bleibt offen und wird zu einem späteren Zeitpunkt wieder aufgenommen. Erwartetes Verhalten bleibt: `ok = false`, `saved = false` und die bestehende `HueInventory`-Variable bleibt vollständig unverändert.

Für die weitere HW20-Arbeit gelten unverändert folgende Regeln:

- Vor jeder Codearbeit zuerst den aktuellen GitHub-Stand und die betroffenen Dokumentationsabschnitte prüfen.
- Auf dem abgestimmten Feature-Branch arbeiten; `main` bleibt ohne gesonderte ausdrückliche Freigabe unangetastet.
- Vor jeder Codeänderung zunächst Befund, Ziel und konkreten Änderungsvorschlag erläutern.
- Erst nach ausdrücklicher Zustimmung des Nutzers Änderungen durchführen.
- Keine produktiven Symcon-Objekte, Dateien oder Einstellungen ohne vorherige Abstimmung verändern.
- Bestehende lokale Legacy-Dateien nicht versehentlich hinzufügen, überschreiben oder löschen.
- Schrittweise arbeiten und bereits abgeschlossene Prüfungen nicht ohne sachlichen Grund wiederholen.

**Wiedereinstieg nach einer Unterbrechung:** Aktuellen GitHub-Stand prüfen, die lokale Entwicklungsumgebung auf `feature/dev-environment` verwenden und mit der reinen Quellcodeprüfung von `TeachHueScene()` gemäß Abschnitt 36.5 beginnen. Noch keine Codeänderung vornehmen.

### 37. TeachHueScene – erfolgreicher Symbox-Persistenztest (15.12.2026)

Die geänderte Implementierung von `HW20_TeachManager::TeachHueScene()` wurde nach dem lokalen Test auf der Symbox über den Modul-Branch `feature/dev-environment` installiert. Die installierte Datei wurde anschließend anhand der neuen Ergebnisfelder `variable_saved`, `backup_saved`, `file_saved`, `persistence` und `warnings` kontrolliert.

**Verwendete Testobjekte**

- Hue-Bridge: `PENTHAUS`, Bridge-ID `51040`
- Szenenvariable: `HW20_Szenen_Test`, Variablen-ID `25905`
- Gruppe: `HW20_Testgruppe2`, Gruppen-ID `58879`
- Szene: `WohnzimmerEin`, Slot `1`

Produktive Szenenvariablen wurden bei diesem Test nicht verwendet.

**Ausgangslage**

- Die Symcon-Stringvariable enthielt die Szene mit `otherObjects[0].status = false` und `last_save = 2026-12-11 17:08:34`.
- Die bestehende Szenendatei `/var/lib/symcon/user/MyScenes/HW20_Szenen_Test_25905.json` war vorhanden.
- Für die Testszene waren bereits fünf Backups im Backup-Verzeichnis vorhanden.

**Durchführung und Ergebnis**

Der Teach-Aufruf wurde am 15.12.2026 ausgeführt. Die Rückmeldung lautete:

- Status: `OK`
- Meldung: `Hue-Teach erfolgreich abgeschlossen: 2 Teilnehmer aktualisiert.`
- Aktualisiert: 2
- Übersprungen: 0

Anschließend wurden die Speicherstände kontrolliert:

1. **Symcon-Variable:** `last_save` wurde auf `2026-12-15 21:45:15` aktualisiert. Der Zustand von `otherObjects[0].status` wechselte von `false` auf `true`.
2. **Szenendatei:** Die JSON-Datei wurde aktualisiert. `meta.created` blieb auf `2026-12-11 17:02:13` erhalten; `meta.last_modified` wurde auf `2026-12-15 21:45:15` gesetzt. Die Datei enthält den neuen Szenenzustand.
3. **Backup:** Das vorherige Dateiformat und der alte Szenenzustand wurden im Backup erhalten. Das geprüfte Backup enthielt weiterhin `otherObjects[0].status = false` sowie den vorherigen Zeitstempel `2026-12-11 17:08:34`.
4. **Backup-Rotation:** Der Nutzer bestätigte, dass die Backup-Prüfung vollständig passte; die Begrenzung auf maximal fünf Backups blieb eingehalten.

**Bewertung**

Der normale Erfolgsweg der neuen Persistenzreihenfolge ist auf der Symbox erfolgreich geprüft: Die Symcon-Variable wurde aktualisiert, die bestehende Szenendatei wurde gesichert und anschließend die neue Dateispiegelung geschrieben. Die Metadaten `created` blieben erhalten und `last_modified` wurde erneuert.

Dieser Test belegt den regulären Erfolgsfall. Die gezielten Fehlerfälle – insbesondere Backup-Schreibfehler und Szenendatei-Schreibfehler nach erfolgreicher Variablenaktualisierung sowie ein Fehler beim Aktualisieren der Symcon-Variable – sind damit noch nicht getestet.

**Nächster Schritt**

Vor einem Fehlerfalltest zunächst die Testdatei und den aktuellen Stand der Testvariable sichern. Danach kontrolliert den Backup-Schreibfehler simulieren und prüfen, dass:
- der Teach wegen des erfolgreichen Variablenupdates erfolgreich bleibt;
- `variable_saved = true` und `backup_saved = false` gemeldet werden;
- die bisherige Szenendatei unverändert bleibt;
- die Persistenzwarnung ausgegeben wird.

Die Simulation darf ausschließlich die oben genannten Testobjekte und deren Testdateien betreffen. Keine produktiven Szenen oder produktiven Verzeichnisse verändern.

### 38. Sichere Hue-Steuerung – gemeinsame Versorgungsorchestrierung (16.12.2026)

In der Abstimmung zur Übernahme der bisherigen Legacy-Versorgungssteuerung in das aktuelle Modul wurde folgendes Datenmodell und Verhalten verbindlich festgelegt.

#### 38.1 Einheitliches Datenmodell

Die bisherige einzelne Struktur `power_supply` wird konzeptionell durch das Array `power_supplies` ersetzt. Das Array wird sowohl in der HueData einzelner Lichtobjekte als auch in der HueData von Gruppen und Zonen geführt.

Jeder Eintrag enthält:
- `symcon_id`: Objekt-ID der zu schaltenden Symcon-Versorgungsvariable;
- `switch_allowed`: individuelle Freigabe für EIN und/oder AUS.

Eine einzelne Lampe benötigt dafür kein eigenes Symcon-Geräteobjekt. Die Versorgungen werden am tatsächlich verwendeten steuerbaren Symcon-Objekt konfiguriert. Bei Einzellichtsteuerung enthält das Array typischerweise einen Eintrag; bei Gruppen/Zonen können mehrere Versorgungen eingetragen sein.

Die Bitmasken bleiben unverändert:
- `0`: weder EIN noch AUS erlaubt;
- `1`: EIN erlaubt;
- `2`: AUS erlaubt;
- `3`: EIN und AUS erlaubt.

#### 38.2 Verbindliches Schaltverhalten

Die Versorgungen werden einzeln und unabhängig voneinander bearbeitet:
1. Jede Versorgung wird separat geprüft und ihre eigene Freigabe ausgewertet.
2. Nicht freigegebene Schaltvorgänge werden übersprungen und im Ergebnis ausgewiesen.
3. Fehler beim Prüfen oder Schalten einer Versorgung werden erfasst; die übrigen Array-Einträge werden trotzdem weiterbearbeitet.
4. Ein Fehler oder eine fehlende Freigabe bei einer Versorgung verhindert nicht die Bearbeitung der anderen Versorgungen.
5. Beim Einschalten werden zuerst alle freigegebenen Versorgungen bearbeitet; nach einer einmaligen Stabilisierungszeit wird der Hue-Safe-Befehl unabhängig von einzelnen Versorgungsfehlern ausgeführt.
6. Beim Ausschalten wird zuerst der Hue-Safe-Befehl ausgeführt. Die Versorgungen werden erst danach und nur bei erfolgreichem Hue-Ergebnis ausgeschaltet, damit eine möglicherweise noch eingeschaltete Lampe nicht vorzeitig stromlos wird.
7. Die Rückmeldung trennt die Einzelergebnisse der Versorgungen vom Hue-Ergebnis. Fehlerhafte Versorgungsschaltversuche dürfen nicht als erfolgreich ausgewiesen werden.

#### 38.3 Vorgesehene Modularchitektur

Einzellicht und Gruppe/Zone sollen dieselbe übergeordnete Power-Steuerungslogik verwenden. Diese liest die HueData des angeforderten Symcon-Objekts, verarbeitet dessen `power_supplies`-Array und ruft danach abhängig vom Objekttyp `SetLightSafe()` oder `SetZoneSafe()` auf.

Die vorhandenen Safe-Funktionen bleiben für die Hue-spezifische Validierung und Steuerung zuständig. Die Versorgungsorchestrierung wird nicht in diese Funktionen eingebaut.

#### 38.4 Umsetzungsstand

Die Architekturentscheidung wurde zunächst dokumentiert. Die anschließende Implementierung ist in Abschnitt 39 festgehalten. Die Abschnitte 38.1 bis 38.3 beschreiben weiterhin das fachlich beschlossene Datenmodell und Verhalten; die konkrete Implementierung und ihr noch offener Teststatus stehen in Abschnitt 39.

### 39. Gemeinsame Power-Orchestrierung in der Hue-Steuerung implementiert (16.12.2026)

Die aktuelle Implementierung wurde auf Basis der Architekturentscheidung aus Abschnitt 38 erweitert.

**Geänderte Dateien**
- `HW20_HueControlManager.php`: neue öffentliche Wrapper `SetLightPowerSafe()` und `SetZonePowerSafe()`; gemeinsame interne Orchestrierung; Verarbeitung der `power_supplies`-Einträge mit individueller Berechtigungsprüfung, Einzelstatus und Fehlerfortsetzung.
- `module.php`: Die bestehenden API-Kommandos `set_light_safe` und `set_zone_safe` leiten jetzt über die Power-Wrapper. Die API-Kommandonamen bleiben kompatibel.
- Die bereits im aktuellen Branch vorhandenen Änderungen an `HW20_Definitions.php` und `HW20_HueDeviceManager.php` wurden geprüft und beibehalten. Sie enthalten das neue Array, die Migration der bisherigen Geräte-Einzelstruktur und die Normalisierung für Geräte sowie Gruppen/Zonen.

**Implementierte Reihenfolge**
- Einschalten: Versorgungen einzeln bearbeiten, nach Einschaltanforderungen einmalig 2 Sekunden stabilisieren, danach Hue-Safe-Befehl ausführen. Fehler einzelner Versorgungen verhindern den Hue-Befehl nicht.
- Ausschalten: Hue-Safe-Befehl zuerst. Nur bei erfolgreichem Hue-Ergebnis werden anschließend die Versorgungen bearbeitet und gegebenenfalls ausgeschaltet.
- Nicht freigegebene Schaltvorgänge werden als `not_allowed` ausgewiesen und übersprungen. Fehlerhafte Einträge werden separat gemeldet; weitere Einträge werden trotzdem bearbeitet.
- Die API-Antwort enthält getrennte Felder für `power_supplies`, `hue`, `hue_ok` und `power_supplies_ok`. Das oberste `ok` ist nur dann true, wenn Hue und Versorgungsergebnis erfolgreich sind.

**Noch nicht abgeschlossen / zu prüfen**
- PHP-Syntaxprüfung sowie PHPStan- und PHPUnit-Läufe.
- Funktionale Tests mit Testvariablen: leeres Array, mehrere Versorgungen, unterschiedliche Freigaben, bereits richtiger Zustand, ungültige Referenz und Fehler eines einzelnen RequestAction bei weiterlaufender Verarbeitung.
- Test der Hue-Steuerung trotz fehlgeschlagener Versorgung beim Einschalten.
- Test, dass beim Ausschalten bei fehlgeschlagenem Hue-Befehl keine Versorgung ausgeschaltet wird.
- Kontrolle, dass Legacy-`power_supply`-Daten beim nächsten HueData-Normalisierungslauf korrekt nach `power_supplies` migriert werden.

**Ursprünglicher Teststatus:** Zum Zeitpunkt der Implementierung waren die funktionalen Symbox-Tests noch offen. Der anschließend erfolgreiche Einzellichttest über APIRequest ist in Abschnitt 40.4 dokumentiert. Die Zonenprüfung und die übrigen Fehlerfalltests stehen weiterhin aus.

### 40. Architekturentscheidung: gemeinsame Fachlogik, direkte interne Aufrufe und externe APIRequest-Schnittstelle (16.12.2026)

In der Abstimmung zur weiteren Scene-/Apply-Integration wurde die Aufgabentrennung zwischen internen Modulaufrufen und der externen Aufrufschnittstelle verbindlich festgelegt.

#### 40.1 Grundprinzip

Die Fachlogik wird genau einmal in den zuständigen Manager- und Control-Funktionen implementiert. Mehrere Aufrufwege dürfen dieselbe Funktion nutzen, sollen aber nicht miteinander vermischt werden:

- **Interne Modulabläufe:** Scene Apply und andere interne Abläufe rufen die zuständigen Funktionen direkt auf.
- **Externe Aufrufer:** Separate Symcon-Skripte, andere Module und Automatisierungen können freigegebene Funktionen über `APIRequest` / `RequestAction()` auslösen.
- **Tests und Diagnose:** Einzelne Funktionen können unabhängig vom Scene-Ablauf gezielt über `APIRequest` getestet werden.

#### 40.2 Begründung

Ein interner Aufruf über `APIRequest` wäre ein unnötiger Umweg. Er würde einen internen Auftrag zunächst als JSON serialisieren, über `RequestAction()` an den Dispatcher übergeben, dort erneut validieren und an die Fachfunktion weiterleiten. Das Ergebnis müsste anschließend zusätzlich aus `APIResponse` gelesen und dekodiert werden.

Für interne Abläufe bringt diese zusätzliche Schicht keinen fachlichen Nutzen und verursacht vermeidbare Verarbeitungsschritte sowie unnötige Kopplung an das externe Schnittstellenformat. Der direkte Methodenaufruf ist klarer, effizienter und leichter nachvollziehbar.

Die externe Schnittstelle bleibt trotzdem ausdrücklich erwünscht: Sie ermöglicht die gezielte Steuerung von außen und unabhängige Tests, ohne die interne Architektur auf diesen Aufrufweg festzulegen.

#### 40.3 Verbindliche Regeln

1. Fachlogik wird nicht im API-Dispatcher dupliziert. Der Dispatcher prüft und normalisiert den Auftrag und delegiert an die zuständige Funktion.
2. Interne Abläufe rufen Manager-/Control-Funktionen direkt auf.
3. Externe Aufrufer verwenden `APIRequest` und erhalten das Ergebnis über `APIResponse`.
4. Beide Aufrufwege müssen dieselbe Fachfunktion und damit dasselbe Verhalten verwenden.
5. Für die Scene-/Apply-Verarbeitung bedeutet dies insbesondere: Soll eine Szene eine Lampe oder Gruppe einschließlich ihrer Stromversorgungen schalten, ruft sie direkt `SetLightPowerSafe()` bzw. `SetZonePowerSafe()` im `HW20_HueControlManager` auf. Ein künstlicher interner APIRequest wird nicht erzeugt.

#### 40.4 Funktionstest am 16.12.2026

Die neue Power-Steuerung wurde unabhängig von Scene Apply über die externe `APIRequest`-Schnittstelle getestet.

- Testobjekt: Lampe `Wzi-Lichtband Ost Nemo 01`, Symcon-Objekt-ID `55412`.
- Zugeordnete Versorgung: Symcon-Objekt-ID `39812`.
- HueData wurde für den Test von `power_supply` auf das neue Array `power_supplies` umgestellt.
- Der Auftrag `set_light_safe` wurde über `APIRequest` ausgelöst.
- Der Benutzer bestätigte, dass Versorgung und Hue-Lampe korrekt eingeschaltet wurden.

Damit ist der Aufrufweg über APIRequest für diesen konkreten Einschaltfall erfolgreich getestet. Die direkte Einbindung derselben Power-Wrapper in die Scene-/Apply-Verarbeitung ist davon getrennt und bleibt ein eigener Implementierungsschritt.

**Wichtig:** Dieser Test bestätigt nicht bereits die vollständige Scene-/Apply-Integration und ersetzt auch nicht die noch ausstehenden Fehlerfalltests der Power-Orchestrierung.

### 41. Nächster Arbeitsschritt und Chat-Übergabe: Zonensteuerung testen (16.12.2026)

Der bisherige Funktionstest der neuen Power-Orchestrierung wurde ausschließlich mit einer einzelnen Hue-Lampe durchgeführt (siehe Abschnitt 40.4). Die Versorgung und die Lampe `Wzi-Lichtband Ost Nemo 01` (Symcon-Objekt-ID `55412`) wurden über `APIRequest` erfolgreich eingeschaltet.

**Als nächstes ist die Gruppen-/Zonensteuerung zu testen.** Der erfolgreiche Einzellichttest darf nicht als Nachweis für die Zonensteuerung gewertet werden.

#### 41.1 Geplanter nächster Test

- Testzone: `Z-WziDeckeQLights`
- Symcon-Objekt-ID: `20904`
- Bridge: `PENTHAUS`
- Hue-Resource-ID: `d48835aa-435e-495e-af5c-aa482549c895`
- Grouped-Light-ID: `ac2f86b5-7630-492f-a2ad-cfd9c6659884`

Vor dem Schaltversuch zunächst die aktuelle HueData der Zone prüfen. Insbesondere feststellen, ob und welche Stromversorgungen in `power_supplies` für die Zone hinterlegt werden müssen. Die Zone nicht ungeprüft schalten und keine Versorgung allein aufgrund der Lampenzugehörigkeit automatisch übernehmen.

Danach die Zonensteuerung gezielt über `APIRequest` mit dem bestehenden Kommando `set_zone_safe` testen. Dabei die tatsächliche APIResponse kontrollieren und – soweit die Testkonfiguration es zulässt – Einschalt- und Ausschaltverhalten einschließlich der Reihenfolge von Hue und Versorgung prüfen.

#### 41.2 Danach

1. Ergebnis des Zonentests dokumentieren.
2. Falls der Zonentest erfolgreich ist, die noch offenen Fehlerfalltests der Power-Orchestrierung priorisieren.
3. Anschließend die direkte Verwendung von `SetLightPowerSafe()` bzw. `SetZonePowerSafe()` in der Scene-/Apply-Verarbeitung untersuchen und implementieren. Dabei keinen internen Umweg über `APIRequest` / `RequestAction()` einbauen.
4. Die externe `APIRequest`-Schnittstelle bleibt als unabhängiger Zugang für externe Skripte, Automatisierungen, Tests und Diagnose erhalten.

#### 41.3 Wiedereinstieg im nächsten Chat

Aktuellen GitHub-Stand auf Branch `feature/dev-environment` prüfen. Mit Abschnitt 41.1 beginnen: zuerst die HueData der Testzone `Z-WziDeckeQLights` (Objekt-ID `20904`) prüfen, dann den passenden Zonentest über `APIRequest` vorbereiten. Nicht erneut den bereits erfolgreichen Einzellichttest durchführen. Keine Codeänderung ohne vorherige Prüfung und ausdrückliche Abstimmung.

**Synchronisierung:** Nach der Dokumentationsänderung den lokalen Branch `feature/dev-environment` per Git Pull aktualisieren. Anschließend das Modul über die IP-Symcon-Modulverwaltung synchronisieren. Es wurden für diesen Dokumentationsschritt keine PHP-Dateien geändert.



### 42. Vereinheitlichung der sicheren Hue-Steuerung für Lampen, Räume und Zonen (17.12.2026)

Die sichere Steuerung wurde auf dem Feature-Branch strukturell vereinheitlicht.

#### 42.1 Verbindliche Zielarchitektur

- `SetPowerSafe(ObjectID, Settings)` ist der gemeinsame öffentliche Einstieg für die sichere Steuerung einschließlich Versorgungsspannungen.
- Die Zielart wird aus der `HueData` des Zielobjekts bestimmt.
- Einzelne Geräte werden anhand ihres `light_rid` an `SetLightSafe()` übergeben.
- Gruppen werden anhand `resource_type = room` oder `zone` an `SetRoomOrZoneSafe()` übergeben.
- `SetLightSafe()` bleibt die Fachmethode für eine einzelne Lampe.
- `SetRoomOrZoneSafe()` behandelt Hue-Räume und Hue-Zonen gemeinsam.

Es wird keine zusätzliche Managerklasse eingeführt.

#### 42.2 Gemeinsame Raum-/Zonenbehandlung

Die fachliche Behandlung von Hue-Räumen und Hue-Zonen ist identisch: Die enthaltenen Lampen werden aufgelöst, ihre Fähigkeiten geprüft und der Befehl wird über die zugehörige `grouped_light`-Ressource geschrieben.

Die unterschiedliche Hue-API-Struktur wird ausschließlich bei der Teilnehmerauflösung berücksichtigt:

- Räume enthalten üblicherweise `device`-Referenzen. Diese werden über die Device-Services auf die zugehörigen `light`-Ressourcen aufgelöst.
- Zonen enthalten üblicherweise direkte `light`-Referenzen.
- Beide Referenztypen werden von der gemeinsamen Methode unterstützt.

Die bestehende Prüfung der Lampenfähigkeiten sowie die Behandlung von `InhibitLimits`, gemeinsamen Helligkeitsgrenzen und Mirek-Bereichen bleibt Bestandteil der Gruppensteuerung.

#### 42.3 Gemeinsame Versorgungsspannungs-Orchestrierung

Die Versorgungsspannungslogik ist unabhängig davon, ob das Ziel eine einzelne Lampe, ein Raum oder eine Zone ist. Sie liest die Versorgungseinträge ausschließlich aus der `power_supplies`-Liste der HueData des Zielobjekts.

Mehrere Versorgungseinträge werden einzeln verarbeitet. Jeder Eintrag enthält:
- `symcon_id`: ID der Symcon-Schaltvariable
- `switch_allowed`: Schaltfreigabe als Bitmaske (1 = Einschalten, 2 = Ausschalten, 3 = beides, 0 = keines)

Die Reihenfolge bleibt unverändert:
- Einschalten: freigegebene Versorgungen anfordern, einmalig 2 Sekunden stabilisieren, anschließend Hue-Befehl ausführen.
- Ausschalten: zuerst Hue ausschalten; Versorgungen nur nach erfolgreichem Hue-Ergebnis ausschalten.
- Fehler eines einzelnen Versorgungseintrags verhindern nicht die Verarbeitung der übrigen Einträge. Versorgungsschaltfehler verhindern nach der bestehenden Festlegung nicht den Hue-Befehl.

#### 42.4 API und Rückwärtskompatibilität

Für neue externe Aufrufer steht das generische Kommando `set_power_safe` mit `object_id` und `settings` zur Verfügung. Die bestehende externe Schnittstelle `set_zone_safe` bleibt erhalten und delegiert über den bisherigen Wrapper an die neue gemeinsame Steuerung. Ebenso bleiben `SetZonePowerSafe()` und `SetLightPowerSafe()` als kompatible Wrapper erhalten; die Fachentscheidung erfolgt zentral in `SetPowerSafe()`.

Interne Abläufe wie Scene Apply sollen die Fachmethoden direkt aufrufen und keinen internen Umweg über `APIRequest` / `RequestAction()` verwenden (siehe Abschnitt 40).

#### 42.5 Geänderte Dateien und Teststatus

Geändert auf `feature/dev-environment`:
- `HW20_HueBridge/HW20_HueControlManager.php`
- `HW20_HueBridge/module.php`

Die Gruppen-/Zonenversorgung wurde im praktischen Symcon-Test bereits als funktionierend bestätigt. Die neue gemeinsame Raum-/Zonenauflösung und der neue generische API-Einstieg sind mit dieser Bestätigung jedoch noch nicht vollständig getestet. PHP-Syntaxprüfung, PHPUnit sowie gezielte Symbox-Tests für Raum, Zone, Einzellicht und mehrere Versorgungseinträge sind vor dem produktiven Einsatz noch durchzuführen.

#### 42.6 Nächster Schritt: Prüfung und Tests vor Scene Apply

1. Geänderte PHP-Dateien lokal aus GitHub aktualisieren.
2. PHP-Syntaxprüfung und vorhandene PHPUnit-Suite ausführen.
3. Bestehenden Einzellicht- und Zonentest wiederholen und zusätzlich einen Hue-Raum testen.
4. Mehrere Versorgungseinträge einschließlich unterschiedlicher `switch_allowed`-Freigaben prüfen.
5. API-Kompatibilität von `set_zone_safe` und den neuen Aufruf über `set_power_safe` kontrollieren.
6. Erst danach die direkte Einbindung in Scene Apply umsetzen.

**Wiedereinstieg nach einem Chat-Abbruch:** Auf `feature/dev-environment` den aktuellen GitHub-Stand prüfen, lokale Dateien aktualisieren und mit Abschnitt 42.6 beginnen. `main` bleibt unangetastet. Keine produktiven Symcon-Änderungen ohne vorherige Abstimmung.

### 43. Verbindliche Einschränkung: Hue-Räume sind von Teach und Apply ausgeschlossen (17.12.2026)

In der Abstimmung zur weiteren Scene-/Apply-Entwicklung wurde verbindlich festgelegt:

#### 43.1 Unterstützte Teilnehmer

Für Teach und Apply werden derzeit ausschließlich folgende Hue-Teilnehmer unterstützt:

- einzelne Hue-Leuchten (Hue-Light-Ressourcen);
- Hue-Zonen (Hue-Zone-Ressourcen).

Hue-Räume (Hue-Room-Ressourcen) werden derzeit ausdrücklich **nicht** unterstützt:
- Hue-Räume werden nicht in Szenen geteacht;
- Hue-Räume werden durch ApplyScene nicht angesteuert;
- Hue-Räume dürfen nicht als gültige Hue-Teilnehmer in den Teach-/Apply-Teilnehmerpfad gelangen.

Diese Einschränkung gilt unabhängig davon, ob ein Raum direkt oder als Mitglied einer HW20-Gruppe aufgelöst wird.

#### 43.2 Rolle der bestehenden HW20-Gruppen

Die vorhandene HW20-Gruppenverwaltung bleibt unverändert und ist weiterhin der zentrale Weg, mehrere Teilnehmer gemeinsam für Teach und Apply zusammenzufassen.

Eine HW20-Gruppe kann die unterstützten Teilnehmer – einzelne Hue-Leuchten und Hue-Zonen – enthalten. Bei der Aufbereitung der Teilnehmer werden nicht unterstützte Hue-Räume ausgeschlossen bzw. als ungültige Teilnehmer behandelt. Die bestehende Gruppenverwaltung selbst wird dafür nicht umgebaut.

#### 43.3 Sichere Ansteuerung und InhibitLimits

- ApplyScene ruft die gemeinsame Fachlogik direkt auf; es wird kein interner Umweg über APIRequest / RequestAction() verwendet.
- Für einzelne Hue-Leuchten wird die sichere Steuerung über `SetLightSafe()` ausgeführt.
- Für Hue-Zonen wird die sichere Steuerung über `SetRoomOrZoneSafe()` ausgeführt; die Methode ist im unterstützten Scene-/Apply-Pfad ausschließlich für Zonen vorgesehen.
- Die Versorgungsspannungs-Orchestrierung bleibt Bestandteil des gemeinsamen sicheren Steuerungswegs.
- `InhibitLimits` wird nicht im TeachManager ausgewertet. Die Berücksichtigung erfolgt bei der tatsächlichen Ansteuerung in der Zonensteuerung. Für einzelne Leuchten gelten deren individuelle Fähigkeiten und Grenzen.

Die generische Steuerungsimplementierung kann intern vorerst weiterhin kompatible Raumbehandlung enthalten; daraus entsteht jedoch keine Freigabe, Hue-Räume über Teach oder ApplyScene zu verwenden. Die verbindliche Einschränkung muss an den Teach-/Apply-Einstiegspunkten durchgesetzt werden.

#### 43.4 Umsetzungsstand und nächste Schritte

Die erste Codeumsetzung der Entscheidung ist auf `feature/dev-environment` erfolgt.

**Geänderte Dateien:**
- `HW20_HueBridge/HW20_TeachManager.php`
- `HW20_HueBridge/HW20_HueControlManager.php`

**Umgesetzt:**
- `PrepareTeachParticipants()` übernimmt Hue-Räume nicht mehr als Teach-Teilnehmer. Ein Raum wird mit einer eindeutigen Fehlermeldung als nicht unterstützter Teilnehmer ausgewiesen; gültige Einzellichter und Zonen können weiterhin verarbeitet werden.
- `ReadTeachStates()` enthält keinen separaten Leseweg für den bisherigen Raum-/`grouped_light`-Teilnehmer mehr.
- `SetPowerSafe()` weist Hue-Räume ausdrücklich zurück. Die Versorgungsorchestrierung wird für einen Raum somit gar nicht erst gestartet.
- `SetRoomOrZoneSafe()` akzeptiert ausschließlich `resource_type = zone` und weist Räume auch bei einem direkten Methodenaufruf zurück.
- Die kompatiblen öffentlichen Wrapper bleiben bestehen; sie können die Raum-Sperre nicht umgehen.
- Die bestehende HW20-Gruppenauflösung, Einzellichtsteuerung, Zonensteuerung, `InhibitLimits`-Behandlung und Teach-Übernahme der `transition`-Variable wurden nicht fachlich verändert.

**Noch offen:**
1. Die vollständige ApplyScene-Funktion ist noch separat aufzubauen. Sie muss dieselbe Teilnehmerbeschränkung (nur Einzellicht und Zone) durchsetzen und die vorhandenen Safe-Fachmethoden direkt aufrufen.
2. Die Übergabe der in der Szene gespeicherten `transition`-Werte ist beim Aufbau von ApplyScene zu berücksichtigen.
3. PHP-Syntaxprüfung, PHPUnit und gezielte Symbox-Tests der neuen Raum-Sperren sowie der weiterhin unterstützten Einzellicht- und Zonenpfade stehen noch aus.

Die Abschnitte 42.1 bis 42.6 dokumentieren den vorherigen technischen Stand und sind hinsichtlich der dort erwähnten Raumunterstützung durch diese neuere Entscheidung aus Abschnitt 43 überholt. `main` bleibt unangetastet; die Umsetzung erfolgt auf `feature/dev-environment`.

### 44. Architekturvereinbarung: Einstieg über APIRequest, interne Scene-Apply-Ablaufsteuerung (17.12.2026)

In der weiteren Abstimmung wurde die Schnittstelle zwischen externem Aufrufer und interner Scene-Apply-Verarbeitung präzisiert.

#### 44.1 Externer Einstieg

- Der Scene-Lauf soll von außen über die bestehende Schnittstelle `APIRequest` / `RequestAction()` ausgelöst werden können.
- Damit können externe Symcon-Skripte, Automatisierungen und Test-/Diagnoseaufrufe einen Szenenlauf starten.
- `APIRequest` ist dabei ausschließlich die Eingangsschnittstelle. Die eigentliche fachliche Ablaufsteuerung wird nicht in `module.php` verteilt.

Als API-Kommando ist zunächst `prepare_scene_apply` für die reine Planerstellung vorgesehen. Der genaue Auftrags- und Antwortvertrag wird vor der Implementierung noch festgelegt. Die spätere Ausführung wird als eigener Schritt ausgelöst.

#### 44.2 Interne Ablaufsteuerung

- `HW20_TeachManager` übernimmt intern die Koordination der Scene-Apply-Verarbeitung.
- Die Vorbereitung liest den ausgewählten, bereits gespeicherten Szenen-Slot. Sie darf den Zielzustand nicht aus den aktuellen Teach-/Live-Zuständen ableiten.
- Aus dem gespeicherten Szenen-Slot wird ein vollständig aufbereiteter Anweisungsplan erzeugt.
- Vorbereitung und tatsächliche Ausführung bleiben getrennte Schritte. Die erste Stufe soll als `dry_run` ausschließlich den Plan erstellen und dokumentieren; dabei werden noch keine Hue- oder sonstigen Teilnehmerbefehle gesendet.
- Die anschließende Ausführung verarbeitet den zuvor vorbereiteten Plan und dokumentiert das Ergebnis.

Der interne Ablauf soll die vorhandenen Fachmethoden und sicheren Steuerungswege direkt verwenden. Ein interner Rücksprung über `APIRequest` / `RequestAction()` ist ausdrücklich nicht vorgesehen.

#### 44.3 Persistente Variable `InstructionJson`

Für die nachvollziehbare Dokumentation des letzten Scene-Apply-Plans wird im Modul `HW20_HueBridge` eine persistente String-Variable `InstructionJson` vorgesehen.

- Die Variable wird in `Create()` neben den vorhandenen API-/Inventarvariablen registriert.
- Der vorbereitete Plan wird dort als JSON abgelegt, bevor eine Ausführung beginnt.
- Während bzw. nach der Ausführung kann derselbe JSON-Datensatz um Ausführungsstatus und Ergebnisse ergänzt werden.
- Als konzeptionelle Bereiche sind vorgesehen: `meta`, `hue_instructions`, `other_instructions` und `execution`. Die endgültigen Feldnamen und das genaue Schema werden noch festgelegt.

**Lokaler Umsetzungsstand:** Die Registrierung der Variable wurde vom Nutzer bereits lokal in `HW20_HueBridge/module.php` in `Create()` direkt nach `HueInventory` ergänzt und anhand des gezeigten Codeausschnitts als korrekt bestätigt. Diese lokale Änderung ist mit diesem Dokumentationseintrag noch nicht als in GitHub eingecheckter bzw. getesteter Code zu verstehen.

#### 44.4 Inhaltliche Regeln für den Apply-Plan

- Unterstützte Hue-Teilnehmer bleiben gemäß Abschnitt 43 ausschließlich einzelne Hue-Leuchten und Hue-Zonen. Hue-Räume bleiben ausgeschlossen.
- `otherObjects` umfassen derzeit ausschließlich Ein-/Aus-Schaltvorgänge.
- Bei einem gespeicherten Hue-Zielstatus `0` wird ausschließlich der Hue-Ausschaltbefehl vorbereitet/ausgeführt. Eine Versorgungsspannung darf dadurch nicht ausgeschaltet werden.
- Bei Zielstatus `1` wird die vorhandene Versorgungsspannungslogik unter Beachtung von `switch_allowed` berücksichtigt; anschließend wird der Hue-Einschalt-/Zielzustand angewendet.
- Die in der Szene gespeicherten `transition`-Werte sind beim Aufbau der Hue-Anweisungen zu berücksichtigen. Die Umrechnung in die von der Hue-API erwartete Zeiteinheit wird bei der Implementierung anhand des tatsächlichen Datenformats geprüft.
- Für Zonen bleibt die bestehende Berücksichtigung von `InhibitLimits` in der Zonensteuerung maßgeblich; der TeachManager soll diese Grenzen nicht selbst nachbilden.

#### 44. Architekturvereinbarung: API-Vertrag und interne Scene-Apply-Ablaufsteuerung (17.12.2026)

Die Schnittstelle für Scene Apply ist verbindlich festgelegt. Die Umsetzung ist noch nicht erfolgt.

#### 44.1 Externer API-Vertrag

Der externe Aufruf erfolgt über die bestehende Variable `APIRequest` und `RequestAction()`. Als neues Kommando wird `apply_scene` vorgesehen.

Der Auftrag enthält diese Pflichtfelder:

- `scene_variable_id`: positive Symcon-Objekt-ID der Szenen-Stringvariable;
- `slot`: Slot-Nummer der bereits gespeicherten Szene;
- `scene_name`: Name der gespeicherten Szene;
- `mode`: `dry_run` oder `execute`.

Slot und Name müssen gemeinsam exakt zu derselben gespeicherten Szene passen. Fehlt die Szene oder stimmen Slot und Name nicht überein, wird der Auftrag abgewiesen. Apply legt keine Szene an, vergibt keinen neuen Slot und benennt keine Szene um.

Beispiel für die Auftragsstruktur:

```json
{
  "apply_scene": {
    "scene_variable_id": 12345,
    "slot": 2,
    "scene_name": "Abend",
    "mode": "dry_run"
  }
}
```

#### 44.2 Interne Ablaufsteuerung

- `module.php` erkennt und validiert das API-Kommando und delegiert an `HW20_TeachManager`.
- `HW20_TeachManager` übernimmt die fachliche Koordination.
- Der Zielzustand wird ausschließlich aus dem gespeicherten Szenen-Slot gelesen, nicht aus aktuellen Teach- oder Live-Zuständen.
- `dry_run` erstellt und persistiert den vollständig aufbereiteten Anweisungsplan, sendet aber keinerlei Hue- oder sonstige Schaltbefehle.
- `execute` ist für die spätere Ausführung des Plans vorgesehen. Die Ausführungslogik wird erst nach Prüfung und Freigabe des Dry-Run-Plans ergänzt.
- Interne Abläufe rufen Fachmethoden direkt auf. Ein interner Rücksprung über `APIRequest` / `RequestAction()` ist nicht vorgesehen.

#### 44.3 Persistente Variable `InstructionJson`

Für die nachvollziehbare Dokumentation des letzten Scene-Apply-Plans ist eine persistente String-Variable `InstructionJson` im Modul `HW20_HueBridge` vorgesehen.

- Die Variable wird in `Create()` neben den vorhandenen API-/Inventarvariablen registriert.
- Der Dry-Run-Plan wird dort als JSON abgelegt.
- Als konzeptionelle Bereiche sind vorgesehen: `meta`, `hue_instructions`, `other_instructions` und `execution`. Das endgültige Schema wird vor bzw. während der Planerimplementierung präzisiert.
- Die Registrierung wurde vom Nutzer lokal in `module.php` ergänzt und anhand eines gezeigten Codeausschnitts als korrekt bestätigt. Sie ist im hier geprüften GitHub-Stand noch nicht enthalten; der lokale Stand muss erhalten und mit der Dokumentationsänderung synchronisiert werden.

#### 44.4 Inhaltliche Regeln für den Apply-Plan

- Unterstützte Hue-Teilnehmer sind gemäß Abschnitt 43 ausschließlich einzelne Hue-Leuchten und Hue-Zonen. Hue-Räume bleiben ausgeschlossen.
- `otherObjects` umfassen derzeit ausschließlich Ein-/Aus-Schaltvorgänge.
- Bei gespeichertem Hue-Zielstatus `0` wird ausschließlich der Hue-Ausschaltbefehl vorbereitet/ausgeführt. Eine Versorgungsspannung darf dadurch nicht ausgeschaltet werden.
- Bei Zielstatus `1` wird die vorhandene Versorgungsspannungslogik unter Beachtung von `switch_allowed` berücksichtigt; anschließend wird der Hue-Zielzustand angewendet.
- Die gespeicherten `transition`-Werte sind zu berücksichtigen. Ihre Umrechnung in die von der Hue-API erwartete Zeiteinheit wird anhand des tatsächlichen Datenformats geprüft.
- Für Zonen bleibt die Berücksichtigung von `InhibitLimits` in der Zonensteuerung maßgeblich; der TeachManager bildet diese Grenzen nicht selbst nach.

#### 44.5 Aktueller Quellcode-Abgleich und nächste Schritte

Der aktuelle GitHub-Stand auf `feature/dev-environment` wurde vor dieser Dokumentationsänderung geprüft:

- `module.php` besitzt bereits den Dispatcher `ProcessAPIRequest()` und die bestehende Kommandoauswahl. `apply_scene` ist dort noch nicht registriert.
- Die vorhandenen Teach-Kommandos delegieren bereits an `HW20_TeachManager`; daran kann sich die neue Delegation orientieren.
- Die Variable `InstructionJson` ist im GitHub-Stand von `Create()` noch nicht registriert; die lokale, vom Nutzer bereits ergänzte Registrierung darf beim Synchronisieren nicht verloren gehen.
- Eine Apply-Planerstellung ist in `HW20_TeachManager` noch nicht implementiert.

Nächste Schritte:

1. Lokale Dokumentation und Branch `feature/dev-environment` synchronisieren.
2. Die lokale Registrierung von `InstructionJson` in `Create()` beibehalten und mit dem aktuellen Branch-Stand zusammenführen.
3. Den genauen Antwortvertrag und das endgültige `InstructionJson`-Schema beim Aufbau des Dry-Run-Plans festlegen.
4. Danach `apply_scene` im API-Dispatcher ergänzen und an eine reine Planerstellung im `HW20_TeachManager` delegieren.
5. Dry Run testen und nachweisen, dass keinerlei Schaltbefehle ausgelöst werden.
6. Erst nach Prüfung des Plans die getrennte Ausführung für `mode = execute` ergänzen.

Bis dahin ist die Architektur beschlossen, die Apply-Funktion jedoch nicht umgesetzt. `main` bleibt unangetastet. Codeänderungen erfolgen erst nach Prüfung und konkreter Abstimmung.


### 45. Arbeitssitzung – 17.12.2026: Scene Apply – API-Einstieg und Datenquellen für Dry Run

#### 45.1 Geprüfter Ausgangsstand

- Der aktuelle GitHub-Stand von `HW20_HueBridge/HW20_TeachManager.php` auf `feature/dev-environment` wurde erneut geprüft.
- Die Klasse besitzt weiterhin den optionalen Konstruktorparameter `?HW20_HueApi $HueApi = null`.
- `PrepareTeachParticipants()` löst die HW20-Gruppenteilnehmer anhand der Symcon-Stammdaten und der aktuellen HueData auf, ohne Hue-API-Aufrufe auszuführen.
- `ReadTeachStates()` liest dagegen Live-Zustände und ist für die Dry-Run-Planerstellung ausdrücklich nicht zu verwenden.
- `PrepareTeachScene()` kann Szenen anlegen bzw. umbenennen und ist deshalb ebenfalls nicht für Apply geeignet.
- Eine Methode `ApplyScene()` ist in der geprüften GitHub-Version von `HW20_TeachManager.php` noch nicht vorhanden.

#### 45.2 Lokale Änderungen am API-Einstieg

Der Nutzer hat lokal in `HW20_HueBridge/module.php` folgende Änderungen vorgenommen bzw. ergänzt:

- Registrierung der persistenten String-Variable `InstructionJson` in `Create()`, direkt nach `HueInventory`, mit Ident `InstructionJson`, Anzeigename `Last Scene Apply Instructions` und Variablenprofil `~TextBox`.
- Aufnahme des API-Kommandos `apply_scene` in die Kommando-Prioritätsliste.
- Ergänzung eines `case 'apply_scene'` mit Validierung der Pflichtfelder:
  - `scene_variable_id`: positive Integer-Objekt-ID;
  - `slot`: positive Integer-Zahl;
  - `scene_name`: nichtleerer String;
  - `mode`: ausschließlich `dry_run` oder `execute`.
- Der Dispatcher initialisiert derzeit vor der Manager-Erzeugung über `EnsureHueApi()` die HueApi und übergibt sie an `new HW20_TeachManager($this->HueApi)`.
- Diese Änderungen sind lokale Arbeitsänderungen und im hier geprüften GitHub-Stand noch nicht als eingecheckt oder getestet bestätigt. Sie müssen bei der weiteren Arbeit erhalten bleiben.

Architektonischer Prüfpunkt: Da `dry_run` keine Hue-Kommunikation benötigt, soll bei der Implementierung geprüft werden, ob die HueApi-Initialisierung tatsächlich nur für `execute` erforderlich ist. Der optionale Konstruktor des TeachManagers unterstützt eine Planerstellung ohne HueApi.

#### 45.3 Bestätigte Datenquellen anhand einer aktuellen Testszenen- und Zonen-HueData

Der Nutzer hat einen aktuellen Szenen-Slot aus den letzten Testreihen bereitgestellt:

- Slot `1`, Name `WohnzimmerEin`;
- Hue-Teilnehmer `Z-WziDeckeQLights`, Symcon-Objekt-ID `20904`;
- `resource_type = zone`, Bridge `PENTHAUS`;
- Szenenzielwerte: `status = 1`, `brightness = 25`, `color_mode = xy`, `xy = {x: 0.4278, y: 0.4011}`, `colortemp = 0`;
- ein `otherObjects`-Eintrag mit Symcon-ID `16972` und `status = true`;
- `hw20_groups` enthält Gruppe `58879` (`HW20_Testgruppe2`).

Die dazu gezeigte aktuelle HueData der Zone bestätigt:

- `bridge = PENTHAUS`;
- `resource_type = zone`;
- `resource_id` und `grouped_light_id`;
- `reference.light_rid`;
- `InhibitLimits = null`;
- `power_supplies` als Liste mit Einträgen aus `symcon_id` und `switch_allowed). Im konkreten Beispiel: `symcon_id = 39812`, `switch_allowed = 3`.

Die Bitmaskenbedeutung ist gemäß Abschnitt 42 bestätigt: 0 = keine Schaltung, 1 = Einschalten erlaubt, 2 = Ausschalten erlaubt, 3 = beides erlaubt.

#### 45.4 Verbindliche Datenherkunft und Planregeln

- Der gewünschte Hue-Zielzustand wird ausschließlich aus dem gespeicherten Szenen-Slot gelesen. Aktuelle Hue-Live-Zustände werden im Dry Run nicht abgefragt.
- Technische Zuordnungen und aktuelle Versorgungskonfiguration werden anhand der aktuellen HueData des jeweiligen `id_Symcon`-Objekts aufgelöst.
- `power_supplies` und `switch_allowed` stammen aus der HueData, nicht aus dem Szenen-Slot.
- `InhibitLimits` wird nicht im TeachManager nachgebildet; die vorhandene Zonensteuerung bleibt dafür zuständig.
- `otherObjects` werden gemäß bisheriger Vereinbarung ausschließlich als Ein-/Aus-Anweisungen behandelt.
- Der aktuelle Testszenen-Slot enthält noch kein `transition`-Feld. Die Transition-Unterstützung ist daher als optionale spätere Erweiterung zu behandeln; ältere Szenen ohne dieses Feld müssen gültig bleiben.
- Für Hue-Zielstatus 0 darf Apply ausschließlich den Hue-Ausschaltbefehl vorbereiten/ausführen und niemals dadurch die Versorgung ausschalten.
- Für Hue-Zielstatus 1 wird die vorhandene Versorgungslogik unter Beachtung von `switch_allowed` berücksichtigt.
- Teach und Apply unterstützen weiterhin ausschließlich einzelne Hue-Leuchten und Hue-Zonen; Hue-Räume bleiben ausgeschlossen (Abschnitt 43).

#### 45.5 Nächste Schritte beim Wiedereinstieg

1. Lokale Änderungen in `module.php` erhalten; vor weiteren Codeänderungen GitHub auf `feature/dev-environment` erneut prüfen. `main` bleibt unangetastet.
2. Das konkrete `InstructionJson`-Schema abstimmen. Vorgesehene Hauptbereiche: `meta`, `hue_instructions`, `other_instructions`, `execution`.
3. Danach in `HW20_TeachManager.php` eine reine `ApplyScene()`-Planerstellung ergänzen:
   - Szenenvariable prüfen und JSON lesen;
   - Slot und Szenenname exakt gemeinsam validieren;
   - keine Szene anlegen, umbenennen oder verändern;
   - gespeicherte Teilnehmerwerte und aktuelle HueData zusammenführen;
   - vollständigen Plan in `InstructionJson` persistieren;
   - im Modus `dry_run` keinerlei Hue- oder sonstige Schaltbefehle senden.
4. Den Dry Run mit der bereitgestellten Testszene prüfen und ausdrücklich nachweisen, dass keine Schaltaktionen erfolgen.
5. `execute` erst nach gemeinsamer Prüfung und Freigabe des erzeugten Plans implementieren.

**Status zum Sitzungsende:** API-Einstieg und `InstructionJson`-Registrierung sind lokal begonnen, aber noch nicht als vollständig getestet oder in GitHub eingecheckt bestätigt. Die Datenquellen für Szenenzielwerte, Hue-Zuordnung und Versorgungskonfiguration sind anhand konkreter Testdaten geklärt. `ApplyScene()`, das endgültige JSON-Schema und der Dry-Run-Test sind noch offen. Keine PHP-Datei wurde im Rahmen dieser Dokumentationsaktualisierung geändert.

### 46. Architekturvereinbarung – Scene Apply Auswahl und InstructionJson (18.12.2026)

Die Schnittstelle und Auswahlregeln für Scene Apply wurden verbindlich festgelegt.

#### 46.1 API-Vertrag

Der API-Auftrag enthält:
- `scene_variable_id`: Pflichtfeld, positive Symcon-Objekt-ID einer String-Szenenvariable.
- Mindestens eines der Felder `scene_name` oder `slot`.
- `mode`: Pflichtfeld, derzeit `dry_run` oder `execute`.

Auswahlregeln:
- Nur `scene_name`: exakte Suche nach dem Szenennamen.
- Nur `slot`: exakte Suche nach der Slot-Nummer.
- Beide Angaben: `scene_name` hat Vorrang; der Slot wird für die Auswahl ignoriert.
- Ein ausdrücklich angegebener, aber nicht vorhandener/falscher Name führt zum Abbruch. Es erfolgt kein Rückfall auf den zusätzlich angegebenen Slot.
- Ein ausdrücklich angegebener, aber nicht vorhandener/falscher Slot führt zum Abbruch.
- Fehlen Name und Slot, wird der Auftrag abgewiesen.
- Apply legt keine Szene an, benennt keine Szene um und verändert die Quelldaten der Szene nicht.

#### 46.2 InstructionJson

- Zu jeder Szenen-Stringvariable wird bei Bedarf eine String-Variable mit Ident `InstructionJson` direkt darunter angelegt.
- Anzeigename: `Last Scene Apply Instructions`; Profil: `~TextBox`.
- Die Objekt-ID wird intern über die Szenenvariable ermittelt; sie ist kein zusätzlicher API-Parameter.
- Der Plan wird in dieser Variable persistiert.
- Die Plan-Metadaten halten mindestens Szenenvariablen-ID, Slot, Szenenname, Szenen-Speicherzeitpunkt (`last_save`), Plan-Erstellungszeitpunkt und Modus fest.
- Der Ausführungsbereich enthält `executed`, `executed_at` und das Ausführungsergebnis. Im Dry Run bleibt `executed=false` und `executed_at=null`.

#### 46.3 Datenherkunft und Hue-Zuordnung

- Gewünschte Zustände stammen ausschließlich aus dem ausgewählten gespeicherten Szenen-Slot.
- Technische Zuordnungen und Stromversorgungsdaten stammen aus der aktuellen HueData des jeweiligen `id_Symcon`-Objekts.
- Einzellicht: `light_rid` ist die Steuerungsressource; im Plan werden `resource_type=light`, `resource_id=light_rid`, `grouped_light_id=null`, `uniqueid=light_rid` und `uniqueRefId=light_rid` geführt.
- Zone: `resource_id` identifiziert die Zone selbst (Lesen/Ermitteln ihrer Teilnehmer); `grouped_light_id` identifiziert den gemeinsamen Steuerungsdienst zum Schalten. Beide IDs sind erforderlich und werden im Plan getrennt dokumentiert. `uniqueid=resource_id`; `uniqueRefId` stammt aus `reference.light_rid`.
- Kurzkommentare im Code sollen die unterschiedlichen Rollen dieser IDs erläutern.
- `power_supplies` und `switch_allowed` stammen aus aktueller HueData.
- Hue-Räume bleiben ausgeschlossen; unterstützt werden Einzellichter und Zonen.
- `otherObjects` bleiben auf Ein-/Aus-Anweisungen beschränkt.

#### 46.4 Sollwerte, Transition und Sicherheit

- Der Szenen-Sollzustand wird unverändert aus dem Slot übernommen; Live-Zustände werden im Dry Run nicht gelesen.
- `transition` wird optional aus dem gespeicherten Slot übernommen. Fehlt das Feld, bleibt es weg. Die aktuelle Steuerung unterstützt Transition in `BuildChanges()` noch nicht; bis zur abgestimmten Umsetzung wird dies als Validierungshinweis bzw. nicht ausführbare Einstellung ausgewiesen.
- Hue-Zielstatus 0 darf ausschließlich Hue ausschalten und niemals eine Versorgung ausschalten.
- Hue-Zielstatus 1 berücksichtigt die vorhandene Versorgungsorchestrierung und `switch_allowed`.
- `InhibitLimits` bleibt Aufgabe der vorhandenen Zonensteuerung.
- Dry Run führt keinerlei Hue-, KNX-, Versorgungs- oder sonstige Schaltaktionen aus.
- Fehlerhafte oder nicht eindeutig auflösbare Teilnehmer werden nicht stillschweigend ausgelassen; sie werden im Plan mit Validierungsfehlern dokumentiert. Ein solcher Plan darf nicht als vollständig gültig gelten.

#### 46.5 Umsetzung

Die Vereinbarung ist freigegeben. Die Implementierung beginnt mit einer reinen Planerstellung in `HW20_TeachManager::ApplyScene()`. Die automatische Anlage der `InstructionJson`-Variable erfolgt unterhalb der Szenenvariable. Die lokale Arbeit an `module.php` muss erhalten bleiben; insbesondere darf die lokale, noch nicht in GitHub enthaltene Änderung nicht durch einen GitHub-Stand überschrieben werden. `main` bleibt unangetastet.

### 47. Umsetzung Scene Apply – Dry-Run-Planer im TeachManager (18.12.2026)

*Hinweis zur Fortschreibung: Die offenen Punkte in Abschnitt 47.2 beschreiben den damaligen Implementierungsstand. Die anschließende API-Integration und der erfolgreiche Symbox-Laufzeittest sind in Abschnitt 48 dokumentiert.*

#### 47.1 Implementierungsstand

- `HW20_TeachManager::ApplyScene(int $SceneVariableID, ?string $SceneName, ?int $Slot, string $Mode)` wurde auf `feature/dev-environment` ergänzt.
- Die Methode akzeptiert derzeit ausschließlich `dry_run`; `execute` wird ausdrücklich abgewiesen und ist noch nicht implementiert.
- Die Auswahlregeln aus Abschnitt 46 sind implementiert: Name hat Vorrang, exakte Suche, kein Rückfall auf Slot bei falschem Namen, eindeutige Treffer erforderlich; ohne Name und Slot Abbruch.
- `InstructionJson` wird bei Bedarf als String-Variable direkt unter der Szenenvariable angelegt (Ident `InstructionJson`, Anzeigename `Last Scene Apply Instructions`, Profil `~TextBox`).
- Der Plan enthält `meta`, `hue_instructions`, `other_instructions`, eine zusammengefasste `validation` und `execution` mit `executed=false`, `executed_at=null`.
- Die Zeitfelder unterscheiden Szenen-Speicherzeitpunkt (`scene_last_save`) und Plan-Erstellungszeitpunkt (`plan_created_at`).
- Einzellicht- und Zonen-IDs werden getrennt aufgelöst. Kommentare erläutern insbesondere die Rolle von Zonen-`resource_id` und `grouped_light_id`.
- Stromversorgungen und ihre `switch_allowed`-Bitmasken werden aus aktueller HueData übernommen. Der Plan kennzeichnet `supply_action=ensure_on` nur für Hue-Zielstatus 1; bei Hue-Zielstatus 0 lautet die Vorgabe `no_change`.
- Optionale `transition`-Werte werden aus dem Szenen-Slot übernommen und als Warnung markiert, da der aktuelle ControlManager sie noch nicht umsetzt.
- Die Methode enthält keine HueApi-Aufrufe und sendet keine Hue-, KNX-, Versorgungs- oder sonstigen Schaltbefehle.

#### 47.2 Noch offene Arbeiten und Einschränkungen

- Die Methode ist noch nicht auf einer laufenden IP-Symcon-Instanz getestet und ein PHP-Lint-/PHPUnit-Lauf ist noch offen.
- Der lokale API-Einstieg in `module.php` muss an den neuen Vertrag angepasst werden: `scene_variable_id` plus mindestens `scene_name` oder `slot`, wobei beide optional nullable an die Methode übergeben werden. Die lokale Änderung des Nutzers in `module.php` ist im GitHub-Stand weiterhin nicht enthalten und muss erhalten bleiben.
- Die API-Delegation darf für `dry_run` keine HueApi-Initialisierung erzwingen.
- Bei ungültigen Teilnehmern wird der Plan mit Validierungsfehlern gespeichert; `ok=false`, `saved=true`, `valid=false`.
- Der erzeugte Plan ist noch nicht ausführbar. Insbesondere müssen vor einer späteren Execute-Implementierung die Versorgungskonfiguration, die konkrete Übermittlung an HueControlManager und der Umgang mit Transition abschließend geprüft werden.
- Nach dem Pull sind Syntaxprüfung und gezielte Dry-Run-Tests erforderlich; dabei ist nachzuweisen, dass die HueApi nicht aufgerufen und keine Schaltaktion ausgelöst wird.

**GitHub-Änderungen auf `feature/dev-environment`:**
- Commit `e631d92ff75d199e64845e12983beb112ab72963`: Dry-Run-Planer ergänzt.
- Commit `9d2c05ae7b98e72ab0d6ea42555f07ca484ae4c7`: Warnungsinitialisierung korrigiert und Versorgungsvorgabe im Plan dokumentiert.
- Projektstatus wurde nach diesen Änderungen ergänzt. `main` bleibt unangetastet.

#### 47.3 Präzisierung der Namenspriorität

- Ein explizit übergebener `scene_name` wird byte-/stringgenau mit `scene_name` im Slot verglichen; es wird nicht automatisch getrimmt oder anderweitig normalisiert.
- Ein explizit leerer Name wird als fehlerhafte Eingabe abgewiesen.
- Wenn ein Name vorhanden ist, wird der Slot für die Auswahl nicht herangezogen; damit hat ein gültiger Name Vorrang.
- Ein nicht gefundener oder mehrfach vorkommender Name führt zum Abbruch. Es erfolgt kein Rückfall auf einen zusätzlich angegebenen Slot.
- Der Slot wird nur verwendet, wenn kein Name übergeben wurde.
- Nach dieser Präzisierung wurde die Namensauswahl in `ApplyScene()` angepasst.
- Zusätzlicher Commit: `987798ebdc5cc973a711315b7436ffca90355f03` – `Enforce exact Scene Apply name precedence`.

### 48. Scene Apply – erfolgreicher Symbox-Dry-Run (18.12.2026)

Der erste vollständige Lauf des Scene-Apply-Dry-Runs über den API-Einstieg wurde auf der aktualisierten Symbox erfolgreich durchgeführt.

#### 48.1 Testaufruf

Verwendeter APIRequest:

```json
{
    "apply_scene": {
        "scene_variable_id": 25905,
        "scene_name": "WohnzimmerEin",
        "slot": 1,
        "mode": "dry_run"
    }
}
```

- Szenenvariable: `HW20_Szenen_Test`, Objekt-ID `25905`.
- Ausgewählte Szene: `WohnzimmerEin`, Slot `1`.
- Da Name und Slot gemeinsam angegeben wurden, galt die vereinbarte Namenspriorität: Der Szenenname war für die Auswahl maßgeblich.
- Der API-Auftrag wurde vom Dispatcher an den TeachManager weitergegeben.
- Die zugehörige String-Variable `InstructionJson` wurde unterhalb der Szenenvariable angelegt bzw. verwendet und mit dem erzeugten Plan beschrieben.

#### 48.2 Ergebnis des erzeugten Plans

Die gespeicherte `InstructionJson` enthält die vereinbarten Bereiche `meta`, `hue_instructions`, `other_instructions`, `validation` und `execution`.

Die wesentlichen Daten wurden korrekt aufgelöst:

- Metadaten: Szenenvariable `25905`, Slot `1`, Name `WohnzimmerEin`, Szenen-Speicherzeitpunkt `2026-12-16 08:43:33`, Planmodus `dry_run`.
- Hue-Zonenanweisung: Symcon-Objekt `20904`, Name `Z-WziDeckeQLights`, Bridge `PENTHAUS`.
- Die Zonen-`resource_id` und die separate `grouped_light_id` sind im Plan enthalten und nicht miteinander verwechselt.
- Der gespeicherte Sollzustand wurde übernommen: Status `1`, Helligkeit `25`, Farbmodus `xy` mit den Koordinaten `x=0.4278` und `y=0.4011`.
- Die aktuelle Versorgungszuordnung stammt aus HueData: Versorgungsobjekt `39812`, `switch_allowed=3`; für den gewünschten Hue-Einschaltzustand ist `supply_action=ensure_on` dokumentiert.
- Das Ein-/Aus-Objekt `Wert` mit Symcon-ID `16972` wurde als eigene `other_instruction` mit Sollwert `true` übernommen.
- Die Gesamtvalidierung lautet `valid=true`; Fehler und Warnungen sind leer.
- Der Ausführungsstatus blieb unverändert auf `executed=false`, `executed_at=null` und `result=null`.

#### 48.3 Bewertung und Aussagekraft

Der Test bestätigt den erfolgreichen Ablauf vom APIRequest über den Dispatcher bis zur Planerstellung im TeachManager und zur persistenten Speicherung in `InstructionJson`.

Die erzeugten Anweisungen stimmen für die geprüfte Testszene mit den gespeicherten Szenenwerten und den aktuellen technischen HueData-Zuordnungen überein. Die getrennte Behandlung von Zonenressource, Grouped-Light-Dienst und Stromversorgung ist im Ergebnis sichtbar bestätigt.

Der Dry Run hat keine Hue-, KNX-, Versorgungs- oder sonstige Schaltaktion ausgeführt. Der Plan weist weiterhin ausdrücklich `executed=false` aus. Die Ausführungsroutine `execute` ist damit weder implementiert noch getestet oder freigegeben.

#### 48.4 Abgrenzung und nächste Schritte

Noch nicht durch die bisherigen Dry-Run-Tests abgedeckt sind:

- Fehlerfälle für eine ungültige Szenenvariablen-ID bzw. einen mehrdeutigen Szenennamen;
- gesonderte lokale PHP-Lint- und PHPUnit-Läufe für den aktuellen Stand;
- die spätere Ausführung der Anweisungen über die vorhandenen Hue- und Versorgungssteuerungen.

**Nächster konkreter Schritt:** Eine reale HW20-Funktionsgruppe anlegen und diese für den Teach einer neuen Szenen-JSON verwenden. Anschließend wird der erzeugte Szenenbestand zunächst geprüft und danach für einen weiteren Dry Run genutzt. Eine tatsächliche Ausführung bleibt bis zur gesonderten Abstimmung und Freigabe gesperrt.

#### 48.5 Zugehöriger GitHub-Stand

- Commit `698c4f8260d5e9bbf9d8b132390502f808c98d09` – `Integrate Scene Apply API dispatcher`.
- Die Dokumentation wird auf `feature/dev-environment` fortgeschrieben. `main` bleibt unangetastet.
- Im Rahmen dieses Dokumentationsschritts werden keine PHP-Dateien geändert.



#### 48.6 Negativtest – Szenenname hat Vorrang vor gültigem Slot

Der negative Dry-Run-Test wurde am 18.12.2026 auf der Symbox über den API-Einstieg ausgeführt.

Verwendeter Auftrag:

```json
{
    "apply_scene": {
        "scene_variable_id": 25905,
        "scene_name": "DiesenNamenGibtEsNicht",
        "slot": 1,
        "mode": "dry_run"
    }
}
```

Rückgabe der Symbox:

```json
{
    "ok": false,
    "saved": false,
    "valid": false,
    "message": "Der angegebene Szenenname wurde nicht gefunden.",
    "errors": [],
    "warnings": [],
    "plan": null
}
```

Bewertung:

- Der explizit angegebene Szenenname wurde gesucht und nicht gefunden.
- Obwohl Slot `1` existiert, erfolgte kein Rückfall auf die Szene `WohnzimmerEin`.
- Es wurde kein Apply-Plan erstellt (`plan=null`) und nichts in `InstructionJson` gespeichert (`saved=false`).
- Der Auftrag wurde mit `ok=false` und `valid=false` sauber abgewiesen.

Damit ist die Auswahlregel „expliziter Szenenname hat Vorrang; kein Fallback auf Slot“ neben dem erfolgreichen Positivtest auch für den Fehlerfall praktisch auf der Symbox bestätigt.

**Nächster Arbeitsschritt:** Eine reale HW20-Funktionsgruppe erstellen und damit eine neue Szenen-JSON teachen. Der erzeugte Szenenbestand wird anschließend geprüft und für einen weiteren Dry Run verwendet. Die Execute-Funktion bleibt davon getrennt und ist weiterhin nicht implementiert bzw. nicht freigegeben.


## 49. Parallele Definitionsquellen – Abgleich vor Änderungen (18.12.2026)

### 49.1 Tatsächliche Situation

Es bestehen zwei getrennte Definitionsquellen:

1. Die vom Nutzer in IP-Symcon aktiv verwendete Definitions-Scriptdatei. Die Repository-Datei `HW20_HueBridge/docs/legacy/HW20_Visu_Definitions.php` ist eine Kopie dieses Scriptstands.
2. Die Moduldatei `libs/HW20_Definitions.php`, die von `HW20_HueBridge/module.php` direkt eingebunden wird.

Die beiden Quellen laufen parallel und enthalten teilweise gleiche Definitionen. Die Legacy-Kopie umfasst darüber hinaus weitere Framework-Bereiche, die das aktuelle HueBridge-Modul nicht vollständig benötigt. Die aktive Symcon-Scriptdatei kann ausschließlich vom Nutzer selbst geändert werden.

### 49.2 Ergebnisse des Definitionsvergleichs

Geprüft wurden die Repository-Kopie `HW20_HueBridge/docs/legacy/HW20_Visu_Definitions.php` und die aktive Moduldatei `libs/HW20_Definitions.php`.

- Gemeinsame Hue-Ident-Konstanten und die Bitpositionen der Hue-Variablenauswahl überschneiden sich.
- Die Legacy-Datei enthält zusätzlich unter anderem Visu-, Indicator-, Trigger-, Detailseiten- und Script-ID-Definitionen sowie die alten Hue-Variablen `Hue_Info` und `Hue_SceneRefs`.
- Die Default-Bitmaske für Hue entspricht in beiden geprüften Dateien der Auswahl aus HueData, Ein/Aus, X/Y, Present und LastSeen.
- Die HueData-Standardstrukturen unterscheiden sich: Die Legacy-Kopie enthält unter anderem alte `state`- und `presence`-Bereiche sowie `power_supply`; die aktuelle Bibliotheksdefinition verwendet eine weiterentwickelte Struktur ohne laufenden `state`-Bereich und mit `power_supplies`.
- Auch außerhalb der Hue-Definitionen bestehen abweichende Werte. Beispiel: Die Legacy-Kopie ordnet `KNX_SWITCH` in `HW20_MEMBER_SYMCON_OBJECT_TYPES` dem Wert `HW20_SYMCON_OBJECTTYPE_INSTANCE` (1) zu; `libs/HW20_Definitions.php` verwendet dafür den Wert 2 (Symcon-Variable). Diese Abweichung darf nicht beiläufig vereinheitlicht werden.

### 49.3 Verbindliche Vorgehensweise

Vor jeder Änderung an `libs/HW20_Definitions.php`:

1. Betroffene Konstanten, Profile, Ident-Strings, Bitmasken und Datenstrukturen in beiden Definitionsbeständen vergleichen.
2. Verwendungen im aktuellen Modul und in den gemeinsamen Bibliotheken prüfen.
3. Bewerten, ob eine Definition bereits durch HueData abgedeckt ist oder tatsächlich als native Symcon-Variable benötigt wird.
4. Abweichungen bewusst erhalten, wenn sie für unterschiedliche Aufgaben oder Laufzeitkontexte erforderlich sind. Keine automatische Angleichung.
5. Änderungen ausschließlich in den ausdrücklich freigegebenen Repository-Dateien vornehmen. Die aktive Symcon-Scriptdatei bleibt unverändert; eine dortige Anpassung übernimmt bei Bedarf der Nutzer selbst.

Insbesondere dürfen Änderungen an `libs/HW20_Definitions.php` die bestehende HueBridge-/SSE-Verarbeitung und andere Nutzer der gemeinsamen Bibliothek nicht unbeabsichtigt beeinflussen.

### 49.4 Umfang dieser Prüfung

- Die beiden Definitionsdateien und die direkte Einbindung von `libs/HW20_Definitions.php` in `HW20_HueBridge/module.php` wurden geprüft.
- Es wurden keine PHP-Dateien geändert.
- Die aktive Definitions-Scriptdatei in IP-Symcon wurde nicht verändert und kann von hier aus nicht geprüft oder angepasst werden.
- Der Vergleich ist eine Bestandsaufnahme; eine Bereinigung oder Vereinheitlichung der Definitionen ist ausdrücklich noch nicht beschlossen.

## 50. Umsetzung Connectivity-Verarbeitung über SSE

**Stand: 18.12.2026 – PHP-Änderungen auf `feature/dev-environment` vorgenommen; Laufzeitprüfung noch offen**

Die beschlossene Connectivity-Architektur aus Abschnitt 30 wurde in den bestehenden SSE-Datenweg integriert. Der SSE-Empfang und die Normalisierung der Hue-Ereignisse bleiben unverändert.

### 50.1 Geänderte Dateien

- `libs/HW20_Definitions.php`
  - `Hue_Present` durch `Hue_Connectivity` ersetzt.
  - Neue Variable als Integer mit den Werten 0 (unknown), 1 (connected), 2 (disconnected), 3 (connectivity_issue).
  - Bit 17 für Connectivity ergänzt; Bit 15 bleibt frei/reserviert.
  - `Hue_LastSeen` bleibt auf Bit 16.
  - Standardauswahl verwendet nun `Hue_Connectivity` und `Hue_LastSeen`.
  - `HW20_HUE_VAR_ALL` auf die erweiterte Bitmaske `0x3FFFF` angepasst.
  - Presence-Block aus `HW20_HUE_DEVICE_DATA_DEFAULT` entfernt.

- `HW20_HueBridge/HW20_HueDeviceManager.php`
  - `ApplyPresence()` durch `ApplyConnectivity()` ersetzt.
  - Connectivity wird ausschließlich in der nativen Integer-Variable gespeichert.
  - `Hue_LastSeen` wird nur bei `connected` aktualisiert.
  - Connectivity-Verarbeitung schreibt keinen Presence-/Connectivity-Block mehr in HueData.
  - Die Geräte-Normalisierung entfernt auch bei älteren Datensätzen den bisherigen `presence`-Block.

- `HW20_HueBridge/module.php`
  - Bestehende SSE-Zuordnung ruft nun `ApplyConnectivity()` auf.
  - Empfang, EventProcessor und Gerätezuordnung wurden nicht umgebaut.

### 50.2 Commits

- `52b466800cef7aa92817d8261caf1fa6b249a858` – Replace Hue presence definitions with connectivity
- `4670be387f25456a0f6960d7cb566f8220a55748` – Store Hue connectivity outside HueData
- `e46974a159b64342678b494c65af9e0643fab93a` – Route SSE connectivity events to connectivity handler

Alle Änderungen liegen ausschließlich auf `feature/dev-environment`; `main` wurde nicht verändert. Die Legacy-Definitionskopie blieb unverändert.

### 50.3 Noch ausstehende Prüfungen

- PHP-Syntaxprüfung der drei geänderten Dateien.
- PHPStan und PHPUnit.
- Symbox-Test der drei SSE-Statuswerte.
- Prüfen, dass `Hue_Connectivity` und `Hue_LastSeen` vorhanden und korrekt aktualisiert werden.
- Prüfen, dass `HueData` nach Connectivity-Ereignissen keinen `presence`-Block mehr enthält.
- Prüfen, wie bestehende Symcon-Geräteobjekte die neue Variable erhalten; die Änderung der zentralen Definition allein legt sie in bereits bestehenden Objekten nicht automatisch an.

**Wichtig:** Die Änderungen sind committed, aber noch nicht lokal gepullt, statisch geprüft oder auf der Symbox getestet. Sie gelten daher noch nicht als laufzeitverifiziert.



## 51. Festlegung – Connectivity und LastSeen für Hue-Devices und Zones

**Festgelegt am 18.12.2026 – Grundlage für die Provisionierung**

### 51.1 SSE-Ressourcen und Zuständigkeit

Die Connectivity-Verarbeitung bleibt auf physische Hue-Geräte beschränkt:

- `zigbee_connectivity` mit `owner.rtype = device` liefert den Connectivity-Status eines physischen Hue-Geräts.
- `grouped_light` mit `owner.rtype = zone` liefert den aggregierten Lichtzustand einer Hue-Zone.
- Eine eigene `zigbee_connectivity`-Ressource für eine Zone wird nicht angenommen. Eine aus den Connectivity-Zuständen ihrer Geräte abgeleitete Zonenverfügbarkeit wäre eine separate, eigene Aggregationslogik und ist nicht Bestandteil der aktuellen Umsetzung.

### 51.2 Verbindliche Variablen je Objekttyp

| Objekttyp | `Hue_Connectivity` | `Hue_LastSeen` |
|---|---|---|
| Physisches Hue-Device | Ja | Ja |
| Hue-Zone | Nein | Ja |
| Hue-Room | Kein eigenes Hue-Objekt | Kein eigenes Hue-Objekt |

Bedeutung von `Hue_LastSeen`:

- Beim physischen Device: Zeitpunkt der letzten per `zigbee_connectivity` bestätigten Verbindung (`connected`). Bei `disconnected` oder `connectivity_issue` bleibt der letzte bestätigte Zeitpunkt erhalten.
- Bei einer Zone: Zeitpunkt des letzten empfangenen und erfolgreich verarbeiteten `grouped_light`-SSE-Zustandsereignisses.

Rooms werden nicht als eigenständige Hue-Objekte provisioniert. Ihre interne Abbildung erfolgt weiterhin über HW20 Groups.

### 51.3 Konsequenzen für die Provisionierung

- Die Provisionierung muss physische Devices und Zones unterscheiden.
- Connectivity und LastSeen für physische Devices sind Pflichtvariablen unabhängig von den Lampenfähigkeiten.
- Zones erhalten LastSeen, jedoch keine Connectivity-Variable.
- Die Verarbeitung von `grouped_light` für Zones aktualisiert den nativen Zeitstempel `Hue_LastSeen`.
- Es wird keine abgeleitete Zonen-Connectivity implementiert.
- Die Legacy-Dateien bleiben unverändert; sie dienen höchstens als fachliche Referenz.

### 51.4 Status und nächster Schritt

Diese fachliche Entscheidung ist verbindlich. Die Provisionierung von Devices und Zones ist als nächster Umsetzungsschritt freigegeben. Vor dem PHP-Eingriff werden die vorhandenen Objekt- und Variablen-Erzeugungspfade im aktuellen Modul vollständig abgeglichen und die Zuständigkeit zwischen Modul-Orchestrierung und DeviceManager festgelegt.

Es wurden mit diesem Abschnitt keine PHP-Dateien geändert. Die Connectivity-Änderungen aus Abschnitt 50 sind weiterhin nicht lokal, statisch oder auf der Symbox laufzeitverifiziert.


## 52. Hue-Device- und Zone-Provisionierung

**Stand: 18.12.2026 – Implementierung auf `feature/dev-environment`; statische und Symbox-Prüfung noch offen**

Die Provisionierung wurde aus dem laufenden `HW20_HueDeviceManager` herausgelöst. Der DeviceManager bleibt für die Verarbeitung von Zustandsänderungen und SSE-Ereignissen zuständig.

### 52.1 Zuständigkeiten

- `HW20_HueProvisioningManager.php` erstellt und initialisiert die Symcon-Objekte für physische Hue-Devices und Hue-Zones.
- `module.php` orchestriert die Provisionierung nach erfolgreichem Speichern des normalisierten HueInventory.
- `HW20_HueDeviceManager.php` verarbeitet weiterhin die laufenden Device- und Gruppen-Zustände. Bei erfolgreich verarbeitetem `grouped_light`-Ereignis einer Zone wird zusätzlich deren native Variable `Hue_LastSeen` aktualisiert.
- `HW20_HueApi.php` bleibt unverändert. Die vorhandene Sammelabfrage `HueRequestMultiple()` wird für die benötigten `light`- und `grouped_light`-Ressourcen verwendet.
- `libs/HW20_Definitions.php` bleibt unverändert und liefert weiterhin die zentralen Variablen- und Datenstrukturdefinitionen.

### 52.2 Provisionierungsumfang

**Physische Devices**
- Stabile Objektidentität aus Bridge-Kontext und Hue Device ID.
- Geräte ohne Light-Service werden ebenfalls provisioniert.
- Bei vorhandener Light-Ressource werden die nativen Zustandsvariablen anhand der tatsächlich gelieferten Ressourceneigenschaften ausgewählt.
- `Hue_Connectivity` und `Hue_LastSeen` werden unabhängig von den Lampenfähigkeiten angelegt.
- Stammdaten und Gruppenreferenzen werden in HueData übernommen.

**Zones**
- Es werden ausschließlich Zones als Gruppenobjekte angelegt; Rooms erhalten kein eigenes Symcon-Objekt.
- Die zugehörige `grouped_light`-Ressource wird aus den Zone-Children ermittelt und für den initialen Zustand abgefragt.
- `Hue_LastSeen` wird angelegt; `Hue_Connectivity` wird für Zones ausdrücklich nicht angelegt.
- Eine vorhandene Zonen-Referenz bleibt erhalten. Wenn noch keine Referenz gespeichert ist, wird sie anhand der Device- bzw. Light-Children ermittelt, soweit eine passende provisionierte Lampe vorhanden ist.

### 52.3 Fehlerverhalten und Grenzen

- Vor den ersten Symcon-Objektänderungen werden die für die Provisionierung benötigten API-Antworten geprüft.
- Fehler bei der Provisionierung werden getrennt vom erfolgreichen Speichern des HueInventory zurückgegeben. Das gespeicherte Inventory wird bei einem Provisionierungsfehler nicht zurückgerollt.
- Die Provisionierung aktualisiert vorhandene, über ihre stabilen Idents gefundene Objekte; Identitätskonflikte werden abgewiesen.
- Eine automatische Migration namensbasierter Legacy-Objekte ist nicht Bestandteil dieses ersten Schritts.
- Die Referenzlampe einer Zone wird nur gesetzt, wenn eine passende Device-/Light-Zuordnung im provisionierten Bestand gefunden wird.

### 52.4 Geänderte Dateien und Prüfung

- Neu: `HW20_HueBridge/HW20_HueProvisioningManager.php`
- Geändert: `HW20_HueBridge/module.php`
- Geändert: `HW20_HueBridge/HW20_HueDeviceManager.php`
- Unverändert: `HW20_HueBridge/HW20_HueApi.php`, `libs/HW20_Definitions.php` und sämtliche Legacy-Dateien.

Die Implementierung ist committed. PHP-Syntaxprüfung, PHPStan, PHPUnit sowie die praktische Prüfung auf der Symbox stehen noch aus. Insbesondere müssen die tatsächliche Hue-API-Antwortstruktur für `light` und `grouped_light`, die Objektanlage im bestehenden Symcon-Baum und die LastSeen-Aktualisierung für Zones geprüft werden.

## 53. Abgleich Hue-Provisionierung mit den bewährten Legacy-Methoden

**Stand: 18.12.2026 – Quellcodevergleich abgeschlossen; Korrektur noch nicht begonnen**

Die neue Klasse `HW20_HueProvisioningManager.php` wurde mit den Legacy-Funktionen
`HW20_CreateHueDeviceObject()`, `HW20_CreateHueGroupObject()` und der
Legacy-Initialisierung des Hue Device Managers verglichen.

### 53.1 Festgestellte Abweichungen

- Die neue Klasse verwendet andere Device- und Zone-Idents als die bestehende
  Objektstruktur. Die verbindlichen Legacy-Schemata lauten:
  - Device: `HUE_<BRIDGEKEY>_<DEVICE_ID>`
  - Zone: `HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>`
- Der Bridge-Ident muss aus der vorhandenen Definition
  `HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX` gebildet werden. Der neue
  `HUE_BRIDGE_`-Präfix ist nicht als Ersatz bestätigt.
- Die neue Klasse legt die HueData- und HueDevices-Wurzelkategorien bei Bedarf
  selbst an. Die Legacy-Initialisierung erwartet diese Wurzeln bereits und
  prüft ihre Struktur.
- Bei Devices fehlen gegenüber dem Legacy-Aufbau unter anderem die Ermittlung
  und Übernahme der Legacy-IDs.
- Die Zonenreferenz wird in der neuen Klasse nur gesetzt, wenn noch keine
  `light_rid` vorhanden ist. Die vollständige Referenz muss konsistent
  behandelt werden.
- Die Variablenauswahl der neuen Klasse basiert auf aktuell vorhandenen
  Zustandsfeldern. Die Legacy-Device-Funktion verwendet dagegen die
  Capability-Auswertung; die Zone verwendet eine feste Standardmaske.

### 53.2 Verbindliche Leitlinie

Die getesteten Legacy-Methoden sind die fachliche Referenz für Objektidentität,
Objektfindung, Variablenerzeugung und Referenzermittlung. Ihr Verhalten wird
in die neue Klassenarchitektur übertragen; die Legacy-Dateien selbst bleiben
unverändert.

Dabei gelten weiterhin die aktuellen zentralen Definitionen und die
weiterentwickelte Datenarchitektur:
- Laufende Zustände und Connectivity gehören nicht in HueData.
- Die zentralen Definitionen in `libs/HW20_Definitions.php` bleiben maßgeblich.
- Rooms werden nicht als eigene Hue-Objekte provisioniert; provisioniert
  werden physische Devices und Zones.
- Die Trennung zwischen Provisionierung und laufender Zustandsverarbeitung
  bleibt bestehen.

### 53.3 Nächster konkreter Schritt

Vor jeder Codeänderung wird der tatsächliche Bridge-Ident-Präfix sowie die
bestehende HueData-/HueDevices-Wurzelstruktur anhand der aktuellen Definitionen
und des aktiven Quellcodes verbindlich festgestellt. Danach werden zunächst
nur Bridge-, Device- und Zone-Identbildung sowie die sichere Objektfindung
korrigiert.

Anschließend folgen HueData, Zonenreferenz und Capability-basierte
Variablenauswahl. Jede Änderung wird einzeln abgestimmt. Es wurden bei diesem
Vergleich keine PHP-Dateien geändert; die neue Provisionierung wurde noch
nicht auf der Symbox ausgeführt.

## 54. Korrektur der Hue-Provisionierungs-Ident-Struktur

**Stand: 18.12.2026 – auf GitHub umgesetzt; lokale und Symbox-Prüfung offen**

### 54.1 Änderungen

- `libs/HW20_Definitions.php` enthält jetzt
  `HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX = 'HW20_HueBridge_'`.
  Der Wert wurde aus der geprüften Legacy-Definitionskopie übernommen.
- `HW20_HueProvisioningManager::GetBridgeParentID()` verwendet die
  vorhandenen Wurzelkategorien `HW20_HueData` und `HW20_HueDevices`.
  Beide müssen bereits existieren und als Kategorien unter der erwarteten
  Elternkategorie liegen. Sie werden nicht automatisch neu angelegt.
- Bridge-Kategorien verwenden den bestehenden Ident
  `HW20_HueBridge_<BRIDGEKEY>`.
- Device-Ident:
  `HUE_<BRIDGEKEY>_<DEVICE_ID>`.
- Zone-Ident:
  `HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>`.

### 54.2 Commits

- `5afd2cb0f8e8fd932b342495014230bc6d59e9aa` – Bridge-Ident-Präfix in
  den zentralen Definitionen ergänzt.
- `2a9cb15a716580fe4183aa985d0e91dc05220e6a` – Bridge-, Device- und
  Zone-Identbildung sowie Prüfung der bestehenden Wurzelkategorien an die
  Legacy-Objektstruktur angepasst.

Alle Änderungen liegen ausschließlich auf `feature/dev-environment`;
`main` wurde nicht verändert. Die Legacy-Dateien blieben unverändert.

### 54.3 Noch offen

- Lokalen Pull/Synchronisierung durchführen.
- PHP-Syntaxprüfung, PHPStan und PHPUnit ausführen.
- Die Objekt- und Ident-Suche zunächst nur lesend auf der Symbox prüfen.
- Erst nach erfolgreicher Prüfung die Provisionierung gesondert freigeben
  und ausführen.

**Wichtig:** Die Provisionierung wurde nach dieser Änderung noch nicht auf
der Symbox ausgeführt. Die bisherigen statischen Tests beziehen sich auf
den vorherigen Stand und gelten nicht als Prüfung dieser Änderung.


## 55. Verifikation der Hue-Ident-Struktur und Vorbereitung des Provisionierungstests

**Stand: 18.12.2026 – lokale Prüfungen und lesende Symbox-Bestandsprüfung erfolgreich**

### 55.1 Lokale Prüfungen

Nach dem Pull des korrigierten Stands wurden folgende Prüfungen lokal erfolgreich ausgeführt:

- `php -l .\\libs\\HW20_Definitions.php` – keine Syntaxfehler.
- `php -l .\\HW20_HueBridge\\HW20_HueProvisioningManager.php` – keine Syntaxfehler.
- `vendor\\bin\\phpstan analyse` – keine Fehler.
- `vendor\\bin\\phpunit` – 9 Tests, 32 Assertions erfolgreich.

### 55.2 Lesende Bestandsprüfung auf der Symbox

Die vorhandene Objektstruktur wurde ausschließlich lesend geprüft. Es wurde keine Provisionierung ausgeführt und es wurden keine Objekte verändert.

Bestätigte Hierarchie:

- Framework-Kategorie: ID 30961, Ident `HW20_Framework`.
- HueData-Wurzel: ID 51757, Ident `HW20_HueData`.
- HueDevices-Wurzel: ID 20369, Ident `HW20_HueDevices`.
- Bridge-Kategorie PENTHAUS: ID 35328, Ident `HW20_HueBridge_PENTHAUS`.

Bestätigtes physisches Gerät:

- Name: `Wzi-Lichtband Ost Nemo 01`.
- Objekt-ID: 55412.
- Ident: `HUE_PENTHAUS_1E0A5904_30CC_41B5_8449_5D8A3FACB245`.
- HueData-Variable: ID 51984.
- HueData enthält passende Werte für `symcon_id`, `bridge` und `device_id`; die Device-ID stimmt mit dem Ident überein.
- Light-RID und Gruppenreferenzen sind vorhanden.

Bestätigte Zone:

- Name: `Z-WziDeckeQLights`.
- Objekt-ID: 20904.
- Ident: `HUE_PENTHAUS_ZONE_D48835AA_435E_495E_AF5C_AA482549C895`.
- HueData-Variable: ID 10711.
- HueData enthält passende Werte für `symcon_id`, `bridge`, `resource_type = zone` und `resource_id`; die Resource-ID stimmt mit dem Ident überein.
- `grouped_light_id` ist vorhanden.
- Die gespeicherte Referenz zeigt auf das geprüfte Gerät 55412 und dessen Light-RID.

Damit sind die Elternstruktur, die Bridge-Kategorie, die vollständigen Idents und die Identitätsdaten der beiden geprüften Bestandsobjekte konsistent.

### 55.3 Bewertung des aktuellen ProvisioningManager-Codes

Der aktuelle Code auf `feature/dev-environment` wurde erneut geprüft:

- `CreateOrUpdateDevice()` sucht das Gerät anhand des vollständigen Device-Idents innerhalb der Bridge-Kategorie.
- `CreateOrUpdateZone()` sucht die Zone anhand des vollständigen Zone-Idents innerhalb der Bridge-Kategorie.
- Bei Treffer wird das vorhandene Objekt verwendet; eine neue Kategorie wird nur bei fehlendem Ident angelegt.
- `AssertExistingIdentity()` weist widersprüchliche, bereits vorhandene Identitätswerte in HueData zurück.

Hinweis für die weitere Bewertung: Fehlende Identitätsfelder in einer vorhandenen HueData werden von `AssertExistingIdentity()` aktuell nicht als Konflikt behandelt. Dieses Verhalten ist vor einem späteren Lauf gegebenenfalls gesondert zu bewerten; es wurde noch keine Codeänderung vereinbart.

### 55.4 Nächster Arbeitsschritt

Die eigentliche Provisionierung wurde weiterhin nicht ausgeführt.

Für die nächste Arbeitssitzung ist geplant:

1. Vor dem Lauf eine geeignete Sicherung der betroffenen Bestandsdaten erstellen.
2. Den Provisionierungslauf kontrolliert vorbereiten und die vorhandenen Geräte-/Zonenobjekte vor und nach dem Lauf vergleichen.
3. Danach gezielt mehrere neue Hue-Geräte provisionieren.
4. Zusätzlich eine vollständig neue HW20-Gruppe anlegen und deren Struktur, Referenzen und Zusammenspiel mit den Hue-Geräten prüfen.

Die Auswahl der neuen Geräte und die genaue Definition der neuen HW20-Gruppe werden zu Beginn der nächsten Sitzung gemeinsam festgelegt. Die Provisionierung und Gruppenanlage benötigen eine ausdrückliche Freigabe vor der Ausführung.

Es wurden in dieser Sitzung keine PHP-Dateien geändert und keine Symcon-Objekte angelegt oder verändert. Alle bisherigen Arbeiten und Dokumentationsänderungen bleiben auf `feature/dev-environment`; `main` und die Legacy-Dateien bleiben unverändert.

## 56. Read-only-Scanner für den HW20-Symcon-Bestand vorbereitet

**Stand: 19.12.2026 – Implementierung auf GitHub, lokale Prüfungen erfolgreich; Symbox-Laufzeittest noch offen**

### 56.1 Ziel und Abgrenzung

Für die Prüfung der bereits provisionierten Hue-Objekte wurde
`HW20_HueDeviceManager::ScanSymconInventory(): array` ergänzt.

Der Scanner untersucht ausschließlich die verwaltete HW20-Hue-Struktur
unterhalb der zentralen Framework-Kategorie. Er beginnt bei
`HW20_FRAMEWORK_CATEGORY_ID`, folgt den Kategorien
`HW20_HUE_DATA_IDENT` und `HW20_HUE_DEVICES_IDENT`, berücksichtigt
Bridge-Kategorien mit dem Präfix
`HW20_HUE_DEVICES_BRIDGE_IDENT_PREFIX` und prüft deren direkte
Hue-Objektkategorien mit einer direkten `HueData`-Variable.

Objekte außerhalb dieser HW20-Struktur sind ausdrücklich nicht Teil des
Prüfumfangs. Die unabhängigen HW20-Funktionsgruppen des GroupManagers
werden in diesem Scanner ebenfalls nicht untersucht.

### 56.2 Prüfinhalte und Rückgabe

Der Scanner liest die Symcon-Struktur und HueData-Daten. Er legt keine
Objekte oder Variablen an, verändert keine Eigenschaften und schreibt keine
Werte.

Die Rückgabe enthält:
- Metadaten mit Zeitstempel, Modus `READ_ONLY` und Scope
  `HW20_HUE_STRUCTURE`.
- Eine Liste der gefundenen Hue-Objekte mit Symcon-IDs, Eltern-ID, Name,
  Ident, HueData-ID, erkannter Objektart und Identitätsdaten.
- Objektbezogene und zusammengefasste Fehler.
- Eine Zusammenfassung mit Gesamtzahl, gültigen Objekten, Warnungen,
  Fehlern und erkannten Duplikaten.

Geprüft werden unter anderem die vorhandenen HW20-Wurzelkategorien, der
Typ und das JSON-Format der HueData-Variable, Bridge-Zuordnung,
Symcon-ID, Geräte- bzw. Gruppenidentität, Light-RID und doppelte logische
Hue-Identitäten.

Die logische Duplikatprüfung verwendet bei Geräten Bridge-Key plus
`device_id`; bei Gruppen Bridge-Key plus `resource_type` und
`resource_id`. Das zugehörige `grouped_light_id` wird als erforderliches
Identitätsfeld validiert.

### 56.3 Umsetzung und lokale Prüfungen

- Geänderte PHP-Datei: `HW20_HueBridge/HW20_HueDeviceManager.php`.
- Die Methode ist Bestandteil der bestehenden Klasse; es wurde keine neue
  Klasse angelegt.
- `HW20_HueBridge/module.php` wurde nicht geändert. Die Klasse ist dort
  bereits eingebunden.
- Die Implementierung liegt auf `feature/dev-environment`; `main`
  wurde nicht verändert.
- Die Legacy-Dateien blieben unverändert.

Nach der Synchronisierung des lokalen Klons wurden folgende Prüfungen
erfolgreich ausgeführt:

- `php -l .\\HW20_HueBridge\\HW20_HueDeviceManager.php` –
  keine Syntaxfehler.
- `vendor\\bin\\phpstan analyse` – `[OK] No errors`.

Diese Ergebnisse bestätigen Syntax und statische Analyse. Ein Aufruf der
Methode im IP-Symcon-Laufzeitkontext ist damit noch nicht nachgewiesen.

### 56.4 Sicherungs- und Laufzeitstatus

Der Nutzer hat bestätigt, dass die Symbox bereits gesichert ist.

Der Scanner wurde noch nicht auf der Symbox ausgeführt. Es wurden im Rahmen
dieses Arbeitsschritts keine Symcon-Objekte oder -Werte verändert.

### 56.5 Nächster konkreter Schritt

Den Scanner zunächst über ein separates temporäres IP-Symcon-Testskript
aufrufen. Dafür wird die vorhandene Klasse direkt instanziiert und das
Ergebnis von `ScanSymconInventory()` als JSON ausgegeben.

- Keine Änderung an `module.php`.
- Keine Änderung an produktiven Hue-Objekten oder Variablen.
- Zunächst den tatsächlichen Installationspfad des Moduls und die
  Verfügbarkeit der Klasse im Symcon-Kontext feststellen.
- Danach den reinen Leseaufruf durchführen und die Rückgabe gemeinsam
  prüfen.

Erst nach Auswertung des Ergebnisses wird entschieden, ob Anpassungen am
Scanner erforderlich sind oder eine spätere Integration in eine Modulaktion
sinnvoll ist. Eine solche Integration ist derzeit nicht umgesetzt und nicht
freigegeben.

### 56.6 Erfolgreicher Symbox-Laufzeittest (20.12.2026)

Der Scanner wurde auf der Symbox über ein separates temporäres IP-Symcon-Testskript direkt aufgerufen. Die gemeinsame Definitionsdatei und die Klasse `HW20_HueDeviceManager` wurden dafür explizit eingebunden. Die Methode `ScanSymconInventory()` war vorhanden und wurde erfolgreich ausgeführt.

Ergebnis des rein lesenden Scans:
- 8 Hue-Objekte gefunden.
- 8 Objekte mit Status `VALID`.
- 0 Warnungen, 0 Fehler und 0 Duplikate.
- PENTHAUS: 1 Zone, 1 Raum und 4 Devices.
- SPA: 2 Devices.
- Die bekannten Objekte `Z-WziDeckeQLights` (Symcon-ID 20904, HueData-ID 10711) und `Wzi-Lichtband Ost Nemo 01` (Symcon-ID 55412, HueData-ID 51984) wurden korrekt erkannt.

Der Scan hat keine Symcon-Objekte, Variablen oder Werte angelegt oder verändert. Das Ergebnis wurde ausschließlich in der Skriptausgabe ausgegeben. Eine automatische Ablage in einer Symcon-Variable oder JSON-Datei ist ausdrücklich nicht vorgesehen. Aufrufende Skripte können das zurückgegebene Array bei Bedarf selbst weiterverarbeiten oder speichern.

**Bewertung:** Der Read-only-Scanner ist damit auch im realen Symbox-Laufzeitkontext erfolgreich verifiziert.

### 56.7 Weiteres Vorgehen

- Keine zusätzliche Integration in `module.php` und keine automatische Speicherung des Scan-Ergebnisses.
- Der vollständige HueInventory-Fehlerfalltest mit einer vorübergehend nicht erreichbaren Bridge wird zunächst zurückgestellt und nicht als erledigt betrachtet.
- Die spätere DeviceManager-Synchronisierung aus dem HueInventory bleibt ein separat abzustimmender Entwicklungsschritt.



## 57. Hue-Provisionierung: manuelle Kategorieauswahl und APIRequest-Dokumentation

**Stand: 20.12.2026 – Implementierung und Symbox-Verifikation erfolgreich**

### 57.1 Verbindliches Provisionierungsverhalten

Die Provisionierung von Hue-Devices und Hue-Zones arbeitet mit einer bewussten manuellen Auswahl über die vorhandene Symcon-Objektstruktur:

- Device- und Zone-Kategorien werden nicht automatisch angelegt.
- Eine Ressource wird nur provisioniert, wenn unter der passenden Bridge-Kategorie bereits eine Kategorie mit dem vollständigen erwarteten Ident existiert.
- Vorhandene Kategorien werden aktualisiert; nicht vorhandene Kategorien werden übersprungen.
- Das HueInventory enthält weiterhin alle Devices, Rooms und Zones der Bridge. Die Auswahl der Symcon-Objekte verändert nicht den Hue-Bestand.
- Die Provisionierungsantwort enthält unter provisioning[BRIDGE].inventory die vollständige Liste der Devices und Zones mit Name, Ressourcentyp, vollständiger Hue-ID, erwartetem Symcon-Ident, category_exists und action.

### 57.2 Symbox-Test 1 – ausgewählte Kategorien provisionieren

Der Aufruf über APIRequest lautete:

```json
{
  "bridge": "PENTHAUS",
  "update_inventory": true
}
```

Ergebnis:
- Inventory gespeichert: ok=true, saved=true.
- Provisionierung erfolgreich: provisioning_ok=true.
- 35 Devices aktualisiert, 6 Devices übersprungen.
- 3 Zones aktualisiert, 17 Zones übersprungen.
- Keine Device- oder Zone-Kategorien neu angelegt (devices_created=0, zones_created=0).

Damit wurde die manuelle Auswahl vorhandener Kategorien bestätigt.

### 57.3 Symbox-Test 2 – Device-Kategorie löschen und Referenz bereinigen

Die Symcon-Kategorie O-LS-Außen wurde gelöscht, nicht das physische Hue-Gerät auf der Bridge. Anschließend wurde derselbe update_inventory-Aufruf erneut ausgeführt.

Ergebnis:
- 34 Devices aktualisiert, 7 Devices übersprungen.
- O-LS-Außen wurde mit category_exists=false und action=skipped ausgegeben.
- Die HueData der weiterhin vorhandenen Zone z-schwimmbadterrasse behielt light_rid und name O-LS-Außen.
- device_object_id wurde korrekt auf null gesetzt. Eine veraltete Symcon-Objekt-ID blieb nicht bestehen.

### 57.4 Symbox-Test 3 – leere Kategorie wiederherstellen

Unter der vorhandenen Bridge-Kategorie PENTHAUS wurde O-LS-Außen manuell als leere Kategorie wieder angelegt. Dabei wurden der ursprüngliche Kategoriename und der vollständige Ident verwendet:

```text
HUE_PENTHAUS_788174F7_9393_499E_9A22_6DFC166BB70B
```

Es wurden ausdrücklich keine Variablen und keine HueData manuell angelegt. Danach wurde update_inventory erneut ausgeführt.

Ergebnis:
- 35 Devices aktualisiert, 6 Devices übersprungen.
- O-LS-Außen wurde wieder mit category_exists=true und action=updated erkannt.
- Die Provisionierung baute die Device-HueData einschließlich Stammdaten und Gruppenmitgliedschaften neu auf.
- Neue Symcon-Objekt-ID von O-LS-Außen: 30578.
- Die Referenz in z-schwimmbadterrasse wurde wiederhergestellt und enthält device_object_id=30578; light_rid und name stimmen weiterhin.

### 57.5 Technische Bedienungsdokumentation

Neu angelegt wurde:

- `HW20_HueBridge/docs/HW20_API_BEDIENUNG.md`

Die Datei dokumentiert die Bedienung der Variablen APIRequest und APIResponse, die im aktuellen ProcessAPIRequest vorhandenen Kommandogruppen, Beispiele für JSON-Aufträge sowie die manuelle Anlage ausgewählter Device- und Zone-Kategorien anhand des Feldes ident aus der APIResponse.

Besonders festgehalten ist der wiederholbare Ablauf:
1. update_inventory ausführen.
2. In APIResponse unter provisioning[BRIDGE].inventory den gewünschten Eintrag suchen.
3. name und ident exakt übernehmen.
4. Eine leere Kategorie direkt unter der passenden Bridge-Kategorie anlegen.
5. Keine Variablen oder HueData manuell erstellen.
6. update_inventory erneut ausführen; die Provisionierung legt die benötigten Variablen und HueData an.

Die verbindlichen Ident-Konventionen bleiben unverändert:
- Bridge: HW20_HueBridge_<BRIDGEKEY>
- Device: HUE_<BRIDGEKEY>_<DEVICE_ID>
- Zone: HUE_<BRIDGEKEY>_ZONE_<RESOURCE_ID>

### 57.6 Bewertung

Die manuelle Auswahl, das Überspringen nicht ausgewählter Kategorien, die Bereinigung einer nicht mehr gültigen Symcon-Referenz und die vollständige Wiederherstellung einer leeren Kategorie wurden auf der Symbox erfolgreich nachgewiesen.

Die lokale PHPStan-Prüfung lief nach der Synchronisierung mit `[OK] No errors`. PHPUnit wurde bewusst nicht erneut ausgeführt, da im Repository keine dedizierten Tests für HW20_HueProvisioningManager vorhanden sind und der Lauf daher für diese Änderung keinen zusätzlichen Erkenntnisgewinn versprach.

Es wurden für diese Dokumentationsaktualisierung keine PHP-Dateien geändert. Alle Änderungen erfolgen ausschließlich auf `feature/dev-environment`; `main` und die Legacy-Dateien bleiben unverändert.


## 58. Arbeitssitzung – 21.12.2026: Teach/Apply-Ablauf und Gruppenverwaltung

### 58.1 Geprüfter Ausgangsstand

- Arbeitsbranch: `feature/dev-environment`; `main` bleibt unangetastet.
- Die Gruppenverwaltung liegt als gemeinsame Bibliotheksklasse `libs/HW20_GroupManager.php` vor.
- `HW20_Core/module.php` bindet die Bibliotheksklasse ein. Eine zusätzliche öffentliche Core-Wrapper-Schnittstelle für die Gruppenverwaltung ist nicht vorgesehen.
- Die Klasse wird dort, wo Gruppenfunktionen benötigt werden, direkt als Klassenobjekt verwendet.
- Eine Batch-Methode `AddMembers()` wird ausdrücklich nicht ergänzt. Mehrere Mitglieder werden bei Bedarf durch eine aufrufende `foreach`-Schleife einzeln über `AddMember()` hinzugefügt.
- `SetMembers()` bleibt davon klar getrennt und ersetzt weiterhin die vollständige Mitgliederliste.

### 58.2 Verbindliche nächste Aufgaben – Teach/Apply-Lebenszyklus

Der Ablauf wird praktisch Schritt für Schritt getestet und anschließend als verbindlicher Workflow dokumentiert:

1. **Kategorie/Create/Provisioning:** vorgesehene Kategorie erkennen bzw. anlegen; benötigte Variablen und Profile erzeugen bzw. aktualisieren.
2. **ActionRequests:** im Rahmen des Create-/Provisioning-Schritts prüfen, ob und wie die passenden ActionRequests für Bedienvariablen bereits beim Anlegen eingerichtet werden können. Dies zunächst auf den konkreten Hue-Ablauf begrenzen.
3. **Teach:** ausgewählte Teilnehmer und ihre Hue-Zuordnungen auflösen, erforderliche Zustände frisch von der Bridge lesen und die Szenendaten aufbauen bzw. aktualisieren. Backup-Sicherheitsanforderungen beachten.
4. **Apply:** den gespeicherten Teach-Stand anwenden und Variablen, Zuordnungen sowie tatsächliches Ergebnis kontrollieren.
5. **Dokumentation:** Voraussetzungen, Reihenfolge, API-Aufrufe, erwartete Ergebnisse und Fehlerfälle festhalten.

### 58.3 Zurückgestellter Architekturpunkt

Ein generischer, geräteübergreifender HW20-Action-Mechanismus (z. B. Ein/Aus, Helligkeit, Farbtemperatur, RGB und CIE-x/y) bleibt ein offener Punkt. Zunächst wird nur untersucht und umgesetzt, was für den konkreten Create-/Teach-/Apply-Ablauf erforderlich ist. Eine Ausweitung auf weitere Gerätetypen erfolgt nicht ohne gesonderte Abstimmung.

### 58.4 Arbeitsregeln für die Fortsetzung

- Vor jedem Entwicklungsschritt den aktuellen Stand auf `feature/dev-environment` prüfen.
- Keine Codeänderung ohne vorherige Abstimmung und ausdrückliche Zustimmung.
- Schrittweise vorgehen; Nutzer führt lokale und Symbox-Tests aus und meldet die Ergebnisse zurück.
- Legacy-Dateien bleiben unverändert.
- Bestehende Gruppenfunktionen und verbindliche Ident-Konventionen nicht ohne ausdrückliche Entscheidung verändern.


## 59. Definitions-Migration – erster Schritt umgesetzt und geprüft

**Stand: 21.12.2026 – GitHub-Änderungen integriert; lokale und Symbox-Prüfungen erfolgreich**

### 59.1 Vorgehen und Abgrenzung

Die gemeinsame Datei `libs/HW20_Definitions.php` wird schrittweise um diejenigen Definitionen ergänzt, die das aktuelle Framework tatsächlich benötigt. Es erfolgt keine historische 1:1-Übernahme des alten Symcon-Definitionsskripts.

- `HW20_Secrets` bleibt separat; Zugangsdaten werden weiterhin ausschließlich dort geladen.
- Der bisherige Include der originalen Symcon-Definitions-Datei bleibt während der Migration bestehen.
- Die Legacy-Kopie `HW20_HueBridge/docs/legacy/HW20_Visu_Definitions.php` ist nur Referenz und bleibt unverändert.
- Der alte Include wird erst entfernt, wenn die benötigten Definitionen vollständig migriert und ihre Abhängigkeiten geprüft sind.

### 59.2 Erster migrierter Definitionsbaustein

In `libs/HW20_Definitions.php` wurde `HW20_InitializeHueBridgeDefinitions(): bool` ergänzt. Die Funktion initialisiert `HW20_HUE_BRIDGES` erst, nachdem die benötigten Verbindungs-Konstanten aus `HW20_Secrets` geladen wurden.

Die Konfiguration enthält weiterhin die bestehenden Bridge-Einträge `SPA` und `PENTHAUS`. IP-Adressen und API-Zugangsdaten werden nicht in die gemeinsame Definitionsdatei verschoben, sondern aus den bestehenden Secret-Konstanten übernommen.

In `HW20_HueBridge/module.php` wird die Initialisierungsfunktion nach dem erfolgreichen Laden von `HW20_Secrets` aufgerufen. Bei fehlenden Voraussetzungen wird die Initialisierung mit einer Debug-Fehlermeldung abgebrochen.

Die vorhandene Absicherung mit `defined('HW20_HUE_BRIDGES')` bleibt erhalten. Da einzelne Symcon-Scripts in getrennten PHP-Ausführungskontexten laufen können, ist eine erneute Definition in einem anderen Script-Kontext unproblematisch; innerhalb desselben Kontexts verhindert die Abfrage eine doppelte Definition.

### 59.3 Verifikation

Nach Synchronisierung des lokalen Branches wurden folgende Prüfungen erfolgreich ausgeführt:

- Symbox-Runtime: Secrets geladen und Hue-Konfiguration mit den Bridges SPA und PENTHAUS erfolgreich initialisiert; die Debug-Ausgabe zeigte beide Bridge-Namen und Bridge-Keys.
- PHPStan: ohne Fehler.
- PHPUnit: 9 Tests, 32 Assertions erfolgreich.

### 59.4 GitHub-Änderungen

Alle Änderungen liegen auf `feature/dev-environment`; `main` und die Legacy-Dateien blieben unverändert.

- `libs/HW20_Definitions.php`: Commit `2aedef0439be1225180448c62a3356a6837a0662`.
- `HW20_HueBridge/module.php`: Commit `0f689611f38ea3b1cf874169dc3af0c493acb714`.

### 59.5 Dokumentationsentscheidung und nächster Schritt

Die bestehende API-Bedienungsanleitung `HW20_HueBridge/docs/HW20_API_BEDIENUNG.md` beschreibt die Laufzeitkommandos von `APIRequest` und wird durch diese Definitions-Migration nicht verändert. Die technische Einordnung der Migration und ihre Prüfergebnisse sind in diesem Projektstatus festgehalten.

Als nächster Entwicklungsschritt wird der vereinbarte Teach-/Apply-Lebenszyklus fortgesetzt: zuerst Create/Provisioning und die dabei erforderlichen Variablen, Profile und ActionRequests untersuchen. Vor jedem Codeeingriff wird der aktuelle GitHub-Stand geprüft und die Änderung ausdrücklich abgestimmt.

## 60. Native Hue-Bedienaktionen und RGB-SSE-Aktualisierung

**Stand: 22.12.2026 – Implementierung auf `feature/dev-environment`; lokale Syntax-/Statikprüfung und Symbox-Laufzeittest stehen noch aus.**

### 60.1 Gemeinsames Aktionsskript

- Das vorhandene Symcon-Script `HW20_globalHueActionScript` wird anhand seines Idents in der zentralen Kategorie `HW20_FRAMEWORK`-Scripts gesucht (Kategorie-ID aus den zentralen Definitionsdaten).
- Die Provisionierung überträgt den Inhalt aus `HW20_HueBridge/HW20_globalHueActionScript.php` mit `IPS_SetScriptContent()` in dieses Script.
- Ein vorhandener nicht-leerer Scriptinhalt ohne HW20-Versionsmarker wird nicht überschrieben; die Provisionierung bricht in diesem Fall mit einer Fehlermeldung ab.
- Die Aktionszuweisung erfolgt nur für tatsächlich provisionierte Bedienvariablen:
  - `Hue_On`
  - `Hue_Brightness`
  - `Hue_Color_X` und `Hue_Color_Y`
  - `Hue_Color_RGB`
  - `Hue_Mirek`
- `Hue_MirekValid` bleibt eine reine Statusvariable.

### 60.2 Bediensemantik

- Ein/Aus, Helligkeit und Mirek werden über `set_power_safe` an den vorhandenen `HW20_HueControlManager::SetPowerSafe()` übergeben.
- X/Y sind lokale Einstellwerte. Ihre Action aktualisiert den jeweiligen Wert und die RGB-Vorschau, sendet aber noch keinen Hue-Befehl.
- Die RGB-Aktion akzeptiert ausschließlich den reservierten Aktionswert `1`. Sie überträgt die aktuell gespeicherten X/Y-Koordinaten gemeinsam.
- Bedienvariablen werden erst nach erfolgreicher Safe-Steuerungsantwort aktualisiert. Die vorhandenen Capability- und Grenzwertprüfungen des ControlManagers bleiben maßgeblich.
- Das Aktionsskript nutzt die bestehende Modulinstanz und deren `APIRequest`/`APIResponse`-Schnittstelle; eine zweite Hue-API- oder ControlManager-Implementierung wird nicht aufgebaut.

### 60.3 RGB bei SSE und Zustandsübernahme

- Bei einem Geräte-SSE mit XY-Farbwerten aktualisiert `HW20_HueDeviceManager::ApplyDeviceState()` X/Y und berechnet anschließend die RGB-Variable neu.
- Bei einem Zonen-SSE mit XY-Farbwerten geschieht dasselbe in `ApplyGroupState()`.
- Die Zonen-Provisionierung legt bei vorhandener Farb-Capability ebenfalls die RGB-Variable an.
- Diese Berechnung verwendet ausschließlich `SetValueInteger()` und löst daher keine Action und keinen Hue-Schreibbefehl aus.
- Ein Mirek-SSE ohne XY-Werte verändert die RGB-Vorschau nicht.

### 60.4 Verifikation und nächste Schritte

Noch nicht ausgeführt:
1. `php -l` für die geänderten PHP-Dateien.
2. PHPStan und PHPUnit.
3. Symbox-Provisionierung eines einzelnen Hue-Devices und einer Hue-Zone; Kontrolle der Scriptbefüllung und Action-Zuweisungen.
4. Einzeltests für Ein/Aus, Helligkeit, X/Y-Vorschau, RGB-Commit und Mirek.
5. SSE-Test mit XY für Einzelgerät und Zone; jeweils prüfen, dass RGB aktualisiert wird und kein zusätzlicher Hue-Schreibbefehl ausgelöst wird.
6. Negativtest: Ein vorhandenes, nicht mit dem HW20-Marker gekennzeichnetes Aktionsskript darf nicht überschrieben werden.

Die Implementierung gilt erst nach diesen Prüfungen als abgeschlossen.

## 61. Native Hue-Farbsteuerung – vollständiger Symbox-Funktionstest

**Stand: 22.12.2026 – Implementierung, lokale Prüfungen und praktische Symbox-Tests erfolgreich**

### 61.1 Implementierung und Provisionierung

- Das gemeinsame Aktionsskript liegt als Quelldatei in `HW20_HueBridge/HW20_globalHueActionScript.php`.
- `HW20_HueProvisioningManager::ConfigureVariableActions()` überträgt den Skriptinhalt in das bereits vorhandene Symcon-Script `HW20_globalHueActionScript` und weist dieses den tatsächlich vorhandenen Hue-Bedienvariablen als Custom Action zu.
- Ein vorhandener, nicht leerer Scriptinhalt ohne HW20-Marker wird nicht überschrieben.
- Die Provisionierung legt keine neue Script-Kategorie und kein zusätzliches Scriptobjekt an. Die bestehende Scriptstruktur wird verwendet.
- Auf dem getesteten Hue-Geräteobjekt `wzi-film` (Symcon-Objekt-ID 35301) wurden die Custom Actions für `Hue_On`, `Hue_Brightness`, `Hue_Color_X`, `Hue_Color_Y`, `Hue_Color_RGB` und `Hue_Mirek` bestätigt. `Hue_MirekValid` bleibt eine reine Statusvariable.

### 61.2 Bediensemantik

- Ein/Aus, Helligkeit und Mirek werden über `set_power_safe` an die vorhandene sichere Steuerungslogik des `HW20_HueControlManager` übergeben.
- X und Y sind lokale Einstellwerte. Ihre Änderung aktualisiert die RGB-Vorschau, löst aber keinen Hue-Schreibzugriff aus.
- Die RGB-Aktion verwendet ausschließlich den reservierten Commit-Wert `1`. Sie überträgt die gespeicherten X/Y-Koordinaten gemeinsam an die Hue-Bridge.
- Die Farbtemperatur wird als Mirek-Wert übertragen. Der individuelle zulässige Bereich wird von der Safe-Steuerung anhand der Hue-Ressource geprüft.
- Die RGB-Vorschau wird außerdem bei eingehenden XY-Zustandswerten in `ApplyDeviceState()` bzw. `ApplyGroupState()` neu berechnet. Die Berechnung aktualisiert nur die Symcon-Variable und löst keine Hue-Aktion aus.

### 61.3 Praktische Testergebnisse

Die folgenden Funktionen wurden auf der Symbox am Gerät `wzi-film` erfolgreich getestet:

- Ein/Aus: erfolgreich geschaltet.
- Helligkeit: Änderung erfolgreich; Anzeige plausibel.
- Farbtemperatur: Mirek-Wert 300 erfolgreich übertragen.
- Farbtemperaturstatus: `Hue_MirekValid` wurde auf wahr gesetzt.
- XY/RGB-Vorschau: Nach der Farbtemperaturänderung wurden XY-Werte und ein RGB-Wert berechnet und in Symcon angezeigt.
- RGB-Commit: Die vorbereitete RGB-Farbe wurde über die RGB-Aktion an Hue übernommen; der Nutzer bestätigte den Test als erfolgreich.

Beim vorherigen direkten GET der Light-Ressource wurde für `color_temperature.mirek_schema` der individuelle Bereich 153 bis 500 Mirek ausgelesen. Der zuvor gelesene Zustand `mirek = null` und `mirek_valid = false` bedeutete nicht, dass die Leuchte keine Farbtemperatur unterstützt; das Schema war vorhanden.

### 61.4 Verifikation und Abgrenzung

- Der Nutzer hat nach dem Pull die lokale PHP-Syntaxprüfung, PHPStan und PHPUnit erfolgreich ausgeführt.
- Die oben genannten Bedienfunktionen wurden anschließend praktisch auf der Symbox getestet.
- Der vollständige Farbsteuerungszyklus gilt damit für das geprüfte Gerät als erfolgreich.
- Ein Test an weiteren Gerätemodellen sowie ein vollständiger Test der SSE-Farbaktualisierung für eine Hue-Zone sind damit nicht automatisch nachgewiesen.
- Es wurden für diese Statusaufnahme keine PHP-Dateien geändert.

### 61.5 Capability-Bestand – Ausgangspunkt für die nächste Arbeitssitzung

Die Capability-Funktionen existierten bereits in der Legacy-API und sind dort konkret dokumentiert:

- `HW20_HueReadLightCapabilities()` liest eine einzelne Light-Ressource und extrahiert unter anderem Ein/Aus, Dimming, Mindesthelligkeit, XY-Farbe, Gamut sowie den Mirek-Bereich und dessen Plausibilität.
- `HW20_HueRefreshCapabilitiesCache()` ermittelt die Fähigkeiten aller Lampen einer Bridge und aktualisiert den Bridge-spezifischen Eintrag im zentralen JSON-Cache. Bei unvollständiger Ermittlung wird kein Teil-Cache gespeichert.
- `HW20_HueGetCachedLightCapabilities()` liest den Cache für Bridge-Key und Light-Resource-ID.
- Die Legacy-Funktion `HW20_HueSetLightSafe()` verwendete diesen Cache für die Capability-Prüfung vor dem Schreiben.

Der aktuelle aktive Code besitzt bereits eine andere, funktionierende Form der Prüfung:

- `HW20_HueControlManager::SetLightSafe()` liest die einzelne Light-Ressource live und extrahiert die benötigten Fähigkeiten mit `ExtractCapabilities()`.
- `SetRoomOrZoneSafe()` löst die Lampen einer Zone auf, liest deren Light-Ressourcen live und prüft die Fähigkeiten aller Teilnehmer vor dem Gruppen-Schreibzugriff.
- `HW20_HueProvisioningManager::GetDeviceMask()` wählt die nativen Bedienvariablen derzeit anhand der in der für die Provisionierung gelieferten Light-Struktur vorhandenen Eigenschaften aus. Eine Übernahme der vollständigen Legacy-Capability-Struktur in HueData ist damit nicht nachgewiesen.
- Die aktive `HW20_HueApi` kapselt den HTTP-Transport; die Legacy-Capability- und Cache-Funktionen sind dort nicht als gleichwertige öffentliche Methoden übernommen.

### 61.6 Verbindliche nächste Schritte – Capability und HueData

Die Capability-Arbeit beginnt mit einer Bestandsaufnahme, nicht mit einer Neuentwicklung:

1. Aktuellen Branch und die betroffenen aktiven Dateien erneut auf GitHub prüfen.
2. Die Legacy-Funktionen `HW20_HueReadLightCapabilities()`, `HW20_HueRefreshCapabilitiesCache()` und `HW20_HueGetCachedLightCapabilities()` vollständig mit dem aktiven `HW20_HueControlManager`, `HW20_HueProvisioningManager` und `HW20_HueApi` vergleichen.
3. Den vorhandenen Legacy-JSON-Cache `hue_Capabilities (JSON).json` als Referenz prüfen, sofern er lokal verfügbar ist. Die lokale, nicht versionierte Legacy-Datei darf nicht überschrieben, verschoben oder gelöscht werden.
4. Festlegen, welche Informationen dauerhaft zur Gerätebeschreibung in HueData gehören und welche Informationen nur Laufzeit-/Cache-Daten sind. Laufende Zustände bleiben gemäß bestehender Architektur außerhalb von HueData.
5. Festlegen, ob die Capability-Ermittlung beim Provisioning einmalig/aktualisierend erfolgt und wie Änderungen bzw. veraltete Cache-Einträge behandelt werden.
6. Erst danach die Zuordnung der Variablenmasken zur Capability-Struktur festlegen und einen kleinen Umsetzungsvorschlag abstimmen.
7. Tests für unterschiedliche Leuchtentypen sowie für fehlende oder unvollständige Capability-Angaben definieren.

**Wichtige fachliche Unterscheidung:** Eine Capability beschreibt, was eine Ressource grundsätzlich unterstützt. Ein aktueller Zustand wie `mirek = null` oder `mirek_valid = false` sagt dagegen nur aus, dass aktuell kein gültiger Farbtemperaturwert gesetzt ist. Die heutige Symbox-Abfrage der `wzi-film`-Leuchte hat dies konkret gezeigt: Das Mirek-Schema mit 153 bis 500 war vorhanden, obwohl der anfängliche Mirek-Zustand ungültig war.

### 61.7 Wiedereinstieg für den nächsten Chat

- Zuerst diesen Projektstatus und den aktuellen GitHub-Branch `feature/dev-environment` prüfen.
- Der Farbtest ist abgeschlossen; Ein/Aus, Helligkeit, Mirek, XY/RGB-Vorschau und RGB-Commit nicht ohne neuen Anlass wiederholen.
- Nächste Aufgabe ist ausschließlich die Capability-Bestandsaufnahme und der Abgleich Legacy gegen aktive Klassen.
- Danach Datenmodell und Zuständigkeit für Capability-Daten und HueData gemeinsam festlegen.
- Keine PHP-Änderung ohne vorherige Darstellung des Befunds und ausdrückliche Zustimmung.
- `main`, verbindliche Ident-Konventionen und lokale Legacy-Dateien bleiben unangetastet.


## 62. Zentrale Hue-Capabilities – erste Implementierungsstufe

**Stand: 22.12.2026 – Implementierung auf `feature/dev-environment`; lokale Prüfungen und Symbox-Test stehen noch aus.**

### 62.1 Verbindliche Architektur

- Laufzeitstatus (u. a. `mirek_valid`, aktueller Mirek-Wert, Helligkeit und Farbmodus) wird unabhängig ermittelt und gehört nicht in den statischen Capability-Datensatz.
- Statische Fähigkeiten werden je Bridge-Key und vollständiger Hue-Light-Resource-ID geführt.
- Vorhandene Capability-Datensätze werden bei unveränderter Resource-ID wiederverwendet. Neue Light-IDs werden erstmalig live abgefragt.
- `HW20_HueCapabilityManager` ist die zentrale fachliche Stelle für Extraktion, Validierung und Grenzwertberechnung.
- Die Safe-Steuerung behält ihre Live-Abfrage unmittelbar vor Hue-Schreibzugriffen als zusätzliche Sicherheitskontrolle.
- ProvisioningManager und weitere fachliche Manager sollen dieselbe zentrale Capability-Interpretation verwenden.

### 62.2 Separate Capability-JSON

Das HueBridge-Modul besitzt neben `HueInventory` jetzt die String-Variable `HueCapabilities`. Sie enthält das JSON-Dokument mit:

- `schema_version`
- `generated_at`
- `bridges[BRIDGEKEY].generated_at`
- `bridges[BRIDGEKEY].light_count`
- `bridges[BRIDGEKEY].lights[HUE_RESOURCE_ID]`

Laufzeitwerte wie `mirek_valid` werden nicht gespeichert. Die bisherige Legacy-Datei bleibt unverändert.

Beim `update_inventory` werden die Light-Resource-IDs aus den Device-Services mit `rtype=light` ermittelt. Bereits vorhandene Capability-Einträge werden übernommen; nur bisher unbekannte IDs werden einzeln über die Hue API gelesen. Nicht mehr vorhandene Light-IDs werden beim Neuaufbau des jeweiligen Bridge-Eintrags nicht weitergeführt.

Kann eine erforderliche neue Capability nicht vollständig gelesen werden, wird der Aktualisierungslauf vor dem Speichern des neuen Inventory abgebrochen. Bei einem Fehler beim Speichern des Inventory wird versucht, den vorherigen Capability-JSON-Inhalt wiederherzustellen.

### 62.3 Zentrale Grenzwertberechnung

- `HW20_HueCapabilityManager::ApplyLimits()` enthält jetzt die gemeinsame Grenzwertlogik für Mindesthelligkeit und Mirek.
- `HW20_HueControlManager` delegiert seine bisherige `ApplyCommonLimits()`-Funktion an den CapabilityManager.
- Einzellicht- und Gruppen-Safe-Funktionen behalten ihren bisherigen Ablauf und ihre Live-Abfrage; die Grenzwertberechnung liegt nun zentral.

### 62.4 Noch offene Integrationsschritte

1. ProvisioningManager so umstellen, dass Variablenmasken aus dem zentralen Capability-Modell statt aus eigener Property-Prüfung entstehen.
2. Safe-Steuerung und Capability-JSON konzeptionell verbinden: gespeicherte Daten als stabiler Bestand, Live-Daten weiterhin als unmittelbare Sicherheitsprüfung.
3. Zentrale Gruppenprüfung und gemeinsame Fähigkeiten vollständig gegen gemischte Geräte testen.
4. Fehlerfälle für ungültige/fehlende Capability-JSON, neue Light-ID, nicht erreichbare Bridge und fehlende Mirek-/Dimming-Grenzen testen.
5. PHP-Syntaxprüfung, PHPStan, PHPUnit und Symbox-Laufzeittests durchführen.

**Verifikation:** Die GitHub-Änderungen sind eingecheckt. Es wurden in dieser Sitzung keine PHP-Lint-, PHPStan-, PHPUnit- oder Symbox-Tests ausgeführt. Die Implementierung ist daher eine erste Integrationsstufe und noch nicht als abgeschlossen freigegeben.


## 63. Zentrale Hue-Capabilities – lokale Prüfungen und erster Symbox-Lauf

**Stand: 22.12.2026 – lokale Qualitätsprüfungen und zwei erfolgreiche Symbox-Aktualisierungen**

### 63.1 Lokale Prüfungen

Nach dem Abruf des Branches `feature/dev-environment` wurden die drei betroffenen PHP-Dateien syntaktisch geprüft:

- `HW20_HueBridge/HW20_HueCapabilityManager.php`
- `HW20_HueBridge/HW20_HueControlManager.php`
- `HW20_HueBridge/module.php`

Alle drei Aufrufe von `php -l` meldeten `No syntax errors detected`.

PHPStan meldete zunächst, dass `HW20_HueCapabilityManager` nicht als analysierte Klasse bekannt war. Die lokale Konfiguration `phpstan.neon` enthielt die CapabilityManager-Datei nicht unter `paths`. Nach Aufnahme der Datei in die lokale Analyse wurde ein redundanter `is_array()`-Check beanstandet. Da der Callback-Rückgabewert bereits per PHPDoc als Array typisiert ist, wurde die redundante Prüfung in `BuildBridgeCapabilities()` entfernt.

Die beiden gezielten Korrekturen am CapabilityManager wurden auf `feature/dev-environment` committed:

- `a572443075502836ffeecf345fad5f7f77d9ceaf` – redundante Prüfung von `$Result['data'][0]` entfernt.
- `18de2318089425a3195e9d272fa671b2a2e00450` – redundante Prüfung `is_array($Result)` entfernt.

Danach meldete `vendor\\bin\\phpstan analyse --no-progress`:
`[OK] No errors`.

Der Nutzer bestätigte anschließend auch PHPUnit als vollständig fehlerfrei. Die genaue Testanzahl wurde für diesen Lauf nicht mitgeteilt.

### 63.2 Erster Symbox-Lauf

Auf der Symbox wurde die Aktualisierung gezielt für `PENTHAUS` über die Modulinstanz-ID `51040` ausgelöst:

```php
$BridgeInstanceID = 51040;
$Request = [
    'bridge' => 'PENTHAUS',
    'update_inventory' => true
];
IPS_RequestAction(
    $BridgeInstanceID,
    'APIRequest',
    json_encode($Request, JSON_THROW_ON_ERROR)
);
```

Die Rückgabe war erfolgreich:

- `ok = true`
- `saved = true`
- Aktualisierungszeitpunkt: `2026-12-22T20:58:02+01:00`
- PENTHAUS: 41 Devices, 8 Rooms, 20 Zones
- `provisioning_ok = true`
- Provisionierung: 35 Devices aktualisiert, 6 übersprungen; 3 Zones aktualisiert, 17 übersprungen; keine neuen Objekte angelegt.

Die Variablenprüfung bestätigte:

- `APIRequest`: ID 49405
- `APIResponse`: ID 27235
- `HueInventory`: ID 15450, Länge 130148 Zeichen
- `HueCapabilities`: ID 24313, Länge 43058 Zeichen

Damit ist bestätigt, dass beide JSON-Dokumente als Symcon-String-Variablen vorhanden und befüllt sind. `HueCapabilities` ist derzeit eine IP-Symcon-Variable, keine separate Datei auf dem Dateisystem.

### 63.3 Wiederholungslauf

Ein zweiter gezielter `update_inventory`-Aufruf für `PENTHAUS` war ebenfalls erfolgreich:

- `ok = true`
- `saved = true`
- Aktualisierungszeitpunkt: `2026-12-22T21:04:05+01:00`
- erneut 41 Devices, 8 Rooms und 20 Zones
- `provisioning_ok = true`
- erneut 35 Devices und 3 Zones aktualisiert; keine neuen Objekte angelegt.

Die anschließende Auswertung von `HueCapabilities` ergab für PENTHAUS:

- `light_count = 40`
- gespeicherte Light-Einträge: 40
- `generated_at = 2026-12-22T21:04:05+01:00`

Die Differenz zwischen 41 Devices und 40 Light-Ressourcen ist erwartungsgemäß möglich, da nicht jedes Hue-Device einen Service vom Typ `light` besitzt.

### 63.4 Was damit nachgewiesen ist – und was noch offen bleibt

Nachgewiesen sind:
- PHP-Syntaxprüfung der drei Dateien erfolgreich.
- PHPStan erfolgreich ohne Fehler.
- PHPUnit vom Nutzer als fehlerfrei bestätigt.
- `HueCapabilities` wird angelegt und mit 40 Light-Datensätzen für PENTHAUS gefüllt.
- Zwei aufeinanderfolgende Inventory-/Capability-Aktualisierungen und die anschließende Provisionierung waren erfolgreich.

Noch nicht nachgewiesen ist, dass beim zweiten Lauf tatsächlich keine Hue-GET-Abfragen für die bereits bekannten 40 Light-IDs mehr stattfinden. Der Code übernimmt vorhandene Einträge anhand der Resource-ID; der neue Zeitstempel zeigt lediglich, dass der Bridge-Capability-Datensatz erneut geschrieben wurde. Für einen belastbaren Nachweis ist eine gezielte Messung/Diagnose der Fetch-Aufrufe erforderlich.

Der Fehlerfall einer nicht erreichbaren Bridge wurde noch nicht getestet. Insbesondere muss noch praktisch geprüft werden, dass bei fehlgeschlagener Capability-Ermittlung weder `HueInventory` noch `HueCapabilities` verändert werden.

### 63.5 Nächste Schritte

1. **Capability-Wiederverwendung nachweisen:** Anzahl der tatsächlich ausgeführten Light-GET-Aufrufe beim zweiten Lauf messen; keine bloße Schlussfolgerung aus dem Ergebnis-JSON ziehen.
2. **Fehlerfall testen:** Mit kontrolliertem Testaufbau eine Bridge bzw. eine neue Light-Abfrage unerreichbar machen und vor/nach dem Lauf beide Variableninhalte vergleichen. Keine produktive Bridge unvorbereitet abschalten.
3. **ProvisioningManager analysieren:** Auf GitHub die aktuelle Implementierung von `GetDeviceMask()`, `GetZoneMask()` und sämtlichen Aufrufern prüfen. Noch keine Signaturen oder Implementierungen ändern.
4. **Device-Mask:** Ermitteln, wie die zentrale Capability-Struktur zuverlässig zur Light-Resource-ID des Devices zugeordnet wird.
5. **Zone-Mask:** Erst untersuchen, wie die zugehörigen Light-Ressourcen der Zone aufgelöst und deren Fähigkeiten aggregiert werden. Keine Capability-Eigenschaften allein aus dem `grouped_light`-Objekt ableiten, ohne den tatsächlichen Datenfluss zu prüfen.
6. Danach einen konkreten, kleinen Umsetzungsvorschlag abstimmen und erst nach ausdrücklicher Zustimmung implementieren.

### 63.6 Wiedereinstieg für den nächsten Chat

- Repository: `autopool123/HW20_Symcon`
- Branch: `feature/dev-environment`
- Verbindlicher Projektstatus: diese Datei, Abschnitt 63; Architekturgrundlage Abschnitt 62.
- Letzter dokumentierter PHPStan-Fehler ist mit Commit `18de231` behoben; lokaler PHPStan-Lauf danach ohne Fehler.
- Lokale Syntaxprüfung, PHPStan und PHPUnit sind erfolgreich.
- Symbox: Bridge-Instanz `51040`, Bridge-Key `PENTHAUS`; Inventory-ID `15450`, Capabilities-ID `24313`.
- Letzter erfolgreicher Aktualisierungslauf: `2026-12-22T21:04:05+01:00`.
- Capability-Bestand PENTHAUS: 40 Light-Ressourcen.
- Nächste Aufgabe: zuerst GitHub-Stand prüfen, dann ProvisioningManager-Masken und Aufrufer untersuchen. Keine Codeänderung ohne vorherige Abstimmung und ausdrückliche Zustimmung.
- `main`, verbindliche Hue-Ident-Konventionen und Legacy-Dateien bleiben unangetastet.

## 64. ProvisioningManager – Variablenmasken aus zentralen Hue-Capabilities

**Stand: 23.12.2026 – Implementierung auf `feature/dev-environment`; lokale und Symbox-Prüfungen stehen noch aus.**

### 64.1 Datenfluss

- Das HueBridge-Modul liest den passenden Bridge-Eintrag aus der Symcon-String-Variable `HueCapabilities`.
- Der Capability-Datensatz wird als Argument an `HW20_HueProvisioningManager::ProvisionBridge()` bzw. `ProvisionObject()` übergeben.
- Der ProvisioningManager greift nicht selbst auf Symcon-Variablen zu.
- Die zentrale Interpretation gemeinsamer Funktionen liegt in `HW20_HueCapabilityManager::GetCommonFeatures()`.

### 64.2 Einzelgeräte

- Die Capability wird über die vollständige Light-Resource-ID des Device-Service `rtype=light` aufgelöst.
- Fehlende, ungültige oder nicht zur angefragten Resource-ID passende Datensätze führen zum Abbruch der Provisionierung.
- Geräte ohne Light-Service behalten ihre Basisvariablen; es werden keine Light-Bedienvariablen ergänzt.

### 64.3 Zonen

- Die Zone-Mitglieder werden über `children` aufgelöst.
- `rtype=device` wird über die Device-ID auf den zugehörigen Light-Service abgebildet; `rtype=light` wird direkt über die Light-Resource-ID zugeordnet.
- Geräte ohne Light-Service werden ignoriert.
- Die Capability einer Zonenfunktion gilt nur dann als vorhanden, wenn alle ermittelten Light-Teilnehmer diese Funktion unterstützen.
- Farbtemperatur wird nur dann als Bedienfunktion angeboten, wenn alle Teilnehmer einen plausiblen und nutzbaren Mirek-Bereich besitzen.
- Bei einer Zone ohne ermittelte Light-Teilnehmer werden keine optionalen Light-Bedienvariablen aus den grouped_light-Properties abgeleitet.

### 64.4 Unveränderte Sicherheitsgrenzen

- Die Live-Abfragen und Safe-Prüfungen des `HW20_HueControlManager` vor Hue-Schreibzugriffen bleiben unverändert.
- Die neue Capability-Auswertung steuert nur, welche Variablen bei der Provisionierung angelegt bzw. aktualisiert werden.
- Es wurden keine Hue-Geräte gestoppt oder geschaltet; die Änderung betrifft ausschließlich den Codepfad der Provisionierung.
- Keine Ident-Konventionen, Kategorien oder bestehenden Objektzuordnungen wurden geändert.

### 64.5 Geänderte Dateien und Commits

- `HW20_HueBridge/HW20_HueCapabilityManager.php` – gemeinsame Capability-Auswertung; Commit `4bfd0c7bb2463460717f181e2ce83764adcac3c2`.
- `HW20_HueBridge/HW20_HueProvisioningManager.php` – Capability-Übergabe, Light-/Zonenauflösung und Capability-basierte Masken; Commits `43e2fae44717cbcfc06ff57616e83af99f1581d` und `27557863d2b1ac8feee1aaf87262b3c746f91d5b`.
- `HW20_HueBridge/module.php` – Laden und Weiterreichen des Bridge-Capability-Bestands; Commit `ae0753c38c79704ca3f2592d97f493b5960055aa`.

### 64.6 Noch ausstehende Verifikation

1. PHP-Syntaxprüfung der drei geänderten Dateien.
2. PHPStan und PHPUnit.
3. Symbox-Provisionierung eines einzelnen Light-Devices und einer Zone.
4. Prüfen, ob die Variablenmasken bei Einzelgeräten und gemischten Zonen den Capability-Datensätzen entsprechen.
5. Prüfen, dass ein fehlender Capability-Datensatz sauber zum Provisionierungsfehler führt und keine Teil-Provisionierung auslöst.
6. Sicherstellen, dass die Provisionierung weiterhin ausschließlich bereits vorhandene Symcon-Kategorien aktualisiert.

Bis zum Abschluss dieser Prüfungen ist die Integration implementiert, aber noch nicht als verifiziert freigegeben.


## 65. Dokumentations-Meilenstein – externe Script-API und End-to-End-Praxisprojekt

**Stand: 23.12.2026 – Dokumentationsarbeit auf `feature/dev-environment`.**

### 65.1 Anlass und Ziel

Die bisher implementierten und getesteten Hue-Funktionen werden vor Beginn des ersten vollständigen Praxisprojekts konsolidiert dokumentiert. Ziel ist eine nachvollziehbare Übersicht der von außen aufrufbaren Modulbefehle, der zentralen Variablen-Custom-Action und der direkt verwendbaren Manager-Methoden.

Die ausführliche Schnittstellenbeschreibung liegt in:

- `HW20_HueBridge/docs/HW20_HueBridge_SCRIPT_API.md`

Sie beschreibt Parameter, Aufrufmuster, Wirkungen, Einschränkungen und die Trennung zwischen Modul-API und internen Manager-Methoden.

### 65.2 Aktueller verifizierter Stand

- Die zentrale Variablen-Custom-Action `HW20_globalHueActionScript` ist vorhanden und wurde an den Hue-Bedienvariablen provisionierter Geräte/Zonen getestet.
- Einzellicht-Steuerung über die Safe-Logik wurde praktisch getestet: Ein/Aus, Helligkeit, Mirek und XY/RGB-Farbsteuerung.
- Die Capability-gesteuerte Provisionierung wurde lokal mit PHP-Syntaxprüfung, PHPStan und PHPUnit geprüft; der Nutzer bestätigte die Läufe als fehlerfrei.
- Die Symbox-Provisionierung eines einzelnen Geräts (WZI-Film) und einer Zone (Z-WziDeckeQLights) war erfolgreich. Die Capability-Datensätze der vier Zonenmitglieder zeigen übereinstimmend Ein/Aus, Dimmen, XY und Farbtemperatur; die gemeinsame Mirek-Spanne beträgt 200–370.
- Der aktuelle Bestand PENTHAUS enthält 40 Light-Capability-Datensätze.
- Die bestehende Hue-Teach-Funktion wurde bereits erfolgreich mit einer Szenenvariable und einer HW20-Gruppe getestet.

### 65.3 Wichtige Einschränkungen und offene API-Bausteine

1. **Apply Execute (Stand der damaligen Bestandsaufnahme):** Zu diesem Zeitpunkt unterstützte `HW20_TeachManager::ApplyScene()` ausschließlich `dry_run`. Dieser offene Punkt wurde inzwischen umgesetzt; siehe Abschnitt 66. Der praktische End-to-End-Test steht weiterhin aus.
2. **Detail-Aggregator fehlt:** Eine zentrale öffentliche Methode, die `HueData`, `HueCapabilities`, aktuelle Symcon-Zustände und ggf. `GroupData` für Visu-Detailseiten zusammenführt, ist noch nicht nachgewiesen. Als nächster API-Baustein ist eine solche Objekt-/Gruppendetail-Abfrage zu spezifizieren.
3. **Externe Schnittstellen klar trennen:** Modulbefehle sind der bevorzugte Einstieg für aufrufende Scripte. Öffentliche Methoden der Manager-Klassen sind nicht automatisch als dauerhaft stabile externe API freigegeben.
4. **Variablenprofile:** Technische Fähigkeiten und Grenzwerte liegen in `HueCapabilities`; sie sind keine IP-Symcon-Variablenprofile. Die sichere Validierung bleibt unabhängig von der Visu im ControlManager.

### 65.4 Nächstes Ziel: vollständiges HW20-Praxisprojekt

Der nächste Entwicklungsabschnitt ist kein isolierter Funktionstest, sondern ein realer End-to-End-Aufbau:

1. Geeignete vorhandene Hue-Devices und Zonen auswählen und in Symcon provisionieren.
2. Mehrere HW20-Gruppen mit unterschiedlichen Kombinationen aus Devices und Zonen erstellen.
3. Gruppen auflösen und Teach-Teilnehmer vorbereiten.
4. Aktuelle Zustände lesen und mehrere Szenen teachen.
5. Szenen zunächst über Dry-Run prüfen.
6. Die fehlende Execute-Funktion abstimmen, implementieren und testen; anschließend Szenen tatsächlich abspielen.
7. Die zentrale Objekt-/Gruppendetail-Abfrage ergänzen und als Grundlage für IPSView-Detailseiten verwenden.

### 65.5 Verbindliche Vorgehensweise

- Vor jedem Codeeingriff aktuellen GitHub-Stand prüfen.
- Keine Codeänderung ohne vorherige Abstimmung und ausdrückliche Zustimmung.
- Bestehende Ident-Konventionen, Datenverantwortlichkeiten und die read-only-Eigenschaft des Inventory-Scanners nicht verändern.
- `main` und die Legacy-Dateien bleiben unangetastet.
- Das Praxisprojekt wird Schritt für Schritt aufgebaut und jeder Schritt erst nach erfolgreicher Prüfung fortgesetzt.


## 66. Apply Execute implementiert – 23.12.2026

### 66.1 Umsetzung

Die bisherige Einschränkung von `HW20_TeachManager::ApplyScene()` auf `dry_run` wurde aufgehoben. Die Modi sind jetzt:

- `dry_run`: vollständige Validierung und Speicherung des Apply-Plans in `InstructionJson`; es werden keinerlei Schaltbefehle ausgelöst.
- `execute`: vollständige Validierung vor der ersten Aktion. Bei Validierungsfehlern wird der Plan gespeichert, aber kein Teilnehmer geschaltet.

### 66.2 Ausführungswege

- Hue-Einzellichter und Hue-Zonen werden ausschließlich über `HW20_HueControlManager::SetPowerSafe()` ausgeführt. Damit bleiben Capability-Prüfung, Live-Sicherheitsprüfung und Versorgungsorchestrierung im bestehenden ControlManager.
- KNX- und sonstige `otherObjects` werden ausschließlich über `RequestAction($VariableID, $DesiredState)` aufgerufen. Es wird kein `SetValue()` als Schaltbefehl verwendet.
- Ein Fehler bei einem Teilnehmer stoppt die Verarbeitung der nachfolgenden Teilnehmer nicht. Einzelergebnisse und Fehler werden in `InstructionJson` dokumentiert.
- Der Plan wird vor Beginn der Ausführung und nach jedem Teilnehmer fortgeschrieben. Damit bleibt der zuletzt gespeicherte Ausführungsstand nachvollziehbar.
- Gespeicherte `transition`-Werte werden weiterhin als nicht unterstützte Einstellung gewarnt; sie werden nicht an den ControlManager übergeben.

### 66.3 Geänderte Dateien und Commits

- `HW20_HueBridge/HW20_TeachManager.php`: Apply-Ausführung ergänzt; Hue über Safe-ControlManager, KNX/OtherObjects über RequestAction. Commit: `1e22b7c76d20028e10c3b4ec94c8efe89a14bee4`.
- `HW20_HueBridge/module.php`: initialisierte Hue API wird an den TeachManager weitergegeben. Commit: `927955aae244e8b45e168cafb3c06565968a13ec`.
- `HW20_HueBridge/docs/HW20_HueBridge_SCRIPT_API.md`: API-Verhalten und Ausführungswege dokumentiert. Commit: `a06a474a2ae1ab3b9023cc9d57d7d20a3e997c72`.

### 66.4 Noch ausstehend

- Lokale Syntaxprüfung, PHPStan und PHPUnit nach der Implementierung.
- Praktischer End-to-End-Test ist ausdrücklich dem geplanten HW20-Praxisprojekt vorbehalten. Bis dahin gilt Execute als implementiert, aber nicht praktisch verifiziert.
- Insbesondere muss dort geprüft werden, wie die verwendeten KNX-Variablen auf Symbox auf `RequestAction()` reagieren und wie die Hue-/Versorgungssequenz im realen Aufbau abläuft.


## 67. Inventory-Provisionierung auf der Symbox erfolgreich – 23.12.2026

### 67.1 Anlass und Fehlerkorrektur

Nach dem vorherigen Symbox-Lauf mit `ok=true`, `saved=true`, aber `provisioning_ok=false` wurde der Fehler `Ungültiger Capability-Datensatz für Light ok.` analysiert. Ursache war die Übergabe eines einzelnen Light-Capability-Datensatzes an `GetCommonFeatures()`, obwohl die Methode eine nach vollständiger Light Resource ID indizierte Sammlung erwartet.

Der abgestimmte Minimalpatch verpackt den einzelnen Datensatz in `HW20_HueProvisioningManager.php` an beiden betroffenen Aufrufstellen in eine Sammlung mit `$LightRID` als Schlüssel. `GetCommonFeatures()`, das Capability-Datenmodell und die übrige Provisionierungslogik blieben unverändert.

- Geänderte Datei: `HW20_HueBridge/HW20_HueProvisioningManager.php`
- Commit: `2635611e133a092b8c977313acf3084478dc150f`
- Der Patch wurde auf dem Branch `feature/dev-environment` verifiziert.
- Der Nutzer bestätigte lokale Syntaxprüfung, PHPStan und PHPUnit als fehlerfrei.
- Anschließend wurde ausschließlich diese PHP-Datei auf die Symbox übernommen.

### 67.2 Erfolgreicher Symbox-Gesamttest

**Datum/Uhrzeit:** 23.12.2026, 21:25:54 Uhr (+01:00)  
**Modulinstanz:** 51040  
**Bridge-Key:** `PENTHAUS`  
**Request:**

```json
{
  "bridge": "PENTHAUS",
  "update_inventory": true
}
```

**Gesamtergebnis:**

| Feld | Ergebnis |
|---|---|
| `ok` | `true` |
| `saved` | `true` |
| `provisioning_ok` | `true` |
| `bridge_count` | 2 |
| PENTHAUS Devices | 41 |
| PENTHAUS Rooms | 8 |
| PENTHAUS Zones | 20 |

**Provisionierung PENTHAUS:**

| Typ | Erstellt | Aktualisiert | Übersprungen |
|---|---:|---:|---:|
| Devices | 0 | 35 | 6 |
| Zones | 0 | 3 | 17 |

Die übersprungenen Objekte hatten keine passende vorhandene Symcon-Kategorie. Das entspricht der verbindlichen Architektur: Der ProvisioningManager legt keine neuen übergeordneten Device-/Zone-Kategorien an. Die vorhandenen Kategorien wurden aktualisiert; es wurden keine neuen Kategorien erzeugt.

### 67.3 Bewertung

Der Inventory- und Provisionierungsablauf ist nach der Capability-Korrektur auf der realen Symbox erfolgreich bestätigt. Der konkrete Fehler `Ungültiger Capability-Datensatz für Light ok.` ist in diesem Lauf nicht mehr aufgetreten.

Wichtig bleibt die getrennte Bewertung der drei Statusfelder: `ok` und `saved` bestätigen Inventory-Aktualisierung und Speicherung; erst `provisioning_ok=true` bestätigt zusätzlich die erfolgreiche Provisionierung.

Der vollständige reproduzierbare Ablauf einschließlich Request, Aufruf, Auswertung, Testergebnis und Fehlerfall-Vorbereitung ist in `HW20_HueBridge/docs/HW20_WORKFLOW_INVENTORY.md` dokumentiert.

### 67.4 Noch offen – Fehlerfalltest

Als nächster Test ist die vorübergehende Nichterreichbarkeit einer konfigurierten Hue-Bridge zu prüfen. Vorher muss der bestehende Wert der `HueInventory`-Variable gesichert werden.

Erwartung:

- `ok=false`
- `saved=false`
- Die bestehende `HueInventory`-Variable bleibt unverändert.

Der Fehlerfalltest ist noch nicht durchgeführt.

### 67.5 Nächster Arbeitsschritt

1. Fehlerfalltest mit vorheriger Sicherung der `HueInventory`-Variable durchführen.
2. Danach gemäß vereinbarter Roadmap das HW20-Praxisprojekt mit Gruppenverwaltung sowie anschließend Teach und Apply fortsetzen.



## 68. Hue-Aktionsskript – kontrollierte Fehlerbehandlung auf der Symbox bestätigt

**Stand: 24.12.2026 – Commit `85a348109965d754595322f2bd661873ac0c41d5`; automatische Übertragung und Funktionstest erfolgreich.**

### 68.1 Anlass

Bei einer Hue-Leuchte mit zeitweiligen Kommunikationsproblemen meldete die Hue-API einen Fehler beim Schreiben der Helligkeit. Das gemeinsame Aktionsskript `HW20_globalHueActionScript` warf daraufhin eine `RuntimeException`, wodurch IP-Symcon einen Fatal Error ausgab.

Die betroffene Hue-Resource-ID war:

`7246b995-1698-4ff2-92d2-630330c29791`

Die Leuchte reagierte im Fehlerzeitraum auch in der Hue-App nicht. Damit war die Ursache ein zeitweiliges Hue-/Zigbee-Kommunikationsproblem und kein fehlerhaftes HW20-Steuerungsformat.

### 68.2 Abgestimmte Fehlerbehandlung

In `HW20_HueBridge/HW20_globalHueActionScript.php` wurde ausschließlich die Behandlung einer fehlgeschlagenen bzw. ungültigen Safe-Steuerungsantwort angepasst:

- Die konkrete Fehlermeldung wird bevorzugt aus `write_result.error` gelesen.
- Die Meldung wird mit `IPS_LogMessage('HW20 Hue Action', $Message)` im Symcon-Log protokolliert.
- Das Aktionsskript beendet die Verarbeitung kontrolliert mit `return;`, statt an dieser Stelle eine `RuntimeException` auszulösen.
- Bedienvariablen werden weiterhin erst nach bestätigtem Safe-Ergebnis aktualisiert. Bei einem fehlgeschlagenen Schreibauftrag bleibt daher der letzte bestätigte Variablenwert erhalten.
- Der vorhandene `finally`-Block gibt das Semaphore auch beim kontrollierten Abbruch frei.

Andere Exceptions für vorgelagerte Programmier-, Konfigurations- und Eingabefehler bleiben bestehen. Es wird nicht pauschal jeder Fehler unterdrückt.

### 68.3 Änderung und Übertragung

- Geänderte Datei: `HW20_HueBridge/HW20_globalHueActionScript.php`
- Commit auf `feature/dev-environment`: `85a348109965d754595322f2bd661873ac0c41d5`
- Die Datei wurde nach dem Commit erneut von GitHub abgerufen und der neue Fehlerbehandlungsblock verifiziert.
- Anschließend wurde das Modul über die IP-Symcon-Modulverwaltung mit dem aktuellen GitHub-Stand synchronisiert.
- Der vorhandene Inventory-/Provisionierungsablauf wurde über `APIRequest` für `PENTHAUS` mit `update_inventory=true` erneut ausgeführt.
- Der ProvisioningManager übertrug die aktualisierte lokale Vorlagendatei automatisch in das zentrale Symcon-Skript `HW20_globalHueActionScript`. Eine manuelle Änderung des zentralen Skripts war nicht erforderlich.
- Die anschließende Kontrolle des zentralen Symcon-Skripts bestätigte den neuen Block mit `write_result.error`, `IPS_LogMessage(...)` und `return;`.

### 68.4 Symbox-Funktionstest

Der Nutzer führte anschließend einen Funktionstest mit der zuvor problematischen Hue-Leuchte durch und bestätigte: **„nun funktioniert es wie erwartet“**.

Damit ist die kontrollierte Fehlerbehandlung auf der realen Symbox praktisch bestätigt. Der zuvor auftretende Fatal Error wird bei einem fehlgeschlagenen Hue-Schreibauftrag vermieden; die abgestimmte Fehlerbehandlung ist aktiv.

### 68.5 Ergebnis und Status

- GitHub-Änderung: umgesetzt.
- Automatische Übertragung durch Provisionierung: bestätigt.
- Zentrales Symcon-Aktionsskript: neue Version kontrolliert.
- Symbox-Funktionstest: vom Nutzer als erwartungsgemäß erfolgreich bestätigt.

**Status: abgeschlossen und auf der Symbox getestet.**


## 69. Zentrale Datenhaltung in HW20_Core – Implementierung auf feature/dev-environment

### 69.1 Architekturentscheidung

Frameworkweite Hue-Datenbestände werden zentral durch die einzige Instanz von `HW20_Core` verwaltet:

- `HueInventory`: gemeinsames normalisiertes Inventory aller konfigurierten Hue-Bridges.
- `HueCapabilities`: gemeinsamer Capability-Bestand aller konfigurierten Hue-Bridges.
- `HW20_HueBridge`: zuständig für Bridge-Konfiguration, Hue-API-Kommunikation und die Ausführung der Bridge-bezogenen Abläufe; keine eigenen Kopien der frameworkweiten Datenvariablen.

### 69.2 Implementierung

- `HW20_Core/module.php` registriert `HueInventory` und `HueCapabilities` als zentrale Stringvariablen.
- `HW20_HueBridge/module.php` registriert diese Variablen nicht mehr je Bridge-Instanz.
- Die Bridge-Implementierung ermittelt die zentrale Core-Instanz anhand der Modul-ID und greift über die zentralen Variablen-Idents auf die Daten zu.
- Bei keiner oder mehreren Core-Instanzen wird kontrolliert abgebrochen; es wird keine beliebige Instanz ausgewählt.
- Alle bisherigen Lese- und Schreibstellen für Inventory und Capabilities wurden auf die zentrale Datenhaltung umgestellt, einschließlich Inventory-Update, Capability-Lesen und Einzelobjekt-Provisionierung.

### 69.3 Initialer Neuaufbau der zentralen Daten

Eine Übernahme der bisherigen Bridge-Kopien ist nicht vorgesehen. Nach Aktualisierung beider Module auf der Symbox und erfolgreichem `ApplyChanges` der einzigen `HW20_Core`-Instanz werden die zentralen Variablen `HueInventory` und `HueCapabilities` durch einen vollständigen Inventory-Lauf über alle konfigurierten Bridges neu aufgebaut.

Dafür muss der Aufruf `update_inventory` **ohne** das Feld `bridge` erfolgen. Ein Aufruf mit `bridge: PENTHAUS` aktualisiert nur diese Bridge und ist für den initialen vollständigen Neuaufbau nicht ausreichend.

Die bisherigen Variablen unter den HueBridge-Instanzen werden durch die Codeänderung nicht automatisch gelöscht. Sie bleiben bis zur erfolgreichen Prüfung der zentralen Daten als Altbestand erhalten. Erst danach können sie bei Bedarf manuell entfernt werden.

### 69.4 Grenzen der Änderung

- Keine Änderung an Hue-API-Aufrufen, Normalisierung, Capability-Schema oder Provisionierungslogik.
- Keine Änderung an Ident-Konventionen oder Kategorien.
- Keine Symbox-Aktion durch diese Repository-Änderung.
- `main` bleibt unverändert.


## 70. Zentrale Hue-Provisioning-Übersicht im HW20_Core

**Stand: 25.12.2026 – Implementierung auf `feature/dev-environment`.**

### 70.1 Ziel

Die nach jedem Inventory-Lauf benötigte Übersicht über bereits angelegte und noch fehlende Hue-Objekte wird unabhängig von der jeweils letzten `APIResponse` dauerhaft im zentralen `HW20_Core` bereitgestellt.

### 70.2 Datenhaltung und Aufbau

- Neue zentrale Stringvariable: `HueProvisioningOverview`.
- Die Variable wird in `HW20_Core::Create()` und `ApplyChanges()` registriert.
- Die Übersicht wird aus dem gespeicherten `HueInventory` und der aktuellen Symcon-Objektstruktur neu erzeugt.
- Die Bridges stehen alphabetisch sortiert als oberste JSON-Schlüssel.
- Je Bridge stehen zuerst `existing`, danach `missing`.
- Vorhandene Objekte enthalten ausschließlich `ident`, `name` und `symcon_id`.
- Fehlende Objekte enthalten ausschließlich `ident` und `name`.
- Die Einträge innerhalb beider Listen werden nach Name, bei Gleichstand nach Ident sortiert.
- Es werden keine Hue-IDs, Ressourcentypen, Capability-Daten oder Laufzeitstatus in diese Arbeitsübersicht übernommen.

### 70.3 Aktualisierung

Nach jedem erfolgreich gespeicherten Inventory-Lauf wird die Übersicht für alle Bridges aufgebaut, die im resultierenden zentralen Inventory enthalten sind. Das gilt auch bei einem gezielten Update nur einer Bridge: Die anderen Bridges bleiben in der Übersicht enthalten und werden anhand des vollständigen gespeicherten Inventars erneut ausgewertet.

Die Übersicht wird nur dann überschrieben, wenn sie vollständig für alle enthaltenen Bridges erzeugt und als JSON kodiert werden konnte. Fehler werden in der API-Antwort unter `overview_errors` ausgewiesen; `overview_saved` zeigt den Speichervorgang an. Ein Fehler der Übersicht macht das bereits erfolgreich gespeicherte HueInventory nicht rückgängig.

### 70.4 Architekturgrenzen

- `HueInventory` bleibt die alleinige Quelle der Hue-Strukturdaten.
- `HueProvisioningOverview` ist eine abgeleitete, jederzeit neu erzeugbare Dokumentations- und Arbeitsübersicht.
- Die vorhandene Provisionierungslogik, Ident-Konventionen und Kategorien werden nicht verändert.
- Die Übersichtsanalyse führt ausschließlich lesende Symcon-Objektabfragen aus.
- `APIResponse` bleibt die Antwort des jeweils letzten Requests und ist nicht länger die einzige Stelle, an der die Übersicht über vorhandene/fehlende Objekte nachvollzogen werden kann.

### 70.5 Geänderte Dateien und Commits

- `HW20_Core/module.php`: Registrierung der zentralen Variable. Commit `ea92762396b6fd4bfd00d29785779c39709359bd`.
- `HW20_HueBridge/HW20_HueProvisioningManager.php`: Aufbau der vorhandenen/fehlenden Einträge einschließlich Symcon-ID. Commits `59f542081bf2e1538e6174de1f3472a5b08a69e3` und `3465743cfa7c0130091626dc2f1ad0c75e9ec4cc`.
- `HW20_HueBridge/module.php`: Aktualisierung der zentralen Übersicht nach dem Inventory-Lauf. Commits `9c2ec78f59daec2c449f4c56c68f78ad2523a009` und `341515f5669b7a2ed40e0b37c938cc7b5c8534b8`.

### 70.6 Noch ausstehende Verifikation

1. Lokale PHP-Syntaxprüfung der drei geänderten Dateien.
2. PHPStan und PHPUnit.
3. Modul-Synchronisierung und ApplyChanges der HW20_Core-Instanz auf der Symbox.
4. Vollständigen Inventory-Lauf ausführen und Inhalt der neuen Core-Variable kontrollieren.
5. Gezielt nur eine Bridge aktualisieren und sicherstellen, dass die Übersicht weiterhin beide Bridges enthält.


## 71. Dokumentationsstand – zentrale Hue-Provisioning-Übersicht

**Stand: 25.12.2026 – Dokumentation auf `feature/dev-environment` ergänzt.**

Die Implementierung aus Abschnitt 70 ist jetzt zusätzlich in der technischen Dokumentation, der Script-/Schnittstellen-API und der praktischen Inventory-Anleitung beschrieben.

### 71.1 Ergänzte Dokumente

- `HW20_HueBridge/docs/HW20_PROVISIONING_OVERVIEW.md`
  - Eigenständige technische Beschreibung der Datenhoheit, JSON-Struktur, Ident-Ermittlung, Symcon-ID-Auflösung, Aktualisierungslogik, Fehlerbehandlung und Verifikation.
- `HW20_HueBridge/docs/HW20_HueBridge_SCRIPT_API.md`
  - Neuer Abschnitt zur dauerhaften Provisioning-Übersicht und zur Verwendung von `HueProvisioningOverview` nach `update_inventory`.
  - Statusfelder `overview_saved` und `overview_errors` erläutert.
- `HW20_HueBridge/docs/HW20_WORKFLOW_INVENTORY.md`
  - Praktischer Symcon-Weg zur Core-Variable ergänzt.
  - Vollständiger und gezielter Inventory-Aufruf sowie Prüfung und Verwendung der `existing`-/`missing`-Einträge dokumentiert.

### 71.2 Dokumentationsregeln und Architekturgrenzen

- `HueInventory` bleibt die Quelle der Hue-Strukturdaten.
- `HueProvisioningOverview` ist eine abgeleitete Bestands- und Arbeitsübersicht.
- `APIResponse` bleibt requestbezogen und ist nicht die dauerhafte Ablage.
- Die Provisionierung legt weiterhin keine übergeordneten Symcon-Kategorien an.
- Die Übersicht selbst verändert keine Symcon-Objekte.
- Vorhandene Objekte werden mit Ident, Name und Symcon-ID geführt; fehlende Objekte mit Ident und Name.
- Ein Fehler beim Erzeugen der Übersicht wird separat gemeldet und macht ein bereits erfolgreich gespeichertes Inventory nicht rückgängig.

### 71.3 Dokumentations-Commits

- Technische Dokumentation: `13ddcd5e4fc9a65d04e653d6a1a197bcf2afa076`
- Script-/Schnittstellen-API: `2140cb20fba1304ea52f5e0461497e33b33d945f`, Nummerierung korrigiert mit `b0e0bf2e2de9ccf76cb1c58cd3eb30908b01008b`
- Inventory-Workflow: `99f288e3203d483b4a632bd64ad54d394de42f99`

### 71.4 Gesamtstatus

**Dokumentation: abgeschlossen.**  
**Implementierung: auf GitHub eingecheckt.**  
**Lokale Prüfungen und Symbox-Verifikation: noch ausstehend.**

Die neue Variable und die tatsächliche JSON-Ausgabe dürfen erst nach PHP-Syntaxprüfung, PHPStan/PHPUnit und anschließendem Symbox-Test als praktisch bestätigt gelten. Die Testschritte sind in `HW20_PROVISIONING_OVERVIEW.md` Abschnitt 9 festgehalten.



## 72. Symcon-Workflow – HW20-Gruppen und Teach

**Stand: 25.12.2026 – Workflow-Skript auf `feature/dev-environment` angelegt.**

### 72.1 Neue Datei

`HW20_HueBridge/SymconScripts/Workflows/HW20_Workflow_Groups_Teach.php`

Das eigenständige Symcon-Skript verbindet die vorhandene Gruppenverwaltung mit den vorhandenen Teach-Schnittstellen:

1. Vorhandene HW20-Gruppen mit `GetAllGroups()` anzeigen.
2. Zielgruppe über `GroupNameExists()` ermitteln.
3. Eine fehlende Gruppe nur bei gesetztem `CreateGroupIfMissing = true` anlegen.
4. Mitglieder bei Bedarf einzeln über `AddMember()` ergänzen.
5. Gruppe über `teach_groups` auflösen.
6. Teilnehmer über `prepare_teach_participants` vorbereiten.
7. aktuelle Hue-Zustände über `read_teach_states` lesen.
8. Szenen-Teach optional über `teach_hue_scene` ausführen.

### 72.2 Sicherheits- und Änderungsgrenzen

- Standardkonfiguration verwendet die bekannte Gruppe `HW20_Testgruppe2`; die Anlage einer fehlenden Gruppe ist deaktiviert.
- Die Mitgliederliste ist zunächst leer. Es werden daher keine Mitglieder verändert, solange sie nicht ausdrücklich in der Konfiguration eingetragen werden.
- Es wird bewusst `AddMember()` statt `SetMembers()` verwendet; eine bestehende Mitgliederliste wird nicht ersetzt.
- Der Szenen-Teach ist standardmäßig deaktiviert (`RunSceneTeach = false`).
- Die Schritte bis einschließlich `read_teach_states` lesen Teach-Daten bzw. aktuelle Hue-Zustände. Es werden keine Hue-Steuerbefehle ausgelöst.
- Bridge-Instanz, Gruppen-Parent, Szenenvariable und optionale Schreibschritte sind vor dem Symbox-Lauf zu prüfen.

### 72.3 Verifikation

Das Skript ist auf GitHub angelegt. Lokale PHP-Syntaxprüfung, PHPStan/PHPUnit und Symbox-Laufzeittest stehen noch aus. Der Workflow gilt daher erst nach dem praktischen Test als verifiziert.




## 73. Apply-Dry-Run in den Gruppen-/Teach-Workflow integriert

**Stand: 25.12.2026 – Workflow-Erweiterung auf `feature/dev-environment`.**

### 73.1 Umsetzung

Der bestehende Workflow `HW20_HueBridge/SymconScripts/Workflows/HW20_Workflow_Groups_Teach.php` wurde von Version 1.0 auf 1.1 erweitert.

Nach den bisherigen Gruppen-/Teach-Schritten kann er jetzt zusätzlich den vorhandenen Modulbefehl `apply_scene` im Modus `dry_run` aufrufen.

Der Request verwendet:
- `scene_variable_id`: die konfigurierte Szenenvariable (Standard: 25905)
- `slot`: den konfigurierten Szenenslot (Standard: 2)
- `mode`: fest auf `dry_run`

### 73.2 Sicherheitsgrenzen

- `RunApplyDryRun` ist standardmäßig aktiviert.
- Der Workflow übergibt ausschließlich `mode => dry_run`; es gibt in diesem Workflow keinen Execute-Schalter.
- Der Dry-Run validiert die gespeicherte Szene und erstellt bzw. speichert den Apply-Plan gemäß bestehender Implementierung.
- Es werden dabei keine Hue-Schaltbefehle und keine KNX-`RequestAction()`-Aufrufe ausgeführt.
- Die bestehende Apply-Implementierung in `HW20_TeachManager::ApplyScene()` wurde nicht verändert.
- Gruppen- und Mitgliederdaten werden durch diese Erweiterung nicht verändert.
- Der bereits erfolgreich gespeicherte Szenenslot 2 wird als Testziel verwendet.

### 73.3 Änderung

- Datei: `HW20_HueBridge/SymconScripts/Workflows/HW20_Workflow_Groups_Teach.php`
- Version: 1.1
- Commit: `0e428508c21298df1576c913bc4ee8a0ab1d5ceb`

### 73.4 Noch ausstehende Verifikation

1. Lokale PHP-Syntaxprüfung des erweiterten Workflows.
2. Workflow auf der Symbox ausführen.
3. `apply_scene`-Antwort auf `ok`, Validierungsfehler und Teilnehmer prüfen.
4. Den erzeugten `InstructionJson`-Plan kontrollieren.
5. Bestätigen, dass keine Hue- oder KNX-Schaltaktion ausgelöst wurde.

Der Apply-Dry-Run ist damit in den Workflow integriert, aber noch nicht praktisch verifiziert. `execute` bleibt bis zu einer gesonderten Abstimmung und Freigabe außen vor.


## 74. Apply-Execute: Hue-API-Initialisierung vor dem Szenenlauf

**Stand: 25.12.2026 – Fehlerursache eingegrenzt und Korrektur eingecheckt.**

### 74.1 Symbox-Test und Befund

Der erste praktische Execute-Aufruf für Szenenvariable 25905, Slot 1 (`WohnzimmerEin`), lieferte:

- `ok = false`, `valid = true`, `saved = true`
- Meldung: Für die Hue-Teilnehmer sei keine initialisierte Hue API verfügbar.
- `execution.executed = false`, `success_count = 0`, `failure_count = 0`

Der Apply-Plan wurde vollständig validiert und in `InstructionJson` gespeichert. Die Ausführung brach vor der Teilnehmerverarbeitung ab. Damit wurden weder Hue-Befehle noch KNX-`RequestAction()`-Aufrufe ausgeführt.

### 74.2 Ursache und Korrektur

Im Dispatcher `case 'apply_scene'` wurde `HW20_TeachManager` bisher direkt mit `$this->HueApi` erzeugt. Anders als bei anderen Hue-Aktionen wurde die API für den Execute-Modus zuvor nicht über `EnsureHueApi()` initialisiert.

Korrektur in `HW20_HueBridge/module.php`:

- Bei `mode = execute` wird vor der Erzeugung des TeachManagers `EnsureHueApi()` aufgerufen.
- Bei `mode = dry_run` bleibt das bisherige Verhalten unverändert; dafür wird keine Hue API benötigt.
- `HW20_TeachManager::ApplyScene()`, die Planvalidierung, die Teilnehmerverarbeitung und die Steuerlogik wurden nicht verändert.
- Schlägt die Initialisierung fehl, erhält Apply weiterhin eine nicht initialisierte API und kann mit seiner vorhandenen Schutzprüfung abbrechen, ohne Teilnehmer zu schalten.

### 74.3 Änderung

- Datei: `HW20_HueBridge/module.php`
- Commit: `ff18a0e6cbd088e8365ad2ce018b7620f3a7c74e`
- Branch: `feature/dev-environment`
- `main` blieb unverändert.

### 74.4 Erfolgreicher Execute-Retest

Nach Übernahme der Änderung auf die Symbox wurde derselbe Execute-Aufruf für Szenenvariable `25905`, Slot `1` (`WohnzimmerEin`) erneut ausgeführt.

Ergebnis laut Symbox-APIResponse:

- `ok = true`, `saved = true`, `valid = true`
- Meldung: `Apply erfolgreich abgeschlossen: 2 Teilnehmer ausgeführt.`
- `execution.executed = true`
- `success_count = 2`, `failure_count = 0`
- Keine Fehler und keine Warnungen.
- Hue-Zonenbefehl wurde von der Hue-Bridge mit HTTP 200 angenommen; zusätzlich wurde der KNX-Teilnehmer über `RequestAction()` erfolgreich angefordert.
- `InstructionJson` wurde aktualisiert.

Damit ist der konkrete Execute-Test für diese Szene erfolgreich. Die Rückmeldung bestätigt die erfolgreiche Befehlsausführung bzw. Annahme; sie ist nicht mit einer separaten optischen Vor-Ort-Kontrolle jedes Leuchtmittels gleichzusetzen.

### 74.5 Status

**Apply Execute ist auf der Symbox praktisch erfolgreich getestet.** Die Ursache war ausschließlich die fehlende Initialisierung der Hue-API im Dispatcher; die Korrektur in `module.php` hat den Fehler behoben. Die vollständige Gruppen-/Teach-/Apply-Kette mit einer neu angelegten HW20-Gruppe ist zusätzlich in Abschnitt 75 dokumentiert.


## 75. Erfolgreicher End-to-End-Test – neue HW20-Gruppe, Teach und Apply

**Stand: 25.12.2026 – erfolgreicher Symbox-Praxistest vom Nutzer bestätigt.**

### 75.1 Neue HW20-Gruppe

Die neu angelegte Gruppe `HW20_PH-Wohnzimmer` (Symcon-Objekt-ID `22130`) wurde in den Workflow aufgenommen. Sie enthält 14 Teilnehmer:

- 11 Hue-Teilnehmer (Leuchten und eine Hue-Zone)
- 3 KNX-Schaltvariablen

Die Gruppenverwaltung erkennt die Gruppe und ihre Mitglieder. `teach_groups`, `prepare_teach_participants` und `read_teach_states` liefen erfolgreich; die Teilnehmerauflösung meldete keine Fehler und keine zurückgestellten Teilnehmer.

### 75.2 Teach und Apply

Der Szenen-Teach wurde für die neue Gruppe erfolgreich ausgeführt. Die Szene wurde in der Szenenvariable `59210` unter dem Namen `HW20_PH-Wzi-complete`, Slot `1`, gespeichert. Der Teach meldete 14 aktualisierte Teilnehmer und 0 übersprungene Teilnehmer.

Der Apply-Dry-Run für diese Szene wurde erfolgreich validiert und gespeichert (`ok=true`, `saved=true`, `valid=true`), ohne Schaltbefehle auszulösen.

Zusätzlich wurde der Execute-Pfad praktisch erfolgreich getestet (siehe Abschnitt 74): Für die Szene `WohnzimmerEin`, Szenenvariable `25905`, Slot `1`, wurden zwei Teilnehmer ausgeführt, beide erfolgreich und ohne Fehler/Warnungen.

Der Nutzer bestätigt nun, dass der vollständige Workflow einschließlich Apply und der neu angelegten HW20-Gruppe funktioniert.

### 75.3 Bewertung und Abgrenzung

- Gruppenanlage und Mitgliederverwaltung funktionieren mit der neuen Gruppe.
- Die Teach-Vorbereitung löst Hue- und KNX-Teilnehmer korrekt auf.
- Der Szenen-Teach speichert die Teilnehmerzustände in der Szenenvariable.
- Apply-Dry-Run validiert den Szenenplan.
- Apply-Execute ist über den separaten erfolgreichen Symbox-Test aus Abschnitt 74 bestätigt.
- Es wurden keine Änderungen an `main` vorgenommen; Entwicklungsbranch bleibt `feature/dev-environment`.

**Gesamtbewertung:** Der praktische Gruppen-/Teach-/Apply-Lebenszyklus ist vom Nutzer als funktionierend bestätigt. Die noch geplanten IPSView-Detailseiten und eine weitergehende Detail-/Aggregator-Schnittstelle bleiben separate nächste Arbeitspakete und sind nicht Bestandteil dieses Tests.

## 76. Szenen-Button – Play und Teach über eine Integer-Statusvariable

**Stand: 26.12.2026 – Bedienkonzept und Skriptentwurf dokumentiert; noch nicht implementiert.**

### 76.1 Gewünschte Bedienung

Ein gemeinsames Integer-Statusfeld löst je nach Wert entweder das Abspielen einer vorhandenen Szene oder das erneute Teachen eines Szenenslots aus:

| Statuswert | Aktion | Szenenslot |
|---:|---|---:|
| 0 | Ruhezustand / keine Aktion | – |
| 1–20 | Apply / Play | gleicher Wert |
| 101–120 | Teach | Wert minus 100 |

Die Slot-Grenze 20 stammt aus `HW20_MAX_SCENE_SLOTS`. Werte außerhalb der Bereiche werden abgewiesen. Nach Bearbeitung soll das Statusfeld wieder auf 0 stehen, auch nach einem Fehler.

### 76.2 Explizite Skriptkonfiguration

Das separate Aktionsskript soll diese drei Werte am Anfang enthalten:

- `BridgeInstanceID`: die konkret zu verwendende HW20_HueBridge-Instanz.
- `SceneVariableID`: die bereits vorhandene Szenen-Stringvariable.
- `GroupIDs`: feste HW20-Gruppenliste für den Teach.

Historische Testwerte aus der bisherigen Arbeitssitzung: Bridge-Instanz 51040, Szenenvariable 25905, Gruppe 58879. Diese Werte sind Beispiele und vor einer Verwendung in der aktuellen Installation zu verifizieren.

**Verbindlich:** Die Bridge wird niemals automatisch gesucht oder ausgewählt. Das ist wegen der mehreren vorhandenen bzw. geplanten Hue-Bridge-Instanzen erforderlich.

### 76.3 Aufruf der bestehenden Modul-API

- Teach verwendet `teach_hue_scene` mit Szenenvariable, fest konfigurierten Gruppen und berechnetem Slot. `scene_name = null` adressiert den Slot, ohne einen bestehenden Namen vorzugeben.
- Play verwendet `apply_scene` mit Szenenvariable, Slot und `mode = execute`.
- Die bestehende Teach-/Apply- und Safe-Steuerlogik wird nicht verändert. Das neue Skript ist ausschließlich der Auslöser über `APIRequest` / `APIResponse`.
- Das zentrale `HW20_globalHueActionScript.php` für die normalen Hue-Bedienvariablen bleibt unverändert.

### 76.4 Offene technische Prüfung

Die Antwort wird aktuell über die gemeinsame Stringvariable `APIResponse` der Modulinstanz bereitgestellt. Vor dem produktiven Einsatz muss geprüft und abgesichert werden, dass kein paralleler API-Aufruf die Antwort zwischen Request und Auslesen überschreibt. Außerdem sind Variablentyp, Action-Zuordnung, Rückgabewerte, Fehlerprotokollierung und das Zurücksetzen des Statusfelds auf der Symbox zu testen.

### 76.5 Umsetzungsstatus

- Das Bedienkonzept und der vollständige Skriptentwurf wurden im Chat erarbeitet.
- Die API- und Statusdokumentation wurde ergänzt.
- Eine neue PHP-Datei wurde noch nicht im Repository angelegt.
- Das Skript wurde noch nicht in Symcon eingebunden.
- PHP-Syntaxprüfung, PHPStan/PHPUnit und Symbox-Test wurden für diesen Entwurf noch nicht ausgeführt.
- Es wurden keine Laufzeitdateien geändert.

**Nächster konkreter Schritt:** Vor der Implementierung die Request-/Response-Synchronisierung klären und danach das separate Skript in einem kleinen, kontrollierten Schritt anlegen.


## 77. HueInventory – manuelle und tägliche Aktualisierung

**Stand: 27.12.2026 – Skripte auf `feature/dev-environment` angelegt; Symcon-Einrichtung und Tests offen.**

### 77.1 Ziel und Ablauf

Das zentrale `HueInventory` soll standardmäßig täglich um 03:00 Uhr aktualisiert werden können. Zusätzlich soll dieselbe Aktion jederzeit manuell über eine IP-Symcon-Variable ausgelöst werden können.

Beide Wege verwenden denselben Auslöser:

1. Die Integer-Trigger-Variable wird mit Wert `1` aufgerufen.
2. Ihr zugeordnetes Aktionsskript `HW20_Event_InventoryUpdate.php` setzt den Trigger wieder auf `0`.
3. Das Aktionsskript sendet `update_inventory` über die konfigurierte HueBridge-Modulinstanz.
4. Das Ergebnis wird aus der zugehörigen `APIResponse` gelesen und ausgegeben.

Das tägliche Ereignis startet lediglich `HW20_Event_InventoryDaily.php`; dieses ruft die Trigger-Variable mit `RequestAction()` auf. Die tägliche und manuelle Ausführung verwenden damit denselben Ablauf.

### 77.2 Bridge-Auswahl

Im Kopf des Aktionsskripts sind zwei Werte konfigurierbar:

- `$BridgeInstanceID = 51040`: API-Zugang über die angegebene HW20_HueBridge-Instanz.
- `$BridgeKey = null`: Standardmäßig alle konfigurierten Bridges.

Wird `$BridgeKey` auf einen konkreten Schlüssel wie `'PENTHAUS'` gesetzt, wird nur diese Bridge aktualisiert. Bei `null` oder leerem String wird das Feld `bridge` aus dem Request weggelassen; das Modul verarbeitet dann alle konfigurierten Bridges. Die Bridge-Instanz-ID ist also nicht mit der fachlichen Bridge-Auswahl gleichzusetzen.

### 77.3 Neue Dateien

- `HW20_HueBridge/SymconScripts/EventHandlers/HW20_Event_InventoryUpdate.php`
  - Haupt-Aktionsskript mit konfigurierbarer Bridge-Auswahl.
  - Verwendet eine Semaphore gegen parallele Ausführungen dieses Workflows.
  - Liest und dekodiert die APIResponse und gibt Statusinformationen aus.
- `HW20_HueBridge/SymconScripts/EventHandlers/HW20_Event_InventoryDaily.php`
  - Auslöseskript für das tägliche Ereignis.
  - Die Objekt-ID der Trigger-Variable muss nach dem Anlegen in IP-Symcon im Konfigurationsblock eingetragen werden.

Commits:
- Haupt-Aktionsskript: `f25c1e29296a91865351aded7af2c33e865c26b4`
- Tages-Auslöseskript: `5df7364409ba0952f0bdcc188cfc50418db73e75`

### 77.4 Noch erforderliche Einrichtung und Prüfung

1. Beide Skripte aus dem Repository in IP-Symcon als Skriptobjekte anlegen.
2. Eine Integer-Variable für den manuellen Trigger anlegen und `HW20_Event_InventoryUpdate.php` als eigene Aktion zuordnen.
3. Die Objekt-ID dieser Variable in `HW20_Event_InventoryDaily.php` eintragen.
4. Ein zyklisches Ereignis einrichten, das das Tages-Auslöseskript täglich um 03:00 Uhr startet.
5. Die manuelle Aktion zunächst mit `$BridgeKey = null` auslösen und prüfen, dass alle konfigurierten Bridges aktualisiert werden.
6. Optional anschließend mit einem konkreten BridgeKey gezielt nur eine Bridge testen.
7. PHP-Syntaxprüfung, PHPStan/PHPUnit und Symbox-Laufzeittest durchführen.

Die Dateien wurden auf GitHub angelegt, aber noch nicht lokal geprüft oder auf der Symbox eingerichtet. Es wurde keine Symbox-Änderung vorgenommen.

### 77.5 Synchronisierungsgrenze

Die Semaphore schützt nur vor parallelen Ausführungen dieses neuen Inventory-Workflows. Andere Skripte, die unabhängig dieselbe `APIResponse`-Variable der Bridge-Instanz verwenden, werden dadurch nicht blockiert. Die bekannte gemeinsame APIResponse-Synchronisierungsgrenze bleibt daher bestehen und ist vor einem produktiven Parallelbetrieb weiter zu betrachten.


## 78. HueInventory – Trennung von Variablenaktion und Worker

**Stand: 27.12.2026 – Architekturkorrektur eingecheckt; Symbox-Test offen.**

### 78.1 Anlass

Der bisherige `HW20_Event_InventoryUpdate.php` wurde als normales Skript gestartet, erwartete aber weiterhin `$_IPS['VARIABLE']` und `$_IPS['VALUE']`. Dadurch brach er mit der Meldung ab, dass er als Aktionsskript einer Integer-Variable aufgerufen werden müsse.

### 78.2 Neue Aufteilung

Die Aufgaben sind jetzt getrennt:

- `HW20_Action_InventoryUpdate.php`: Custom Action der Integer-Trigger-Variable. Prüft den Aktionskontext und den Variablentyp, übernimmt den angeforderten Wert, startet den Worker synchron mit `IPS_RunScriptWait()` und setzt die Trigger-Variable danach in `finally` auf 0 zurück.
- `HW20_Event_InventoryUpdate.php`: normales Skriptobjekt. Enthält ausschließlich die eigentliche Inventory-Aktualisierung einschließlich Bridge-Auswahl, Semaphore, Modul-APIRequest und APIResponse-Auswertung. Es greift nicht mehr auf Aktions-Systemvariablen zu.
- `HW20_Event_InventoryDaily.php`: bleibt das tägliche Auslöseskript und verwendet `RequestAction($InventoryUpdateVariableID, 1)`, damit die Custom Action der Variable ausgeführt wird.

Das Modul `HW20_HueBridge` und dessen `module.php` wurden nicht geändert.

### 78.3 Geänderte Dateien

- Neu: `HW20_HueBridge/SymconScripts/EventHandlers/HW20_Action_InventoryUpdate.php`
- Aktualisiert: `HW20_HueBridge/SymconScripts/EventHandlers/HW20_Event_InventoryUpdate.php` (Version 1.2)
- Aktualisiert: `HW20_HueBridge/SymconScripts/README.md`
- Aktualisiert: `HW20_HueBridge/docs/HW20_HueBridge_SCRIPT_API.md`

### 78.4 Einrichtung und Test

1. Neues Action-Skript in IP-Symcon anlegen und der Integer-Trigger-Variable als Custom Action zuordnen.
2. Das Worker-Skript als normales Skriptobjekt anlegen.
3. Die Objekt-ID des Worker-Skripts in `$InventoryUpdateScriptID` des Action-Skripts eintragen.
4. Die vorhandene Trigger-Variable und das tägliche 03:00-Uhr-Ereignis beibehalten; im Tages-Skript muss die korrekte Trigger-Variablen-ID stehen.
5. Manuelle Auslösung über die Integer-Variable testen.
6. Prüfen, dass der Worker vollständig durchläuft, die Trigger-Variable anschließend 0 ist und die APIResponse das erwartete Ergebnis enthält.
7. Danach den Tagesaufruf über `RequestAction()` separat testen.

**Noch nicht verifiziert:** PHP-Syntaxprüfung, PHPStan/PHPUnit und Symbox-Laufzeittest. Die Script-ID muss installationsabhängig eingetragen werden. Die bestehende APIResponse-Synchronisierungsgrenze bei unabhängigen parallelen API-Aufrufen bleibt bestehen.


## 79. Apply-Zeitmessung und vorberechnete Zone-Capabilities

**Stand: 28.12.2026 – Zeitinstrumentierung eingecheckt und auf der Symbox praktisch ausgewertet; Zone-Capability-Erweiterung noch nicht beschlossen oder implementiert.**

### 79.1 Apply-Zeitmessung

Zur Ursachenanalyse der Apply-Laufzeit wurde eine detaillierte Zeitmessung ergänzt. Erfasst werden:

- Gesamtdauer von `ApplyScene()`
- Vorbereitungs-, initiale Speicher- und Fortschrittsspeicherzeiten
- Ausführungsdauer jedes Teilnehmers
- Hue-API-Anfragezeiten einschließlich DNS, Verbindungsaufbau, TLS und Datenübertragung
- Dauer der vorhandenen Stabilisierungspausen
- Einzelzeiten der Zonenverarbeitung einschließlich Gruppen-/Gerätelisten- und Capability-Lesevorgängen sowie Anzahl der Capability-Abfragen

Die Instrumentierung wurde auf `feature/dev-environment` eingecheckt. Die bestehende Ausführungsreihenfolge, API-Aufrufe und Wartezeiten wurden nicht verändert.

### 79.2 Symbox-Auswertung vom 28.12.2026

Getestet wurde die Szene `HW20_PH-Wzi-complete`, Slot 2, Szenenvariable 59210.

- Gesamtdauer: ca. 12.648 ms
- Erfolgreiche Teilnehmer: 11
- Fehlgeschlagene Teilnehmer: 3
- Vorbereitung: ca. 1,9 ms
- Initiales Speichern: ca. 1,1 ms
- Fortschrittsspeicherung insgesamt: ca. 40,1 ms
- Teilnehmerausführung: ca. 12.604 ms

Die Protokollierung verursacht nur einen geringen Zeitaufwand. Die Laufzeit entsteht überwiegend während der Teilnehmerausführung.

Zwei Teilnehmer enthielten jeweils die bereits vorhandene Stabilisierungspause von ca. 2 Sekunden.

Bei der Zone `Z-WziDeckeQLights` betrug die Laufzeit ca. 3.408 ms. Davon entfielen ca. 2.000 ms auf die Stabilisierung und ca. 1.228 ms auf Gruppen-/Capability-Lesevorgänge. Es wurden vier Leuchten-Capabilities einzeln gelesen. Die anschließende Validierung scheiterte, weil eine erforderliche minimale Helligkeitsgrenze fehlte bzw. ungültig war.

Zwei weitere Hue-Teilnehmer meldeten HTTP 207 mit `communication_error`. Die übrigen Teilnehmer wurden weiterverarbeitet.

### 79.3 Architekturüberlegung: vorberechnete Zone-Capabilities

Nicht alle Leuchten einer Hue-Zone sind als eigene Symcon-Objekte vorhanden. Für die Zonensteuerung müssen trotzdem die Capabilities der vollständigen Hue-Zonenmitgliedschaft berücksichtigt werden.

Als Weiterentwicklung soll geprüft werden, die Capabilities aller Zonenmitglieder bereits beim Inventory-/Capability-Update zu ermitteln und daraus aggregierte Zone-Capabilities zu bilden.

Ziel ist, dass Apply später direkt auf die vorbereiteten Zone-Capabilities zugreifen kann, ohne die einzelnen Leuchten bei jedem Apply erneut von der Hue Bridge lesen zu müssen.

Dabei gelten folgende Leitlinien:

- Die vollständige Hue-Zonenmitgliedschaft ist maßgeblich, nicht nur die Menge der angelegten Symcon-Objekte.
- Die aggregierten Daten sollen zentral im bestehenden Capability-Datenbestand abgelegt werden. Die konkrete Struktur ist noch festzulegen.
- Grenzwerte dürfen nicht pauschal arithmetisch gemittelt werden. Die Aggregationsregeln müssen je Capability fachlich definiert werden.
- Die Trennung zwischen statischen Capabilities und dynamischem Laufzeitstatus (z. B. Ein/Aus, aktuelle Helligkeit, aktueller Mirek-Wert und Farbmodus) bleibt bestehen.
- Bei Änderungen der Zonenmitgliedschaft müssen die abgeleiteten Zone-Capabilities neu ermittelt werden.

**Status:** Architekturvorschlag. Datenstruktur und Aggregationsregeln sind noch gemeinsam festzulegen. Noch keine Implementierung freigegeben.

### 79.4 Nächste Arbeitsschritte

1. Bestehende Capability-Datenstruktur und den aktuellen Zonen-Verarbeitungspfad im GitHub-Quellcode prüfen.
2. Datenstruktur für aggregierte Zone-Capabilities gemeinsam festlegen.
3. Fachliche Aggregationsregeln für Helligkeitsgrenzen, Farbtemperatur, Farbraum und unterstützte Funktionen definieren.
4. Festlegen, wann die Aggregation beim Inventory-/Capability-Update neu berechnet wird.
5. Erst nach gemeinsamer Freigabe die Implementierung planen.
## 80. Apply-Optimierung für Hue-Zonen und Einzellichter

**Stand: 31.12.2026 – Zonen-Fast-Path auf der Symbox erfolgreich getestet; Einzellicht-Umstellung auf gespeicherte Capabilities implementiert, Symbox-Test noch offen.**

### 80.1 Ausgangslage und Architekturentscheidung

Der Apply-Pfad soll statische Hue-Fähigkeiten nicht bei jedem Steuerbefehl erneut von der Bridge lesen. Die Datenhoheit bleibt getrennt:

- `HueCapabilities` enthält statische Fähigkeiten und technische Grenzwerte der einzelnen Light-Ressourcen.
- `HueData` enthält die Zuordnung des Symcon-Objekts zu Bridge und Hue-Ressource sowie zonenspezifische Konfiguration.
- Dynamischer Laufzeitstatus bleibt außerhalb von `HueCapabilities`.

Einzellichter verwenden ihren eigenen gespeicherten Capability-Datensatz. Zonen verwenden bei `InhibitLimits = true` den direkten Gruppenbefehl an `grouped_light`; die Bridge übernimmt die Umsetzung. Eine persistierte Aggregation der Zone-Capabilities ist weiterhin ein separates, noch nicht implementiertes Arbeitspaket für den späteren `InhibitLimits = false`-Pfad.

### 80.2 Einzellicht-Apply: gespeicherte individuelle Capabilities

`HW20_HueControlManager::SetLightSafe()` wurde so umgestellt, dass der Apply-Pfad:

1. die `HueData` des Symcon-Lichtobjekts liest und `bridge` sowie `light_rid` ermittelt;
2. den zentralen `HueCapabilities`-Bestand der betreffenden Bridge über den vom Modul bereitgestellten Capability-Provider abruft;
3. den Datensatz `bridges[BridgeKey].lights[ResourceID]` verwendet;
4. die angeforderten Funktionen mit `ValidateSettings()` prüft;
5. die individuellen Grenzen mit `ApplyLimits()` anwendet;
6. den daraus aufgebauten Payload an `light/{ResourceID}` sendet.

Es erfolgt kein Live-GET der Light-Ressource im Apply-Pfad und kein stiller Live-Fallback. Fehlt der gespeicherte Datensatz oder ist er ungültig, wird der Auftrag mit `step = read_capabilities` kontrolliert abgebrochen. Damit bleiben die individuellen Grenzwerte erhalten, ohne vor jedem Schreibbefehl erneut die Bridge abzufragen.

Die Modulinstanz stellt den Capability-Provider über `GetBridgeCapabilities()` bereit. Der Konstruktor von `HW20_HueControlManager` bleibt durch optionale Parameter rückwärtskompatibel; ein Aufruf ohne Provider kann den neuen Einzellichtpfad nicht ausführen und liefert einen erklärenden Fehler.

### 80.3 Zonen-Apply: direkter grouped_light-Pfad

Für Hue-Zonen gilt weiterhin die Konfiguration `HueData.InhibitLimits`:

- `true` (und aktuell auch fehlend/null): `BuildChanges()` prüft die technischen API-Wertebereiche. Danach erfolgt der direkte PUT an `grouped_light/{GroupedLightID}`. Es gibt keine GET-Abfrage der Zone, keine Device-Liste und keine einzelnen Light-Capability-Abfragen. Die angeforderten Werte werden unverändert übergeben; die Hue Bridge übernimmt die Umsetzung.
- `false`: Der bisherige Live-Prüfpfad bleibt vorerst bestehen und liest Zone sowie einzelne Lampen, prüft deren Fähigkeiten und wendet gemeinsame Grenzen an.

`InhibitLimits` wird noch nicht entfernt. Der Schalter bleibt bestehen, bis der neue Steuerungsablauf vollständig geprüft ist.

### 80.4 Symbox-Test des Zonen-Fast-Paths vom 31.12.2026

Getestet wurde der Szenenlauf vom 31.12.2026, 11:28:57 Uhr, mit der Zone `Z-WziDeckeQLights`, Symcon-Objekt-ID 20904.

Ergebnis der Zone:

- `ok = true`
- `step = write_group`
- `inhibit_limits = true`
- `group_read_ms = 0`
- `device_list_read_ms = 0`
- `light_capability_reads_ms = 0`
- `light_capability_read_count = 0`
- `capability_reads_skipped = true`
- `group_read_skipped = true`
- Hue-API-Schreibzugriff: HTTP 200
- Laufzeit des Zonenaufrufs: ca. 434,95 ms

Der vorherige Lauf mit `InhibitLimits = false` hatte für die Zone ca. 719,75 ms benötigt und war wegen einer fehlenden/ungültigen Mindesthelligkeit bei einer der vier Lampen abgebrochen. Der Vergleich ist ein einzelner Praxistest und keine allgemeingültige Benchmarkmessung; er bestätigt aber, dass die vorgelagerten Lesezugriffe im neuen Pfad entfallen.

Der gesamte Szenenlauf meldete 12 erfolgreiche und 2 fehlgeschlagene Teilnehmer. Die beiden Fehler `Bankamp neu` und `Wzi Pfosten Ost` waren Hue-API-HTTP-207-Antworten mit `communication_error`; sie sind unabhängig vom Zonen-Fast-Path.

### 80.5 Noch ausstehende Prüfungen

1. Einzellichtsteuerung auf der Symbox mit mehreren vorhandenen Hue-Objekten testen (Ein/Aus, Helligkeit, XY und Mirek).
2. Im Ergebnis kontrollieren, dass `capability_source = stored_hue_capabilities` und `stored_capabilities_used = true` ausgegeben werden.
3. Einen fehlenden/ungültigen gespeicherten Light-Capability-Datensatz kontrolliert prüfen; erwartet wird ein Abbruch ohne Live-Fallback.
4. PHP-Syntaxprüfung, PHPStan und PHPUnit nach der Änderung ausführen.
5. Erst nach erfolgreichem Test die weitere Vereinheitlichung und spätere Entfernung von `InhibitLimits` bewerten.

**Abgrenzung:** Persistierte aggregierte Zone-Capabilities (vollständige Hue-Zonenmitgliedschaft, gemeinsame Helligkeits- und Mirek-Bereiche sowie weitere gemeinsame Fähigkeiten) sind noch nicht implementiert. Die erfolgreiche `InhibitLimits = true`-Optimierung benötigt diese Aggregation nicht.

### 81. Capability-Provider im Scene-Apply-Pfad (31.12.2026)

Bei der Analyse der Symbox-Fehler `Der gespeicherte HueCapabilities-Bestand ist für die Einzellichtsteuerung nicht verfügbar.` wurde eine zusätzliche Instanziierung des `HW20_HueControlManager` im Ausführungspfad von `HW20_TeachManager::ApplyScene()` gefunden. Diese Instanz wurde bislang nur mit der Hue API erzeugt und erhielt keinen Capability-Provider.

#### 81.1 Korrektur

- `HW20_TeachManager` besitzt jetzt einen optionalen zweiten Konstruktorparameter `?callable $CapabilityProvider = null` und speichert ihn als Closure.
- Der Modulbefehl `apply_scene` übergibt den Provider über `GetBridgeCapabilities()`.
- `ApplyScene()` reicht den Provider bei der Erzeugung des `HW20_HueControlManager` weiter.
- Bestehende Teach-, Vorbereitungs- und Leseaufrufe bleiben durch den optionalen Parameter rückwärtskompatibel.
- Dry-Run-Verhalten, Szenenvalidierung, Ausführungsreihenfolge und Zonen-Fast-Path werden durch diese Änderung nicht verändert.

Damit greift auch der Scene-Apply-Einzellichtpfad auf den zentralen gespeicherten `HueCapabilities`-Bestand zu. Ein Live-Fallback wird weiterhin nicht eingeführt.

#### 81.2 Geänderte Dateien

- `HW20_HueBridge/HW20_TeachManager.php`
- `HW20_HueBridge/module.php`
- `HW20_HueBridge/docs/HW20_HueBridge_SCRIPT_API.md`
- `HW20_HueBridge/docs/HW20_PROJEKTSTATUS.md`
- `HW20_HueBridge/docs/HW20_HueBridge_Gesamtdokumentation_V3.7_2026-12-31.md`

#### 81.3 Noch ausstehende Verifikation

1. PHP-Syntaxprüfung und PHPStan.
2. PHPUnit.
3. Symbox-Test des bisherigen Szenenlaufs mit Hue-Einzellichtern; erwartet wird, dass die Einzellicht-Aufrufe den gespeicherten Capability-Bestand verwenden und nicht mehr mit Provider-`null` abbrechen.
4. Kontrolle der Ergebnisfelder `capability_source = stored_hue_capabilities` und `stored_capabilities_used = true` für erfolgreiche Einzellicht-Aufrufe.

Die Änderung ist eine gezielte Weitergabe des bereits vorhandenen Providers. Sie ändert weder die Capability-Datenstruktur noch die Zuständigkeit für deren Speicherung.


## 82. Apply: Vorab-OFF nur bei neu versorgten Einzellichtern

**Stand: 31.12.2026 – Implementierung auf `feature/dev-environment`; Symbox-Test offen.**

### 82.1 Beschlossener Ablauf

Bei einem Apply-EIN-Auftrag wird zunächst wie bisher der Zustand jeder zugeordneten Versorgung geprüft. Nur wenn mindestens eine Versorgung tatsächlich von AUS auf EIN geschaltet wurde, läuft für ein einzelnes Hue-Licht nach der zweisekündigen Stabilisierungszeit zusätzlich folgender Ablauf:

1. Hue-OFF an genau dieses Einzellicht senden.
2. Danach den eigentlichen Hue-ON-Aufruf mit den gewünschten Helligkeits- und Farbparametern senden.

Damit erhält eine bereits versorgte Lampe keinen zusätzlichen OFF-Befehl. Ebenso wird kein Gruppen-OFF für Zonen verwendet, weil dadurch auch bereits versorgte Zonenmitglieder betroffen wären.

### 82.2 Implementierung

- `HW20_HueControlManager::SetPowerSafe()` kennzeichnet den Einzellichtpfad ausdrücklich; der Zonenpfad bleibt davon ausgenommen.
- `ExecutePowerSafe()` wertet `changed_count` des bestehenden Versorgungsergebnisses aus.
- Nur bei `IsSingleLight = true` und `changed_count > 0` wird `SetLightSafe($ObjectID, ['on' => false])` aufgerufen.
- Der abschließende bisherige Hue-Aufruf bleibt bestehen und überträgt `on = true` gemeinsam mit den Szenenparametern.
- Das Ergebnis enthält `pre_power_on_off_attempted` und `pre_power_on_off` zur Nachvollziehbarkeit.
- Die bisherige Reihenfolge beim Ausschalten (Hue-OFF vor Wegnahme der Versorgung) bleibt unverändert.

Der Vorab-OFF ist ein zusätzlicher Hue-API-Schreibzugriff und wird bewusst nur im Fall einer tatsächlichen Neuversorgung ausgelöst. Ein Fehler des Vorab-OFF wird im Ergebnis separat protokolliert; der abschließende Sollwert-Aufruf wird weiterhin ausgeführt.

### 82.3 Testplan

1. Einzellicht mit Versorgung AUS und gültiger HueData einschalten. Erwartet: Versorgung EIN, ca. 2 Sekunden Stabilisierung, Vorab-OFF, danach ON mit Sollparametern.
2. Dasselbe Einzellicht bei bereits eingeschalteter Versorgung einschalten. Erwartet: kein Vorab-OFF, nur der bisherige ON-/Parameter-Aufruf.
3. Einzellicht ohne zugeordnete Versorgung einschalten. Erwartet: kein Vorab-OFF.
4. Hue-Zone mit einer neu zu schaltenden Versorgung einschalten. Erwartet: kein Vorab-OFF auf Gruppenebene.
5. Ergebnisfelder `pre_power_on_off_attempted` und `pre_power_on_off` prüfen.

**Noch offen:** PHP-Syntaxprüfung, PHPStan/PHPUnit und kontrollierter Symbox-Test. Die Änderung ist auf GitHub eingecheckt; ein erfolgreicher Laufzeittest wird damit ausdrücklich noch nicht behauptet.


## 83. Phasenorientierte Hue-Scene-Apply-Ausführung (31.12.2026)

**Stand: Implementierung auf `feature/dev-environment`; Syntax-, PHPStan-/PHPUnit- und Symbox-Verifikation stehen noch aus.**

### 83.1 Ziel und Ausführungsreihenfolge

Die bisherige Verarbeitung führte pro Hue-Teilnehmer zunächst die Versorgung und unmittelbar danach den Hue-Befehl aus. Dadurch konnten sich Stabilisierungszeiten und Hue-Schreibzugriffe über die Teilnehmer hinweg wiederholen. Die Apply-Ausführung wurde deshalb in gemeinsame Phasen umgestellt:

1. **Versorgungen der ON-Ziele einschalten.** Alle Versorgungen, die für mindestens ein ON-Ziel benötigt werden, werden vorbereitet. Gemeinsame Versorgungsobjekte werden innerhalb des Szenenlaufs dedupliziert. In dieser Phase wird noch nicht gewartet.
2. **OFF-Ziele ausschalten.** Alle OFF-Ziele erhalten sofort ihren Hue-OFF-Befehl. Erst nach erfolgreichem Hue-OFF werden ihre nicht gemeinsam mit ON-Zielen benötigten Versorgungen ausgeschaltet. Für OFF ist keine eigene Stabilisierungswartezeit vorgesehen.
3. **Gemeinsame Stabilisierung.** Nur wenn mindestens eine Versorgung tatsächlich von AUS auf EIN geschaltet wurde, wird einmalig für den gesamten Szenenlauf zwei Sekunden gewartet.
4. **ON-Ziele einschalten.** Danach werden alle ON-Ziele mit ihren vollständigen Szenenparametern (Helligkeit, XY-Farbe bzw. Farbtemperatur) angesteuert. Für neu versorgte Einzellichter wird vor dem abschließenden ON zusätzlich ein gezielter Hue-OFF gesendet. Für Zonen erfolgt kein Vorab-Gruppen-OFF.

### 83.2 Sonderfall gemeinsam genutzter Versorgungen

Die Versorgungs-IDs aller ON-Ziele werden vor der OFF-Phase ermittelt. Eine Versorgung, die mindestens ein ON-Ziel benötigt, wird beim Abschalten eines OFF-Ziels nicht ausgeschaltet. Dadurch kann ein OFF-Ziel keine Versorgung wegnehmen, die ein anderes Szenenmitglied zum Einschalten benötigt.

Wenn eine solche gemeinsam genutzte Versorgung im selben Apply neu eingeschaltet wurde, kann das zugehörige OFF-Ziel vor dem Hochfahren noch nicht zuverlässig erreichbar sein. Deshalb wird genau für diese OFF-Ziele nach der gemeinsamen Stabilisierung ein weiterer Hue-OFF ausgeführt. Falls der erste OFF-Versuch fehlgeschlagen war, wird die Versorgung erst nach einem erfolgreichen zweiten OFF abgeschaltet; gemeinsam benötigte Versorgungen bleiben weiterhin eingeschaltet.

### 83.3 Technische Aufteilung

Der `HW20_HueControlManager` stellt für die Orchestrierung getrennte Methoden bereit:

- `PreparePowerOn()`: Versorgung einschalten, ohne individuelle Wartezeit.
- `SetHueOnly()`: Hue-Befehl ohne Versorgungsänderung ausführen.
- `PowerOffAfterHue()`: Versorgung nach erfolgreichem OFF ausschalten; Ausschlussliste für gemeinsam benötigte Versorgungen beachten.
- `WaitForPowerStabilization()`: gemeinsame zweisekündige Pause.
- `SetPrePowerOnOffIfSingleLight()`: gezielter Vorab-OFF nur für Einzellichter.
- `GetPowerSupplyIDs()`: Versorgungsreferenzen für die gemeinsame Szenenplanung ermitteln.

Die bisherige öffentliche Methode `SetPowerSafe()` bleibt für bestehende direkte Aufrufer erhalten. Die phasenorientierte Orchestrierung wird in `HW20_TeachManager::ApplyScene()` verwendet. KNX-/sonstige `other_instructions` bleiben im bisherigen `RequestAction()`-Pfad nach den Hue-Phasen.

Die Teilnehmerergebnisse in `InstructionJson` enthalten die einzelnen Schritte `power_on`, `hue_off`, `power_off`, `stabilization`, `post_stabilization_off`, `pre_power_on_off` und `hue_on`, soweit sie für den jeweiligen Teilnehmer relevant sind.

### 83.4 Offene Verifikation

Vor einer Übernahme auf die Symbox sind mindestens folgende Fälle zu prüfen:

1. Mehrere ON-Ziele mit jeweils ausgeschalteter Versorgung: alle Versorgungen werden zuerst eingeschaltet, danach erfolgt nur eine gemeinsame Wartezeit.
2. Mehrere ON-Ziele mit derselben Versorgungs-ID: die Versorgung wird nur einmal angefordert.
3. OFF-Ziel mit eigener Versorgung: Hue-OFF erfolgt vor dem Ausschalten der Versorgung; keine zusätzliche Wartezeit.
4. Ein OFF- und ein ON-Ziel teilen eine Versorgung: die Versorgung bleibt für das ON-Ziel eingeschaltet.
5. Gemeinsam versorgtes OFF-Ziel bei neu eingeschalteter Versorgung: OFF wird nach der gemeinsamen Stabilisierung erneut gesendet.
6. Neu versorgtes Einzellicht als ON-Ziel: nach Stabilisierung gezielter Einzellicht-OFF, danach ON mit allen Szenenparametern.
7. Neu versorgte Zone als ON-Ziel: kein Vorab-Gruppen-OFF; abschließender ON-Aufruf mit den Szenenparametern.
8. Bereits eingeschaltete Versorgungen: keine Stabilisierungspause, sofern keine andere Versorgung im Apply neu eingeschaltet wurde.
9. Versorgungsschaltfehler und Hue-Fehler: Ergebnisse je Teilnehmer prüfen; die Verarbeitung nachfolgender Teilnehmer muss fortgesetzt werden.

**Wichtig:** Die Änderung ist auf GitHub eingecheckt. Ein erfolgreicher PHP-Syntaxlauf, PHPStan-/PHPUnit-Lauf oder Symbox-Test wird damit noch nicht behauptet.


## 84. Apply-Symbox-Retest und PowerSupply-Berechtigungen (31.12.2026)

**Stand: phasenorientierte Apply-Ausführung auf der Symbox erfolgreich durchlaufen; ein bekannter Geräte-Kommunikationsfehler bleibt als Einzelfehler bestehen.**

### 84.1 Symbox-Test vom 31.12.2026, 17:53 Uhr

Der vollständige Apply-Lauf für die Szene wurde am 31.12.2026 zwischen 17:53:37 und 17:53:44 ausgeführt. Die beiden vom Nutzer übermittelten Protokollauszüge gehören zu demselben Lauf und bilden gemeinsam den vorderen Ausführungs- und den hinteren Timing-/Ergebnisteil ab.

| Kennzahl | Ergebnis |
|---|---:|
| Gesamtvalidierung | gültig, keine Fehler/Warnungen |
| Teilnehmer erfolgreich | 13 |
| Teilnehmer fehlgeschlagen | 1 |
| Gesamtdauer (duration_ms) | 7.220,31 ms |
| Teilnehmerausführung (participant_execution_ms) | 5.175,94 ms |
| Fortschrittsspeicherung (progress_save_ms) | 38,49 ms |

Der einzige fehlgeschlagene Teilnehmer war **Bankamp neu**. Der Hue-OFF-Aufruf wurde mit HTTP 207 und communication_error beantwortet. Da der Hue-OFF-Befehl nicht bestätigt wurde, wurde die zugehörige Netzversorgung sicherheitshalber nicht ausgeschaltet. Der Nutzer hat bestätigt, dass diese Leuchte bereits wiederholt Kommunikationsprobleme aufweist. Der Fehler wird daher als bekannter, gerätespezifischer Kommunikationsfehler und nicht als Hinweis auf einen Fehler der neuen Phasenorchestrierung eingeordnet.

### 84.2 Bestätigte Phasen- und Versorgungslogik

Der Lauf zeigt folgende konkrete Ergebnisse:

- Die für ON-Ziele benötigte Versorgung mit Symcon-ID 39812 wurde eingeschaltet. Die gemeinsame Versorgung wurde für weitere Szenenteilnehmer als bereits für einen anderen Teilnehmer bearbeitet erkannt; sie wurde nicht doppelt angefordert.
- Es wurde eine gemeinsame Stabilisierung von ca. 2.000,12 ms protokolliert.
- Das neu versorgte Einzellicht Wzi-Lichtband Ost Nemo 01 (Objekt-ID 55412) erhielt nach der Stabilisierung einen gezielten Vorab-OFF (HTTP 200) und anschließend den regulären Hue-ON-Aufruf mit Szenenparametern (HTTP 200).
- Die Zone Z-WziDeckeQLights (Objekt-ID 20904) verwendete den direkten Gruppenpfad. Der Vorab-OFF wurde für die Zone übersprungen; der Gruppen-ON-Aufruf war erfolgreich (HTTP 200). Gruppen-, Device- und Light-Capability-Lesezugriffe blieben im Fast-Path aus.
- Die übrigen Hue-Teilnehmer und drei KNX-/sonstigen Teilnehmer wurden erfolgreich verarbeitet.

Damit ist der konkrete phasenorientierte Ablauf auf der Symbox praktisch bestätigt: Versorgung vorbereiten, OFF-Ziele bearbeiten, gemeinsame Stabilisierung, danach ON-Ziele mit vollständigen Szenenparametern. Der Test belegt außerdem die Behandlung einer gemeinsam genutzten Versorgung.

### 84.3 PowerSupply-Schaltberechtigung switch_allowed

Die in HueData.power_supplies[].switch_allowed gespeicherte Berechtigung bleibt auch in der phasenorientierten Apply-Ausführung verbindlich. Die Prüfung erfolgt zentral in HW20_HueControlManager::ProcessPowerSupplies() für jeden tatsächlich erforderlichen Wechsel des physischen PowerSupply-Zustands:

| Wert | Versorgung EIN | Versorgung AUS |
|---:|---|---|
| 0 | nicht erlaubt | nicht erlaubt |
| 1 | erlaubt | nicht erlaubt |
| 2 | nicht erlaubt | erlaubt |
| 3 | erlaubt | erlaubt |

- Ist die Versorgung bereits im gewünschten Zustand, wird kein Schaltbefehl benötigt; dafür ist keine Schaltberechtigung erforderlich.
- Ist ein Wechsel erforderlich, wird das passende Bit geprüft, bevor RequestAction() aufgerufen wird. Bei fehlender Berechtigung wird der Versorgungsschaltvorgang mit not_allowed übersprungen.
- Eine von einem anderen ON-Ziel gemeinsam benötigte Versorgung wird beim Abschalten eines OFF-Ziels bewusst nicht ausgeschaltet.
- **Abgrenzung:** switch_allowed begrenzt ausschließlich das Schalten des zugeordneten Symcon-PowerSupply-Objekts. Es sperrt nicht automatisch den Hue-Befehl an die Lampe bzw. Zone. Ein Hue-ON oder Hue-OFF kann daher weiterhin ausgeführt werden, auch wenn der dazugehörige physische Versorgungsschaltvorgang nicht erlaubt ist. Das entspricht dem bestehenden Verhalten von ProcessPowerSupplies() und SetPowerSafe().

Die Phasenmethoden PreparePowerOn() und PowerOffAfterHue() verwenden dieselbe zentrale Berechtigungsprüfung; die neue Orchestrierung umgeht switch_allowed nicht.

### 84.4 Einordnung des Performance-Vergleichs

Gegenüber dem Lauf vom 31.12.2026 um 15:55 Uhr (12 Erfolge, 2 Fehler; duration_ms = 10.171,27 ms; participant_execution_ms = 10.130,49 ms) lag der Lauf um 17:53 Uhr bei 7.220,31 ms Gesamtdauer und 5.175,94 ms Teilnehmerausführung. Das entspricht in diesem einzelnen Vergleich rund 29 % weniger Gesamtdauer und rund 49 % weniger Teilnehmerausführungszeit.

Die Messung ist ein erster positiver Praxisvergleich, aber kein belastbarer Benchmark: Hue-Antwortzeiten und Gerätezustände können zwischen Läufen schwanken. Die Fortschrittsspeicherung blieb mit rund 38 ms in beiden Läufen klein und ist kein relevanter Laufzeitengpass.

### 84.5 Verbleibende Prüfungen

- Weitere Symbox-Läufe mit unterschiedlichen Kombinationen aus ON-/OFF-Zielen und gemeinsam genutzten Versorgungen durchführen.
- Die vier switch_allowed-Konfigurationen (0 bis 3) gezielt mit tatsächlich erforderlichen EIN-/AUS-Wechseln prüfen.
- Versorgungsschaltfehler und Hue-Kommunikationsfehler getrennt testen und die jeweiligen Ergebnisfelder kontrollieren.
- Den bekannten Kommunikationsfehler von Bankamp neu separat beobachten; er ist nicht als erfolgreicher Teilnehmer zu zählen.
- PHP-Syntax, PHPStan und PHPUnit für den aktuellen lokalen Stand weiterhin separat ausführen; aus dem Symbox-Protokoll allein wird kein statischer Testnachweis abgeleitet.

**Aktueller Projektstand:** Die phasenorientierte Hue-Apply-Ausführung ist implementiert und auf der Symbox in einem vollständigen Szenenlauf mit 13 erfolgreichen Teilnehmern praktisch bestätigt. Die switch_allowed-Berechtigungen bleiben für physische Versorgungsschaltungen wirksam. Weitere gezielte Grenz- und Fehlerfalltests stehen aus.


### 1.0 Letzte Arbeitssitzung – 01.01.2027

**Transition-Unterstützung ergänzt, Apply-Reihenfolge für OtherObjects festgelegt und auf der Symbox erfolgreich geprüft.**

#### Umgesetzte Änderungen

1. **Transition für Hue-Szenen**
   - Ein gespeicherter Transition-Wert wird als nichtnegative Integer-Dauer in Millisekunden validiert.
   - Der Wert wird beim Apply in die Sollparameter eines ON-Ziels übernommen.
   - `HW20_HueControlManager::BuildChanges()` bildet das Feld auf Hue API v2 `dynamics.duration` ab.
   - Der Übergang wird direkt an die Hue Bridge gesendet; es wird kein Fremdmodul (z. B. PhilipsHUE) zur Steuerung verwendet.
   - Einzelne Leuchten und Hue-Zonen verwenden denselben Payload-Aufbau. Die Transition wird zusammen mit ON, Helligkeit und Farbparametern übertragen.
   - OFF-Ziele erhalten keine Transition. Szenen ohne Transition bleiben rückwärtskompatibel und verhalten sich unverändert.

2. **Ausführungsreihenfolge der OtherObjects**
   - KNX-/sonstige `other_instructions` werden im Execute-Pfad vor den Hue-Teilnehmerphasen verarbeitet.
   - Die Ausführung erfolgt über `RequestAction($VariableID, $DesiredState)`.
   - Fehler einzelner OtherObjects werden im Ergebnis protokolliert; sie stoppen weder weitere OtherObjects noch die anschließende Hue-Verarbeitung.
   - Danach folgt die phasenorientierte Hue-Ausführung mit Versorgungsvorbereitung, OFF-Phase, bedingter gemeinsamer Stabilisierung und ON-Phase.
   - Die Teilnehmerergebnisse und Fortschrittsspeicherung bleiben erhalten.

3. **PHPStan-Korrekturen**
   - Die Rückgabeform von `HW20_HueApi::ExecuteHttpRequest()` wurde um die optionale Timing-Struktur ergänzt.
   - cURL-Zeitwerte werden über die passenden `CURLINFO_*`-Konstanten abgefragt.
   - Nicht erreichbare bzw. redundante `InhibitLimits`-Bedingungen im verbleibenden Zonen-Prüfpfad wurden entfernt. Der frühe Fast-Path für `InhibitLimits = true` bleibt davon unberührt.
   - Die redundante Prüfung `$TotalSeconds !== false` wurde entfernt, da PHPStan den Wert an dieser Stelle als `float` typisiert.

#### GitHub-Stand

Branch: `feature/dev-environment`

Relevante Commits:
- `88c4d2f` – Transition beim Teach/Apply übernehmen und OtherObjects vor Hue ausführen.
- `74e58af` – Transition als `dynamics.duration` im Hue-Control-Payload unterstützen.
- `3791dfc` – PHPStan-/cURL-Timing-Typisierung in `HW20_HueApi` korrigieren.
- `2a35f98` – redundante Bedingungen im Zonen-Prüfpfad entfernen.
- `31b7bb6` – redundante Float/False-Prüfung beim cURL-Gesamttiming entfernen.

`main` wurde nicht geändert.

#### Verifikation

- PHPStan: **0 Fehler** (vom Nutzer lokal ausgeführt und bestätigt).
- PHPUnit: **erfolgreich** (vom Nutzer lokal bestätigt).
- Symbox: aktualisierter Stand eingespielt; der Nutzer bestätigt den anschließenden Test mit „alles bingo“.
- Die konkrete Symbox-Bestätigung umfasst den neuen Entwicklungsstand einschließlich Transition- und OtherObjects-Änderung. Es werden hier keine nicht übermittelten Einzelmesswerte oder zusätzlichen Testfälle behauptet.

#### Ergebnis und nächster Schritt

Der aktuelle Entwicklungsstand ist statisch geprüft, durch PHPUnit gelaufen und auf der Symbox praktisch bestätigt. Transition und die Ausführungsreihenfolge der OtherObjects gelten für den geprüften Stand als umgesetzt.

Als nächster Dokumentations-/Architekturpunkt bleibt die Überprüfung der vorberechneten Zone-Capabilities. Die Datenstruktur und Aggregationsregeln sind weiterhin separat festzulegen; diese Arbeit ist durch die Transition-Änderung nicht vorweggenommen.
