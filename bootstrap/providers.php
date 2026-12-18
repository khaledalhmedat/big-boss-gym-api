<?php

use App\Modules\Core\Providers\CoreServiceProvider;
use App\Modules\Gym\Providers\GymServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    GymServiceProvider::class,
];
