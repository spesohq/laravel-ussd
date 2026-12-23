<?php

namespace Speso\Ussd\Commands;

use ReflectionClass;

trait DescribesDecisions
{
    private function describeDecision(array|object|string $match): string
    {
        if (is_string($match)) {
            return class_basename($match);
        }

        if (is_array($match)) {
            return $this->formatDecision((string) ($match[0] ?? ''), array_slice($match, 1));
        }

        $reflected = new ReflectionClass($match);
        $args = [];

        foreach ($reflected->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (!$reflected->hasProperty($parameter->getName())) {
                continue;
            }

            $property = $reflected->getProperty($parameter->getName());

            // Needed on PHP 8.0 only, and deprecated since PHP 8.5.
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }

            $value = $property->getValue($match);

            if ($parameter->isVariadic() && is_array($value)) {
                array_push($args, ...array_values($value));
            } else {
                $args[] = $value;
            }
        }

        return $this->formatDecision($match::class, $args);
    }

    private function formatDecision(string $class, array $args): string
    {
        $label = class_basename($class);

        if ([] === $args) {
            return $label;
        }

        return sprintf('%s(%s)', $label, implode(', ', array_map([$this, 'formatArgument'], $args)));
    }

    private function formatArgument(mixed $value): string
    {
        if (is_string($value)) {
            return "'{$value}'";
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_object($value)) {
            return class_basename($value);
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: get_debug_type($value);
    }
}
