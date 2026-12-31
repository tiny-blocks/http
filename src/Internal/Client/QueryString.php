<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Internal\Encoding\ObjectForm;
use TinyBlocks\Http\Internal\Encoding\Resolution;

final readonly class QueryString
{
    private const string FRAGMENT = '#';

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] array $parameters): QueryString
    {
        $fields = Resolution::through(objectForm: ObjectForm::FIELD)->resolveFields(fields: $parameters);

        return new QueryString(value: http_build_query($fields, '', '&', PHP_QUERY_RFC3986));
    }

    public function addedTo(#[SensitiveParameter] string $url): string
    {
        if ($this->value === '') {
            return $url;
        }

        $fragmentAt = strcspn($url, QueryString::FRAGMENT);
        $target = substr($url, 0, $fragmentAt);
        $separator = match (true) {
            !str_contains($target, '?')                     => '?',
            in_array(substr($target, -1), ['?', '&'], true) => '',
            default                                         => '&'
        };
        $template = '%s%s%s%s';

        return sprintf($template, $target, $separator, $this->value, substr($url, $fragmentAt));
    }
}
