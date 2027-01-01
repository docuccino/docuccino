<?php

declare(strict_types=1);

use Docuccino\Core\Emit\EmitOptions;
use Docuccino\Core\Emit\ProvenanceLevel;
use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Pipeline\Assembler;
use Docuccino\Core\Pipeline\DocumentCompiler;
use Docuccino\Core\SpecValidation\Validator;

/**
 * Every document among the test fixtures: a UIR one, or an OpenAPI one, which reads back as a document too.
 *
 * @return array<string, string>
 */
function fixture_documents(string $root): array
{
    $documents = [];
    foreach (['core', 'laravel', 'inference-phpstan'] as $package) {
        $fixtures = "$root/php/$package/tests/Fixtures";
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtures, FilesystemIterator::SKIP_DOTS)) as $file) {
            $json = $file->getExtension() === 'json' ? (string) file_get_contents($file->getPathname()) : '';
            if (isset(json_decode($json)->openapi)) {
                $documents["$package/".substr($file->getPathname(), strlen($fixtures) + 1)] = $json;
            }
        }
    }
    ksort($documents);

    return $documents;
}

/**
 * The example bundles of facts, compiled.
 *
 * @return array<string, string>
 */
function bundle_documents(string $root): array
{
    $documents = [];
    foreach (glob($root.'/docs/design/multi-language/examples/*.json') ?: [] as $file) {
        $json = (string) file_get_contents($file);
        if (isset(json_decode($json)->operations)) {
            $compiler = new DocumentCompiler(new Assembler('docuccino/comparison'), new Validator, '0.0.0');
            $document = $compiler->compileBundle($json, new DocumentConfig('default', ['title' => 'Helpdesk', 'version' => '1.0.0']))->document;
            $documents['bundle/'.basename($file)] = (new UirEmitter)->emit($document, new EmitOptions(provenance: ProvenanceLevel::Full));
        }
    }

    return $documents;
}

/** @return array<string, string> */
function odd_documents(): array
{
    $documents = [];
    foreach (require __DIR__.'/odd-documents.php' as $name => $json) {
        $documents["odd/$name"] = $json;
    }

    return $documents;
}
