<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

final class ReferencePath
{
    private const array DOT_SEGMENTS = ['.', '..'];

    private function __construct()
    {
    }

    public static function merged(string $path, string $basePath): string
    {
        if ($path === '') {
            return $basePath;
        }

        $directory = $basePath === '' ? '/' : preg_replace('~[^/]*$~', '', $basePath);
        $template = '%s%s';
        $merged = str_starts_with($path, '/') ? $path : sprintf($template, $directory, $path);

        return ReferencePath::withoutDotSegments(path: $merged);
    }

    public static function withoutDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $floor = intval(str_starts_with($path, '/'));
        $kept = array_reduce(
            $segments,
            static fn(array $kept, string $segment): array => match ($segment) {
                '.'     => $kept,
                '..'    => array_slice($kept, 0, max($floor, (count($kept) - 1))),
                default => [...$kept, $segment]
            },
            []
        );
        $trailing = in_array(end($segments), ReferencePath::DOT_SEGMENTS, true) ? [''] : [];

        return implode('/', [...$kept, ...$trailing]);
    }
}
