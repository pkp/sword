<?php

/**
 * @file controllers/grid/SwordDepositPointsGridCellProvider.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2000-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class SwordDepositPointsGridCellProvider
 *
 * @brief Class for a cell provider to display information about deposit point
 */

namespace APP\plugins\generic\sword\controllers\grid;

use PKP\controllers\grid\GridCellProvider;
use PKP\controllers\grid\GridColumn;
use PKP\controllers\grid\GridRow;

class SwordDepositPointsGridCellProvider extends GridCellProvider
{
    /**
     * Extracts variables for a given column from a data element
     * so that they may be assigned to template before rendering.
     *
     * @param GridRow $row
     * @param GridColumn $column
     */
    public function getTemplateVarsFromRowColumn($row, $column): array
    {
        $depositPoint = $row->getData();
        return match ($column->getId()) {
            'name' => ['label' => $depositPoint->getLocalizedName()],
            'url' => ['label' => $depositPoint->getSwordUrl()],
            'type' => match ($depositPoint->getType()) {
                SWORD_DEPOSIT_TYPE_AUTOMATIC => ['label' => __('plugins.generic.sword.depositPoints.type.automatic')],
                SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION => ['label' => __('plugins.generic.sword.depositPoints.type.optionalSelection')],
                SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED => ['label' => __('plugins.generic.sword.depositPoints.type.optionalFixed')],
                SWORD_DEPOSIT_TYPE_MANAGER => ['label' => __('plugins.generic.sword.depositPoints.type.manager')],
                default => parent::getTemplateVarsFromRowColumn($row, $column),
            },
            default => parent::getTemplateVarsFromRowColumn($row, $column),
        };
    }
}
