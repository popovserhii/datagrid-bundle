<?php
/**
 * The MIT License (MIT)
 * Copyright (c) 2025 Serhii Popov
 * This source file is subject to The MIT License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT
 *
 * @category Popov
 * @package Popov_<package>
 * @author Serhii Popov <popow.serhii@gmail.com>
 * @license https://opensource.org/licenses/MIT The MIT License (MIT)
 */

namespace Popov\DatagridBundle\Column;

use Popov\DatagridBundle\Column\Formatter\NestedColumnFormatter;
use Popov\DatagridBundle\Type\JsonObject;
use RuntimeException;
use ZfcDatagrid\Column;
use ZfcDatagrid\Column\AbstractColumn;
use ZfcDatagrid\Column\Type;

class ObjectColumn extends Column\Select
{
    public const COLUMNS_PLACEHOLDER = ':columnConcatenated:';

    protected $sqlTemplate = '';

    /**
     * Column position in a response
     *
     * @var int
     */
    protected $defaultPosition = 0;

    /**
     * @var array
     */
    protected $positions = [];

    /**
     * @var array
     */
    protected $columns = [];

    private array $sqlAliases = [];

    private ?NestedColumnFormatter $nestedFormatter = null;

    public function hasFormatters(): bool
    {
        return parent::hasFormatters() || $this->hasNestedFormatters();
    }

    public function getFormatters(): array
    {
        $formatters = parent::getFormatters();

        if ($this->hasNestedFormatters()) {
            array_unshift($formatters, $this->nestedFormatter ??= new NestedColumnFormatter());
        }

        return $formatters;
    }

    private function hasNestedFormatters(): bool
    {
        foreach ($this->getColumns() as $column) {
            if ($column->hasFormatters()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Override the SQL qualifier for fields of this object.
     */
    public function setSqlAlias(string $source, string $alias): self
    {
        $this->sqlAliases[$source] = $alias;

        return $this;
    }

    /** Wrap the column's JSON value in a custom SQL expression or subquery. */
    public function setSqlTemplate($sqlTemplate)
    {
        $this->sqlTemplate = $sqlTemplate;

        return $this;
    }

    /**
     * @return Type\AbstractType
     */
    public function getType(): Type\AbstractType
    {
        if (null === $this->type) {
            $this->type = new JsonObject();
        }

        return $this->type;
    }

    /**
     * Add a column by array config or instanceof Column\AbstractColumn.
     *
     * @param array|Column\AbstractColumn $col
     *
     * @return $this
     */
    public function addColumn($col): self
    {
        #if (!$col instanceof Column\AbstractColumn) {
        #    $col = $this->createColumn($col);
        #}

        if (null === $col->getPosition()) {
            $col->setPosition($this->defaultPosition);
        }

        $this->columns[$col->getUniqueId()] = $col;
        $this->positions[$col->getPosition()][$col->getUniqueId()] = $col;

        return $this;
    }

    /**
     * @return AbstractColumn[]
     */
    public function sortColumns(): array
    {
        ksort($this->positions);

        $columns = [];
        foreach ($this->positions as $position => $column) {
            $columns += $column;
        }

        return $this->columns = $columns;
    }

    /**
     * @return AbstractColumn[]
     */
    public function getColumns()
    {
        return $this->columns;
    }

    public function getSelectPart1()
    {
        return JsonExpression::wrap($this->buildJson(...));
    }

    /** Apply the template once, after any collection aggregation. */
    protected function buildJson(callable $expressionText): string
    {
        $sql = $this->buildJsonValue($expressionText);
        if (!$this->sqlTemplate) {
            return $sql;
        }
        if (!str_contains($this->sqlTemplate, self::COLUMNS_PLACEHOLDER)) {
            throw new RuntimeException('The nested SQL template must contain the placeholder ' . self::COLUMNS_PLACEHOLDER);
        }

        return str_replace(self::COLUMNS_PLACEHOLDER, $sql, $this->sqlTemplate);
    }

    /**
     * Build the JSON object from the fields declared on this column.
     */
    protected function buildJsonValue(callable $expressionText): string
    {
        $fields = [];
        $identity = null;

        foreach ($this->getColumns() as $column) {
            [$entityName, $fieldName] = array_pad(explode('_', rtrim($column->getUniqueId(), '_'), 2), 2, '');
            if ($identity === null && ($entityName === '' || $fieldName === '')) {
                throw new RuntimeException('The first nested column must have an ID such as customer_id or project_id.');
            }

            $source = $this->jsonValue($column, $expressionText);
            $identity ??= $source;
            $fields[] = "'" . str_replace("'", "''", $fieldName) . "', " . $source;
        }

        if ($identity === null) {
            throw new RuntimeException('The first nested column must have an ID such as customer_id or project_id.');
        }

        return 'CASE WHEN ' . $identity . ' IS NOT NULL THEN'
            . ' JSON_OBJECT(' . implode(', ', $fields) . ') ELSE NULLIF(1,1) END';
    }

    /**
     * Preserve nested JSON values and resolve scalar fields in their SQL context.
     */
    protected function jsonValue(AbstractColumn $column, callable $expressionText): string
    {
        if ($column instanceof self) {
            return "JSON_EXTRACT(" . $column->buildJson($expressionText) . ", '$')";
        }

        $source = $column->getSelectPart1();
        if (is_string($source)) {
            $field = $column->getSelectPart2();

            return $field != '' ? ($this->sqlAliases[$source] ?? $source) . '.' . $field : $source;
        }

        return $expressionText($source);
    }
}
