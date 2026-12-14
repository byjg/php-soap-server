# Changelog - Version 7.0

## Breaking Changes

- The generated WSDL now uses valid XML Schema types: `bool` is emitted as `xsd:boolean` (was `xsd:bool`)
  and `mixed` as `xsd:anyType` (was `xsd:mixed`), including inside array types. Clients generated from
  the old WSDL should be regenerated.

## Bug Fixes

- WSDL: `xsd:bool` and `xsd:mixed` are not XML Schema types. They are now `xsd:boolean` and `xsd:anyType`.
- `?httpmethod` on an attribute-based service: a missing optional parameter shifted the parameters after it
  one position left, because the executor passed the arguments by position. They are now passed by name, so
  the omitted parameter takes its default value.
- Attribute-based services: a complex-type parameter (`createUser(User $user)`) failed with a `TypeError`,
  because PHP's SoapServer decodes it into a `stdClass`. It is now copied into the declared class, nested
  complex-type properties included. Programmatic executors still receive the `stdClass`.
- SOAP 1.2 requests were answered with the service's HTML page: a request was recognised as SOAP only by
  its `SOAPAction` header, which SOAP 1.2 does not send. A request with Content-Type `application/soap+xml`
  is now handled as SOAP too, and answered with that Content-Type.
- PHP's `SoapServer` sends `Content-Type` and `Content-Length` with `header()`, and they stayed behind the PSR-7
  response the handler returns. If the caller then sent another body (e.g. an error page), it went out with the
  `Content-Length` of the SOAP envelope, which a proxy answers with a 502. The handler now removes both.
- A SOAP request was read from `php://input`, not from the request given to the handler (`SoapHandler`'s
  `$request`, `SoapAttributeParser::parse($class, $request)`). The handler's request body is now used; for
  a request from the globals that is still `php://input`.
- `?httpmethod` with `contentType: 'application/xml'` and a non-string result: the result is now serialised
  to XML, as with `text/xml`. It used to fail with a `TypeError`.
- `SoapHandler` passed `'encoding' => SOAP_ENCODED` (the integer `1`) to `SoapServer`, whose `encoding`
  option is the character encoding of the strings (`'UTF-8'`, `'ISO-8859-1'`...). PHP 8.6 rejects it with a
  `TypeError`. The option is no longer set, so `SoapServer` uses UTF-8; pass `['encoding' => '...']` in the
  handler's `$options` for another one. `soapServerOptions` no longer contains `encoding`.

## Requirements

- PHP 8.3, 8.4, 8.5 and 8.6 are now supported: `"php": ">=8.3 <8.7"`.
  The previous `<8.6` upper bound excluded PHP 8.6, since `<8.6` is exclusive.

### ByJG dependencies

- `byjg/jinja-php` is now `^7.0`.
- `byjg/serializer` is now `^7.0`.
- `byjg/webrequest` is now `^7.0`.

## Toolchain

- PHPUnit updated to `^12.5`.
- Psalm is installed as `psalm/phar` instead of `vimeo/psalm`.

  `vimeo/psalm` lists the PHP versions it supports and no published release includes
  8.6, so as a dev dependency it made `composer install` fail on the 8.6 build job
  before any test ran. `psalm/phar` requires only `php ^8.2` and bundles its own
  dependencies, so it installs on every PHP version in the matrix and cannot conflict
  with the project's. Psalm itself still refuses to *run* on 8.6, which is why the
  Psalm job uses 8.5. `composer psalm` runs it.

- PHPUnit 13 is deliberately **not** used. It requires PHP `>=8.4.1`, breaking the
  8.3 floor.

## Continuous Integration

- The build matrix now includes PHP 8.6.
- The Psalm job runs on PHP 8.5.

## Housekeeping

- `phpunit.xml.dist` renamed to `phpunit.xml`.
- Without a request, `SoapHandler` builds it with byjg/webrequest's `ServerRequest::fromGlobals()`
  instead of its own copy of that code. The body is copied from `php://input` to a stream that goes to
  disk past 2 MB, instead of a string in memory, and `$_FILES` is passed on as the uploaded files.
