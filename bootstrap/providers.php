<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\UserAccountServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    UserAccountServiceProvider::class,
];
