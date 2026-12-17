<?php

/**
 * @file classes/DepositPoint.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DepositPoint
 * @brief Deposit point entity.
 */

namespace APP\plugins\generic\sword\classes;

use PKP\core\DataObject;

class DepositPoint extends DataObject
{
    /**
     * Get the context ID of the deposit point.
     * @return int
     */
    public function getContextId()
    {
        return $this->getData('contextId');
    }

    /**
     * Set the journal ID of the deposit point.
     * @param $contextId int
     */
    public function setContextId($contextId)
    {
        $this->setData('contextId', $contextId);
    }

    /**
     * Get deposit point display sequence.
     * @return float
     */
    public function getSequence()
    {
        return $this->getData('seq');
    }

    /**
     * Set deposit point display sequence
     * @param $seq float
     */
    public function setSequence($seq)
    {
        $this->setData('seq', $seq);
    }

    /**
     * Get the localized name
     * @return string
     */
    public function getLocalizedName()
    {
        return $this->getLocalizedData('name');
    }

    /**
     * Get deposit point name
     * @param $locale string
     * @return string
     */
    public function getName($locale)
    {
        return $this->getData('name', $locale);
    }

    /**
     * Set deposit point name
     * @param $name string
     * @param $locale string?
     */
    public function setName($name, $locale = null)
    {
        $this->setData('name', $name, $locale);
    }

    /**
     * Get the localized description
     * @return string
     */
    public function getLocalizedDescription()
    {
        return $this->getLocalizedData('description');
    }

    /**
     * Get deposit point description
     * @param $locale string
     * @return string
     */
    public function getDescription($locale)
    {
        return $this->getData('description', $locale);
    }

    /**
     * Set deposit point description
     * @param $title string
     * @param $locale string?
     */
    public function setDescription($description, $locale = null)
    {
        $this->setData('description', $description, $locale);
    }

    /**
     * Get SWORD username
     * @return string
     */
    public function getSwordUsername()
    {
        return $this->getData('swordUsername');
    }

    /**
     * Set SWORD username
     * @param $swordUsername string
     */
    public function setSwordUsername($swordUsername)
    {
        $this->setData('swordUsername', $swordUsername);
    }

    /**
     * Get SWORD password
     * @return string
     */
    public function getSwordPassword()
    {
        return $this->getData('swordPassword');
    }

    /**
     * Set SWORD password
     * @param $swordPassword
     */
    public function setSwordPassword($swordPassword)
    {
        $this->setData('swordPassword', $swordPassword);
    }

    /**
     * Get SWORD api_key
     * @return string
     */
    public function getSwordApikey()
    {
        return $this->getData('swordApikey');
    }

    /**
     * Set SWORD api_key
     * @param $swordApikey string
     */
    public function setSwordApikey($swordApikey)
    {
        $this->setData('swordApikey', $swordApikey);
    }

    /**
     * Get SWORD url
     * @return string
     */
    public function getSwordUrl()
    {
        return $this->getData('url');
    }

    /**
     * Set SWORD url
     * @param $swordUrl string
     */
    public function setSwordUrl($swordUrl)
    {
        $this->setData('url', $swordUrl);
    }

    /**
     * Get deposit point type
     * @return int SWORD_DEPOSIT_TYPE_...
     */
    public function getType()
    {
        return $this->getData('type');
    }

    /**
     * Set deposit point type
     * @param $type int SWORD_DEPOSIT_TYPE_...
     */
    public function setType($type)
    {
        $this->setData('type', $type);
    }
}
