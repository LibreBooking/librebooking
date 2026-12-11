<?php

class Database
{
    /** @var WeakMap<IDbConnection, true>|null */
    private static ?WeakMap $transactions = null;

    /**
     * @var IDbConnection
     */
    public $Connection = null;

    public function __construct(IDbConnection $dbConnection)
    {
        $this->Connection = $dbConnection;
    }

    public function Transaction(callable $action): void
    {
        $connection = $this->Connection;
        $transactions = self::$transactions ??= new WeakMap();
        if (isset($transactions[$connection])) {
            throw new LogicException('A database transaction is already active.');
        }

        $connection->Connect();
        $transactions[$connection] = true;
        try {
            $connection->Execute(new AdHocCommand('START TRANSACTION'));
            $action();
            $connection->Execute(new AdHocCommand('COMMIT'));
        } finally {
            unset($transactions[$connection]);
            // Disconnecting also rolls back an uncommitted transaction after an error.
            $connection->Disconnect();
        }
    }

    public function IsInTransaction(): bool
    {
        return $this->Connection !== null && isset(self::$transactions[$this->Connection]);
    }

    private function DisconnectAfterCommand(): void
    {
        if (!$this->IsInTransaction()) {
            $this->Connection->Disconnect();
        }
    }

    /**
     * Queries the database and returns an IReader
     *
     * @param ISqlCommand $command
     * @return IReader to iterate over
     */
    public function Query(ISqlCommand $command)
    {
        $this->Connection->Connect();

        //Log::Debug('Database::Query %s', $command->GetQuery());

        $reader = $this->Connection->Query($command);
        $this->DisconnectAfterCommand();

        return $reader;
    }

    /**
     * @param ISqlCommand $command
     * @param int $limit
     * @param int $offset
     * @return IReader to iterate over
     */
    public function LimitQuery(ISqlCommand $command, $limit, $offset = null)
    {
        $this->Connection->Connect();

        //Log::Debug('Database::LimitQuery %s', $command->GetQuery());

        $reader = $this->Connection->LimitQuery($command, $limit, $offset);
        $this->DisconnectAfterCommand();

        return $reader;
    }

    /**
     * Executes an alter query against the database
     *
     * @param ISqlCommand $command
     * @return void
     */
    public function Execute(ISqlCommand $command)
    {
        $this->Connection->Connect();

        //Log::Debug('Database::Execute %s', $command->GetQuery());

        try {
            $this->Connection->Execute($command);
        } finally {
            $this->DisconnectAfterCommand();
        }
    }

    /**
     * Executes a single-statement alter query and returns the number of rows it affected.
     * For UPDATE, MySQL counts only rows whose values actually changed.
     *
     * @param ISqlCommand $command must not be a multi-query command
     * @return int number of rows affected by the statement
     * @throws InvalidArgumentException if the command is a multi-query command
     */
    public function ExecuteAffectedRows(ISqlCommand $command): int
    {
        $this->Connection->Connect();

        try {
            return $this->Connection->ExecuteAffectedRows($command);
        } finally {
            $this->DisconnectAfterCommand();
        }
    }

    /**
     * Executes an insert query against the database and returns the auto-increment id
     *
     * @param ISqlCommand $command
     * @return int last id inserted for this connection
     */
    public function ExecuteInsert(ISqlCommand $command)
    {
        $this->Connection->Connect();

        //Log::Debug('Database::ExecuteInsert %s', $command->GetQuery());

        $this->Connection->Execute($command);
        $insertedId = $this->Connection->GetLastInsertId();
        $this->DisconnectAfterCommand();

        return $insertedId;
    }
}
