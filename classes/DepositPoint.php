<?php

/**
 * @file classes/DepositPoint.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DepositPoint
 *
 * @brief Deposit point entity.
 */

namespace APP\plugins\generic\sword\classes;

use PKP\core\DataObject;

class DepositPoint extends DataObject
{
    /**
     * Get the context ID of the deposit point.
     */
    public function getContextId(): int
    {
        return $this->getData('contextId');
    }

    /**
     * Set the journal ID of the deposit point.
     */
    public function setContextId(int $contextId): void
    {
        $this->setData('contextId', $contextId);
    }

    /**
     * Get deposit point display sequence.
     */
    public function getSequence(): float
    {
        return $this->getData('seq');
    }

    /**
     * Set deposit point display sequence
     */
    public function setSequence(float $seq): void
    {
        $this->setData('seq', $seq);
    }

    /**
     * Get the localized name
     */
    public function getLocalizedName(): ?string
    {
        return $this->getLocalizedData('name');
    }

    /**
     * Get deposit point name, or all localized names if no locale is given
     */
    public function getName(?string $locale = null): string|array|null
    {
        return $this->getData('name', $locale);
    }

    /**
     * Set deposit point name
     */
    public function setName(string|array $name, ?string $locale = null): void
    {
        $this->setData('name', $name, $locale);
    }

    /**
     * Get the localized description
     */
    public function getLocalizedDescription(): ?string
    {
        return $this->getLocalizedData('description');
    }

    /**
     * Get deposit point description, or all localized descriptions if no locale is given
     */
    public function getDescription(?string $locale = null): string|array|null
    {
        return $this->getData('description', $locale);
    }

    /**
     * Set deposit point description
     */
    public function setDescription(string|array|null $description, ?string $locale = null): void
    {
        $this->setData('description', $description, $locale);
    }

    /**
     * Get SWORD username
     */
    public function getSwordUsername(): string
    {
        return $this->getData('swordUsername');
    }

    /**
     * Set SWORD username
     */
    public function setSwordUsername(string $swordUsername): void
    {
        $this->setData('swordUsername', $swordUsername);
    }

    /**
     * Get SWORD password
     */
    public function getSwordPassword(): string
    {
        return $this->getData('swordPassword');
    }

    /**
     * Set SWORD password
     */
    public function setSwordPassword(string $swordPassword): void
    {
        $this->setData('swordPassword', $swordPassword);
    }

    /**
     * Get SWORD api_key
     */
    public function getSwordApikey(): string
    {
        return $this->getData('swordApikey');
    }

    /**
     * Set SWORD api_key
     */
    public function setSwordApikey(string $swordApikey): void
    {
        $this->setData('swordApikey', $swordApikey);
    }

    /**
     * Get SWORD url
     */
    public function getSwordUrl(): string
    {
        return $this->getData('url');
    }

    /**
     * Set SWORD url
     */
    public function setSwordUrl(string $swordUrl): void
    {
        $this->setData('url', $swordUrl);
    }

    /**
     * Get deposit point type, one of the SWORD_DEPOSIT_TYPE_* constants
     */
    public function getType(): int
    {
        return $this->getData('type');
    }

    /**
     * Set deposit point type, one of the SWORD_DEPOSIT_TYPE_* constants
     */
    public function setType(int $type): void
    {
        $this->setData('type', $type);
    }
}
