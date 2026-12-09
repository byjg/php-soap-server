<?php

declare(strict_types=1);

namespace Tests;

use ByJG\SoapServer\SoapAttributeParser;
use PHPUnit\Framework\TestCase;
use SoapServer;
use Tests\Fixtures\UserService;

/**
 * Complex-type parameters through the real ext-soap SoapServer: it decodes them into stdClass, and
 * the service method is typed with the class.
 */
class ComplexTypeParameterTest extends TestCase
{
    private function call(string $bodyContent): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
    <soap:Body>' . $bodyContent . '</soap:Body>
</soap:Envelope>';

        $server = new SoapServer(null, ['uri' => 'http://example.com/users']);
        $server->setObject(SoapAttributeParser::parse(UserService::class));

        ob_start();
        $server->handle($xml);
        return (string)ob_get_clean();
    }

    public function testAComplexTypeParameterArrivesAsTheDeclaredClass(): void
    {
        $response = $this->call('
        <createUser xmlns="http://example.com/users">
            <user>
                <username>john_doe</username>
                <age>30</age>
                <address><street>123 Main St</street><city>Springfield</city></address>
            </user>
        </createUser>');

        $this->assertStringNotContainsString('Fault', $response);
        $this->assertStringContainsString('<return xsi:type="xsd:string">john_doe/30/Springfield</return>', $response);
    }

    public function testANullableComplexTypeParameter(): void
    {
        $response = $this->call('
        <updateUserAddress xmlns="http://example.com/users">
            <userId>7</userId>
            <address><street>123 Main St</street><city>Springfield</city></address>
        </updateUserAddress>');

        $this->assertStringNotContainsString('Fault', $response);
        $this->assertStringContainsString('7: 123 Main St, Springfield', $response);
    }

    public function testAnOmittedComplexTypeParameterKeepsItsDefault(): void
    {
        $response = $this->call('
        <updateUserAddress xmlns="http://example.com/users">
            <userId>7</userId>
        </updateUserAddress>');

        $this->assertStringNotContainsString('Fault', $response);
        $this->assertStringContainsString('7: no address', $response);
    }
}
