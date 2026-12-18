<?php

/**
 * @file SwordSettingsForm.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class SwordSettingsForm
 *
 * @brief Form for SWORD plugin settings
 */

namespace APP\plugins\generic\sword;

use APP\template\TemplateManager;
use PKP\context\Context;
use PKP\form\Form;

class SwordSettingsForm extends Form
{
    protected ?Context $context = null;
    protected ?SwordPlugin $plugin = null;

    /**
     * Constructor
     */
    public function __construct(SwordPlugin $plugin, Context $context)
    {
        $this->plugin = $plugin;
        $this->context = $context;
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));
    }

    /**
     * Initialize plugin settings form
     */
    public function initData(): void
    {
        $this->setData('allowAuthorSpecify', $this->plugin->getSetting($this->context->getId(), 'allowAuthorSpecify'));
        $this->setData('showDepositButton', $this->plugin->getSetting($this->context->getId(), 'showDepositButton'));
        $this->setData('showDepositButtonPublishedOnly', $this->plugin->getSetting($this->context->getId(), 'showDepositButtonPublishedOnly'));
    }

    /**
     * Assign form data to user-submitted data
     */
    public function readInputData(): void
    {
        $this->readUserVars(['allowAuthorSpecify', 'showDepositButton', 'showDepositButtonPublishedOnly']);
    }

    /**
     * @copydoc Form::fetch()
     */
    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('pluginJavaScriptURL', $this->plugin->getJsUrl($request));
        return parent::fetch($request, $template, $display);
    }

    /**
     * Save form.
     */
    public function execute(...$functionArgs)
    {
        $allowAuthorSpecify = intval($this->getData('allowAuthorSpecify'));
        $this->plugin->updateSetting($this->context->getId(), 'allowAuthorSpecify', $allowAuthorSpecify);

        $showDepositButton = intval($this->getData('showDepositButton'));
        $this->plugin->updateSetting($this->context->getId(), 'showDepositButton', $showDepositButton);

        $showDepositButtonPublishedOnly = intval($this->getData('showDepositButtonPublishedOnly'));
        $this->plugin->updateSetting($this->context->getId(), 'showDepositButtonPublishedOnly', $showDepositButtonPublishedOnly);

        parent::execute(...$functionArgs);
    }
}
