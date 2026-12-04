<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Http\AppFactory;

$app = AppFactory::create(dirname(__DIR__));
$app->start();
