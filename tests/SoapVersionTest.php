<?php

declare(strict_types=1);

namespace Tests;

use ByJG\SoapServer\SoapAttributeParser;
use ByJG\Util\Uri;
use ByJG\WebRequest\Psr7\MemoryStream;
use ByJG\WebRequest\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tests\Fixtures\CalculatorService;

/**
 * SOAP 1.1 and SOAP 1.2 requests through handle() and the real ext-soap SoapServer.
 *
 * SOAP 1.1 sends a SOAPAction header. SOAP 1.2 does not: the action is a parameter of its
 * Content-Type, application/soap+xml.
 */
class SoapVersionTest extends TestCase
{
    private function handle(string $envelopeNs, array $headers): ResponseInterface
    {
        $body = '<?xml version="1.0" encoding="UTF-8"?>
<soap:Envelope xmlns:soap="' . $envelopeNs . '">
    <soap:Body>
        <add xmlns="http://example.com/calculator"><a>10</a><b>5</b></add>
    </soap:Body>
</soap:Envelope>';

        $request = (new ServerRequest(new Uri('http://localhost/service.php')))
            ->withMethod('POST')
            ->withBody(new MemoryStream($body));
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return SoapAttributeParser::parse(CalculatorService::class, $request)->handle();
    }

    public function testASoap12RequestIsHandledAsSoap(): void
    {
        $response = $this->handle(
            'http://www.w3.org/2003/05/soap-envelope',
            ['Content-Type' => 'application/soap+xml; charset=utf-8; action="http://example.com/calculator#add"']
        );

        $body = $response->getBody()->getContents();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/soap+xml; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('xmlns:env="http://www.w3.org/2003/05/soap-envelope"', $body);
        $this->assertStringContainsString('<return xsi:type="xsd:int">15</return>', $body);
    }

    public function testASoap11RequestIsHandledAsSoap(): void
    {
        $response = $this->handle(
            'http://schemas.xmlsoap.org/soap/envelope/',
            ['SOAPAction' => '"http://example.com/calculator#add"', 'Content-Type' => 'text/xml; charset=utf-8']
        );

        $body = $response->getBody()->getContents();
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/xml', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"', $body);
        $this->assertStringContainsString('<return xsi:type="xsd:int">15</return>', $body);
    }
}
