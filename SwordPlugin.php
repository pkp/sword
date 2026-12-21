<?php

/**
 * @file SwordPlugin.php
 *
 * Copyright (c) 2013-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class SwordPlugin
 *
 * @brief SWORD deposit plugin class
 */

namespace APP\plugins\generic\sword;

use APP\core\Application;
use APP\facades\Repo;
use APP\notification\Notification;
use APP\notification\NotificationManager;
use APP\plugins\generic\sword\classes\DepositPointDAO;
use APP\plugins\generic\sword\classes\PKPSwordDeposit;
use APP\plugins\generic\sword\classes\SwordSchemaMigration;
use APP\plugins\generic\sword\controllers\grid\SwordDepositPointsGridHandler;
use APP\submission\Submission;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PKP\core\PKPRequest;
use PKP\core\Registry;
use PKP\db\DAORegistry;
use PKP\decision\types\Accept;
use PKP\decision\types\SkipExternalReview;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\observers\events\DecisionAdded;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;

define('SWORD_DEPOSIT_TYPE_AUTOMATIC', 1);
define('SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION', 2);
define('SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED', 3);
define('SWORD_DEPOSIT_TYPE_MANAGER', 4);

define('SWORD_PASSWORD_SLUG', '******');

class SwordPlugin extends GenericPlugin
{
    /**
     * @copydoc Plugin::register()
     */
    public function register($category, $path, $mainContextId = null)
    {
        if (parent::register($category, $path, $mainContextId)) {
            Hook::add('PluginRegistry::loadCategory', [&$this, 'callbackLoadCategory']);
            if ($this->getEnabled()) {
                $depositPointDao = new DepositPointDAO();
                DAORegistry::registerDao('DepositPointDAO', $depositPointDao);

                Hook::add('TemplateManager::display', [$this, 'callbackDisplayTemplate']);

                Hook::add('LoadHandler', [$this, 'callbackSwordLoadHandler']);
                Hook::add('Template::Settings::website', [$this, 'callbackSettingsTab']);
                Hook::add('LoadComponentHandler', [$this, 'setupGridHandler']);
                Event::listen(DecisionAdded::class, [$this, 'callbackAuthorDeposits']);
                Hook::add('Mailer::Mailables', [$this, 'addMailable']);

                // Preprints have no accept decision, so they are deposited when posted
                if (Application::get()->getName() === 'ops') {
                    Hook::add('Publication::publish', [$this, 'callbackPublish']);
                }

                // Extend the submission schema to include the SWORD statement IRI
                Hook::add('Schema::get::submission', function ($hookName, $args) {
                    $schema = &$args[0];

                    $schema->properties->swordStatementIri = (object)[
                        'type' => 'string',
                        'apiSummary' => false,
                        'validation' => ['nullable']
                    ];
                });
            }
            return true;
        }
        return false;
    }

    public function callbackDisplayTemplate($hookName, $args): false
    {
        $templateMgr = $args[0];
        $template = $args[1];
        if ($template == 'authorDashboard/authorDashboard.tpl') { // FIXME: THIS NO LONGER APPLIES FOR 3.5.0 OR NEWER!
            $request = Application::get()->getRequest();
            $journal = $request->getContext();
            $submission = $templateMgr->getTemplateVars('submission');
            $publication = $submission->getCurrentPublication();
            if ($this->getSetting($journal->getId(), 'showDepositButton') && ($publication->getData('status') == Submission::STATUS_PUBLISHED || !$this->getSetting($journal->getId(), 'showDepositButtonPublishedOnly'))) {
                $templateMgr->registerFilter('output', [$this, 'authorDashboardFilter']);
            }
        }

        return false;
    }

    public function authorDashboardFilter($output, $templateMgr)
    {
        if (
            str_contains($output, '<div class="pkpWorkflow">')
            && preg_match_all('/<\/pkp-header>/', $output, $matches, PREG_OFFSET_CAPTURE)
        ) {
            $match = $matches[0][1];
            $index = $match[1];
            $request = & Registry::get('request');
            $headerAddition = '<form action="' . $request->url(null, 'sword', 'index', $request->getRequestedArgs()) . '"><button class="pkpButton">' . __('plugins.importexport.sword.deposit') . '</button></form>';
            $output = substr($output, 0, $index) . $headerAddition . substr($output, $index);
            $templateMgr->unregisterFilter('output', [$this, 'authorDashboardFilter']);
        }
        return $output;
    }

    /**
     * Performs automatic deposit on publication
     */
    public function callbackPublish(string $hookName, array $args): bool
    {
        $newPublication = & $args[0];

        if ($newPublication->getData('status') != Submission::STATUS_PUBLISHED) {
            return false;
        }
        $submission = Repo::submission()->get($newPublication->getData('submissionId'));

        $this->performAutomaticDeposits($submission);
        return false;
    }

    /**
     * Performs automatic deposit when a submission is accepted, with or without review
     */
    public function callbackAuthorDeposits(DecisionAdded $event): void
    {
        if (!($event->decisionType instanceof Accept) && !($event->decisionType instanceof SkipExternalReview)) {
            return;
        }

        $this->performAutomaticDeposits($event->submission);
    }

    /**
     * Performs automatic deposits and mails authors
     */
    public function performAutomaticDeposits(Submission $submission): void
    {
        // Perform Automatic deposits
        $request = Registry::get('request');
        $user = $request->getUser();
        $context = $request->getContext();
        $depositPointDao = DAORegistry::getDAO('DepositPointDAO');
        $depositPoints = $depositPointDao->getByContextId($context->getId());
        $sendDepositNotification = $this->getSetting($context->getId(), 'allowAuthorSpecify');
        $notificationMgr = new NotificationManager();
        foreach ($depositPoints as $depositPoint) {
            $depositType = $depositPoint->getType();
            if (
                ($depositType == SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION)
                || $depositType == SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED
            ) {
                $sendDepositNotification = true;
            }
            if ($depositType != SWORD_DEPOSIT_TYPE_AUTOMATIC) {
                continue;
            }

            try {
                $deposit = new PKPSwordDeposit($submission);
                $deposit->setMetadata();
                $deposit->addEditorial();
                $deposit->createPackage();
                $deposit->deposit(
                    $depositPoint->getSwordUrl(),
                    $depositPoint->getSwordUsername(),
                    $depositPoint->getSwordPassword(),
                    $depositPoint->getSwordApikey()
                );
                $deposit->cleanup();

                $notificationMgr->createTrivialNotification(
                    $user->getId(),
                    Notification::NOTIFICATION_TYPE_SUCCESS,
                    [
                        'contents' => __('plugins.generic.sword.automaticDepositComplete', [
                            'itemTitle' => $submission->getCurrentPublication()->getLocalizedTitle(),
                            'repositoryName' => $depositPoint->getLocalizedName()
                        ])
                    ]
                );
            } catch (\Exception $e) {
                $notificationMgr->createTrivialNotification(
                    $user->getId(),
                    Notification::NOTIFICATION_TYPE_ERROR,
                    ['contents' => __('plugins.importexport.sword.depositFailed') . ': ' . $e->getMessage()]
                );
                error_log($e->getTraceAsString());
            }
        }

        if ($sendDepositNotification) {
            $submissionAuthors = StageAssignment::withSubmissionIds([$submission->getId()])
                ->withRoleIds([Role::ROLE_ID_AUTHOR])
                ->get()
                ->pluck('user_id')
                ->unique()
                ->all();

            foreach ($submissionAuthors as $userId) {
                $submittingUser = Repo::user()->get($userId);
                $contactName = $context->getSetting('contactName');
                $contactEmail = $context->getSetting('contactEmail');

                $mail = Repo::emailTemplate()->getByKey($context->getId(), 'SWORD_DEPOSIT_NOTIFICATION');
                if ($mail) {
                    $mailable = new SwordDepositNotification($context, $submission);
                    $mailable->from($contactEmail, $contactName)
                        ->recipients([$submittingUser])
                        ->subject($mail->getLocalizedData('subject'))
                        ->body($mail->getLocalizedData('body'));

                    Mail::send($mailable);
                } else {
                    error_log('Cannot send SWORD_DEPOSIT_NOTIFICATION; template does not exist.');
                }
            }
        }
    }

    /**
     * Add the deposit notification email to the mailables, so it can be edited in the workflow email settings
     */
    public function addMailable(string $hookName, array $args): bool
    {
        $args[0]->push(SwordDepositNotification::class);
        return false;
    }

    /**
     * @copydoc PluginRegistry::loadCategory()
     */
    public function callbackLoadCategory($hookName, $args): false
    {
        $category = & $args[0];
        $plugins = & $args[1];
        if ($category == 'importexport') {
            $importExportPlugin = new SwordImportExportPlugin($this);
            $plugins[$importExportPlugin->getSeq()][$importExportPlugin->getPluginPath()] = & $importExportPlugin;
        }
        return false;
    }

    /**
     * @see PKPPageRouter::route()
     */
    public function callbackSwordLoadHandler($hookName, $args): bool
    {
        // Check the page.
        $page = $args[0];
        $op = $args[1];
        $handler = & $args[3];

        if ($page === 'sword' && $op == 'swordSettings') { // settings tab
            $handler = new SwordSettingsTabHandler($this);
            return true;
        } elseif ($page === 'sword' && in_array($op, ['depositPoints', 'performManagerOnlyDeposit', 'index'])) {
            $handler = new SwordHandler();
            return true;
        }
        return false;
    }

    /**
     * Extend the website settings tabs to include sword settings
     */
    public function callbackSettingsTab(string $hookName, array $args): bool
    {
        $output = & $args[2];
        $request = & Registry::get('request');
        $templateMgr = TemplateManager::getManager($request);
        $dispatcher = $request->getDispatcher();
        $templateMgr->assign(['sourceUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'sword', 'swordSettings')]);
        $output .= $templateMgr->fetch($this->getTemplateResource('swordSettingsTab.tpl'));
        return false;
    }

    /**
     * Permit requests to SWORD deposit points grid handler
     */
    public function setupGridHandler(string $hookName, array $params): bool
    {
        $component = $params[0];
        $componentInstance = & $params[2];
        if ($component == 'plugins.generic.sword.controllers.grid.SwordDepositPointsGridHandler') {
            $componentInstance = new SwordDepositPointsGridHandler($this);
            return true;
        }
        return false;
    }

    /**
     * Get the display name of this plugin
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.sword.displayName');
    }

    /**
     * Get the description of this plugin
     */
    public function getDescription(): string
    {
        return __('plugins.generic.sword.description');
    }

    /**
     * @see Plugin::getActions()
     */
    public function getActions($request, $verb)
    {
        $dispatcher = $request->getDispatcher();
        return array_merge(
            // Settings
            $this->getEnabled() ? [
                new LinkAction(
                    'swordSettings',
                    new RedirectAction($dispatcher->url(
                        $request,
                        Application::ROUTE_PAGE,
                        null,
                        'management',
                        'settings',
                        ['website'],
                        ['uid' => uniqid()],
                        'swordSettings'
                    )),
                    __('manager.plugins.settings'),
                    null
                ),
            ] : [],
            parent::getActions($request, $verb)
        );
    }

    /**
     * Get the public URL of the plugin's JS directory
     */
    public function getJsUrl(PKPRequest $request): string
    {
        return $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js';
    }

    public function getTypeMap(): array
    {
        return [
            SWORD_DEPOSIT_TYPE_AUTOMATIC => __('plugins.generic.sword.depositPoints.type.automatic'),
            SWORD_DEPOSIT_TYPE_OPTIONAL_SELECTION => __('plugins.generic.sword.depositPoints.type.optionalSelection'),
            SWORD_DEPOSIT_TYPE_OPTIONAL_FIXED => __('plugins.generic.sword.depositPoints.type.optionalFixed'),
            SWORD_DEPOSIT_TYPE_MANAGER => __('plugins.generic.sword.depositPoints.type.manager'),
        ];
    }

    /**
     * @copydoc PKPPlugin::getInstallMigration()
     */
    public function getInstallMigration(): SwordSchemaMigration
    {
        return new SwordSchemaMigration();
    }

    /**
     * @see PKPPlugin::getInstallEmailTemplatesFile()
     */
    public function getInstallEmailTemplatesFile(): string
    {
        return ($this->getPluginPath() . '/emailTemplates.xml');
    }

    /**
     * Given SWORD deposit receipt XML, find the atom:link@rel="alternate" and return its value.
     */
    public function getAlternateLink(string $xml): ?string
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $xpath = new \DOMXpath($doc);
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $elements = $xpath->query('//atom:link[@rel="alternate"]/@href');
        foreach ($elements as $element) {
            return $element->value;
        }
        return null;
    }
}
