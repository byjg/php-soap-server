<?php

/**
 * Run by PHP's built-in web server (see SoapNativeHeadersTest): handles the SOAP request, but answers with the
 * headers PHP would send at that point, which are those ext-soap left behind.
 */

use ByJG\SoapServer\SoapAttributeParser;
use ByJG\WebRequest\Psr7\ServerRequest;
use Tests\Fixtures\CalculatorService;

require __DIR__ . '/../../vendor/autoload.php';

$response = SoapAttributeParser::parse(CalculatorService::class, ServerRequest::fromGlobals())->handle();

echo json_encode([
    'native' => headers_list(),
    'contentType' => $response->getHeaderLine('Content-Type'),
    'body' => (string)$response->getBody(),
]);
