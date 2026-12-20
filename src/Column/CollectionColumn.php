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
use ZfcDatagrid\Column\Type;

class CollectionColumn extends ObjectColumn
{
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

    /** Aggregate the objects before applying the collection's SQL template. */
    protected function buildJsonValue(callable $expressionText): string
    {
        return "CONCAT('[', GROUP_CONCAT(DISTINCT " . parent::buildJsonValue($expressionText) . "), ']')";
    }
}
