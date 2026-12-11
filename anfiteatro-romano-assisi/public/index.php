<?php
declare(strict_types=1);

// Front controller: every request that is not a real file lands here (.htaccess).
require dirname(__DIR__) . '/src/bootstrap.php';

use App\App;
use App\Http\Kernel;
use App\Http\Request;

$app = new App(dirname(__DIR__));
$app->startSession();
(new Kernel($app))->handle(Request::fromGlobals())->send();
