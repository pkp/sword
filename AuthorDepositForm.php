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
use Exception;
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
     * Save form, depositing the submission in each selected repository. Returns one result per
     * repository, with the deposit point ID (null for an author-specified URL), the URL, and either
     * the SWORDAPPEntry response or an error message, so that a failure doesn't hide the other deposits.
     */
    public function execute(...$functionArgs): array
    {
        parent::execute(...$functionArgs);

        $destinations = [];
        $allowAuthorSpecify = $this->getSwordPlugin()->getSetting($this->context->getId(), 'allowAuthorSpecify');
        $authorDepositUrl = (string) $this->getData('authorDepositUrl');
        if (($allowAuthorSpecify) && ($authorDepositUrl != '')) {
            $destinations[] = [
                'depositPointId' => null,
                'url' => $authorDepositUrl,
                'username' => (string) $this->getData('authorDepositUsername'),
                'password' => (string) $this->getData('authorDepositPassword'),
                'apikey' => null,
            ];
        }

        $depositPoints = $this->getData('depositPoint');
        foreach ($this->getDepositableDepositPoints($this->context) as $key => $depositPoint) {
            if (!isset($depositPoints[$key]['enabled'])) {
                continue;
            }
            $destinations[] = [
                'depositPointId' => $key,
                'url' => $depositPoint['type'] == SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION
                    ? (string) ($depositPoints[$key]['depositPoint'] ?? '')
                    : $depositPoint['url'],
                'username' => $depositPoint['username'] ?: (string) ($depositPoints[$key]['username'] ?? ''),
                'password' => $depositPoint['password'] ?: (string) ($depositPoints[$key]['password'] ?? ''),
                'apikey' => $depositPoint['apikey'],
            ];
        }

        $deposit = new PKPSwordDeposit($this->submission);
        $results = [];
        try {
            $deposit->setMetadata();
            $deposit->addEditorial();
            $deposit->createPackage();
            foreach ($destinations as $destination) {
                $result = [
                    'depositPointId' => $destination['depositPointId'],
                    'url' => $destination['url'],
                    'response' => null,
                    'error' => null,
                ];
                try {
                    $result['response'] = $deposit->deposit(
                        $destination['url'],
                        $destination['username'],
                        $destination['password'],
                        $destination['apikey']
                    );
                } catch (Exception $e) {
                    $result['error'] = $e->getMessage();
                }
                $results[] = $result;
            }
        } finally {
            $deposit->cleanup();
        }
        return $results;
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
