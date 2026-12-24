<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

final readonly class Parameter
{
    private const string QUOTED_PAIR_PATTERN = '/\\\\(.)/';

    private function __construct(public string $name, public string $value)
    {
    }

    public static function of(ParameterName $name, string $value): Parameter
    {
        return new Parameter(name: $name->value, value: $name->canonical(value: $value));
    }

    public static function fromToken(array $token): Parameter
    {
        $name = strtolower($token['name']);
        $value = ($token['token'] ?? preg_replace(Parameter::QUOTED_PAIR_PATTERN, '$1', $token['quoted']));

        return new Parameter(name: $name, value: (ParameterName::tryFrom($name)?->canonical(value: $value) ?? $value));
    }

    public function isNamed(ParameterName $name): bool
    {
        return $this->name === $name->value;
    }

    public function toString(): string
    {
        $template = '%s="%s"';

        return sprintf($template, $this->name, addcslashes($this->value, '"\\'));
    }
}
