<?php

/**
 * @file classes/DepositPointDAO.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DepositPointDAO
 *
 * @brief Operations for retrieving and modifying DepositPoint objects.
 */

namespace APP\plugins\generic\sword\classes;

use Generator;
use PKP\db\DAO;

class DepositPointDAO extends DAO
{
    /**
     * Instantiate a new data object.
     */
    public function newDataObject(): DepositPoint
    {
        return new DepositPoint();
    }

    /**
     * Retrieve a deposit point by ID.
     */
    public function getById(int $depositPointId, ?int $contextId = null): ?DepositPoint
    {
        $params = [(int) $depositPointId];
        if ($contextId) {
            $params[] = (int) $contextId;
        }

        $result = $this->retrieve(
            'SELECT * FROM deposit_points WHERE deposit_point_id = ? ' . ($contextId ? ' AND context_id = ?' : ''),
            $params
        );
        $row = $result->current();
        return $row ? $this->_fromRow((array) $row) : null;
    }

    /**
     * Internal function to return DepositPoint object from a row.
     */
    public function _fromRow(array $row): DepositPoint
    {
        $depositPoint = $this->newDataObject();
        $depositPoint->setId($row['deposit_point_id']);
        $depositPoint->setContextId($row['context_id']);
        $depositPoint->setSequence($row['seq']);
        $depositPoint->setSwordUrl($row['url']);
        $depositPoint->setType($row['type']);
        $depositPoint->setSwordUsername($row['sword_username']);
        $depositPoint->setSwordPassword($row['sword_password']);
        $depositPoint->setSwordApikey($row['sword_apikey']);

        $this->getDataObjectSettings(
            'deposit_point_settings',
            'deposit_point_id',
            $row['deposit_point_id'],
            $depositPoint
        );

        return $depositPoint;
    }

    /**
     * Insert a new deposit point, returning its ID.
     */
    public function insertObject(DepositPoint $depositPoint): int
    {
        $this->update(
            'INSERT INTO deposit_points
                (context_id,
                url,
                seq,
                type,
                sword_username,
                sword_password,
                sword_apikey)
            VALUES
                (?, ?, ?, ?, ?, ?, ?)',
            [
                $depositPoint->getContextId(),
                $depositPoint->getSwordUrl(),
                $depositPoint->getSequence(),
                $depositPoint->getType(),
                $depositPoint->getSwordUsername(),
                $depositPoint->getSwordPassword(),
                $depositPoint->getSwordApikey(),
            ]
        );
        $depositPoint->setId($this->getInsertId());

        $this->updateLocaleFields($depositPoint);

        return $depositPoint->getId();
    }

    /**
     * Get a list of fields for which localized data is supported
     */
    public function getLocaleFieldNames(): array
    {
        return ['name', 'description'];
    }

    /**
     * Update the localized fields for this object.
     */
    public function updateLocaleFields(DepositPoint $depositPoint): void
    {
        $this->updateDataObjectSettings(
            'deposit_point_settings',
            $depositPoint,
            ['deposit_point_id' => $depositPoint->getId()]
        );
    }

    /**
     * Update an existing deposit point.
     */
    public function updateObject(DepositPoint $depositPoint): void
    {
        $this->update(
            'UPDATE deposit_points
                SET
                    context_id = ?,
                    url = ?,
                    seq = ?,
                    type = ?,
                    sword_username = ?,
                    sword_password = ?,
                    sword_apikey = ?
            WHERE deposit_point_id = ?',
            [
                $depositPoint->getContextId(),
                $depositPoint->getSwordUrl(),
                $depositPoint->getSequence(),
                $depositPoint->getType(),
                $depositPoint->getSwordUsername(),
                $depositPoint->getSwordPassword(),
                $depositPoint->getSwordApikey(),
                $depositPoint->getId()
            ]
        );

        $this->updateLocaleFields($depositPoint);
    }

    /**
     * Check if a deposit point exists with the specified ID
     */
    public function depositPointExists(int $depositPointId, int $contextId): bool
    {
        $result = $this->retrieve(
            'SELECT COUNT(*) AS row_count FROM deposit_points WHERE deposit_point_id = ? AND context_id = ?',
            [(int) $depositPointId, (int) $contextId]
        );
        $row = $result->current();
        return $row ? (bool) $row->row_count : false;
    }

    /**
     * Delete a deposit point by ID, returning false if it doesn't belong to the given context.
     */
    public function deleteById(int $depositPointId, ?int $contextId = null): bool
    {
        if (isset($contextId) && !$this->depositPointExists($depositPointId, $contextId)) {
            return false;
        }
        $this->update(
            'DELETE FROM deposit_points WHERE deposit_point_id = ?',
            [$depositPointId]
        );
        $this->update(
            'DELETE FROM deposit_point_settings WHERE deposit_point_id = ?',
            [$depositPointId]
        );
        return true;
    }

    /**
     * Delete deposit point by context ID.
     */
    public function deleteByContextId(int $contextId): void
    {
        foreach ($this->getByContextId($contextId) as $depositPoint) {
            $this->deleteById($depositPoint->getId());
        }
    }

    /**
     * Retrieve deposit points matching a particular context ID, optionally limited to one SWORD_DEPOSIT_TYPE_* type.
     *
     * @return Generator<int,DepositPoint> Matching deposit points keyed by ID
     */
    public function getByContextId(int $contextId, ?int $type = null): Generator
    {
        $params = [(int) $contextId];
        if ($type) {
            $params[] = (int) $type;
        }
        $result = $this->retrieve(
            'SELECT * FROM deposit_points WHERE context_id = ? ' . ($type ? ' AND type = ?' : '') . ' ORDER BY seq ASC',
            $params
        );
        foreach ($result as $row) {
            yield $row->deposit_point_id => $this->_fromRow((array) $row);
        }
    }

    /**
     * Sequentially renumber deposit points in their sequence order.
     */
    public function resequenceDepositPoints(int $contextId): void
    {
        $result = $this->retrieve(
            'SELECT deposit_point_id FROM deposit_points WHERE context_id = ? ORDER BY seq',
            [$contextId]
        );
        $i = 1;
        foreach ($result as $row) {
            $this->update(
                'UPDATE deposit_points SET seq = ? WHERE deposit_point_id = ?',
                [$i, $row->deposit_point_id]
            );
            $i++;
        }
    }
}
