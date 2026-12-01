<?php
declare(strict_types=1);
/**
 * Pop PHP Framework (https://www.popphp.org/)
 *
 * @link       https://github.com/popphp/popphp-framework
 * @author     Nick Sagona, III <nick@popphp.org>
 * @copyright  Copyright (c) 2009-2026 Nick Sagona, III
 * @license    https://www.popphp.org/license     New BSD License
 */

/**
 * @namespace
 */
namespace Pop\Db\Sql;

use Pop\Db\Adapter\AbstractAdapter;

/**
 * Data class to output data to a valid SQL file
 *
 * @category   Pop
 * @package    Pop\Db
 * @author     Nick Sagona, III <nick@popphp.org>
 * @copyright  Copyright (c) 2009-2026 Nick Sagona, III
 * @license    https://www.popphp.org/license     New BSD License
 * @version    7.0.0
 */
class Data extends AbstractSql
{

    /**
     * Database table
     * @var string
     */
    protected string $table = 'pop_db_data';

    /**
     * Divide INSERT groups by # (0 creates one big INSERT statement, 1 creates an INSERT statement per row)
     * @var int
     */
    protected int $divide = 1;

    /**
     * Conflict key for UPSERT
     * @var ?string
     */
    protected ?string $conflictKey = null;

    /**
     * Conflict columns for UPSERT
     * @var array
     */
    protected array $conflictColumns = [];

    /**
     * Force UPDATE instead of UPSERT if conflict keys/columns are provided
     * @var bool
     */
    protected bool $forceUpdate = false;

    /**
     * SQL string
     * @var ?string
     */
    protected ?string $sql = null;

    /**
     * Constructor
     *
     * Instantiate the SQL object
     *
     * @param  AbstractAdapter $db
     * @param  string          $table
     * @param  int             $divide
     */
    public function __construct(AbstractAdapter $db, string $table = 'pop_db_data', int $divide = 1)
    {
        parent::__construct($db);
        $this->setDivide($divide);
        $this->setTable($table);
    }

    /**
     * Set the INSERT divide
     *
     * @param  int $divide
     * @return Data
     */
    public function setDivide(int $divide): Data
    {
        $this->divide = $divide;
        return $this;
    }

    /**
     * Get the INSERT divide
     *
     * @return int
     */
    public function getDivide(): int
    {
        return $this->divide;
    }

    /**
     * Set force update
     *
     * @param  bool   $forceUpdate
     * @param  string $conflictKey
     * @return Data
     */
    public function setForceUpdate(bool $forceUpdate = true, string $conflictKey = 'id'): Data
    {
        $this->forceUpdate = $forceUpdate;
        $this->conflictKey = $conflictKey;
        return $this;
    }

    /**
     * Is force update
     *
     * @return bool
     */
    public function isForceUpdate(): bool
    {
        return $this->forceUpdate;
    }

    /**
     * Set the database table
     *
     * @param  string $table
     * @return Data
     */
    public function setTable(string $table): Data
    {
        $this->table = $table;
        return $this;
    }

    /**
     * Get the database table
     *
     * @return string
     */
    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Get SQL string
     *
     * @return ?string
     */
    public function getSql(): ?string
    {
        return $this->sql;
    }

    /**
     * Set what to do on a insert conflict (UPSERT - PostgreSQL & SQLite)
     *
     * @param  array   $columns
     * @param  ?string $key
     * @return Data
     */
    public function onConflict(array $columns, ?string $key = null): Data
    {
        $this->conflictColumns = $columns;
        $this->conflictKey     = $key;
        return $this;
    }

    /**
     * Set columns to handle duplicates/conflicts (UPSERT - MySQL-ism)
     *
     * @param  array $columns
     * @return Data
     */
    public function onDuplicateKeyUpdate(array $columns): Data
    {
        $this->onConflict($columns);
        return $this;
    }

    /**
     * Check if data was serialized into SQL
     *
     * @return bool
     */
    public function isSerialized(): bool
    {
        return ($this->sql !== null);
    }

    /**
     * Serialize the data into INSERT statements
     *
     * Pass $forceQuote = true when the values are data (e.g. for a data or seed file): every
     * string is then quoted and escaped, null is written as NULL, an int/float is left bare and
     * a bool is written as 1/0. Unforced, values are read as query-builder input, so a value that
     * looks like a placeholder, an identifier or an all-digit string is written bare.
     *
     * Apart from omitted columns, every INSERT row must have the same columns as the first row, in
     * any order.
     *
     * @param  array $data
     * @param  mixed $omit
     * @param  bool  $nullEmpty  Write any value that would render as '' as NULL
     * @param  bool  $forceQuote Read values as data rather than query-builder input
     * @throws Exception
     * @return ?string
     */
    public function serialize(array $data, mixed $omit = null, bool $nullEmpty = false, bool $forceQuote = false): ?string
    {
        if ($omit !== null) {
            $omit = (!is_array($omit)) ? [$omit] : $omit;
        }

        $isUpdate = (($this->forceUpdate) && !empty($this->conflictKey));
        $columns  = $this->getColumns($data, $omit);

        if (!$isUpdate) {
            $this->checkRows($data, $columns, $omit);
        }

        $this->sql = '';
        $table     = $this->quoteId($this->table);

        // Force UPDATE SQL
        if ($isUpdate) {
            foreach ($data as $row) {
                $primaryValue = $row[$this->conflictKey];
                unset($row[$this->conflictKey]);

                $update = "UPDATE " . $table . " SET ";
                $row    = $this->omitColumns($row, $omit);
                $values = [];
                foreach ($row as $key => $value) {
                    $values[] = $this->quoteId($key) . ' = ' . $this->formatValue($value, $nullEmpty, $forceQuote);
                }
                $values = implode(', ', $values);

                $update .= $values . " WHERE " . $this->quoteId($this->conflictKey) . ' = ' .
                    $this->quote($primaryValue, $forceQuote) . ';';
                $this->sql .= $update .  PHP_EOL;
            }
        // Else, INSERT/UPSERT SQL
        } else {
            $quoted   = array_map([$this, 'quoteId'], $columns);
            $insert   = "INSERT INTO " . $table . " (" . implode(', ', $quoted) . ") VALUES" . PHP_EOL;
            $onUpdate = $this->formatConflicts();

            foreach ($data as $i => $row) {
                $row   = array_replace(array_flip($columns), $this->omitColumns($row, $omit));
                $value = "(" . implode(', ', array_map(function($value) use ($nullEmpty, $forceQuote) {
                        return $this->formatValue($value, $nullEmpty, $forceQuote);
                    }, $row)) . ")";

                switch ($this->divide) {
                    case 0:
                        if ($i == 0) {
                            $this->sql .= $insert;
                        }
                        $this->sql .= $value;
                        $this->sql .= ($i == (count($data) - 1)) ? $onUpdate . ';' : ',';
                        $this->sql .= PHP_EOL;
                        break;
                    case 1:
                        $this->sql .= $insert . $value . $onUpdate . ';' . PHP_EOL;
                        break;
                    default:
                        if (($i % $this->divide) == 0) {
                            $this->sql .= $insert . $value . (($i == (count($data) - 1)) ? $onUpdate . ';' : ',') . PHP_EOL;
                        } else {
                            $this->sql .= $value;
                            $this->sql .= (((($i + 1) % $this->divide) == 0) || ($i == (count($data) - 1))) ? $onUpdate . ';' : ',';
                            $this->sql .= PHP_EOL;
                        }
                }
            }
        }

        return $this->sql;
    }

    /**
     * Output SQL to a file
     *
     * @param  string  $to
     * @param  ?string $header
     * @param  ?string $footer
     * @return void
     */
    public function writeToFile(string $to, ?string $header = null, ?string $footer = null): void
    {
        file_put_contents($to, $header . $this->sql . $footer);
    }

    /**
     * Serialize the data into INSERT statements, appended to a file
     *
     * Values are quoted as in serialize(); pass $forceQuote = true when they are data.
     *
     * @param  array   $data
     * @param  ?string $to
     * @param  mixed   $omit
     * @param  bool    $nullEmpty  Write any value that would render as '' as NULL
     * @param  ?string $header
     * @param  ?string $footer
     * @param  bool    $forceQuote Read values as data rather than query-builder input
     * @throws Exception
     * @return void
     */
    public function streamToFile(
        array $data, ?string $to, mixed $omit = null, bool $nullEmpty = false, ?string $header = null, ?string $footer = null,
        bool $forceQuote = false
    ): void
    {
        if ($omit !== null) {
            $omit = (!is_array($omit)) ? [$omit] : $omit;
        }

        $columns = $this->getColumns($data, $omit);
        $this->checkRows($data, $columns, $omit);

        if (!file_exists($to)) {
            touch($to);
        }

        $handle = fopen($to, 'a');

        if ($header !== null) {
            fwrite($handle, $header);
        }

        $table    = $this->quoteId($this->table);
        $quoted   = array_map([$this, 'quoteId'], $columns);
        $insert   = "INSERT INTO " . $table . " (" . implode(', ', $quoted) . ") VALUES" . PHP_EOL;
        $onUpdate = $this->formatConflicts();

        foreach ($data as $i => $row) {
            $row   = array_replace(array_flip($columns), $this->omitColumns($row, $omit));
            $value = "(" . implode(', ', array_map(function($value) use ($nullEmpty, $forceQuote) {
                    return $this->formatValue($value, $nullEmpty, $forceQuote);
                }, $row)) . ")";

            switch ($this->divide) {
                case 0:
                    if ($i == 0) {
                        fwrite($handle, $insert);
                    }
                    fwrite($handle, $value);
                    fwrite($handle, ($i == (count($data) - 1)) ? $onUpdate . ';' : ',');
                    fwrite($handle, PHP_EOL);
                    break;
                case 1:
                    fwrite($handle, $insert . $value . $onUpdate . ';' . PHP_EOL);
                    break;
                default:
                    if (($i % $this->divide) == 0) {
                        fwrite($handle, $insert . $value . (($i == (count($data) - 1)) ? $onUpdate . ';' : ',') . PHP_EOL);
                    } else {
                        fwrite($handle, $value);
                        fwrite($handle, ((((($i + 1) % $this->divide) == 0) || ($i == (count($data) - 1))) ? $onUpdate . ';' : ','));
                        fwrite($handle, PHP_EOL);
                    }
            }
        }


        if ($footer !== null) {
            fwrite($handle, $footer);
        }

        fclose($handle);
    }

    /**
     * __toString magic method
     *
     * @return string
     */
    public function __toString(): string
    {
        return $this->sql;
    }

    /**
     * Get the columns of the first row, without the omitted columns
     *
     * @param  array  $data
     * @param  ?array $omit
     * @return array
     */
    protected function getColumns(array $data, ?array $omit = null): array
    {
        return array_keys($this->omitColumns(reset($data), $omit));
    }

    /**
     * Remove the omitted columns from a row
     *
     * @param  array  $row
     * @param  ?array $omit
     * @return array
     */
    protected function omitColumns(array $row, ?array $omit = null): array
    {
        return (!empty($omit)) ? array_diff_key($row, array_flip($omit)) : $row;
    }

    /**
     * Check that every row has the given columns, in any order
     *
     * @param  array  $data
     * @param  array  $columns
     * @param  ?array $omit
     * @throws Exception
     * @return void
     */
    protected function checkRows(array $data, array $columns, ?array $omit = null): void
    {
        $columns = array_flip($columns);

        foreach (array_values($data) as $i => $row) {
            $row = $this->omitColumns($row, $omit);
            if ((count($row) !== count($columns)) || !empty(array_diff_key($columns, $row))) {
                throw new Exception(
                    'Error: The columns of row ' . ($i + 1) . ' do not match the columns of the first row.'
                );
            }
        }
    }

    /**
     * Quote a single data value, writing it as NULL if $nullEmpty is set and it would render as ''
     *
     * @param  mixed $value
     * @param  bool  $nullEmpty
     * @param  bool  $forceQuote
     * @return float|int|string
     */
    protected function formatValue(mixed $value, bool $nullEmpty = false, bool $forceQuote = false): float|int|string
    {
        $quoted = $this->quote($value, $forceQuote);
        return ($nullEmpty && ($quoted === "''")) ? 'NULL' : $quoted;
    }

    /**
     * Method to format conflicts (UPSERT)
     *
     * @return string
     */
    protected function formatConflicts(): string
    {
        $onUpdate = '';

        if (!empty($this->conflictColumns)) {
            $updates = [];
            switch ($this->dbType) {
                case self::MYSQL:
                    foreach ($this->conflictColumns as $conflictColumn) {
                        $updates[] = $this->quoteId($conflictColumn) . ' = VALUES(' . $conflictColumn .')';
                    }
                    $onUpdate = PHP_EOL . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
                    break;
                case self::SQLITE:
                case self::PGSQL:
                    foreach ($this->conflictColumns as $conflictColumn) {
                        $updates[] = $this->quoteId($conflictColumn) . ' = excluded.' . $conflictColumn;
                    }
                    $onUpdate = PHP_EOL . ' ON CONFLICT (' . $this->quoteId($this->conflictKey) . ') DO UPDATE SET '
                        . implode(', ', $updates);
                    break;
            }
        }

        return $onUpdate;
    }

}
