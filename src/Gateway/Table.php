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
namespace Pop\Db\Gateway;

use Pop\Db\Db;
use Pop\Db\Sql\Parser;
use ArrayIterator;

/**
 * Table gateway class
 *
 * @category   Pop
 * @package    Pop\Db
 * @author     Nick Sagona, III <nick@popphp.org>
 * @copyright  Copyright (c) 2009-2026 Nick Sagona, III
 * @license    https://www.popphp.org/license     New BSD License
 * @version    7.0.0
 */
class Table extends AbstractGateway implements \Countable, \IteratorAggregate
{

    /**
     * Result rows
     * @var array
     */
    protected array $rows = [];

    /**
     * Get the number of result rows
     *
     * @return int
     */
    public function getNumberOfRows(): int
    {
        return count($this->rows);
    }

    /**
     * Get the result rows
     *
     * @return array
     */
    public function getRows(): array
    {
        return $this->rows;
    }

    /**
     * Has rows
     *
     * @return bool
     */
    public function hasRows(): bool
    {
        return (count($this->rows) > 0);
    }

    /**
     * Get the result rows (alias method)
     *
     * @return array
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * Method to convert table gateway to an array (alias method)
     *
     * @return array
     */
    public function toArray(): array
    {
        return $this->rows;
    }

    /**
     * Select rows from the table
     *
     * @param  ?array $columns
     * @param  mixed  $where
     * @param  ?array $parameters
     * @param  ?array $options
     * @return array
     */
    public function select(?array $columns = null, mixed $where = null, ?array $parameters = null, ?array $options = null): array
    {
        $this->rows = [];

        $this->checkOptions($options);

        $db  = Db::getDb($this->table);
        $sql = $db->createSql();

        if ($columns === null) {
            $columns = [$this->table . '.*'];
        }

        $sql->select($columns)->from($this->table);

        if ($where !== null) {
            $sql->select()->where($where);
        }

        if (($options !== null) && isset($options['limit'])) {
            $sql->select()->limit((int)$options['limit']);
        }

        if (($options !== null) && isset($options['offset'])) {
            $sql->select()->offset((int)$options['offset']);
        }

        if (($options !== null) && isset($options['join'])) {
            $joins = (is_array($options['join']) && isset($options['join']['table'])) ?
                [$options['join']] : $options['join'];

            foreach ($joins as $join) {
                if (isset($join['type']) && method_exists($sql->select(), $join['type'])) {
                    $joinMethod = $join['type'];
                    $sql->select()->{$joinMethod}($join['table'], $join['columns']);
                } else {
                    $sql->select()->leftJoin($join['table'], $join['columns']);
                }
            }
        }

        if (($options !== null) && isset($options['order'])) {
            if (!is_array($options['order'])) {
                $orders = (strpos($options['order'], ',') !== false) ?
                    Parser\Keyword::splitColumns($options['order']) : [$options['order']];
            } else {
                $orders = $options['order'];
            }
            foreach ($orders as $order) {
                $ord = Parser\Order::parse(trim($order));
                $sql->select()->orderBy($ord['by'], $db->escape($ord['order']));
            }
        }

        if (($options !== null) && isset($options['group'])) {
            $sql->select()->groupBy($options['group']);
        }

        $db->prepare((string)$sql);

        if (($parameters !== null) && (count($parameters) > 0)) {
            $db->bindParams($parameters);
        }

        $db->execute();

        $this->rows = $db->fetchAll();

        return $this->rows;
    }

    /**
     * Insert a row of values into the table
     *
     * @param  array $columns
     * @return Table
     */
    public function insert(array $columns): Table
    {
        $this->rows = [];

        $db     = Db::getDb($this->table);
        $sql    = $db->createSql();
        $values = [];
        $params = [];
        $i      = 1;

        foreach ($columns as $column => $value) {
            $placeholder = $sql->getPlaceholder();

            if ($placeholder == ':') {
                $placeholder .= $column;
            } else if ($placeholder == '$') {
                $placeholder .= $i;
            }
            $values[$column] = $placeholder;
            $params[$column] = $value;
            $i++;
        }

        $sql->insert($this->table)->values($values);

        $db->prepare((string)$sql)
           ->bindParams($params)
           ->execute();

        return $this;
    }

    /**
     * Insert rows of values into the table
     *
     * Every row must have the same columns as the first row, in any order
     *
     * @param  array $values
     * @throws Exception
     * @return Table
     */
    public function insertRows(array $values): Table
    {
        $this->rows   = [];
        $db           = Db::getDb($this->table);
        $sql          = $db->createSql();
        $placeholders = [];
        $columns      = array_keys($values[0]);
        $rows         = [];

        // Parameters can bind by position, so each row's values have to be in the order of the columns
        foreach (array_values($values) as $i => $rowValues) {
            if ((count($rowValues) !== count($columns)) || !empty(array_diff_key($values[0], $rowValues))) {
                throw new Exception(
                    'Error: The columns of row ' . ($i + 1) . ' do not match the columns of the first row.'
                );
            }
            $rows[] = array_replace($values[0], $rowValues);
        }

        foreach ($columns as $i => $column) {
            $placeholder = $sql->getPlaceholder();

            if ($placeholder == ':') {
                $placeholder .= $column;
            } else if ($placeholder == '$') {
                $placeholder .= ($i + 1);
            }
            $placeholders[$column] = $placeholder;
        }

        $sql->insert($this->table)->values($placeholders);
        $db->prepare((string)$sql);

        foreach ($rows as $rowValues) {
            $db->bindParams($rowValues)->execute();
        }

        return $this;
    }

    /**
     * Update a table
     *
     * @param  array  $columns
     * @param  mixed  $where
     * @param  ?array $parameters
     * @return Table
     */
    public function update(array $columns, mixed $where = null, ?array $parameters = []): Table
    {
        $this->rows = [];

        $db     = Db::getDb($this->table);
        $sql    = $db->createSql();
        $values = [];
        $params = [];
        $i      = 1;

        foreach ($columns as $column => $value) {
            $placeholder = $sql->getPlaceholder();

            if ($placeholder == ':') {
                $placeholder .= $column;
            } else if ($placeholder == '$') {
                $placeholder .= $i;
            }
            $values[$column] = $placeholder;
            $params[$column] = $value;
            $i++;
        }

        $sql->update($this->table)->values($values);

        if ($where !== null) {
            $sql->update()->where($where);
        }

        $db->prepare((string)$sql)
           ->bindParams($params + $parameters)
           ->execute();

        return $this;
    }

    /**
     * Delete from a table
     *
     * @param  mixed $where
     * @param  array $parameters
     * @return Table
     */
    public function delete(mixed $where = null, array $parameters = []): Table
    {
        $this->rows = [];

        $db  = Db::getDb($this->table);
        $sql = $db->createSql();

        $sql->delete($this->table);

        if ($where !== null) {
            $sql->delete()->where($where);
        }

        $db->prepare((string)$sql);

        if (count($parameters) > 0) {
            $db->bindParams($parameters);
        }

        $db->execute();

        return $this;
    }

    /**
     * Set all the table rows at once
     *
     * @param  array  $rows
     * @return Table
     */
    public function setRows(array $rows = []): Table
    {
        $this->rows = $rows;
        return $this;
    }

    /**
     * Method to get the count of items in the collection
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->rows);
    }

    /**
     * Method to iterate over the table rows
     *
     * @return ArrayIterator
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->rows);
    }

}
