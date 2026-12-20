<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/bin',
        __DIR__ . '/public',
        __DIR__ . '/config',
    ])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setUnsupportedPhpVersionAllowed(true)
    ->setCacheFile(__DIR__ . '/var/.php-cs-fixer.cache')
    ->setFinder($finder)
    ->setRules([
        '@PSR12' => true,
        'function_declaration' => ['closure_fn_spacing' => 'none'],
        'no_unused_imports' => true,
        'cast_spaces' => ['space' => 'none'],
        'no_useless_else' => true,
        'no_extra_blank_lines' => true,
        'blank_line_before_statement' => ['statements' => ['return']],
        'method_chaining_indentation' => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
        'phpdoc_trim' => true,
        'ordered_imports' => true,
        'single_quote' => true,
    ]);
