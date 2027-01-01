<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Support\Facades\DB;
use PDO;

trait UsesBizBotMysqlTestDatabase
{
    protected function setUpBizBotMysqlTestDatabase(): void
    {
        $this->ensureBizBotIsolatedDatabaseExists();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'dropshipping_bizbot_integration_test',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => 'admin',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    protected function beginBizBotMysqlTestTransaction(): void
    {
        $connection = DB::connection('mysql');
        $connection->setTransactionManager(new DatabaseTransactionsManager(['mysql']));
        $connection->beginTransaction();
    }

    protected function tearDownBizBotMysqlTestDatabase(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }

    private function ensureBizBotIsolatedDatabaseExists(): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }

        $admin = new PDO('mysql:host=127.0.0.1;port=3306', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $admin->exec('CREATE DATABASE IF NOT EXISTS dropshipping_bizbot_integration_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $source = new PDO('mysql:host=127.0.0.1;port=3306;dbname=dropshipping', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $target = new PDO('mysql:host=127.0.0.1;port=3306;dbname=dropshipping_bizbot_integration_test', 'root', 'admin', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $targetTables = $target->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if ($targetTables === []) {
            $target->exec('SET FOREIGN_KEY_CHECKS=0');
            $tables = $source->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $create = $source->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_ASSOC);
                $sql = $create['Create Table'] ?? null;
                if (! is_string($sql) || $sql === '') {
                    continue;
                }
                $target->exec($sql);
            }
            $target->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $lookupTables = [
            'portals',
            'permissions',
            'roles',
            'role_permissions',
            'countries',
            'currencies',
            'markets',
            'settings',
        ];
        $target->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($lookupTables as $table) {
            $exists = $source->query("SHOW TABLES LIKE '".$table."'")->fetchColumn();
            if ($exists === false) {
                continue;
            }
            $count = (int) $target->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
            if ($count > 0) {
                continue;
            }
            $target->exec('INSERT INTO `dropshipping_bizbot_integration_test`.`'.$table.'` SELECT * FROM `dropshipping`.`'.$table.'`');
        }
        $target->exec('SET FOREIGN_KEY_CHECKS=1');

        $ready = true;
    }
}
