<?php

declare(strict_types=1);

// Standalone checkout uses its own vendor; inside a Catlyn project point CATLYN_TEST_AUTOLOAD at the project's autoloader.
$autoload = getenv('CATLYN_TEST_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
$loader = require $autoload;
$loader->addPsr4('Catlyn\\CloudStorageBundle\\', __DIR__ . '/../src/');
$loader->addPsr4('Catlyn\\CloudStorageBundle\\Tests\\', __DIR__ . '/');
