<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../HW20_HueBridge/HW20_HueApi.php';

final class HW20_HueApiTest extends TestCase
{
    private function createResolver(): Closure
    {
        return static function (string $BridgeKey): ?array {
            if ($BridgeKey !== 'PENTHAUS') {
                return null;
            }

            return [
                'key' => 'PENTHAUS',
                'ip' => '192.0.2.10',
                'api_user' => 'test-api-key'
            ];
        };
    }

    public function testSuccessfulGetRequestReturnsHueData(): void
    {
        $Captured = null;
        $Transport = static function (
            string $URL,
            string $Method,
            array $Headers,
            ?string $Body
        ) use (&$Captured): array {
            $Captured = [$URL, $Method, $Headers, $Body];

            return [
                'raw' => '{"errors":[],"data":[{"id":"light-1"}]}',
                'http_code' => 200,
                'error' => ''
            ];
        };

        $API = new HW20_HueApi($this->createResolver(), $Transport);
        $Result = $API->HueRequest(' penthaus ', ' get ', '/light');

        self::assertTrue($Result['ok']);
        self::assertSame(200, $Result['http_code']);
        self::assertSame([['id' => 'light-1']], $Result['data']);
        self::assertSame(
            'https://192.0.2.10/clip/v2/resource/light',
            $Captured[0]
        );
        self::assertSame('GET', $Captured[1]);
        self::assertContains('hue-application-key: test-api-key', $Captured[2]);
        self::assertNull($Captured[3]);
    }

    public function testHttpErrorIsReported(): void
    {
        $API = new HW20_HueApi(
            $this->createResolver(),
            static fn(): array => [
                'raw' => '{"errors":[],"data":[]}',
                'http_code' => 503,
                'error' => ''
            ]
        );

        $Result = $API->HueRequest('PENTHAUS', 'GET', 'light');

        self::assertFalse($Result['ok']);
        self::assertSame(503, $Result['http_code']);
        self::assertSame('HTTP-Fehler 503', $Result['error']);
    }

    public function testHueApiErrorIsReportedEvenWithSuccessfulHttpStatus(): void
    {
        $API = new HW20_HueApi(
            $this->createResolver(),
            static fn(): array => [
                'raw' => '{"errors":[{"description":"resource not found"}],"data":[]}',
                'http_code' => 200,
                'error' => ''
            ]
        );

        $Result = $API->HueRequest('PENTHAUS', 'GET', 'light');

        self::assertFalse($Result['ok']);
        self::assertCount(1, $Result['errors']);
        self::assertStringContainsString('Hue-API meldet Fehler', $Result['error']);
    }

    public function testTransportFailureIsReported(): void
    {
        $API = new HW20_HueApi(
            $this->createResolver(),
            static fn(): array => [
                'raw' => false,
                'http_code' => 0,
                'error' => 'connection refused'
            ]
        );

        $Result = $API->HueRequest('PENTHAUS', 'GET', 'light');

        self::assertFalse($Result['ok']);
        self::assertSame('cURL-Fehler: connection refused', $Result['error']);
    }

    public function testInvalidJsonIsReportedAndRawResponseIsPreserved(): void
    {
        $API = new HW20_HueApi(
            $this->createResolver(),
            static fn(): array => [
                'raw' => 'not-json',
                'http_code' => 200,
                'error' => ''
            ]
        );

        $Result = $API->HueRequest('PENTHAUS', 'GET', 'light');

        self::assertFalse($Result['ok']);
        self::assertSame('not-json', $Result['raw']);
        self::assertSame(
            'Hue Bridge lieferte keine gültige JSON-Antwort.',
            $Result['error']
        );
    }

    public function testPutRequestPassesJsonPayloadToTransport(): void
    {
        $Captured = null;
        $Transport = static function (
            string $URL,
            string $Method,
            array $Headers,
            ?string $Body
        ) use (&$Captured): array {
            $Captured = [$URL, $Method, $Headers, $Body];

            return [
                'raw' => '{"errors":[],"data":[]}',
                'http_code' => 200,
                'error' => ''
            ];
        };

        $API = new HW20_HueApi($this->createResolver(), $Transport);
        $Result = $API->HueRequest(
            'PENTHAUS',
            'PUT',
            'light/light-1',
            ['on' => ['on' => true]]
        );

        self::assertTrue($Result['ok']);
        self::assertSame('PUT', $Captured[1]);
        self::assertSame('{"on":{"on":true}}', $Captured[3]);
        self::assertContains('Content-Type: application/json', $Captured[2]);
    }

    public function testInvalidInputDoesNotCallTransport(): void
    {
        $Called = false;
        $Transport = static function () use (&$Called): array {
            $Called = true;

            return [
                'raw' => '{"errors":[],"data":[]}',
                'http_code' => 200,
                'error' => ''
            ];
        };

        $API = new HW20_HueApi($this->createResolver(), $Transport);

        $EmptyKey = $API->HueRequest('', 'GET', 'light');
        $UnsupportedMethod = $API->HueRequest('PENTHAUS', 'PATCH', 'light');
        $EmptyPath = $API->HueRequest('PENTHAUS', 'GET', ' / ');

        self::assertFalse($EmptyKey['ok']);
        self::assertFalse($UnsupportedMethod['ok']);
        self::assertFalse($EmptyPath['ok']);
        self::assertFalse($Called);
    }

    public function testUnknownBridgeDoesNotCallTransport(): void
    {
        $Called = false;
        $Transport = static function () use (&$Called): array {
            $Called = true;

            return [
                'raw' => '{"errors":[],"data":[]}',
                'http_code' => 200,
                'error' => ''
            ];
        };

        $API = new HW20_HueApi($this->createResolver(), $Transport);
        $Result = $API->HueRequest('UNKNOWN', 'GET', 'light');

        self::assertFalse($Result['ok']);
        self::assertStringContainsString('Konfiguration', $Result['error']);
        self::assertFalse($Called);
    }

    public function testMultipleRequestsUseTransportForEachResource(): void
    {
        $RequestedURLs = [];
        $Transport = static function (
            string $URL,
            string $Method,
            array $Headers,
            ?string $Body
        ) use (&$RequestedURLs): array {
            $RequestedURLs[] = $URL;

            return [
                'raw' => '{"errors":[],"data":[]}',
                'http_code' => 200,
                'error' => ''
            ];
        };

        $API = new HW20_HueApi($this->createResolver(), $Transport);
        $Result = $API->HueRequestMultiple(
            'PENTHAUS',
            ['light', 'device']
        );

        self::assertTrue($Result['ok']);
        self::assertCount(2, $Result['resources']);
        self::assertSame(
            [
                'https://192.0.2.10/clip/v2/resource/light',
                'https://192.0.2.10/clip/v2/resource/device'
            ],
            $RequestedURLs
        );
    }
}
