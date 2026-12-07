<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;

class DbCreate extends Command
{
    protected $signature = 'db:create';

    protected $description = 'Create the database set in .env if it does not exist';

    public function handle()
    {
        $config = config('database.connections.' . config('database.default'));
        $name = $config['database'];

        // Connect to the server without selecting a database.
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s', $config['host'], $config['port']),
            $config['username'],
            $config['password']
        );

        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $this->info("Database {$name} is ready.");

        return 0;
    }
}
