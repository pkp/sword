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
use PKP\db\DAORegistry;
use PKP\file\FileManager;
use PKP\submission\Genre;
use PKP\submission\GenreDAO;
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

    /** IDs of the submission files already added to the package */
    protected array $addedSubmissionFileIds = [];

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
        if (in_array($submissionFile->getId(), $this->addedSubmissionFileIds)) {
            return;
        }
        $this->addedSubmissionFileIds[] = $submissionFile->getId();

        $file = Services::get('file')->get($submissionFile->getData('fileId'));
        $filename = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $submissionFile->getLocalizedData('name'));
        $targetFilename = $filename;
        for ($i = 2; file_exists($this->outPath . '/files/' . $targetFilename); $i++) {
            $targetFilename = "{$i}-{$filename}";
        }
        $targetFilePath = $this->outPath . '/files/' . $targetFilename;
        file_put_contents($targetFilePath, Services::get('file')->fs->read($file->path));
        $this->package->addFile($targetFilename, $file->mimetype);
    }

    /**
     * Add all galleys to the deposit package. Galleys without a file, such as remote URLs, are skipped.
     */
    public function addGalleys(): void
    {
        foreach ($this->submission->getCurrentPublication()->getData('galleys') as $galley) {
            $submissionFile = $galley->getFile();
            if ($submissionFile) {
                $this->addFile($submissionFile);
            }
        }
    }

    /**
     * Add the single most recent editorial file to the deposit package, taken from the
     * latest workflow stage that has one. Files whose genre is neither supplementary nor
     * dependent, such as the article text, are preferred. Preprints have no editorial
     * files, so the most recent preprint file is used instead. Returns true if a file was added.
     */
    public function addEditorial(): bool
    {
        $fileStages = Application::get()->getName() === 'ops'
            ? [SubmissionFile::SUBMISSION_FILE_PROOF]
            : [
                SubmissionFile::SUBMISSION_FILE_PRODUCTION_READY,
                SubmissionFile::SUBMISSION_FILE_COPYEDIT,
                SubmissionFile::SUBMISSION_FILE_REVIEW_FILE,
                SubmissionFile::SUBMISSION_FILE_SUBMISSION
            ];
        // Files are returned most recent first
        $submissionFiles = Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$this->submission->getId()])
            ->filterByFileStages($fileStages)
            ->getMany();
        $files = [];
        foreach ($submissionFiles as $submissionFile) {
            $fileStage = $submissionFile->getFileStage();
            if (!isset($files[$fileStage])) {
                $files[$fileStage] = [];
            }
            $files[$fileStage][] = $submissionFile;
        }
        /** @var GenreDAO $genreDao */
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $primaryGenreIds = array_map(
            fn (Genre $genre) => $genre->getId(),
            $genreDao->getPrimaryByContextId($this->context->getId())->toArray()
        );
        $primaryFile = $anyFile = null;
        foreach ($fileStages as $subFileStage) {
            foreach ($files[$subFileStage] ?? [] as $submissionFile) {
                $anyFile ??= $submissionFile;
                if (in_array($submissionFile->getData('genreId'), $primaryGenreIds)) {
                    $primaryFile = $submissionFile;
                    break 2;
                }
            }
        }
        $editorialFile = $primaryFile ?? $anyFile;
        if (!$editorialFile) {
            return false;
        }
        $this->addFile($editorialFile);
        return true;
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
