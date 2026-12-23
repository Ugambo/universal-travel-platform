<?php

/*
 * Scramble (a development dependency) reads the code for `php artisan api:docs`, which rebuilds
 * docs/openapi.json. Only plain values here: servers are installed without Scramble, and this
 * file is still loaded there. Settings not listed keep Scramble's defaults.
 */
return [
    // Routes documented: everything under /api/v1.
    'api_path' => 'api/v1',

    // No browser tooling route (`/_scramble/dev-tools/devtools.js`); see also AppServiceProvider.
    'dev_tools' => ['enabled' => false],
];
