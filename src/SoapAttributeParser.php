<?php

declare(strict_types=1);

namespace ByJG\SoapServer;

use ByJG\Serializer\ObjectCopy;
use ByJG\SoapServer\Attributes\SoapOperation;
use ByJG\SoapServer\Attributes\SoapParameter as SoapParameterAttribute;
use ByJG\SoapServer\Attributes\SoapService;
use ByJG\SoapServer\Exception\InvalidServiceException;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use stdClass;

/**
 * SoapAttributeParser - Parses PHP attributes to create SOAP service configuration
 *
 * This class uses reflection to analyze a class annotated with SoapService attribute,
 * finds all methods with SoapOperation attributes, and extracts parameter information
 * to build SoapOperationConfig objects and return a SoapHandler.
 */
class SoapAttributeParser
{
    /** @var class-string<SoapHandler> */
    private string $handler = SoapHandler::class;

    /**
     * @param class-string<SoapHandler> $handler
     */
    public function __construct(string $handler = SoapHandler::class)
    {
        if (!is_a($handler, SoapHandler::class, true)) {
            throw new InvalidServiceException("$handler must be SoapHandler or a subclass of it");
        }

        $this->handler = $handler;
    }

    /**
     * @param class-string|object $classOrInstance
     */
    public static function parse(string|object $classOrInstance, ?ServerRequestInterface $request = null): SoapHandler
    {
        $parse = new static();
        return $parse->parseClass($classOrInstance, $request);
    }

    /**
     * Parse a class and return a SoapHandler with all configuration
     *
     * @param class-string|object $classOrInstance The class name or instance to parse
     * @return SoapHandler The handler ready for SOAP server use
     * @throws InvalidServiceException If the class is not properly annotated
     * @throws ReflectionException
     */
    public function parseClass(string|object $classOrInstance, ?ServerRequestInterface $request = null): SoapHandler
    {
        // Get reflection class
        $reflection = new ReflectionClass($classOrInstance);

        // Parse SoapService attribute
        $serviceMetadata = $this->parseServiceAttribute($reflection);

        // Parse all operations into SoapOperationConfig array
        $soapItems = $this->parseOperations($reflection);

        // Create and return SoapHandler
        return new $this->handler(
            soapItems: $soapItems,
            serviceName: $serviceMetadata['serviceName'],
            namespace: $serviceMetadata['namespace'],
            description: $serviceMetadata['description'],
            options: $serviceMetadata['options'],
            request: $request,
        );
    }

    /**
     * Parse the SoapService attribute from a class
     *
     * @param ReflectionClass<object> $reflection
     * @return array{serviceName: string, namespace: string, description: string, options: array<string, mixed>}
     * @throws InvalidServiceException
     */
    private function parseServiceAttribute(ReflectionClass $reflection): array
    {
        $attributes = $reflection->getAttributes(SoapService::class);

        if (empty($attributes)) {
            throw new InvalidServiceException(
                "Class {$reflection->getName()} must have a #[SoapService] attribute"
            );
        }

        $soapService = $attributes[0]->newInstance();

        return [
            'serviceName' => $soapService->serviceName,
            'namespace' => $soapService->namespace,
            'description' => $soapService->description,
            'options' => $soapService->options,
        ];
    }

    /**
     * Parse all methods with SoapOperation attributes
     *
     * @param ReflectionClass<object> $reflection
     * @return array<string, SoapOperationConfig> Associative array with method name as key
     */
    private function parseOperations(ReflectionClass $reflection): array
    {
        $soapItems = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            // Skip constructor and magic methods
            if ($method->isConstructor() || str_starts_with($method->getName(), '__')) {
                continue;
            }

            // Check for SoapOperation attribute
            $operationAttributes = $method->getAttributes(SoapOperation::class);
            if (empty($operationAttributes)) {
                continue;
            }

            /** @var SoapOperation $soapOperation */
            $soapOperation = $operationAttributes[0]->newInstance();

            // Create SoapOperationConfig
            $config = new SoapOperationConfig();
            $config->description = $soapOperation->description;
            $config->contentType = $soapOperation->contentType;

            // Parse parameters into SoapParameter array
            $config->args = $this->parseParameters($method);

            // Parse return type
            $config->returnType = $this->parseReturnType($method);

            // Create executor that calls the method on the service instance
            $methodName = $method->getName();
            $args = $config->args;
            $config->executor = function(array $params) use ($reflection, $methodName, $args) {
                // Get or create instance
                static $instance = null;
                if ($instance === null) {
                    $instance = $reflection->newInstance();
                }

                // ext-soap decodes a complex type into stdClass; the method is typed with the class
                foreach ($args as $arg) {
                    if (is_string($arg->type) && class_exists($arg->type) && ($params[$arg->name] ?? null) instanceof stdClass) {
                        $params[$arg->name] = self::toComplexType($params[$arg->name], $arg->type);
                    }
                }

                // Call method with named arguments, so omitted optional parameters keep their defaults
                // Note: Type casting is handled by SoapHandler before calling the executor
                return $instance->$methodName(...$params);
            };

            $soapItems[$methodName] = $config;
        }

        return $soapItems;
    }

    /**
     * Build an object of the declared class from the stdClass ext-soap decoded, including the
     * properties typed with a class (nested complex types).
     *
     * @param class-string $className
     */
    private static function toComplexType(stdClass $value, string $className): object
    {
        $source = (array)$value;
        foreach ((new ReflectionClass($className))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();
            $typeName = $type instanceof ReflectionNamedType ? $type->getName() : '';
            $name = $property->getName();
            if (class_exists($typeName) && ($source[$name] ?? null) instanceof stdClass) {
                $source[$name] = self::toComplexType($source[$name], $typeName);
            }
        }

        $target = new $className();
        ObjectCopy::copy($source, $target);
        /** @var object $target */
        return $target;
    }

    /**
     * Parse parameters from a method
     *
     * @param ReflectionMethod $method
     * @return array<SoapParameterConfig>
     */
    private function parseParameters(ReflectionMethod $method): array
    {
        $parameters = [];

        foreach ($method->getParameters() as $param) {
            $parameters[] = $this->parseParameter($param);
        }

        return $parameters;
    }

    /**
     * Parse a single parameter into SoapParameterConfig
     *
     * @param ReflectionParameter $param
     * @return SoapParameterConfig
     */
    private function parseParameter(ReflectionParameter $param): SoapParameterConfig
    {
        // Check for SoapParameterAttribute
        $paramAttributes = $param->getAttributes(SoapParameterAttribute::class);
        $typeOverride = null;
        $minOccurs = null;
        $maxOccurs = null;

        if (!empty($paramAttributes)) {
            $soapParamAttr = $paramAttributes[0]->newInstance();
            $typeOverride = $soapParamAttr->type;
            $minOccurs = $soapParamAttr->minOccurs;
            $maxOccurs = $soapParamAttr->maxOccurs;
        }

        // Get parameter type
        $type = $this->getParameterType($param, $typeOverride);

        // Determine minOccurs (0 = optional, 1 = required) if not set by attribute
        if ($minOccurs === null) {
            $minOccurs = $param->isOptional() ? 0 : 1;
        }

        // Default maxOccurs to 1 if not set by attribute
        if ($maxOccurs === null) {
            $maxOccurs = 1;
        }

        return new SoapParameterConfig(
            name: $param->getName(),
            type: $type,
            minOccurs: $minOccurs,
            maxOccurs: $maxOccurs
        );
    }

    /**
     * Get parameter type as SoapType enum or class name
     *
     * @param ReflectionParameter $param
     * @param string|null $typeOverride
     * @return SoapType|string
     */
    private function getParameterType(ReflectionParameter $param, ?string $typeOverride): SoapType|string
    {
        // Use override if provided
        if ($typeOverride !== null) {
            return $this->convertToSoapType($typeOverride);
        }

        $reflectionType = $param->getType();

        if ($reflectionType === null) {
            return SoapType::Mixed;
        }

        return $this->extractType($reflectionType);
    }

    /**
     * Parse return type from a method
     *
     * @param ReflectionMethod $method
     * @return SoapType|string
     */
    private function parseReturnType(ReflectionMethod $method): SoapType|string
    {
        $returnType = $method->getReturnType();

        if ($returnType === null) {
            return SoapType::Mixed;
        }

        return $this->extractType($returnType);
    }

    /**
     * Extract type from ReflectionType
     *
     * @param ReflectionType $type
     * @return SoapType|string
     */
    private function extractType(ReflectionType $type): SoapType|string
    {
        if ($type instanceof ReflectionNamedType) {
            $typeName = $type->getName();
            return $this->convertToSoapType($typeName);
        }

        if ($type instanceof ReflectionUnionType) {
            // For union types, get first non-null type
            foreach ($type->getTypes() as $unionType) {
                if ($unionType instanceof ReflectionNamedType && $unionType->getName() !== 'null') {
                    return $this->convertToSoapType($unionType->getName());
                }
            }
        }

        return SoapType::Mixed;
    }

    /**
     * Convert a string type to SoapType enum or return class name
     *
     * @param string $typeName
     * @return SoapType|string
     */
    private function convertToSoapType(string $typeName): SoapType|string
    {
        // Try to match SoapType enum
        $soapType = match($typeName) {
            'string' => SoapType::String,
            'int', 'integer' => SoapType::Integer,
            'float' => SoapType::Float,
            'double' => SoapType::Double,
            'bool', 'boolean' => SoapType::Boolean,
            'void' => SoapType::Void,
            'mixed' => SoapType::Mixed,
            'array' => SoapType::Mixed, // Generic array
            default => null
        };

        if ($soapType !== null) {
            return $soapType;
        }

        // Check if it's an array type (e.g., "string[]", "int[]")
        if (str_ends_with($typeName, '[]')) {
            $baseType = substr($typeName, 0, -2);
            return match($baseType) {
                'string' => SoapType::ArrayOfString,
                'int', 'integer' => SoapType::ArrayOfInteger,
                'float' => SoapType::ArrayOfFloat,
                'double' => SoapType::ArrayOfDouble,
                'bool', 'boolean' => SoapType::ArrayOfBoolean,
                default => SoapType::Mixed
            };
        }

        // Must be a class name - return as string
        return $typeName;
    }
}
