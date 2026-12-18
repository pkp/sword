<?php

/**
* @file AuthorDepositForm.php
*
* Copyright (c) 2003-2026 Simon Fraser University
* Copyright (c) 2003-2026 John Willinsky
* Distributed under the GNU GPL v3. For full terms see the file LICENSE.
*
* @class AuthorDepositForm
*
* @brief Form to perform an author's SWORD deposit(s)
*/

namespace APP\plugins\generic\sword;

use APP\plugins\generic\sword\classes\DepositPointDAO;
use APP\plugins\generic\sword\classes\DepositPointsHelper;
use APP\plugins\generic\sword\classes\PKPSwordDeposit;
use APP\submission\Submission;
use APP\template\TemplateManager;
use PKP\context\Context;
use PKP\db\DAORegistry;
use PKP\form\Form;

class AuthorDepositForm extends Form
{
    protected ?Context $context = null;
    protected ?SwordPlugin $plugin = null;
    protected ?Submission $submission = null;

    public function __construct(SwordPlugin $plugin, Context $context, Submission $submission)
    {
        $this->plugin = $plugin;
        $this->context = $context;
        $this->submission = $submission;
        parent::__construct($plugin->getTemplateResource('authorDepositForm.tpl'));
    }

    /**
     * Get reference to the sword plugin
     */
    public function getSwordPlugin(): SwordPlugin
    {
        return $this->plugin;
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData(): void
    {
        $this->readUserVars([
            'authorDepositUrl',
            'authorDepositUsername',
            'authorDepositPassword',
            'depositPoint',
        ]);
    }

    /**
     * @copydoc Form::display()
     */
    public function display($request = null, $template = null): void
    {
        $templateMgr = TemplateManager::getManager($request);
        $depositPoints = $this->getDepositableDepositPoints($this->context);
        $templateMgr->assign([
            'depositPoints' => $depositPoints,
            'submission' => $this->submission,
            'allowAuthorSpecify' => $this->getSwordPlugin()->getSetting($this->context->getId(), 'allowAuthorSpecify'),
            'pluginJavaScriptURL' => $this->plugin->getJsUrl($request),
        ]);
        parent::display($request, $template);
    }

    /**
     * Save form, depositing the submission and returning the SWORDAPPEntry responses keyed by deposit point URL.
     */
    public function execute(...$functionArgs): array
    {
        parent::execute(...$functionArgs);

        $deposit = new PKPSwordDeposit($this->submission);
        $deposit->setMetadata();
        $deposit->addEditorial();
        $deposit->createPackage();

        $responses = [];

        $allowAuthorSpecify = $this->getSwordPlugin()->getSetting($this->context->getId(), 'allowAuthorSpecify');
        $authorDepositUrl = $this->getData('authorDepositUrl');
        if (($allowAuthorSpecify) && ($authorDepositUrl != '')) {
            $responses[$this->getData('authorDepositUrl')] = $deposit->deposit(
                $this->getData('authorDepositUrl'),
                $this->getData('authorDepositUsername'),
                $this->getData('authorDepositPassword')
            );
            $deposit->cleanup();
        }

        $url = '';
        $depositPoints = $this->getData('depositPoint');
        $depositableDepositPoints = $this->getDepositableDepositPoints($this->context);
        foreach ($depositableDepositPoints as $key => $depositPoint) {
            if (!isset($depositPoints[$key]['enabled'])) {
                continue;
            }
            if ($depositPoint['type'] == SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION) {
                $url = $depositPoints[$key]['depositPoint'];
            } else { // SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED
                $url = $depositPoint['url'];
            }
            $responses[$depositPoint['url']] = $deposit->deposit(
                $url,
                $depositPoint['username'] ?: $depositPoints[$key]['username'],
                $depositPoint['password'] ?: $depositPoints[$key]['password'],
                $depositPoint['apikey']
            );
            $deposit->cleanup();
        }
        return $responses;
    }

    /**
     * Build a list of collections available for deposit points of type SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION
     */
    protected function getDepositableDepositPoints(Context $context): array
    {
        $list = [];
        /** @var DepositPointDAO $depositPointDao */
        $depositPointDao = DAORegistry::getDAO('DepositPointDAO');
        $depositPoints = $depositPointDao->getByContextId($context->getId());
        foreach ($depositPoints as $depositPoint) {
            if (!in_array($depositPoint->getType(), [SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION, SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED])) {
                continue;
            }

            $list[$depositPoint->getId()] = [
                'name' => $depositPoint->getLocalizedName(),
                'description' => $depositPoint->getLocalizedDescription(),
                'url' => $depositPoint->getSwordUrl(),
                'type' => $depositPoint->getType(),
                'username' => $depositPoint->getSwordUsername(),
                'password' => $depositPoint->getSwordPassword(),
                'apikey' => $depositPoint->getSwordApikey(),
            ];
            if ($depositPoint->getType() == SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION) {
                $collections = DepositPointsHelper::loadCollectionsFromServer(
                    $depositPoint->getSwordUrl(),
                    $depositPoint->getSwordUsername(),
                    $depositPoint->getSwordPassword(),
                    $depositPoint->getSwordApikey()
                );
                $list[$depositPoint->getId()]['depositPoints'] = $collections;
            }
        }
        return $list;
    }
}
