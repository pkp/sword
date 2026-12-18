<?php

/**
 * @file classes/PKPSwordDeposit.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PKPSwordDeposit
 *
 * @ingroup plugins_generic_sword_classes
 *
 * @brief Class providing a SWORD deposit wrapper for submissions
 */

namespace APP\plugins\generic\sword\classes;

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use APP\issue\Issue;
use APP\section\Section;
use APP\submission\Submission;
use Exception;
use PKP\context\Context;
use PKP\file\FileManager;
use PKP\submissionFile\SubmissionFile;

require_once __DIR__ . '/../libs/swordappv2/swordappclient.php';

class PKPSwordDeposit
{
    protected ?PKPPackagerMetsSwap $package = null;

    /** Complete path and directory name to use for package creation files */
    protected string|null|false $outPath = null;

    protected ?Context $context = null;
    protected ?Section $section = null;
    protected ?Issue $issue = null;
    protected ?Submission $submission = null;

    /**
     * Constructor.
     * Create a SWORD deposit object for a submission
     */
    public function __construct(Submission $submission)
    {
        $this->submission = $submission;

        // Create a directory for deposit contents
        $this->outPath = tempnam('/tmp', 'sword');
        unlink($this->outPath);
        mkdir($this->outPath);
        mkdir($this->outPath . '/files');

        // Create a package
        $this->package = new PKPPackagerMetsSwap(
            $this->outPath,
            'files',
            $this->outPath,
            'deposit.zip'
        );

        $application = Application::get();
        $publication = $submission->getCurrentPublication();

        $this->context = $application->getContextDao()->getById($submission->getData('contextId'));

        $this->section = Repo::section()->get($publication->getData('sectionId'));

        if ($application->getName() === 'ojs2') {
            $issueId = $publication->getData('issueId');
            if ($issueId) {
                $this->issue = Repo::issue()->get($issueId);
            }
        }
    }

    /**
     * Register the article's metadata with the SWORD deposit.
     */
    public function setMetadata(): void
    {
        $publication = $this->submission->getCurrentPublication();
        $pubLocale = $publication->getData('locale');
        $this->package->setCustodian($this->context->getContactName());
        $this->package->setTitle(html_entity_decode($publication->getLocalizedTitle($pubLocale), ENT_QUOTES, 'UTF-8'));
        $this->package->setAbstract(html_entity_decode(strip_tags($publication->getLocalizedData('abstract', $pubLocale)), ENT_QUOTES, 'UTF-8'));
        $this->package->setType($this->section->getLocalizedIdentifyType());
        foreach ($publication->getData('authors') as $author) {
            $creator = $author->getFullName(true);
            $affiliation = $author->getLocalizedAffiliationNamesAsString($pubLocale);
            if (!empty($affiliation)) {
                $creator .= "; {$affiliation}";
            }
            $this->package->addCreator($creator);
            $this->package->sac_name_records[] = [
                'family' => $author->getFamilyName($publication->getData('locale')),
                'given' => $author->getGivenName($publication->getData('locale')),
                'email' => $author->getEmail(),
                'primary_contact' => ($author->getId() === $publication->getData('primaryContactId'))
            ];
        }
    }

    /**
     * Add a file to a package. Used internally.
     */
    public function addFile(SubmissionFile $submissionFile): void
    {
        $file = Services::get('file')->get($submissionFile->getData('fileId'));
        $targetFilename = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $submissionFile->getLocalizedData('name'));
        $targetFilePath = $this->outPath . '/files/' . $targetFilename;
        file_put_contents($targetFilePath, Services::get('file')->fs->read($file->path));
        $this->package->addFile($targetFilename, $file->mimetype);
    }

    /**
     * Add all article galleys to the deposit package.
     */
    public function addGalleys(): void
    {
        foreach ($this->submission->getCurrentPublication()->getData('galleys') as $galley) {
            $this->addFile($galley->getFile());
        }
    }

    /**
     * Add the single most recent editorial file to the deposit package.
     * Returns true if a file was added.
     */
    public function addEditorial(): bool
    {
        $fileStages = [
            SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
            SubmissionFile::SUBMISSION_FILE_COPYEDIT,
            SubmissionFile::SUBMISSION_FILE_REVIEW_FILE,
            SubmissionFile::SUBMISSION_FILE_SUBMISSION
        ];
        $submissionFiles = iterator_to_array(Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$this->submission->getId()])
            ->filterByFileStages($fileStages)
            ->getMany());
        // getBySubmission orders results by id ASC, let's reverse the array to have recent files first
        $submissionFiles = array_reverse($submissionFiles, true);
        $files = [];
        foreach ($submissionFiles as $submissionFile) {
            $fileStage = $submissionFile->getFileStage();
            if (!isset($files[$fileStage])) {
                $files[$fileStage] = [];
            }
            $files[$fileStage][] = $submissionFile;
        }
        // Move through stages in reverse order and try to use them.
        $mostRecentEditorialFile = null;
        foreach ($fileStages as $subFileStage) {
            if (isset($files[$subFileStage])) {
                $mostRecentEditorialFile = array_shift($files[$subFileStage]);
                $this->addFile($mostRecentEditorialFile);
                return true;
            }
        }
        return false;
    }

    /**
     * Build the package.
     */
    public function createPackage(): void
    {
        $this->package->create();
    }

    /**
     * Deposit the package.
     *
     * @param string $username SWORD deposit username (i.e. email address for DSPACE)
     *
     * @throws Exception
     */
    public function deposit(string $url, string $username, string $password, ?string $apikey = null): \SWORDAPPEntry
    {
        if (!preg_match('/^http(s)?:\/\/.+/', $url)) {
            throw new Exception(__('plugins.generic.sword.badDepositPointUrl'));
        }
        $clientOpts = $apikey ? [CURLOPT_HTTPHEADER => ['X-Ojs-Sword-Api-Token:' . $apikey]] : [];
        $client = new \SWORDAPPClient($clientOpts);
        $response = $client->deposit(
            $url,
            $username,
            $password,
            '',
            $this->outPath . '/deposit.zip',
            'http://purl.org/net/sword/package/METSDSpaceSIP',
            'application/zip'
        );
        if ($response->sac_status > 299) {
            throw new Exception("Status: {$response->sac_status} , summary: {$response->sac_summary}");
        }

        return $response;
    }

    /**
     * Clean up after a deposit, i.e. removing all created files.
     */
    public function cleanup(): void
    {
        $fileManager = new FileManager();
        $fileManager->rmtree($this->outPath);
    }
}
