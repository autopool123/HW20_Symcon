<?php
declare(strict_types=1);

/**
 * HW20_HueApi
 *
 * Kapselt die Kommunikation mit der Philips Hue API V2.
 * Die Klasse ist unabhängig von IPSModule und erhält die
 * Bridge-Konfiguration über einen Resolver des aufrufenden Moduls.
 */
class HW20_HueApi
{
    /** @var callable */
    private $BridgeConfigResolver;

    /**
     * Optionaler HTTP-Transport für isolierte Tests.
     *
     * Signatur:
     * fn(string $URL, string $Method, array $Headers, ?string $Body): array
     *
     * Erwartete Rückgabe:
     * ['raw' => string|false, 'http_code' => int, 'error' => string]
     *
     * @var callable|null
     */
    private $HttpTransport;

    /**
     * @param callable $BridgeConfigResolver Liefert für einen BridgeKey
     *        die Bridge-Konfiguration oder null.
     * @param callable|null $HttpTransport Optionaler HTTP-Transport für Tests.
     */
    public function __construct(
        callable $BridgeConfigResolver,
        ?callable $HttpTransport = null
    ) {
        $this->BridgeConfigResolver = $BridgeConfigResolver;
        $this->HttpTransport = $HttpTransport;
    }

    /**
     * Ermittelt die Konfiguration einer Hue-Bridge.
     *
     * @param string $BridgeKey
     * @return array|null
     */
    public function ResolveBridgeConfig(string $BridgeKey): ?array
    {
        return ($this->BridgeConfigResolver)($BridgeKey);
    }

    /**
     * Allgemeiner Hue API V2 Aufruf.
     *
     * Unterstützte Methoden: GET, PUT, POST, DELETE
     *
     * @param string $BridgeKey
     * @param string $Method
     * @param string $ResourcePath
     * @param array|null $Payload
     * @return array
     */
    public function HueRequest(
        string $BridgeKey,
        string $Method,
        string $ResourcePath,
        ?array $Payload = null
    ): array {
        $BridgeKey = strtoupper(trim($BridgeKey));
        $Method = strtoupper(trim($Method));

        $Failure = [
            'ok' => false,
            'http_code' => 0,
            'data' => [],
            'errors' => [],
            'error' => '',
            'raw' => ''
        ];

        if ($BridgeKey === '') {
            $Failure['error'] = 'BridgeKey darf nicht leer sein.';
            return $Failure;
        }

        if (!in_array($Method, ['GET', 'PUT', 'POST', 'DELETE'], true)) {
            $Failure['error'] = 'Nicht unterstützte HTTP-Methode: ' . $Method;
            return $Failure;
        }

        $ResourcePath = trim(
            $ResourcePath,
            " \t\n\r\0\x0B/"
        );

        if ($ResourcePath === '') {
            $Failure['error'] = 'Hue-Resource-Pfad ist leer.';
            return $Failure;
        }

        // Nur den eigentlichen Resource-Pfad akzeptieren.
        if (strpos($ResourcePath, 'clip/v2/resource/') === 0) {
            $ApiPath = '/' . $ResourcePath;
        } else {
            $ApiPath = '/clip/v2/resource/' . $ResourcePath;
        }

        // Bridge-Konfiguration über den Resolver des aufrufenden Moduls.
        $Bridge = $this->ResolveBridgeConfig($BridgeKey);

        if ($Bridge === null) {
            $Failure['error'] =
                'Hue-Bridge-Konfiguration fehlt oder ist ungültig: '
                . $BridgeKey;
            return $Failure;
        }

        $URL = 'https://' . $Bridge['ip'] . $ApiPath;
        $Headers = [
            'hue-application-key: ' . $Bridge['api_user'],
            'Accept: application/json'
        ];
        $Body = null;

        // JSON-Payload für Schreibzugriffe.
        if (
            $Payload !== null
            && in_array($Method, ['PUT', 'POST'], true)
        ) {
            $Body = json_encode(
                $Payload,
                JSON_UNESCAPED_SLASHES
            );

            if ($Body === false) {
                $Failure['error'] =
                    'Payload konnte nicht als JSON kodiert werden.';
                return $Failure;
            }

            $Headers[] = 'Content-Type: application/json';
        }

        $RequestStarted = hrtime(true);
        $Response = $this->ExecuteHttpRequest(
            $URL,
            $Method,
            $Headers,
            $Body
        );
        $RequestDurationMs = (hrtime(true) - $RequestStarted) / 1_000_000;

        $Raw = $Response['raw'];
        $CurlError = $Response['error'];
        $HttpCode = $Response['http_code'];

        // Transportfehler.
        if ($Raw === false) {
            $Failure['http_code'] = $HttpCode;
            $Failure['error'] = 'cURL-Fehler: ' . $CurlError;
            $Failure['timing'] = [
                'request_total_ms' => round($RequestDurationMs, 2),
                'dns_ms' => $Response['timing']['dns_ms'] ?? null,
                'connect_ms' => $Response['timing']['connect_ms'] ?? null,
                'tls_ms' => $Response['timing']['tls_ms'] ?? null,
                'start_transfer_ms' => $Response['timing']['start_transfer_ms'] ?? null,
                'curl_total_ms' => $Response['timing']['curl_total_ms'] ?? null
            ];
            return $Failure;
        }

        // JSON-Antwort dekodieren.
        $Decoded = json_decode((string)$Raw, true);

        if (!is_array($Decoded)) {
            $Failure['http_code'] = $HttpCode;
            $Failure['error'] =
                'Hue Bridge lieferte keine gültige JSON-Antwort.';
            $Failure['raw'] = (string)$Raw;
            $Failure['timing'] = [
                'request_total_ms' => round($RequestDurationMs, 2),
                'dns_ms' => $Response['timing']['dns_ms'] ?? null,
                'connect_ms' => $Response['timing']['connect_ms'] ?? null,
                'tls_ms' => $Response['timing']['tls_ms'] ?? null,
                'start_transfer_ms' => $Response['timing']['start_transfer_ms'] ?? null,
                'curl_total_ms' => $Response['timing']['curl_total_ms'] ?? null
            ];
            return $Failure;
        }

        $Errors = (
            isset($Decoded['errors'])
            && is_array($Decoded['errors'])
        )
            ? $Decoded['errors']
            : [];

        $HttpOK = (
            $HttpCode >= 200
            && $HttpCode < 300
        );

        $ApiOK = count($Errors) === 0;
        $ErrorText = '';

        if (!$HttpOK) {
            $ErrorText = 'HTTP-Fehler ' . $HttpCode;
        }

        if (!$ApiOK) {
            $ErrorJSON = json_encode(
                $Errors,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
            );

            $ErrorText .= (
                $ErrorText !== '' ? '; ' : ''
            ) . 'Hue-API meldet Fehler: '
                . ($ErrorJSON !== false
                    ? $ErrorJSON
                    : 'unbekannter API-Fehler');
        }

        return [
            'ok' => ($HttpOK && $ApiOK),
            'http_code' => $HttpCode,
            'data' => (
                isset($Decoded['data'])
                && is_array($Decoded['data'])
            )
                ? $Decoded['data']
                : [],
            'errors' => $Errors,
            'error' => $ErrorText,
            'raw' => (string)$Raw,
            'timing' => [
                'request_total_ms' => round($RequestDurationMs, 2),
                'dns_ms' => $Response['timing']['dns_ms'] ?? null,
                'connect_ms' => $Response['timing']['connect_ms'] ?? null,
                'tls_ms' => $Response['timing']['tls_ms'] ?? null,
                'start_transfer_ms' => $Response['timing']['start_transfer_ms'] ?? null,
                'curl_total_ms' => $Response['timing']['curl_total_ms'] ?? null
            ]
        ];
    }

    /**
     * Führt den HTTP-Aufruf aus.
     *
     * Im Symcon-Betrieb wird weiterhin cURL verwendet. Ein injizierter
     * Transport wird ausschließlich für isolierte Tests benötigt.
     *
     * @return array{raw: string|false, http_code: int, error: string, timing?: array{dns_ms: float, connect_ms: float, tls_ms: float, start_transfer_ms: float, curl_total_ms: float}|null}
     */
    private function ExecuteHttpRequest(
        string $URL,
        string $Method,
        array $Headers,
        ?string $Body
    ): array {
        if ($this->HttpTransport !== null) {
            $Response = ($this->HttpTransport)(
                $URL,
                $Method,
                $Headers,
                $Body
            );

            return [
                'raw' => $Response['raw'] ?? false,
                'http_code' => (int)($Response['http_code'] ?? 0),
                'error' => (string)($Response['error'] ?? ''),
                'timing' => null
            ];
        }

        // Regulärer Transport im produktiven Symcon-Betrieb.
        $Curl = curl_init($URL);

        if ($Curl === false) {
            return [
                'raw' => false,
                'http_code' => 0,
                'error' => 'cURL konnte nicht initialisiert werden.'
            ];
        }

        $Options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $Method,
            CURLOPT_HTTPHEADER => $Headers,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,

            // Lokale Hue Bridge mit selbstsigniertem Zertifikat.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0
        ];

        if ($Body !== null) {
            $Options[CURLOPT_POSTFIELDS] = $Body;
        }

        curl_setopt_array($Curl, $Options);

        $CurlStarted = hrtime(true);
        $Raw = curl_exec($Curl);
        $CurlInfo = curl_getinfo($Curl);
        $CurlDurationMs = (hrtime(true) - $CurlStarted) / 1_000_000;
        $CurlError = curl_error($Curl);
        $HttpCode = (int)$CurlInfo['http_code'];

        $ConnectMs = (float)$CurlInfo['connect_time'] * 1000;
        $AppConnectSeconds = curl_getinfo($Curl, CURLINFO_APPCONNECT_TIME);
        $NameLookupSeconds = curl_getinfo($Curl, CURLINFO_NAMELOOKUP_TIME);
        $StartTransferSeconds = curl_getinfo($Curl, CURLINFO_STARTTRANSFER_TIME);
        $TotalSeconds = curl_getinfo($Curl, CURLINFO_TOTAL_TIME);
        $TlsMs = max(0.0, ((float)$AppConnectSeconds - (float)$CurlInfo['connect_time']) * 1000);
        $Timing = [
            'dns_ms' => round((float)$NameLookupSeconds * 1000, 2),
            'connect_ms' => round($ConnectMs, 2),
            'tls_ms' => round($TlsMs, 2),
            'start_transfer_ms' => round((float)$StartTransferSeconds * 1000, 2),
            'curl_total_ms' => round((float)($TotalSeconds !== false ? $TotalSeconds : $CurlDurationMs / 1000) * 1000, 2)
        ];

        unset($Curl);

        return [
            'raw' => $Raw,
            'http_code' => $HttpCode,
            'error' => $CurlError,
            'timing' => $Timing
        ];
    }

    /**
     * Ruft mehrere Hue-API-Ressourcen einer Bridge nacheinander ab.
     * Die Einzelantworten bleiben unter ihrem Resource-Namen erhalten.
     *
     * @param string $BridgeKey
     * @param array $ResourcePaths
     * @return array
     */
    public function HueRequestMultiple(
        string $BridgeKey,
        array $ResourcePaths
    ): array {
        $BridgeKey = strtoupper(trim($BridgeKey));

        if ($BridgeKey === '') {
            return [
                'ok' => false,
                'bridge' => '',
                'resources' => [],
                'errors' => ['BridgeKey darf nicht leer sein.']
            ];
        }

        if ($ResourcePaths === []) {
            return [
                'ok' => false,
                'bridge' => $BridgeKey,
                'resources' => [],
                'errors' => ['Es wurden keine Ressourcen angegeben.']
            ];
        }

        $Results = [];
        $Errors = [];

        foreach ($ResourcePaths as $ResourcePath) {
            if (!is_string($ResourcePath) || trim($ResourcePath) === '') {
                $Errors[] =
                    'Ungültiger Resource-Pfad in der Sammelabfrage.';
                continue;
            }

            $ResourcePath = trim($ResourcePath);

            if (array_key_exists($ResourcePath, $Results)) {
                $Errors[] =
                    'Ressource mehrfach angegeben: ' . $ResourcePath;
                continue;
            }

            $Result = $this->HueRequest(
                $BridgeKey,
                'GET',
                $ResourcePath
            );

            $Results[$ResourcePath] = $Result;

            if (empty($Result['ok'])) {
                $Errors[] = $ResourcePath . ': ' . (
                    (string)($Result['error'] ?? 'Unbekannter API-Fehler')
                );
            }
        }

        return [
            'ok' => count($Errors) === 0
                && count($Results) === count($ResourcePaths),
            'bridge' => $BridgeKey,
            'resources' => $Results,
            'errors' => $Errors
        ];
    }
}
