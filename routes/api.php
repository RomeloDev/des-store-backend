<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    require base_path('routes/v1/storefront_api.php');
    require base_path('routes/v1/panel_api.php');
});
