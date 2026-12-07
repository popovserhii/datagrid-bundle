<?php

namespace Popov\DatagridBundle\Column\Formatter;

use Popov\DatagridBundle\Column\CollectionColumn;
use Popov\DatagridBundle\Column\ObjectColumn;
use ZfcDatagrid\Column\AbstractColumn;
use ZfcDatagrid\Column\Formatter\AbstractFormatter;

/** @internal */
final class NestedColumnFormatter extends AbstractFormatter
{
    public function isApply(): bool
    {
        return true;
    }

    public function getFormattedValue(AbstractColumn $column)
    {
        $row = $this->getRowData();
        $value = $row[$column->getUniqueId()] ?? null;

        if (!$column instanceof ObjectColumn || !is_array($value)) {
            return $value;
        }

        $fields = [];
        foreach ($column->getColumns() as $child) {
            $parts = explode('_', rtrim($child->getUniqueId(), '_'), 2);
            $fields[$parts[1] ?? ''] = $child;
        }

        if (!$column instanceof CollectionColumn) {
            return $this->formatObject($value, $fields, $row);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->formatObject($item, $fields, $row);
            }
        }

        return $value;
    }

    private function formatObject(array $object, array $fields, array $row): array
    {
        foreach ($fields as $field => $column) {
            if (array_key_exists($field, $object)) {
                $row[$column->getUniqueId()] = $object[$field];
            }
        }

        foreach ($fields as $field => $column) {
            if (!array_key_exists($field, $object)) {
                continue;
            }

            $id = $column->getUniqueId();
            foreach ($column->getFormatters() as $formatter) {
                $row[$id] = $formatter->setRowData($row)
                    ->setRendererName($this->getRendererName())
                    ->format($column);
            }
            $object[$field] = $row[$id];
        }

        return $object;
    }
}
