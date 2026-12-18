<?php

declare(strict_types=1);

// Tests exercise both the new app/ tree (Composer PSR-4) and the legacy
// src/ tree during the strangler migration.
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/autoload.php';
