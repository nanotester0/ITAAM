<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__.'/app', __DIR__.'/Modules', __DIR__.'/config', __DIR__.'/tests'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        '@PHP83Migration' => true,

        // Non-negotiable per the coding standard.
        'declare_strict_types' => true,
        'strict_comparison' => true,
        'strict_param' => true,

        // Dead code is removed, not commented out.
        'no_unused_imports' => true,
        'no_useless_else' => true,
        'no_useless_return' => true,
        'no_empty_comment' => true,
        'no_empty_phpdoc' => true,

        // Readability of guard-clause-heavy code.
        'blank_line_before_statement' => ['statements' => ['return', 'throw', 'try', 'if']],
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'ordered_class_elements' => true,
        'single_line_throw' => false,
    ])
    ->setFinder($finder);
