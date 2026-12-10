---
sidebar_key: soap-server
sidebar_category: http-apis
tags: [php, http]
---

# Soap Server

Publish a PHP class as a SOAP service with attributes: the WSDL and an HTML documentation page are generated for you.

[![Sponsor](https://img.shields.io/badge/Sponsor-%23ea4aaa?logo=githubsponsors&logoColor=white&labelColor=0d1117)](https://github.com/sponsors/byjg)
[![Build Status](https://github.com/byjg/php-soap-server/actions/workflows/phpunit.yml/badge.svg?branch=master)](https://github.com/byjg/php-soap-server/actions/workflows/phpunit.yml)
[![Opensource ByJG](https://img.shields.io/badge/opensource-byjg-success.svg)](https://opensource.byjg.com)
[![Install MCP Server](https://img.shields.io/badge/Install-MCP_Server-8A2BE2?logo=modelcontextprotocol&logoColor=white)](https://opensource.byjg.com/docs/ai/mcpserver-byjg-docs/)
[![GitHub source](https://img.shields.io/badge/Github-source-informational?logo=github)](https://github.com/byjg/php-soap-server/)
[![GitHub license](https://img.shields.io/github/license/byjg/php-soap-server.svg)](https://opensource.byjg.com/license/)
[![GitHub release](https://img.shields.io/github/release/byjg/php-soap-server.svg)](https://github.com/byjg/php-soap-server/releases/)

## Why

SOAP is still the contract for banks, governments and many enterprise systems, and PHP's
`SoapServer` expects you to write the WSDL by hand: a long XML document that has to match
your code exactly.

Soap Server builds it from the class. Mark the class and its methods with attributes, and
the service answers the SOAP calls, serves the WSDL (`?wsdl`), a discovery document
(`?disco`) and an HTML page that documents every operation:

```php
#[SoapService(serviceName: 'CalculatorService', namespace: 'http://example.com/calculator')]
class Calculator
{
    #[SoapOperation(description: 'Adds two numbers together')]
    public function add(int $a, int $b): int { return $a + $b; }
}

ResponseWriter::output(SoapAttributeParser::parse(Calculator::class)->handle());
```

SOAP 1.1 and 1.2, complex types and arrays are supported.

## Features

- 🚀 **Modern PHP 8.3+ Attributes**: Use PHP attributes to define SOAP services declaratively
- 📝 **Auto-generated WSDL**: Automatic WSDL generation from your service definitions
- 🎨 **Beautiful Documentation UI**: Modern, interactive HTML documentation with Jinja templates
- 🔧 **Flexible Configuration**: Support for both attribute-based and programmatic configuration
- 📊 **Type Safety**: Full support for complex types, arrays, and optional parameters
- 🌐 **SOAP 1.1 & 1.2**: A SOAP 1.1 request is recognised by its `SOAPAction` header, a SOAP 1.2 request by its `application/soap+xml` Content-Type; each is answered in its own version
- 🎯 **Discovery Support**: Built-in DISCO (Discovery) document generation
- 📱 **Responsive Design**: Mobile-friendly service documentation interface

## Installation

```bash
composer require byjg/soap-server
```

## Quick Start

### Using PHP Attributes (Recommended)

```php
<?php

use ByJG\SoapServer\Attributes\{SoapService, SoapOperation, SoapParameter};
use ByJG\SoapServer\SoapAttributeParser;
use ByJG\SoapServer\ResponseWriter;

#[SoapService(
    serviceName: 'CalculatorService',
    namespace: 'http://example.com/calculator',
    description: 'A simple calculator web service'
)]
class Calculator
{
    #[SoapOperation(description: 'Adds two numbers together')]
    public function add(
        #[SoapParameter(description: 'First number')] int $a,
        #[SoapParameter(description: 'Second number')] int $b
    ): int {
        return $a + $b;
    }

    #[SoapOperation(description: 'Subtracts second from first')]
    public function subtract(int $a, int $b): int
    {
        return $a - $b;
    }
}

// Start the service
$handler = SoapAttributeParser::parse(Calculator::class);
$response = $handler->handle();
ResponseWriter::output($response);
```

### Using Programmatic Configuration

```php
<?php

use ByJG\SoapServer\{SoapHandler, SoapOperationConfig, SoapParameterConfig, SoapType};
use ByJG\SoapServer\ResponseWriter;

$addOperation = new SoapOperationConfig();
$addOperation->description = 'Adds two numbers';
$addOperation->args = [
    new SoapParameterConfig('a', SoapType::Integer),
    new SoapParameterConfig('b', SoapType::Integer)
];
$addOperation->returnType = SoapType::Integer;
$addOperation->executor = function(array $params) {
    return $params['a'] + $params['b'];
};

$handler = new SoapHandler(
    soapItems: ['add' => $addOperation],
    serviceName: 'CalculatorService'
);
$response = $handler->handle();
ResponseWriter::output($response);
```

## Running the Service

Start PHP's built-in web server:

```bash
php -S localhost:8080 calculator.php
```

Then access:
- **Service Documentation**: [http://localhost:8080](http://localhost:8080)
- **WSDL**: [http://localhost:8080?wsdl](http://localhost:8080?wsdl)
- **DISCO**: [http://localhost:8080?DISCO](http://localhost:8080?disco)


## Documentation

Comprehensive documentation is available:

- [Getting Started](docs/getting-started.md) - Create your first SOAP service
- [Using Attributes](docs/using-attributes.md) - Attribute-based configuration guide
- [Programmatic Configuration](docs/programmatic-configuration.md) - API-based configuration
- [Complex Types](docs/complex-types.md) - Working with custom classes and objects
- [Templates](docs/templates.md) - Customizing the service documentation UI

## License and Acknowledgments

This project is licensed under the [MIT License](https://github.com/byjg/php-soap-server/blob/master/LICENSE).

**Note**: Parts of this codebase were derived from an older PHP class originally licensed under the PHP License. The
original code has been modernized and adapted for this project. For detailed information about the licensing and
acknowledgments, see [License Acknowledgments](docs/license-acknowledgments.md).

## Running Static Analysis

```bash
composer psalm
```

## Running Tests

```bash
composer install
composer test
```

----
[Open source ByJG](https://opensource.byjg.com)
