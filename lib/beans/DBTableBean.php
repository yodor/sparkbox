<?php
include_once("dbdriver/DBDriver.php");
include_once("dbdriver/IDBDriverAccess.php");
include_once("iterators/SelectQuery.php");
include_once("sql/SQLSelect.php");
include_once("sql/SQLInsert.php");
include_once("sql/SQLUpdate.php");
include_once("sql/SQLDelete.php");
include_once("sql/RawSQLSelect.php");
include_once("objects/ISerializable.php");
include_once("objects/IUnserializable.php");
include_once("db/DBExpression.php");
include_once("storage/StorageVersion.php");
include_once("storage/CacheFactory.php");

abstract class DBTableBean implements IDBDriverAccess, ISerializable, IUnserializable
{

    /**
     * Table primary key column name
     * @var string
     */
    protected string $prkey = "";

    /**
     * Table name
     * @var string
     */
    protected string $table = "";

    /**
     * SQL to create this bean table into the DB
     * @var string
     */
    protected string $createString = "";

    /**
     * @var DBDriver|null
     */
    protected ?DBDriver $db = null;

    /**
     * Column names of this table as keys and the column storage type as value
     * @var array
     */
    protected array $columns = array();


    /**
     * @var SQLSelect|null
     */
    protected ?SQLSelect $select = null;


    /**
     * DB table access wrapper.
     * The default connection DBDriver will be used if '$driver' parameter is null
     * @param string $tableName
     * @param DBDriver|null $driver
     * @throws Exception
     */
    public function __construct(string $tableName, ?DBDriver $driver = NULL)
    {
        $this->table = $tableName;

        if (!is_null($driver)) {
            $this->db = $driver;
        }
        else {
            $this->db = DBManager::Driver();
        }

        $this->initialize();
    }


    /**
     * @return void
     * @throws Exception
     */
    protected function initialize() : void
    {

        //the column types tell if the table exists - one DESCRIBE per table and request (see ColumnTypes)
        if (count(DBTableBean::ColumnTypes($this->table)) < 1) {
            if (strlen($this->createString) < 1) {
                throw new Exception("Table '$this->table' was not found in the active connection and no create string is set to recreate the table");
            }
            //static: a bean that fills its new table runs its own (LanguagesBean - the languages)
            static::CreateTable($this->createString);
            DBTableBean::ForgetColumnTypes($this->table);
        }
        else if ($this->addMissingColumns()) {
            DBTableBean::ForgetColumnTypes($this->table);
        }

        $this->initColumnTypes();

        //no columns are set in the default select
        $this->select = SQLSelect::Table($this->table);
        //Debug::ErrorLog("DBTableBean[$this->table]");
    }

    /**
     * Clear elements that reference column names not existing in this bean columns
     * @param array $columns the column names
     * @return array<string> filter result containing only column names that are referenced from this bean
     */
    public function existingColumns(array $columns) : array
    {
        foreach ($columns as $idx=>$column) {
            if (!$this->haveColumn($column)) {
                unset($columns[$idx]);
            }
        }
        return $columns;
    }

    /**
     * Clear elements that reference column names not existing in this bean columns
     * @param array $columns the column names
     * @return array<string> filter result containing only column names that are referenced from this bean
     */
    public function ensureColumns(array $columns) : array
    {
        foreach ($columns as $idx=>$column) {
            if (!$this->haveColumn($column)) throw new Exception("Required column missing");
        }
        return $columns;
    }

    protected function initColumnTypes() : void
    {
        $this->columns = array();

        $columnTypes = DBTableBean::ColumnTypes($this->table);

        foreach ($columnTypes as $columnName => $details) {
            if (strcmp($details["Key"], "PRI") === 0) {
                $this->prkey = $columnName;
            }
            $this->columns[$columnName] = $details["Type"];
        }

        //Debug::ErrorLog("Columns: ", $this->columns);
    }

    /**
     * Describe table columns using format
     * * Field,Type,Null,Key,Default,Extra
     * * ex Field=>userID , Type=>int(11) unsigned, Null=>NO, Key=>PRI, Default=>NULL, Extra=>auto_increment
     * @param string $tableName
     * @return array<string, array{Field: string, Type:string, Null:string, Key:string, Default:string, Extra:string}>
     * @throws Exception
     */
    protected static function ColumnTypes(string $tableName): array
    {
        //table definitions do not change during a request - beans of the same table share one DESCRIBE
        $cacheKey = DBTableBean::ColumnTypesKey($tableName);
        if (isset(DBTableBean::$columnTypesCache[$cacheKey])) return DBTableBean::$columnTypesCache[$cacheKey];

        $types = array();

        $query = new SelectQuery(new RawSQLSelect("DESCRIBE `$tableName`"));
        try {
            $query->exec();
            while ($data = $query->next()) {
                $columnName = $data["Field"];
                $types[$columnName] = $data;
            }
        }
        catch (Exception $ex) {
            Debug::ErrorLog("DESCRIBE failed: ".$ex->getMessage());
        }
        finally {
            $query->free();
        }

        //only existing tables are kept - a missing table is checked again (it may be created)
        if (count($types) > 0) DBTableBean::$columnTypesCache[$cacheKey] = $types;

        return $types;
    }

    /**
     * DESCRIBE results per database and table for the current request
     * @var array<string, array>
     */
    protected static array $columnTypesCache = array();

    protected static function ColumnTypesKey(string $tableName) : string
    {
        return DBManager::Driver()->getConfig()->database . "." . $tableName;
    }

    /**
     * Drop the remembered column types of '$tableName' - after the table was created or altered
     * @param string $tableName
     * @return void
     */
    public static function ForgetColumnTypes(string $tableName) : void
    {
        unset(DBTableBean::$columnTypesCache[DBTableBean::ColumnTypesKey($tableName)]);
    }

    /**
     * The columns of the create string: name => its definition ("`working_hours` text DEFAULT NULL") - the lines of
     * a CREATE TABLE that start with a quoted name (not the keys and constraints)
     * @return array<string, string>
     */
    public static function CreateColumns(string $createText) : array
    {
        if (!preg_match('/^\s*CREATE\s+TABLE\b[^(]*\((.*)\)[^)]*$/is', trim($createText), $m)) return array();
        $result = array();
        foreach (preg_split('/\R/', $m[1]) as $line) {
            if (!preg_match('/^\s*`([A-Za-z0-9_]+)`\s+(.+?)\s*,?\s*$/', $line, $c)) continue;
            $result[$c[1]] = "`" . $c[1] . "` " . $c[2];
        }
        return $result;
    }

    /**
     * The columns of the create string the table does not have are added (ALTER TABLE ... ADD COLUMN) - a column a
     * later version of the bean brings reaches an existing database by itself, as a missing table does. Only adds:
     * a column the table has and the create string not is left alone. Checked once per table and request.
     * @return bool a column was added
     * @throws Exception
     */
    protected function addMissingColumns() : bool
    {
        if (strlen($this->createString) < 1) return false;
        //a create string of this very table (not a template of another name)
        if (!preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $this->createString, $m) || $m[1] !== $this->table) return false;
        $key = DBTableBean::ColumnTypesKey($this->table);
        if (isset(DBTableBean::$columnsChecked[$key])) return false;
        DBTableBean::$columnsChecked[$key] = true;

        $existing = DBTableBean::ColumnTypes($this->table);
        $added = false;
        foreach (DBTableBean::CreateColumns($this->createString) as $name => $definition) {
            if (isset($existing[$name])) continue;
            $this->db->query(new RawSQLSelect("ALTER TABLE `$this->table` ADD COLUMN $definition"))->free();
            Debug::ErrorLog("DBTableBean: added the column '$name' to '$this->table'");
            $added = true;
        }
        return $added;
    }

    /**
     * The tables whose columns were checked in this request (addMissingColumns)
     * @var array<string, bool>
     */
    protected static array $columnsChecked = array();

    /**
     * @param string $createText
     * @return void
     * @throws Exception
     */
    protected static function CreateTable(string $createText) : void
    {
        //a table may reference a table that is not created yet (fresh install, beans created in any order):
        //foreign key checks are off for the CREATE only, on the same connection - the constraint is kept and
        //works once the referenced table exists
        $db = DBManager::Driver();
        $db->query(new RawSQLSelect("SET @spark_fk_checks = @@foreign_key_checks, foreign_key_checks = 0"))->free();
        try {
            $db->query(new RawSQLSelect($createText))->free();
        }
        finally {
            $db->query(new RawSQLSelect("SET foreign_key_checks = IFNULL(@spark_fk_checks, 1)"))->free();
        }
    }

    public function table() : string
    {
        return $this->table;
    }

    public function setDB(DBDriver $driver) : void
    {
        $this->db = $driver;
    }

    public function getDB() : ?DBDriver
    {
        return $this->db;
    }

    /**
     * Return the table primary key
     * @return string
     */
    public function key(): string
    {
        return $this->prkey;
    }

    /**
     * Return column names of this table
     * @return array<string> column names
     */
    public function columnNames(): array
    {
        return array_keys($this->columns);
    }

    /**
     * Return all the column names of this table as keys and the column storage type as value
     * @return array
     */
    public function columns(): array
    {
        return $this->columns;
    }

    public function columnType(string $columnName): string
    {
        if (!$this->haveColumn($columnName)) throw new RuntimeException("Column does not exist in this bean");
        return $this->columns[$columnName];
    }
    /**
     * SQLSelect that is used from the query functions.
     * Default fieldset list is empty
     * @return SQLSelect
     */
    public function select(): SQLSelect
    {
        return $this->select;
    }

    /**
     * Return true if '$column' exist in this table
     * @param string $column
     * @return bool
     */
    public function haveColumn(string $column): bool
    {
        return array_key_exists($column, $this->columns);
    }

    /**
     * Return the count of rows of this table
     * @return int
     * @throws Exception
     */
    public function count(): int
    {
        //no limit - a LIMIT 0 stayed in the inner query of the count and counted nothing
        $qry = $this->query($this->prkey);
        $qry->stmt->limitClear();
        return $qry->count();
    }

    /**
     * Create default query cloning $this->select().
     *
     * If columns are specified, the select columns are reset and only specified columns are assigned
     *
     *
     * @param string ...$columns
     * @return SelectQuery
     * @throws Exception
     */
    public function query(string ...$columns): SelectQuery
    {
        $select = clone $this->select;
        if (count($columns)>0) {
            $select->columns()->reset();
            $select->columns(...$columns);
        }

        return $this->beanQuery($select);
    }

    /**
     * Create query that select all columns of this table
     * @return SelectQuery
     * @throws Exception
     */
    public function queryFull(): SelectQuery
    {
        return $this->query(...$this->columnNames());
    }

    /**
     * Create new SelectQuery selecting all rows matching column '$field' = '$value'
     * Result columns names are the primary key, '$field' and all column names passed in $columns list
     * SelectQuery is initialized using the resulting SQLSelect, '$this' bean and '$this->db' and returned from this method call
     *
     * @param string $field Column being matched
     * @param string $value Value to match the column value with
     * @param int $limit Limit results count in the limit clause
     * @param string ...$columns Additional result columns for the query
     * @return SelectQuery Initialized with resulting select and using beanQuery method
     * @throws Exception
     */
    public function queryField(string $field, string $value, int $limit = 0, string ...$columns): SelectQuery
    {
        $select = clone $this->select;
        $select->column($this->prkey);
        $select->column($field);
        $select->columns(...$columns);

        $select->where()->match($field, $value);
        if ($limit > 0) {
            $select->limit($limit);
        }

        return $this->beanQuery($select);
    }

    /**
     * Return new SelectQuery using the select passed
     *
     * @param SQLSelect $select
     * @return SelectQuery
     */
    protected function beanQuery(SQLSelect $select) : SelectQuery
    {
        $qry = new SelectQuery($select, $this->prkey, $this->table());
        $qry->setBean($this);
        return $qry;
    }

    /**
     * Retrieve single result (limit = 1) where column '$column' has value '$value' - null when there is none
     * primary key and $column columns are selected, select additional columns using $columns variadic array
     * @param string $column
     * @param string $value
     * @param string ...$columns
     * @return array|null
     * @throws Exception
     */
    public function getResult(string $column, string $value, string ...$columns) : ?array
    {
        $qry = $this->queryField($column, $value, 1, ...$columns);
        $qry->exec();
        $result = $qry->next();
        $qry->free();
        return $result;
    }

    /**
     * Retrieve the value of column '$column' where primary key value = '$id'
     * Return NULL if no matching result is found (one query)
     * @param int $id
     * @param string $column
     * @return string|null
     * @throws Exception
     */
    public function getValue(int $id, string $column): ?string
    {
        $row = $this->getResult($this->prkey, (string)$id, $column);
        if (!is_array($row) || !isset($row[$column])) return null;
        return (string)$row[$column];
    }

    /**
     * Retrieve single result row where primary key value = '$id' - Uses the current bean select
     * All columns are selected unless $columns is not empty then only primary key + $columns are selected
     * Use getResult() when a missing row is not an error (it returns null)
     * @param int $id
     * @param string ...$columns
     * @return array
     * @throws Exception "No such ID" when there is no row with this ID
     */
    public function getByID(int $id, string ...$columns) : array
    {
        //use only columns passed in columns + the primary key
        if (count($columns)<1) {
            $columns = $this->columnNames();
        }

        $result = $this->getResult($this->prkey, (string)$id, ...$columns);
        if (!is_array($result)) throw new Exception("No such ID");
        return $result;
    }

    /**
     * Handle code specified in Closure $code wrapped inside transaction/commit
     * Start new transaction only if $db parameter is NULL
     * @param Closure $code Code to execute in transaction
     * @param DBDriver|null $db parent DBDriver
     * @return int The number of affected rows after closure execution
     * @throws Exception
     */
    protected function handleTransaction(Closure $code, ?DBDriver $db = NULL) : int
    {
        $use_transaction = FALSE;

        if (!$db) {
            $use_transaction = TRUE;

            //join the running transaction of this connection (as a savepoint) instead of
            //the bean's own driver which may be a different pooled connection
            $connName = $this->db->getConfig()->getName();
            $db = DBManager::TransactionDriver($connName);
            if ($db && $db->hasActiveResult()) {
                throw new Exception("Transaction connection is busy with an active result - fetch it first or pass the transaction driver explicitly");
            }
            if (!$db) {
                $db = DBManager::Driver($connName);
            }

            $db->transaction();
        }

        try {

            //Debug::ErrorLog("Executing closure function");
            //either throw or succeed
            $code($db);
            $affectedRows = $db->affectedRows();
            Debug::ErrorLog("Closure function executed - affected rows: " . $affectedRows);
            
            if ($use_transaction) {
                $db->commit();
            }

            return $affectedRows;

        }
        catch (Exception $ex) {

            if ($use_transaction) {
                Debug::ErrorLog("Rolling back DB transaction - Exception: " . $ex->getMessage() . " - DBError: " . $db->getError());
                $db->rollback();
            }

            throw $ex;
        }

    }

    /**
     * Delete where primary key = '$id'
     * Returns the number of affected rows
     * @param int $id
     * @param DBDriver|null $db
     * @return int
     * @throws Exception
     */
    public function delete(int $id, ?DBDriver $db = NULL) : int
    {

        $code = function (DBDriver $db) use ($id) {

            Debug::ErrorLog("Going to delete ID: $id");
            //TODO: select with joins clause needs table specification before the FROM statement in the DELETE statement
            $delete = SQLDelete::Table($this->table);
            $delete->where()->match($this->prkey, $id);

            $db->query($delete)->free();

            $this->manageCache($id, $db);
        };

        return $this->handleTransaction($code, $db);

    }

    /**
     * Delete where column '$column' have value '$value'
     * Specify all primary keys to skip from the delete operation in the $keep_ids array
     * @param string $column
     * @param string $value
     * @param DBDriver|null $db
     * @param array $keep_ids
     * @return int
     * @throws Exception
     */
    public function deleteRef(string $column, string $value, ?DBDriver $db = NULL, array $keep_ids = array()) : int
    {
        if (!in_array($column, $this->columnNames())) throw new Exception("Column '$column' not found in this bean table");


        $code = function (DBDriver $db) use ($column, $value, $keep_ids) {

            Debug::ErrorLog("Keeping ID list: ", $keep_ids);

            $delete = new SQLDelete($this->select);
            $delete->where()->match($column, $value);

            //delete all referenced but keep the ids passed inside $keep_ids
            if (count($keep_ids) > 0) {
                $keep_list = $delete->where()->bindList($keep_ids);
                $delete->where()->expression("$this->prkey NOT IN ($keep_list)");
            }

            //fetch id of resulting rows first to properly manage the cache
            //copy $delete whereset and bindings
            $select = new SQLSelect($delete);
            $select->columns()->reset();
            $select->column($this->prkey);

            $result = $db->query($select);
            $idlist = array();
            while ($data = $result->fetch()) {
                $idlist[] = (int)$data[$this->prkey];
            }
            $result->free();

            Debug::ErrorLog("Manage cache using ID list: ", $idlist);

            $db->query($delete)->free();

            $affectedRows = $db->affectedRows();
            Debug::ErrorLog("Affected rows from DeleteRef: ". $affectedRows);

            foreach ($idlist as $id) {
                $this->manageCache((int)$id, $db);
            }

        };
        return $this->handleTransaction($code, $db);

    }

    public function isNumeric(string $key): bool
    {
        $storage_type = $this->columns[$key];
        if ((str_contains($storage_type, "decimal")) ||
            (str_contains($storage_type, "numeric")) ||
            (str_contains($storage_type, "integer")) ||
            (str_contains($storage_type, "float")) ||
            (str_contains($storage_type, "double")) ||

            (str_contains($storage_type, "tinyint")) ||
            (str_contains($storage_type, "small")) ||
            (str_contains($storage_type, "mediumint")) ||
            (str_contains($storage_type, "int")) ||
            (str_contains($storage_type, "bigint"))) {

            return TRUE;
        }
        return FALSE;

    }

    /**
     * Create SQLInsert construct binding values with the bean columns.
     * Values with keys that do not correspond to columns of this bean are dropped.
     * Try to insert $id of this table with row data and return the last insert ID
     * Executed in transaction.
     *
     * @param array $row
     * @param DBDriver|null $db
     * @return int last insert ID
     * @throws Exception
     */
    public function insert(array $row, ?DBDriver $db = NULL): int
    {

        $insertID = -1;

        $insert = SQLInsert::Table($this->table);
        $this->bindValues($row, $insert);

        $code = function (DBDriver $db) use (&$insertID , $insert) {

            $db->query($insert)->free();
            $insertID = $db->lastID();

            $this->manageCache($insertID, $db);

        };

        $affectedRows = $this->handleTransaction($code, $db);

        return $insertID;
    }

    /**
     * Create SQLUpdate construct binding values with the bean columns.
     * Values with keys that do not correspond to columns of this bean are dropped.
     * Try to update $id of this table with row data.
     * Executed in transaction if $db passed is NULL
     *
     * @param int $id
     * @param array $row
     * @param DBDriver|null $db
     * @return int the number of affected rows from this update
     * @throws Exception
     */
    public function update(int $id, array $row, ?DBDriver $db = NULL) : int
    {
        $update = new SQLUpdate($this->select);
        $update->where()->match($this->prkey, $id);
        $this->bindValues($row, $update);

        $code = function (DBDriver $db) use ($id, $update) {
            $db->query($update)->free();
            $this->manageCache($id, $db);
        };

        //handle transaction returns the number of affected rows
        return $this->handleTransaction($code, $db);

    }

    /**
     * Called for every row written through this bean (insert/update/delete).
     * Deferred until the transaction commits - nothing happens for rolled back writes and no
     * storage request can cache data that is not committed yet:
     *  - moves the StorageVersion marker of the row (beans with blob columns only)
     *  - deletes the bean cache folder CACHE_PATH/<BeanClass>/<id>
     * @param int $id
     * @param DBDriver $db
     * @return void
     */
    protected function manageCache(int $id, DBDriver $db) : void
    {
        $className = get_class($this);
        $hasStorage = $this->haveStorageColumns();

        $db->onCommit(function () use ($className, $id, $hasStorage) {
            if ($hasStorage) {
                (new StorageVersion($className, $id))->touch();
            }
            CacheFactory::DeleteBeanCache($className, $id);
        });
    }

    /**
     * True if column '$columnName' is a blob type column (data served through storage.php)
     * @param string $columnName
     * @return bool
     */
    public function isBlobColumn(string $columnName) : bool
    {
        return str_contains(strtolower($this->columnType($columnName)), "blob");
    }

    /**
     * Column names of this table excluding the blob type columns
     * @return array<string>
     */
    public function dataColumnNames() : array
    {
        return array_values(array_filter($this->columnNames(), fn(string $name) => !$this->isBlobColumn($name)));
    }

    /**
     * True if this table has a blob column (data served through storage.php)
     * @return bool
     */
    protected function haveStorageColumns() : bool
    {
        foreach ($this->columnNames() as $name) {
            if ($this->isBlobColumn($name)) return true;
        }
        return false;
    }

    protected function bindValues(array $row, SQLInsert|SQLUpdate $statement) : void
    {
        $columnNames = $this->columnNames();

        foreach ($row as $key => $value) {
            //skip keys that do not reference column names in this bean
            if (!in_array($key, $columnNames)) continue;

            //handle empty single checkboxes
            if ($this->isNumeric($key) && is_string($value)) {
                if (strlen(trim($value))==0 || strcmp(strtolower($value), "null") === 0) {
                    $value = null;
                }
            }
            //can configure expression/binding if value is IDBValue with bindingKey
            $statement->set($key, $value);
        }
    }

    public function __serialize() : array
    {
        return array("table" => $this->table, "connection_name"=>$this->db->getConfig()->getName());
    }

    public function __unserialize(array $data) : void
    {
        $this->table = $data["table"];
        //should already be present inside DBManager
        $this->db = DBManager::Driver($data["connection_name"]);
        $this->initialize();
    }

}