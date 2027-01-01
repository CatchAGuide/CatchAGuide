<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Project rules (CLAUDE.md, "Project-specific conventions"): settings are read through config files,
 * never env() in code; classes are imported with `use` (Blade: @use), never written inline as
 * \App\Foo\Bar. Token based, so strings, comments and docblocks don't count.
 */
class CodeConventionsTest extends TestCase
{
    public function test_env_is_only_read_in_config_files(): void
    {
        $offenders = [];
        foreach ($this->phpFiles(['app', 'routes', 'database', 'resources/views']) as $relative => $tokens) {
            foreach ($tokens as $i => $token) {
                if (is_array($token) && $token[0] === T_STRING && strtolower($token[1]) === 'env' && $this->nextIs($tokens, $i, '(') && ! $this->isMemberOrDeclaration($tokens, $i)) {
                    $offenders[] = $relative.':'.$token[2];
                }
            }
        }

        // Blade echoes ({{ env('X') }}) are not PHP tokens in the source view
        foreach ($this->files(['resources/views'], '.blade.php') as $relative => $path) {
            if (preg_match('/(?<![\w>:$\\\\])env\s*\(/', file_get_contents($path))) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, "env() outside config/ — add a config key and read it with config():\n".implode("\n", $offenders));
    }

    public function test_classes_are_imported_not_written_inline(): void
    {
        $offenders = [];
        foreach ($this->phpFiles(['app', 'routes', 'database']) as $relative => $tokens) {
            foreach ($tokens as $i => $token) {
                if (! is_array($token) || $token[0] !== T_NAME_FULLY_QUALIFIED) {
                    continue;
                }
                $previous = $this->previous($tokens, $i);
                if ($previous !== null && is_array($previous) && in_array($previous[0], [T_USE, T_NAMESPACE], true)) {
                    continue;
                }
                // \strlen(...) style function calls are fine; `new \Foo(...)` is not
                if ($this->nextIs($tokens, $i, '(') && ! (is_array($previous) && $previous[0] === T_NEW)) {
                    continue;
                }
                // \PHP_EOL style constants
                if (preg_match('/^\\\\[A-Z0-9_]+$/', $token[1]) && ! $this->nextIs($tokens, $i, T_DOUBLE_COLON)) {
                    continue;
                }
                $offenders[] = $relative.':'.$token[2].' '.$token[1];
            }
        }

        $this->assertSame([], $offenders, "Inline class names — add a `use` import at the top:\n".implode("\n", $offenders));
    }

    public function test_blade_views_import_classes_with_use(): void
    {
        $offenders = [];
        foreach ($this->files(['resources/views'], '.blade.php') as $relative => $path) {
            $code = file_get_contents($path);
            if (preg_match_all('/(?<![\w\\\\\'"])\\\\(?:App|Illuminate|Carbon)\\\\[A-Za-z0-9_\\\\]+/', $code, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$name, $offset]) {
                    $offenders[] = $relative.':'.(substr_count(substr($code, 0, $offset), "\n") + 1).' '.$name;
                }
            }
        }

        $this->assertSame([], $offenders, "Inline class names in Blade — add @use('...') at the top of the view:\n".implode("\n", $offenders));
    }

    /**
     * @return iterable<string, array<int, mixed>>
     */
    private function phpFiles(array $dirs): iterable
    {
        foreach ($this->files($dirs, '.php') as $relative => $path) {
            yield $relative => token_get_all(file_get_contents($path));
        }
    }

    /**
     * @return iterable<string, string>
     */
    private function files(array $dirs, string $suffix): iterable
    {
        $root = dirname(__DIR__, 3);
        foreach ($dirs as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (str_ends_with($file->getFilename(), $suffix)) {
                    yield str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)) => $file->getPathname();
                }
            }
        }
    }

    private function nextIs(array $tokens, int $i, int|string $expected): bool
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_int($expected) ? is_array($t) && $t[0] === $expected : $t === $expected;
        }

        return false;
    }

    private function previous(array $tokens, int $i): mixed
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $t;
        }

        return null;
    }

    /** $obj->env(), Foo::env(), function env() are not the helper. */
    private function isMemberOrDeclaration(array $tokens, int $i): bool
    {
        $previous = $this->previous($tokens, $i);

        return is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
    }
}
