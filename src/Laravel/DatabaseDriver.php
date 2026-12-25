<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The database drivers Laravel connects with, by the name a connection gives its driver in
 * config/database.php. The driver decides which PHP value PDO fetches from a column.
 */
enum DatabaseDriver: string
{
    case MySql = 'mysql';
    case MariaDb = 'mariadb';
    case PgSql = 'pgsql';
    case Sqlite = 'sqlite';
    case SqlServer = 'sqlsrv';
}
