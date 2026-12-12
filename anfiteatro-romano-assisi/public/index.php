<?php
declare(strict_types=1);

// Front controller: every request that is not a real file lands here (.htaccess).
// The project folder. If the host forces the web root to be another folder (public_html), the contents of
// public/ are moved there and only this line changes: see docs/DEPLOY.md.
$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';

use App\App;
use App\Http\Kernel;
use App\Http\Request;

$app = new App($root, __DIR__);
$app->startSession();
(new Kernel($app))->handle(Request::fromGlobals())->send();
$app->runDeferred(); // push notifications to the owner, after the page has gone out
