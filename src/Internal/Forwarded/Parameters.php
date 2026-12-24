<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\ForwardedNode;

/**
 * @extends Collection<Parameter>
 */
final class Parameters extends Collection
{
    private const string PAIR_PATTERN = '/\G(?:(?<name>[!#$%&\'*+\-.^`|~\w]++)=(?:(?<token>[!#$%&\'*+\-.^`|~\w]++)'
        . '|"(?<quoted>(?:[\t \x21\x23-\x5B\x5D-\x7E\x80-\xFF]++|\\\\[\t \x21-\x7E\x80-\xFF])*+)"))?+(?:;|\z)/';

    public static function from(string $value): Parameters
    {
        $parameters = Parameters::createFrom(
            elements: new Grammar(tokenPattern: Parameters::PAIR_PATTERN)
                ->tokensOf(value: $value)
                ->filter(predicates: static fn(array $token): bool => !is_null($token['name']))
                ->map(transformations: Parameter::fromToken(...))
        );

        if ($parameters->isEmpty()) {
            throw ForwardedIsInvalid::syntax();
        }

        $names = $parameters->groupBy(classifier: static fn(Parameter $parameter): string => $parameter->name);

        return $names->count() === $parameters->count() ? $parameters : throw ForwardedIsInvalid::repeated();
    }

    public function with(ParameterName $name, string $value): Parameters
    {
        return $this
            ->removeAll(predicate: static fn(Parameter $parameter): bool => $parameter->isNamed(name: $name))
            ->add(Parameter::of(name: $name, value: $value));
    }

    public function nodeOf(ParameterName $name): ?ForwardedNode
    {
        $value = $this->valueOf(name: $name);

        return is_null($value) ? null : ForwardedNode::from(value: $value);
    }

    public function valueOf(ParameterName $name): ?string
    {
        return $this->findBy(
            predicates: static fn(Parameter $parameter): bool => $parameter->isNamed(name: $name)
        )?->value;
    }

    public function toString(): string
    {
        return $this
            ->map(transformations: static fn(Parameter $parameter): string => $parameter->toString())
            ->joinToString(separator: ';');
    }
}
