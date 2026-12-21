<?php

/**
 * @file SwordHandler.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class SwordHandler
 *
 * @brief Handles request for sword plugin.
 */

namespace APP\plugins\generic\sword;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\notification\Notification;
use APP\notification\NotificationManager;
use APP\plugins\generic\sword\classes\DepositPointDAO;
use APP\plugins\generic\sword\classes\DepositPointsHelper;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use PKP\db\DAORegistry;
use PKP\plugins\PluginRegistry;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\stageAssignment\StageAssignment;

class SwordHandler extends Handler
{
    /** @var SwordPlugin Sword plugin */
    protected $parentPlugin = null;

    /**
     * Constructor
     */
    public function __construct()
    {
        parent::__construct();
        // set reference to markup plugin
        $this->parentPlugin = PluginRegistry::getPlugin('generic', 'swordplugin');
        $this->addRoleAssignment(
            [Role::ROLE_ID_MANAGER],
            ['performManagerOnlyDeposit']
        );
        $this->addRoleAssignment(
            [Role::ROLE_ID_MANAGER, Role::ROLE_ID_AUTHOR],
            ['index', 'depositPoints']
        );
    }

    /**
     * @copydoc PKPHandler::authorize()
     */
    public function authorize($request, &$args, $roleAssignments): bool
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * Get reference to the sword plugin
     */
    public function getSwordPlugin(): SwordPlugin
    {
        return $this->parentPlugin;
    }

    /**
     * Returns deposit point details
     */
    public function depositPoints(array $args, PKPRequest $request): JSONMessage
    {
        $context = $request->getContext();
        $depositPointId = $request->getUserVar('depositPointId');
        /** @var DepositPointDAO $depositPointDao */
        $depositPointDao = DAORegistry::getDAO('DepositPointDAO');
        $depositPoint = $depositPointDao->getById((int) $depositPointId, $context->getId());
        if (!$depositPoint) {
            return new JSONMessage(false);
        }

        $isManager = Validation::isAuthorized(Role::ROLE_ID_MANAGER, $context->getId());
        if (!$isManager && $depositPoint->getType() != SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION) {
            return new JSONMessage(false);
        }

        $collections = DepositPointsHelper::loadCollectionsFromServer(
            $depositPoint->getSwordUrl(),
            $depositPoint->getSwordUsername() ?: $request->getUserVar('username'),
            $depositPoint->getSwordPassword() ?: $request->getUserVar('password'),
            $depositPoint->getSwordApikey()
        );
        return new JSONMessage(true, [
            'username' => $isManager ? $depositPoint->getSwordUsername() : null,
            'password' => SWORD_PASSWORD_SLUG,
            'apikey' => $isManager ? $depositPoint->getSwordApikey() : null,
            'depositPoints' => $collections,
        ]);
    }

    /**
     * Displays the author deposit page
     *
     * @param array $args
     * @param PKPRequest $request
     */
    public function index($args, $request): void
    {
        $context = $request->getContext();
        $user = $request->getUser();
        $submissionId = (int) array_shift($args);
        $save = array_shift($args) == 'save';

        $submission = Repo::submission()->get($submissionId);

        if (
            !$submission || !$user || !$context ||
            ($submission->getData('contextId') != $context->getId())
        ) {
            $request->redirect(null, 'index');
        }

        $userCanDeposit = StageAssignment::withSubmissionIds([$submission->getId()])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->withUserId($user->getId())
            ->exists();

        if (!$userCanDeposit) {
            $request->redirect(null, 'index');
        }

        $swordPlugin = $this->getSwordPlugin();
        $authorDepositForm = new AuthorDepositForm($swordPlugin, $context, $submission);

        if ($save) {
            $authorDepositForm->readInputData();
            if ($authorDepositForm->validate()) {
                try {
                    $templateMgr = TemplateManager::getManager($request);
                    $results = $errors = [];
                    /** @var DepositPointDAO $depositPointDao */
                    $depositPointDao = DAORegistry::getDAO('DepositPointDAO');
                    foreach ($authorDepositForm->execute($request) as $result) {
                        $depositPoint = $result['depositPointId']
                            ? $depositPointDao->getById($result['depositPointId'], $context->getId())
                            : null;
                        if ($result['error'] !== null) {
                            $errors[] = [
                                'url' => $result['url'],
                                'depositPoint' => $depositPoint,
                                'message' => $result['error'],
                            ];
                            continue;
                        }
                        $response = $result['response'];
                        $results[] = [
                            'url' => $result['url'],
                            'depositPoint' => $depositPoint,
                            'itemTitle' => $response->sac_title,
                            'treatment' => $response->sac_treatment,
                            'alternateLink' => $this->parentPlugin->getAlternateLink($response->sac_xml),
                        ];
                    }
                    $templateMgr->assign([
                        'results' => $results,
                        'errors' => $errors,
                    ]);
                    $templateMgr->display($this->parentPlugin->getTemplateResource('results.tpl'));
                    return;
                } catch (\Exception $e) {
                    $notificationManager = new NotificationManager();
                    $notificationManager->createTrivialNotification(
                        $user->getId(),
                        Notification::NOTIFICATION_TYPE_ERROR,
                        ['contents' => __('plugins.importexport.sword.depositFailed') . ': ' . $e->getMessage()]
                    );
                    error_log($e->getTraceAsString());
                }
            }
        } else {
            $authorDepositForm->initData();
        }
        $authorDepositForm->display($request);
    }
}
