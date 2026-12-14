<?php

declare(strict_types=1);

namespace Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ext-soap sends its own Content-Type and Content-Length with header(). The handler returns a PSR-7 response, so
 * those must not stay behind: a Content-Length that is not the one of the body finally sent breaks the response.
 *
 * The CLI does not keep the headers, so this needs a real web server: PHP's built-in one.
 */
class SoapNativeHeadersTest extends TestCase
{
    /** @var resource */
    private $process;

    private int $port;

    #[Override]
    protected function setUp(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $this->process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$this->port", __DIR__ . '/Fixtures/soap-endpoint.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $this->port);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }
        $this->fail('The built-in web server did not start');
    }

    #[Override]
    protected function tearDown(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    public static function soapVersions(): array
    {
        return [
            'SOAP 1.1' => [
                'http://schemas.xmlsoap.org/soap/envelope/',
                "Content-Type: text/xml; charset=utf-8\r\nSOAPAction: \"add\"",
                'text/xml',
            ],
            'SOAP 1.2' => [
                'http://www.w3.org/2003/05/soap-envelope',
                'Content-Type: application/soap+xml; charset=utf-8',
                'application/soap+xml; charset=utf-8',
            ],
        ];
    }

    #[DataProvider('soapVersions')]
    public function testExtSoapLeavesNoHeaderBehind(string $envelopeNs, string $headers, string $contentType): void
    {
        $result = file_get_contents("http://127.0.0.1:$this->port/", false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => $headers,
            'content' => '<?xml version="1.0"?><soap:Envelope xmlns:soap="' . $envelopeNs . '"><soap:Body>'
                . '<add xmlns="http://example.com/calculator"><a>10</a><b>5</b></add></soap:Body></soap:Envelope>',
            // A leaked Content-Length cuts the body or leaves the client waiting for the rest of it
            'timeout' => 5,
        ]]));

        $result = json_decode((string)$result, true);
        $this->assertIsArray($result, 'The response was cut by the Content-Length of ext-soap');
        $this->assertSame($contentType, $result['contentType']);
        $this->assertStringContainsString('<return xsi:type="xsd:int">15</return>', $result['body']);
        $this->assertSame([], preg_grep('/^content-(type|length):/i', $result['native']));
    }
}
