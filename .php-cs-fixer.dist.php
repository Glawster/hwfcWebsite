<?php

// PHP CS Fixer configuration: PSR-12 layout plus PHP 8.1 migration rules.
// Check:  php-cs-fixer check --diff
// Fix:    php-cs-fixer fix

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['vendor', 'node_modules', 'test-results', '.phpunit.cache'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
        '@PHP81Migration' => true,
        'array_syntax' => ['syntax' => 'short'],
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'single_quote' => true,
        'trailing_comma_in_multiline' => true,
        'no_whitespace_in_blank_line' => true,
        'no_extra_blank_lines' => true,
    ])
    ->setFinder($finder);
