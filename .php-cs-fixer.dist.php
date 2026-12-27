<?php

// Style du code PHP : PSR-12, contrôlé par la CI.

return (new PhpCsFixer\Config())
    ->setRules(['@PSR12' => true])
    ->setFinder((new PhpCsFixer\Finder())->in([__DIR__ . '/backend', __DIR__ . '/tests']))
;
