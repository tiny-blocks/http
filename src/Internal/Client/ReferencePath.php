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

        $lastSegmentLength = strcspn(strrev($basePath), '/');
        $directory = $basePath === '' ? '/' : substr($basePath, 0, (strlen($basePath) - $lastSegmentLength));
        $template = '%s%s';
        $merged = str_starts_with($path, '/') ? $path : sprintf($template, $directory, $path);

        return ReferencePath::withoutDotSegments(path: $merged);
    }

    public static function withoutDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $floor = intval(str_starts_with($path, '/'));
        $depth = 0;
        $kept = [];

        foreach ($segments as $segment) {
            $kept[$depth] = $segment;
            $depth = match ($segment) {
                '.'     => $depth,
                '..'    => max($floor, ($depth - 1)),
                default => ($depth + 1)
            };
        }

        $kept = array_slice($kept, 0, $depth);

        if (in_array(end($segments), ReferencePath::DOT_SEGMENTS, true)) {
            $kept[] = '';
        }

        return implode('/', $kept);
    }
}
