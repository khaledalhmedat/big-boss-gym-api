<?php

/*
| API v1 — every route here is served under /api/v1 (see bootstrap/app.php).
| Each module keeps its own route file.
*/

require base_path('app/Modules/Core/Routes/api.php');
require base_path('app/Modules/Gym/Routes/api.php');
require base_path('app/Modules/Shop/Routes/api.php');
