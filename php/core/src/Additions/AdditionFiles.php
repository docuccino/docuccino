<?php

declare(strict_types=1);

namespace Docuccino\Core\Additions;

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Diagnostics\Severity;
use Docuccino\Core\Support\ConfinedPath;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds the files a document's `additions` setting lists, and reads their text for {@see Additions}. Each is inside
 * the project, links followed, and they are in the byte order of their paths, whatever lists them.
 *
 * @internal
 */
final class AdditionFiles
{
    /**
     * @param  list<string>  $configured  files and folders, relative to `$basePath`
     * @return array{array<string, string>, list<Diagnostic>} the text by project-relative path
     */
    public static function read(string $basePath, array $configured): array
    {
        $files = $diagnostics = $seen = [];
        $inside = strlen(rtrim(ConfinedPath::normalize($basePath), '/')) + 1;

        foreach ($configured as $path) {
            $root = self::root($basePath, $path);
            if ($root === null) {
                $diagnostics[] = self::escaped($path);

                continue;
            }

            $found = is_dir($root) ? self::under($root) : [$root];
            if ($found === []) {
                $diagnostics[] = self::missing($path, 'holds no .yaml, .yml or .json file');
            }

            foreach ($found as $file) {
                $name = substr($file, $inside);
                $confined = ConfinedPath::resolve($basePath, $name);
                $text = $confined === null || ! is_file($confined) ? false : @file_get_contents($confined);
                if ($text !== false) {
                    $files[$name] = $text;
                } else {
                    $diagnostics[] = $confined === null ? self::escaped($name) : self::missing($name, 'could not be read');
                }
            }
        }

        ksort($files, SORT_STRING);
        // One file goes by many names through links, and through the case of its letters where a file system ignores it.
        foreach (array_keys($files) as $name) {
            $stat = @stat($basePath.'/'.$name);
            $file = $stat === false || $stat['ino'] === 0 ? $name : $stat['dev'].' '.$stat['ino'];
            if (isset($seen[$file])) {
                unset($files[$name]);
            }
            $seen[$file] = true;
        }

        return [$files, $diagnostics];
    }

    /** Where a listed path is, or null where that is not inside the project. The project itself is not: all else is in it. */
    public static function root(string $basePath, string $path): ?string
    {
        $root = str_starts_with($path, '/') ? null : ConfinedPath::resolve($basePath, $path);

        return $root === null || realpath($root) === (realpath($basePath) ?: null) ? null : $root;
    }

    /** @return list<string> */
    private static function under(string $folder): array
    {
        $files = [];
        $entries = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
            static fn (SplFileInfo $entry): bool => ! str_starts_with($entry->getBasename(), '.'),
        ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);

        foreach ($entries as $entry) {
            if ($entry instanceof SplFileInfo && ! $entry->isDir() && preg_match('/\.(ya?ml|json)\z/i', $entry->getBasename()) === 1) {
                $files[] = $entry->getPathname();
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    private static function escaped(string $path): Diagnostic
    {
        return new Diagnostic(
            severity: Severity::Error,
            code: 'additions.escapes-base-path',
            message: sprintf('additions: "%s" is not a path to something inside the application, so it was rejected and nothing in it was published.', $path),
            help: ConfinedPath::CONFIG_FILE_ESCAPED_HELP,
        );
    }

    private static function missing(string $path, string $why): Diagnostic
    {
        return new Diagnostic(
            severity: Severity::Warning,
            code: 'additions.missing',
            message: sprintf('additions: "%s" %s, so it added nothing to the document.', $path, $why),
            help: ConfinedPath::CONFIG_FILE_MISSING_HELP,
        );
    }
}
