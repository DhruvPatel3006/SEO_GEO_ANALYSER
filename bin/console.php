#!/usr/bin/env php
<?php

declare(strict_types=1);

use OptimAI\Domain\Auth\PasswordHasher;
use OptimAI\Infrastructure\Database\MigrationRunner;
use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Persistence\UserRepository;

$config = require __DIR__ . '/../bootstrap.php';
$command = $argv[1] ?? 'help';

switch ($command) {
    case 'migrate':
        $to = null;
        foreach (array_slice($argv, 2) as $arg) {
            if (str_starts_with($arg, '--to=')) {
                $to = substr($arg, 5);
            }
        }
        $runner = new MigrationRunner(
            Connection::fromConfig($config),
            dirname(__DIR__) . '/database/migrations',
        );
        $applied = $runner->migrate($to);
        echo $applied === []
            ? "Nothing to migrate.\n"
            : "Applied migrations:\n - " . implode("\n - ", $applied) . "\n";
        break;

    case 'migrate:status':
        $runner = new MigrationRunner(
            Connection::fromConfig($config),
            dirname(__DIR__) . '/database/migrations',
        );
        $status = $runner->status();
        if ($status === []) {
            echo "No migrations applied.\n";
            break;
        }
        foreach ($status as $version => $appliedAt) {
            printf("%-40s %s\n", $version, $appliedAt);
        }
        break;

    case 'user:create':
        $email = $argv[2] ?? '';
        $name = $argv[3] ?? '';
        $password = getenv('USER_PASSWORD') ?: '';
        if ($email === '' || $name === '' || $password === '') {
            fwrite(STDERR, "Usage: USER_PASSWORD=... php bin/console.php user:create <email> <name> [--admin]\n");
            exit(1);
        }
        $email = strtolower(trim($email));
        $repo = new UserRepository(Connection::fromConfig($config));
        if ($repo->findByEmail($email) !== null) {
            fwrite(STDERR, "A user with that email already exists.\n");
            exit(1);
        }
        $id = $repo->create(
            $email,
            (new PasswordHasher())->hash($password),
            $name,
            in_array('--admin', $argv, true) ? 'admin' : 'user',
        );
        echo "Created user #{$id} ({$email})\n";
        break;

    case 'prune':
        fwrite(STDERR, "prune is delivered with the queue/retention increment.\n");
        exit(1);

    case 'help':
    default:
        echo "OptimAI console\n\nUsage: php bin/console.php <command>\n\nCommands:\n  migrate [--to=0001]  Apply pending migrations (optionally up to a version)\n  migrate:status       Show applied migrations\n  user:create <email> <name> [--admin]  Create a user (password via USER_PASSWORD)\n  prune                Delete expired data (not yet implemented)\n";
        break;
}
