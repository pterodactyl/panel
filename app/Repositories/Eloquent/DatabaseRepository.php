<?php

namespace Pterodactyl\Repositories\Eloquent;

use Pterodactyl\Models\Database;
use Illuminate\Support\Collection;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Pterodactyl\Contracts\Repository\DatabaseRepositoryInterface;

class DatabaseRepository extends EloquentRepository implements DatabaseRepositoryInterface
{
    protected string $connection = self::DEFAULT_CONNECTION_NAME;

    /**
     * DatabaseRepository constructor.
     */
    public function __construct(Application $application, private DatabaseManager $database)
    {
        parent::__construct($application);
    }

    /**
     * Return the model backing this repository.
     */
    public function model(): string
    {
        return Database::class;
    }

    /**
     * Return the connection to execute statements against.
     */
    public function getConnection(): string
    {
        return $this->connection;
    }

    /**
     * Set the connection name to execute statements against.
     */
    public function setConnection(string $connection): self
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * Return all the databases belonging to a server.
     */
    public function getDatabasesForServer(int $server): Collection
    {
        return $this->getBuilder()->with('host')->where('server_id', $server)->get($this->getColumns());
    }

    /**
     * Return all the databases for a given host with the server relationship loaded.
     */
    public function getDatabasesForHost(int $host, int $count = 25): LengthAwarePaginator
    {
        return $this->getBuilder()->with('server')
            ->where('database_host_id', $host)
            ->paginate($count, $this->getColumns());
    }

    /**
     * Create a new database on a given connection.
     */
    public function createDatabase(string $database): bool
    {
        return $this->run(sprintf('CREATE DATABASE IF NOT EXISTS %s', $this->identifier($database)));
    }

    /**
     * Create a new database user on a given connection.
     */
    public function createUser(string $username, string $remote, string $password, ?int $max_connections): bool
    {
        $statement = sprintf(
            'CREATE USER %s IDENTIFIED BY %s',
            $this->account($username, $remote),
            $this->connection()->escape($password)
        );

        if (!empty($max_connections)) {
            $statement .= sprintf(' WITH MAX_USER_CONNECTIONS %d', $max_connections);
        }

        return $this->run($statement);
    }

    /**
     * Give a specific user access to a given database.
     */
    public function assignUserToDatabase(string $database, string $username, string $remote): bool
    {
        return $this->run(sprintf(
            'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, REFERENCES, INDEX, LOCK TABLES, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, CREATE TEMPORARY TABLES, CREATE VIEW, SHOW VIEW, EVENT, TRIGGER ON %s.* TO %s',
            $this->identifier($this->grantableDatabaseName($database)),
            $this->account($username, $remote)
        ));
    }

    /**
     * Flush the privileges for a given connection.
     */
    public function flush(): bool
    {
        return $this->run('FLUSH PRIVILEGES');
    }

    /**
     * Drop a given database on a specific connection.
     */
    public function dropDatabase(string $database): bool
    {
        return $this->connection()->getSchemaBuilder()->dropDatabaseIfExists($database);
    }

    /**
     * Drop a given user on a specific connection.
     */
    public function dropUser(string $username, string $remote): bool
    {
        return $this->run(sprintf('DROP USER IF EXISTS %s', $this->account($username, $remote)));
    }

    /**
     * Return the database name to use in a GRANT statement. "_" and "%" are pattern
     * characters in a database-level grant unless MySQL has partial_revokes enabled.
     */
    private function grantableDatabaseName(string $database): string
    {
        return $this->grantsUseWildcards() ? addcslashes($database, '\\_%') : $database;
    }

    /**
     * Determine if the database server reads wildcards in database-level grants. MariaDB, and MySQL
     * before 8.0.16, have no partial_revokes and always do.
     */
    private function grantsUseWildcards(): bool
    {
        $variables = $this->connection()->select("SHOW GLOBAL VARIABLES LIKE 'partial\\_revokes'");

        return data_get($variables, '0.Value') !== 'ON';
    }

    /**
     * Quote an account name, such as `user`@`host`.
     */
    private function account(string $username, string $remote): string
    {
        return $this->identifier($username) . '@' . $this->identifier($remote);
    }

    /**
     * Quote a MySQL identifier. The query grammar's wrap() can't be used here because it
     * splits on dots, and remotes such as 10.0.0.% contain them.
     */
    private function identifier(string $value): string
    {
        return '`' . str_replace('`', '``', $value) . '`';
    }

    /**
     * Return the connection to run statements against.
     */
    private function connection(): Connection
    {
        return $this->database->connection($this->getConnection());
    }

    /**
     * Run the provided statement against the database on a given connection.
     */
    private function run(string $statement): bool
    {
        return $this->connection()->statement($statement);
    }
}
