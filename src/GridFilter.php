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

namespace Popov\DatagridBundle;

use Popov\DatagridBundle\Renderer\Json\Renderer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use ZfcDatagrid\Library\FilterHelper;

class GridFilter
{
    protected $positiveEquations = [
        Renderer::FILTER_EQ,
        Renderer::FILTER_LE,
        Renderer::FILTER_GE,
        Renderer::FILTER_IN,
        Renderer::FILTER_BT,
    ];

    /**
     * @var Request
     */
    protected $request;

    /**
     * @var array
     */
    protected $filters = [];

    /**
     * @var array
     */
    protected $defaultFilters = [];

    public function __construct(RequestStack $requestStack)
    {
        $this->request = $requestStack->getCurrentRequest();
        if (!$this->request) {
            $this->request = Request::createFromGlobals();
        }
        if ($this->request) {
            $requestSource = $this->resolveRequestSource();
            $this->defaultFilters = $this->filters = json_decode($requestSource->get('filters', '{}'), true);
        }
    }

    public function resolveRequestSource()
    {
        // Checking order: POST -> GET -> Headers
        if ($this->request->request->has('filters')) {
            $requestSource = $this->request->request;
        } elseif ($this->request->query->has('filters')) {
            $requestSource = $this->request->query;
        } elseif ($this->request->headers->has('filters')) {
            $requestSource = $this->request->headers;
        } else {
            $requestSource = $this->request->query;
        }

        return $requestSource;
    }

    public function setRequest($request)
    {
        $this->request = $request;

        return $this;
    }

    public function getRequest(): ?Request
    {
        return $this->request;
    }

    public function getFilters()
    {
        return $this->filters;
    }

    public function setFilters($filters)
    {
        $this->filters = $filters;

        return $this;
    }

    public function restoreDefault()
    {
        $this->filters = $this->defaultFilters;

        return $this;
    }

    /**
     * Get base filter.
     *
     * Method works only with base positive filters.
     * It means that only filters that don't have "not" prefix in a name will be taken to consideration.
     * And only the first filter rules set is handled, others are ignored, that why it's named as "base filter".
     *
     * @param string $entityMnemo
     * @param string $fieldName
     *
     * @return mixed
     */
    public function getBaseFilter($entityMnemo, $fieldName)
    {
        if (!($filters = $this->getFilters())) {
            return null;
        }
        $name = $entityMnemo . '.' . $fieldName;

        $values = [];
        foreach ($filters['rules'] ?? [] as $filter) {
            if ($filter['field'] === $name && in_array($filter['op'], $this->positiveEquations)) {
                $values[] = $filter['data'];
            }
        }

        if (count($values) > 1) {
            return $values;
        }

        return array_shift($values);
    }

    public function merge($new)
    {
        $this->filters = FilterHelper::merge($this->getFilters(), $new);

        return $this;
    }

    /**
     * Update origin Request object with new filters.
     */
    public function persist(): void
    {
        $requestSource = $this->resolveRequestSource();
        $requestSource->set('filters', json_encode($this->getFilters()));
    }

    /**
     * Do not forget about Single responsibility principle and Interface segregation.
     *
     * @todo-serhii Method accept QueryBuilder and apply all filters to this QueryBuildr
     */
    public function apply(): void
    {
    }
}
