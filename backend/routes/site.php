<?php

use App\Modules\Website\Http\Controllers\SeoController;
use App\Modules\Website\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

/*
| Routes at the site root, outside /api (registered in bootstrap/app.php with tenant
| resolution and the API rate limit).
|
| Behind the Docker nginx only robots.txt and sitemap.xml reach Laravel: nginx serves the
| website itself and adds the page tags by SSI. On Apache / shared hosting
| (docs/cpanel-deployment.md) every URL that is not a file comes here, so Laravel serves
| the built index.html (resources/spa/) with the page tags filled in.
*/

Route::get('robots.txt', [SeoController::class, 'robots']);
Route::get('sitemap.xml', [SeoController::class, 'sitemap']);
Route::get('{path?}', SpaController::class)->where('path', '(?!(api|sanctum|up)(/|$)).*');
