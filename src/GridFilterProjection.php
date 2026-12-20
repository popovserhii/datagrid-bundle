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
 * @license https://opensource.org/licenses/MIT The MIT License (MIT)
 */

namespace Popov\DatagridBundle;

use Doctrine\ORM\Query;
use MediaparkLt\Api\MainBundle\Grid\Executor\Doctrine2Retriever;
use Popov\DatagridBundle\Factory\GridAbstractFactory;
use Popov\DatagridBundle\Renderer\Json\Renderer;
use ZfcDatagrid\FilterGroup;
use ZfcDatagrid\Library\FilterHelper;

class GridFilterProjection
{
    /**
     * @var GridFilter
     */
    protected $gridFilter;

    /**
     * @var GridAbstractFactory
     */
    protected $abstractFactory;

    /**
     * @var Renderer
     */
    protected $renderer;

    /**
     * @var array
     */
    protected $matches = [];

    /**
     * @var array
     */
    protected $ignoredFilters = [];

    /**
     * @var array
     */
    protected $newFilters = [];

    /**
     * @var array
     */
    protected $newGroupsBy = [];

    protected $ignoredGroupsBy = [];

    public function __construct(GridAbstractFactory $abstractFactory, GridFilter $gridFilter)
    {
        $this->gridFilter = $gridFilter;
        $this->abstractFactory = $abstractFactory;
    }

    public function getGridFilter()
    {
        return $this->gridFilter;
    }

    public function setRenderer($renderer)
    {
        $this->renderer = $renderer;

        return $this;
    }

    public function getRenderer()
    {
        if ($this->renderer === null) {
            $this->renderer = new Renderer();
        }

        return $this->renderer;
    }

    /**
     * @param array $from Format: [Entity::MNEMO, 'fieldName']
     * @param null|array $to Format: [AnotherEntity::MNEMO, 'fieldName']
     * @param null|callable $callback Callback function to apply for additional filter processing
     *
     * @return $this
     */
    public function add(array $from, ?array $to = null, ?callable $callback = null): self
    {
        $this->matches[implode('.', $from)] = [
            'from' => $from,
            'to' => $to,
            'callback' => $callback
        ];

        return $this;
    }

    public function addNew(array $filter)
    {
        $this->newFilters[] = $filter;

        return $this;
    }

    public function addNewGroupsBy($groupsBy)
    {
        foreach ($groupsBy as $groupBy) {
            $this->addNewGroupBy($groupBy);
        }

        return $this;
    }

    public function addNewGroupBy($groupBy)
    {
        $this->newGroupsBy[] = $groupBy;

        return $this;
    }

    public function has(array $field)
    {
        $this->reset();

        $this->matches[implode('.', $field)] = [
            'from' => $field,
            'to' => null,
            'callback' => null
        ];

        return (bool) $this->processFilters($this->gridFilter->getFilters());
    }

    /**
     * @param array $ignoredFilter Format: [Entity::MNEMO, 'fieldName']
     *
     * @return $this
     */
    public function ignore(array $ignoredFilter): self
    {
        $this->ignoredFilters[implode('.', $ignoredFilter)] = true;

        return $this;
    }

    public function ignoreGroupBy($ignoredGroupBy)
    {
        $this->ignoredGroupsBy[$ignoredGroupBy] = $ignoredGroupBy;

        return $this;
    }

    public function getIgnoredGroupsBy()
    {
        return $this->ignoredGroupsBy;
    }

    /**
     * Only retrieve DataSource data without any additional manipulation (ex. filter applying).
     *
     * If you also need to apply filters to DataSource then use self::retrieve().
     *
     * @param mixed $dataSource
     *
     * @return mixed
     */
    public function retrieveOnly($dataSource)
    {
        $this->abstractFactory->setDataSource(...func_get_args());

        $retriever = $this->abstractFactory->getRetriever();

        return $retriever->retrieve();
    }

    /**
     * Retrieve data from DataSource applying filters (default array hydration).
     *
     * @param mixed $dataSource
     *
     * @return array
     */
    public function retrieve($dataSource)
    {
        $this->abstractFactory->setDataSource(...func_get_args());

        $filterColumn = $this->abstractFactory->getFilterColumn();
        $sortColumn = $this->abstractFactory->getSortColumn();
        $groupColumn = $this->abstractFactory->getGroupColumn();
        $retriever = $this->abstractFactory->getRetriever();

        $renderer = $this->getRenderer();

        // Apply filters
        //$filters = FilterHelper::merge($this->process(), $this->newFilters);
        $filters = $this->process();

        $filterGroup = $renderer->setIgnoredGroupsBy($this->ignoredGroupsBy)
            ->prepareFilters($filters);

        $filterColumn->applyFilters($filterGroup);
        $groupColumn->applyGroups($renderer->prepareGroupConditions($this->newGroupsBy));

        return $retriever->retrieve();
    }

    /**
     * Retrieve data from DataSource applying filters (temporary object hydration then resets to default).
     *
     * @param $dataSource
     *
     * @return array
     */
    public function retrieveObjects($dataSource)
    {
        try {
            Doctrine2Retriever::$HYDRATE = Query::HYDRATE_OBJECT;

            return $this->retrieve($dataSource);

        } finally {
            Doctrine2Retriever::$HYDRATE = Doctrine2Retriever::DEFAULT_HYDRATE;
        }
    }

    /**
     * Prepare and apply filters to DataSource without data retrieving.
     *
     * Important: use this method separately of DataGrid.
     * It means that you should use this method only if you want to apply filters to DataSource that is used without DataGrid,
     * otherwise use GridTrait::executeDataSource().
     * Ignoring this note leads to applying filters to DataSource twice!
     *
     * @param mixed $dataSource
     *
     * @return mixed
     */
    public function apply($dataSource)
    {
        $filterGroup = $this->prepareFilters(...func_get_args());
        $filterColumn = $this->abstractFactory->getFilterColumn();
        $filterColumn->applyFilters($filterGroup);

        return $dataSource;
    }

    /**
     * Prepare filters for the following applying to your DataSource.
     *
     * Use it in a pair with Grid::executeDataSource().
     * Note: Don't forget to set your grid Renderer before usage this method.
     *
     * @return FilterGroup
     */
    public function prepareFilters()
    {
        $this->abstractFactory->setDataSource(...func_get_args());

        $renderer = $this->getRenderer();

        // Apply filters
        //$filters = FilterHelper::merge($this->process(), $this->newFilters);
        $filters = $this->process();

        $filterGroup = $renderer->setIgnoredGroupsBy($this->ignoredGroupsBy)
            ->prepareFilters($filters);

        $renderer->setFilters($filterGroup);

        return $filterGroup;
    }

    public function process()
    {
        $filters = $this->processFilters($this->gridFilter->getFilters());
        $filters = FilterHelper::merge($filters, $this->newFilters);

        return $filters;
    }

    protected function processFilters($rawFilters)
    {
        if (!$rawFilters) {
            return null;
        }

        $filters = [];
        foreach ($rawFilters as $key => $value) {
            if ($value && $key === 'groupOp') {
                $filters[$key] = $value;
            } elseif ($value && $key === 'rules') {
                foreach ($value as $rule) {
                    if (!($newRule = $this->processRule($rule))) {
                        continue;
                    }
                    $filters[$key][] = $newRule;
                }
            } elseif ($value && $key === 'groups') {
                foreach ($value as $sub) {
                    if ($groupFilters = $this->processFilters($sub)) {
                        $filters[$key][] = $groupFilters;
                    }
                }
            }
        }

        // Move children filters to level up if the current level has no rules
//        if (!isset($filters['rules']) && isset($filters['groups']['rules'])) {
//            $filters['groupOp'] = $filters['groups']['groupOp'];
//            $filters['rules'] = $filters['groups']['rules'];
//        }
//
//        if (!isset($filters['rules'])) {
//            $filters = [];
//        }

        return isset($filters['rules']) || isset($filters['groups']) ? $filters : [];
    }

    protected function getMatch($rule)
    {
        $field = $rule['field'];
        if ($this->findMatch($field, $this->ignoredFilters)) {
            return false;
        }

        // Apply the remaining original filters when no filters are marked for processing.
        if (!$this->matches && !$this->newFilters) {
            return [
                'to' => null,
                'callback' => null
            ];
        }

        return $this->findMatch($field, $this->matches);
    }

    protected function findMatch($field, array $matches)
    {
        if (isset($matches[$field])) {
            return $matches[$field];
        }

        foreach ($matches as $pattern => $match) {
            if (str_ends_with($pattern, '*') && str_starts_with($field, rtrim($pattern, '*'))) {
                return $match;
            }
        }

        return false;
    }

    protected function processRule($rule)
    {
        if (!($match = $this->getMatch($rule))) {
            return false;
        }

        $newRule = $rule;
        if ($match['to']) {
            $newRule['field'] = implode('.', $match['to']);
        }

        if ($match['callback'] && is_callable($match['callback'])) {
            $newRule = $match['callback']($newRule);
        }

        return $newRule;
    }

    public function processGroupsBy($groupsBy)
    {
        $groups = [];
        foreach ($this->newGroupsBy as $groupBy) {
            $groups[] = implode('.', $groupBy);
        }

        if (empty($groups)) {
            return [];
        }

        return implode(', ', $groups);
    }

    public function reset(): self
    {
        $this->matches = [];
        $this->newFilters = [];
        $this->newGroupsBy = [];
        $this->ignoredFilters = [];
        $this->ignoredGroupsBy = [];
        $this->renderer = null;

        return $this;
    }
}
