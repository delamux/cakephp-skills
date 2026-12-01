<?php
declare(strict_types=1);

use Cake\Database\Connection;
use Cake\Database\Driver\Sqlite;

/*
 * Local configuration for the eval fixture. Committed on purpose (prepare.sh
 * removes the skeleton's ignore rule). SQLite files live in the app's own tmp/
 * directory, so a git worktree of the app works from any location.
 */
return [
    'debug' => true,

    'Security' => [
        'salt' => 'eval-fixture-salt-0123456789abcdef0123456789abcdef0123456789abcdef',
    ],

    'Datasources' => [
        'default' => [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => TMP . 'app.sqlite',
        ],
        'test' => [
            'className' => Connection::class,
            'driver' => Sqlite::class,
            'database' => TMP . 'test.sqlite',
        ],
    ],
];
