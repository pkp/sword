<?php

/**
 * @file SwordSettingsTabHandler.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class SwordSettingsTabHandler
 * @brief Responds to requests for SWORD settings page
 */

namespace APP\plugins\generic\sword;

use APP\handler\Handler;
use APP\notification\Notification;
use APP\notification\NotificationManager;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\core\PKPRequest;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\Role;

class SwordSettingsTabHandler extends Handler
{
    /** @var SwordPlugin Reference to SWORD plugin */
    protected $_plugin = null;

    /**
     * Constructor
     */
    public function __construct(SwordPlugin $plugin)
    {
        parent::__construct();

        $this->_plugin = $plugin;

        $this->addRoleAssignment(
            [Role::ROLE_ID_MANAGER],
            ['swordSettings']
        );
    }

    /**
     * @copydoc PKPHandler::authorize()
     */
    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * SWORD plugin settings page
     * @param $args array
     * @param $request PKPRequest
     *
     * @return JSONMessage
     */
    public function swordSettings($args, $request)
    {
        $context = $request->getContext();
        $templateMgr = TemplateManager::getManager($request);

        $form = new SwordSettingsForm($this->_plugin, $context);
        if ($request->getUserVar('save')) {
            $form->readInputData();
            if ($form->validate()) {
                $form->execute();
                $notificationManager = new NotificationManager();
                $notificationManager->createTrivialNotification(
                    $request->getUser()->getId(),
                    Notification::NOTIFICATION_TYPE_SUCCESS,
                    array('contents' => __('plugins.generic.sword.settings.saved'))
                );
            }
        } else {
            $form->initData();
        }
        return new JSONMessage(true, $form->fetch($request));
    }
}
