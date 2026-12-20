<?php
/**
 * The MIT License (MIT)
 * Copyright (c) 2021 Mediapark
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

use Exception;
use LogicException;
use Popov\DatagridBundle\Renderer\Json\Renderer as JsonRenderer;
use ZfcDatagrid\Datagrid;
use ZfcDatagrid\DataSource\DataSourceInterface;
use ZfcDatagrid\PrepareData;
use Psr\Http\Message\ServerRequestInterface;

trait GridTrait
{
    /**
     * @var Datagrid
     */
    protected $datagrid;

    abstract public function init();

    public function getDatagrid(): Datagrid
    {
        return $this->datagrid;
    }

    public function setRequest($request)
    {
        // @todo-serhii Incorporate PSR-7 Request in Grid Actions (@see https://chatgpt.com/canvas/shared/6851a1b25eb48191acda18b1f977c7a0)
        if (!($request instanceof ServerRequestInterface)) {
            $psrRequest = $this->datagrid->getRequest()
                ->withQueryParams($request->query->all())
                ->withParsedBody($request->request->all());
            foreach ($request->headers->all() as $name => $values) {
                $psrRequest = $psrRequest->withHeader($name, $values);
            }

            $request = $psrRequest;
        }

        $this->datagrid->setRequest($request);

        return $this;
    }

    public function setDataSource($data): self
    {
        $this->datagrid->setDataSource(...func_get_args());

        return $this;
    }

    public function setDataFormatted(bool $formatted): self
    {
        $renderer = $this->datagrid->getRenderer();
        if ($formatted && !$renderer instanceof JsonRenderer) {
            throw new LogicException('Formatted grid rows require the JSON renderer.');
        }
        $this->datagrid->setDataPreparationEnabled(!$formatted);
        if ($renderer instanceof JsonRenderer) {
            $renderer->setDataFormatted($formatted);
        }

        return $this;
    }

    /** Replace the renderer's default filters with the projected rules. */
    public function applyFilters(GridFilterProjection $projection): void
    {
        $renderer = $this->datagrid->getRenderer();
        $renderer->setFilters($renderer->prepareFilters($projection->process()));
    }

    /**
     * Apply columns, filters, grouping and ordering to a DataSource.
     *
     * It's mostly used for preparing the DataSource for getting row data
     * and isn't used in the general workflow.
     * The return of this method can be passed to GridFilterProjection::apply()
     * for getting the real data from the database.
     *
     * @throws Exception
     *
     * @return DataSourceInterface
     */
    public function executeDataSource()
    {
        $datagrid = $this->getDatagrid();

        /** @var JsonRenderer $renderer */
        $renderer = $datagrid->getRenderer();
        $dataSource = $datagrid->getDataSource();

        $dataSource->setColumns($datagrid->getColumns());
        $dataSource->setSortConditions($renderer->getSortConditions());
        $dataSource->setGroupConditions($renderer->getGroupConditions());
        $dataSource->setFilterGroup($renderer->getFilters())->execute();

        return $dataSource;
    }

    /**
     * Format the data: Translate - Replace - Date/Time/Datetime - Numbers - JSON ...
     *
     * Preparing the data to be returned as an array, because some of the data is returned as JSON.
     * Also preparing the data according to the columns specified in the DataGrid.
     * Raw rows use column unique IDs; already formatted rows are returned directly.
     * A formatted source can also supply the complete HTTP response.
     *
     * This method can be used together with self::executeDataSource()
     * where the second one prepares and applies filters for DataSource (aka. QueryBuilder)
     * and the current one formating the data before returning to a client.
     * Sometimes it is necessary if you want to get all data without the pagination applying
     * and get some performance improvement.
     *
     * @param array|\Symfony\Component\HttpFoundation\Response $data
     *
     * @throws Exception
     *
     * @return array|\Symfony\Component\HttpFoundation\Response
     */
    public function formatData($data)
    {
        $datagrid = $this->getDatagrid();
        /** @var JsonRenderer $renderer */
        $renderer = $datagrid->getRenderer();
        if ($renderer->isDataFormatted()) {
            return $data;
        }

        // Format the data - Translate - Replace - Date / time / datetime - Numbers - ...
        $columns = $datagrid->getColumns();
        $preparator = new PrepareData($data, $columns);
        $preparator->setRendererName($datagrid->getRendererName());
        //$preparator->prepare();
        //$dataRaw = $preparator->getData();
        $dataRaw = $preparator->getData();

        // Prepare an acceptable JSON structure
        return $renderer->setColumns($columns)->setData($dataRaw)->getData();
    }

    public function render(): array
    {
        $datagrid = $this->getDatagrid();

        $renderer = $datagrid->getRenderer();
        $renderer->setData($datagrid->loadData());
        $renderer->setPaginator($datagrid->getPaginator());

        return $renderer->execute();
    }
}
