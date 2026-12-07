<?php

namespace Popov\DatagridBundle\Column;

use Doctrine\ORM\Query\Expr;
use Laminas\Db\Sql\Expression;
use ZfcDatagrid\DataSource\Doctrine2;
use ZfcDatagrid\DataSource\LaminasSelect;

/**
 * Select the native expression for the data source reading the column.
 */
class JsonExpression
{
    /**
     * Resolve the nearest data source and use Doctrine when none is found.
     */
    public static function wrap(callable $build): Expression|Expr\Select
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $caller = $frame['class'] ?? '';
            if (is_a($caller, Doctrine2::class, true) || str_starts_with($caller, Doctrine2::class . '\\')) {
                break;
            }
            if (is_a($caller, LaminasSelect::class, true) || str_starts_with($caller, LaminasSelect::class . '\\')) {
                return new Expression($build(static fn (Expression $source): string => $source->getExpression()));
            }
        }

        return new Expr\Select($build(static fn (object $source): string => (string) $source));
    }
}
