<?php
/**
 * The MIT License (MIT)
 * Copyright (c) 2022 Mediapark
 * This source file is subject to The MIT License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT.
 *
 * @category Mediapark
 *
 * @author Serhii Popov <serhii.popov@mediapark.com>
 * @license https://opensource.org/licenses/MIT The MIT License (MIT)
 */

namespace Popov\DatagridBundle\Factory;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\EntityManager;
use InvalidArgumentException;
use MediaparkLt\Api\MainBundle\Grid\Executor\Doctrine2Retriever;
use MediaparkLt\Api\MainBundle\Grid\Executor\LaminasTableRetriever;
use MediaparkLt\Api\MainBundle\Grid\Executor\PaginatorRetriever;
use MediaparkLt\Api\MainBundle\Grid\Executor\RemoteRetriever;
use MediaparkLt\Api\MainBundle\Grid\Executor\RetrieverInterface;
use Popov\DatagridBundle\GridFilter;
use Laminas\Db\Sql;
use Popov\DatagridBundle\DataSource\Remote;
use ZfcDatagrid\DataSource\Doctrine2\Filter as DoctrineFilter;
use ZfcDatagrid\Column\Style;
use ZfcDatagrid\DataSource;
use ZfcDatagrid\Router\RouterInterface;
use ZfcDatagrid\DataSource\DataSourceInterface;

/**
 * Take a note: it's not an abstract class, it's the AbstractFactory pattern
 * 
 * @see https://refactoring.guru/design-patterns/abstract-factory/php
 */
class GridAbstractFactory
{
    /**
     * @var DataSourceInterface
     */
    protected $dataSource;

    /**
     * @var GridFilter
     */
    private $gridFilter;

    /**
     * @var string[]
     */
    protected $retrieverMatches = [
        DataSource\Doctrine2::class => Doctrine2Retriever::class,
        DataSource\LaminasSelect::class => LaminasTableRetriever::class,
    ];

    public function __construct(GridFilter $gridFilter)
    {
        $this->gridFilter = $gridFilter;
    }

    public function getRetriever(): RetrieverInterface
    {
        $request = $this->gridFilter->getRequest();
        $itemsPerPage = $request->query->get('itemsPerPage');

        if ($this->dataSource instanceof Remote) {
            $retriever = new RemoteRetriever($this->dataSource, $this->gridFilter);
        } else {
            $className = $this->retrieverMatches[get_class($this->dataSource)];
            $retriever = new $className($this->dataSource);
        }

        return new PaginatorRetriever($this->dataSource, $retriever, $itemsPerPage);
    }

    public function getFilterColumn()
    {
        return $this->dataSource->getFilterColumn();
    }

    public function getSortColumn()
    {
        return $this->dataSource->getSortColumn();
    }

    public function getGroupColumn()
    {
        return $this->dataSource->getGroupColumn();
    }

    public function getDataSource(): DataSourceInterface
    {
        return $this->dataSource;
    }

    public function setDataSource($data): self
    {
        // @todo-serhii Create Factory at the DatagridBundle level
        if ($data instanceof DataSource\DataSourceInterface) {
            $this->dataSource = $data;
        } elseif (is_array($data)) {
            $this->dataSource = new DataSource\PhpArray($data);
        } elseif ($data instanceof QueryBuilder) {
            $this->dataSource = new DataSource\Doctrine2($data);
        } elseif ($data instanceof Sql\Select) {
            $args = func_get_args();
            if (count($args) === 1 ||
                (!$args[1] instanceof \Laminas\Db\Adapter\Adapter && !$args[1] instanceof \Laminas\Db\Sql\Sql)
            ) {
                throw new InvalidArgumentException(
                    'For "Laminas\Db\Sql\Select" also a "Laminas\Db\Adapter\Sql" or "Laminas\Db\Sql\Sql" is needed.'
                );
            }
            $this->dataSource = new DataSource\LaminasSelect($data);
            $this->dataSource->setAdapter($args[1]);
        } elseif ($data instanceof Collection) {
            $args = func_get_args();
            if (count($args) === 1 || !$args[1] instanceof EntityManager) {
                throw new InvalidArgumentException(
                    'If providing a Collection, also the Doctrine\ORM\EntityManager is needed as a second parameter'
                );
            }
            $this->dataSource = new DataSource\Doctrine2Collection($data);
            $this->dataSource->setEntityManager($args[1]);
        } else {
            throw new InvalidArgumentException(
                '$data must implement the interface ZfcDatagrid\DataSource\DataSourceInterface'
            );
        }

        return $this;
    }
}
