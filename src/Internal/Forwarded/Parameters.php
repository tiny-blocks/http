<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\ForwardedNode;

final readonly class Parameters
{
    private const string PAIR_PATTERN = '/\G(?:(?<name>[!#$%&\'*+\-.^`|~\w]++)=(?:(?<token>[!#$%&\'*+\-.^`|~\w]++)'
        . '|"(?<quoted>(?:[\t \x21\x23-\x5B\x5D-\x7E\x80-\xFF]++|\\\\[\t \x21-\x7E\x80-\xFF])*+)"))?+(?:;|\z)/';
    private const string QUOTED_PAIR_PATTERN = '/\\\\(.)/';

    private function __construct(private array $values)
    {
    }

    public static function from(#[SensitiveParameter] string $value): Parameters
    {
        $pairs = 0;
        $values = [];

        foreach (new Grammar(tokenPattern: Parameters::PAIR_PATTERN)->tokensOf(value: $value) as $token) {
            if (is_null($token['name'])) {
                continue;
            }

            $pairs++;
            $name = strtolower($token['name']);
            $written = ($token['token'] ?? preg_replace(Parameters::QUOTED_PAIR_PATTERN, '$1', $token['quoted']));
            $values[$name] = (ParameterName::tryFrom($name)?->canonical(value: $written) ?? $written);
        }

        if (empty($values)) {
            throw ForwardedIsInvalid::syntax();
        }

        return count($values) === $pairs ? new Parameters(values: $values) : throw ForwardedIsInvalid::repeated();
    }

    public static function createFromEmpty(): Parameters
    {
        return new Parameters(values: []);
    }

    public function with(ParameterName $name, #[SensitiveParameter] string $value): Parameters
    {
        $values = $this->values;
        unset($values[$name->value]);
        $values[$name->value] = $name->canonical(value: $value);

        return new Parameters(values: $values);
    }

    public function nodeOf(ParameterName $name): ?ForwardedNode
    {
        $value = $this->valueOf(name: $name);

        return is_null($value) ? null : ForwardedNode::from(value: $value);
    }

    public function valueOf(ParameterName $name): ?string
    {
        return ($this->values[$name->value] ?? null);
    }

    public function toString(): string
    {
        $pairs = [];
        $template = '%s="%s"';

        foreach ($this->values as $name => $value) {
            $pairs[] = sprintf($template, $name, addcslashes($value, '"\\'));
        }

        return implode(';', $pairs);
    }
}
