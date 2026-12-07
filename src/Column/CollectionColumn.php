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

use Doctrine\Inflector\InflectorFactory;
use Popov\DatagridBundle\Type\JsonCollection;
use RuntimeException;
use ZfcDatagrid\Column\Type;

class CollectionColumn extends ObjectColumn
{
    const COLUMNS_PLACEHOLDER = ':columnConcatenated:';

    protected $sqlTemplate = '';

    /**
     * Use a plural field name for a collection in the JSON response.
     */
    public function setUniqueId($id): self
    {
        [$entityName, $fieldName] = array_pad(explode('_', rtrim($id, '_'), 2), 2, '');
        if ($fieldName === '') {
            return parent::setUniqueId($id);
        }

        static $inflector;

        $inflector ??= InflectorFactory::create()->build();
        parent::setUniqueId($entityName . '_' . $inflector->pluralize($fieldName));

        return $this;
    }

    public function getType(): Type\AbstractType
    {
        if (null === $this->type) {
            $this->type = new JsonCollection();
        }

        return $this->type;
    }

    public function setSqlTemplate($sqlTemplate)
    {
        $this->sqlTemplate = $sqlTemplate;

        return $this;
    }

    /**
     * Aggregate the object and insert it into the configured subquery.
     */
    protected function buildJson(callable $expressionText): string
    {
        $sql = "CONCAT('[', GROUP_CONCAT(DISTINCT " . parent::buildJson($expressionText) . "), ']')";
        if (!$this->sqlTemplate) {
            return $sql;
        }
        if (!str_contains($this->sqlTemplate, self::COLUMNS_PLACEHOLDER)) {
            throw new RuntimeException('The nested SQL template must contain the placeholder ' . self::COLUMNS_PLACEHOLDER);
        }

        return str_replace(self::COLUMNS_PLACEHOLDER, $sql, $this->sqlTemplate);
    }
}
