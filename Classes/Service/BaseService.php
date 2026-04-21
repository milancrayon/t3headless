<?php
namespace Crayon\T3headless\Service;

use Crayon\T3headless\Domain\Repository\ElementsRepository;
use Crayon\T3headless\Domain\Repository\ThemeconfigRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Doctrine\DBAL\Exception\TableNotFoundException;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Resource\FileCollectionRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Fluid\View\TemplatePaths;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Core\Environment;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\LinkHandling\LinkService;

/**
 * @extensionScannerIgnoreFile
 */
class BaseService
{
    public function versionAction()
    {
        $typoversion = GeneralUtility::makeInstance(Typo3Version::class);
        return ['status' => 1, 'version' => $typoversion->getVersion()];
    }

    public function languagesAction($site)
    {
        $languages = [];

        foreach ($site->getLanguages() as $language) {
            $languages[] = [
                'id' => $language->getLanguageId(),
                'title' => $language->getTitle(),
                'locale' => $language->getLocale()->__toString(),
                'hreflang' => $language->getHreflang(),
                'flag' => $language->getFlagIdentifier(),
                'enabled' => $language->isEnabled(),
                'base' => (string) $language->getBase(),
            ];
        }

        return [
            'status' => 1,
            'languages' => $languages,
        ];
    }

    public function elementDatabaseAction($element)
    {
        $elementsRepository = GeneralUtility::makeInstance(ElementsRepository::class);
        if ($element['operations']) {
            if (isset($element['uid'])) {
                $dbUpdates = $elementsRepository->elementUpdate($element['operations']);
            } else if (isset($element['rmvd'])) {
                $dbUpdates = $elementsRepository->elementRemove($element['operations']);
            } else {
                $dbUpdates = $elementsRepository->elementOperations($element['operations']);
            }
            if ($dbUpdates) {
                return ['status' => 1, 'msg' => "Element Success!!"];
            } else {
                return ['status' => 0, 'msg' => "database regarding changes not perform due to some error!, please contact support."];
            }
        }
    }
    public function fetchFileDataAction($data)
    {
        $extpath = GeneralUtility::makeInstance(ExtensionManagementUtility::class)::extPath('t3headlessextend');
        if ($data['content']) {
            if (sizeof($data['content']) > 0) {
                $__datafile = [];
                $fileswritten = 0;
                foreach ($data['content'] as $key => $value) {
                    $_path = $extpath . $value['path'];
                    if (file_exists($_path)) {
                        $__datafile[$value['path']] = file_get_contents($_path);
                    } else {
                        $__datafile[$value['path']] = "";
                    }
                    $fileswritten = $fileswritten + 1;
                }
                if ($fileswritten == sizeof($data['content'])) {
                    return ['status' => 1, 'data' => $__datafile];
                }
            } else {
                return ['status' => 0, 'msg' => "Something went wrong !"];
            }
        } else {
            return ['status' => 0, 'msg' => "Something went wrong !"];
        }
    }

    public function getFileDatas($data)
    {
        $fileDatas = [];
        if (!empty($data['files'])) {
            foreach ($data['files'] as $file) {
                if (file_exists($file)) {
                    $content = file_get_contents($file);
                    $fileDatas[$file] = base64_encode($content);
                } else {
                    $fileDatas[$file] = null;
                }
            }
        }
        return ['data' => $fileDatas];
    }

    public function removeFileAction($data)
    {
        $extpath = ExtensionManagementUtility::extPath('t3headlessextend');
        if ($data['content']) {
            if (sizeof($data['content']) > 0) {
                $fileswritten = 0;
                foreach ($data['content'] as $key => $value) {
                    $_path = $extpath . $value['path'];
                    if (str_starts_with($value['path'], 'Configuration/TCA/Overrides/Elements/')) {
                        $value['path'] = str_replace(
                            'Configuration/TCA/Overrides/Elements/',
                            'Configuration/TCA/Overrides/',
                            $value['path']
                        );
                        $_path = $extpath . $value['path'];
                    }
                    if (file_exists($_path)) {
                        unlink($_path);
                    }
                    $fileswritten = $fileswritten + 1;
                }
                if ($fileswritten == sizeof($data['content'])) {
                    return ['status' => 1];
                }
            } else {
                return ['status' => 0, 'msg' => "Something went wrong !"];
            }
        } else {
            return ['status' => 0, 'msg' => "Something went wrong !"];
        }
    }

    public function fileUpdationAction($data)
    {
        if (empty($data['content'])) {
            return ['status' => 0, 'msg' => 'Something went wrong !'];
        }

        $filesWritten = 0;
        $basePath = ExtensionManagementUtility::extPath('t3headlessextend');

        foreach ($data['content'] as $value) {
            $relativePath = $value['path'];
            if ($relativePath === 'ext_tables.sql') {
                $filesWritten++;
                continue;
            }
            if ($relativePath === 'Configuration/TCA/Overrides/tt_content.php') {
                $filesWritten++;
                continue;
            }
            if ($relativePath === 'Resources/Private/Partials/Page/Lang.html') {
                $filesWritten++;
                continue;
            }
            if (str_starts_with($relativePath, 'Configuration/TCA/Overrides/Elements/')) {
                $relativePath = str_replace(
                    'Configuration/TCA/Overrides/Elements/',
                    'Configuration/TCA/Overrides/',
                    $relativePath
                );
            }
            $absoluteFilePath = $basePath . $relativePath;
            GeneralUtility::mkdir_deep(dirname($absoluteFilePath));
            if (file_put_contents($absoluteFilePath, $value['content']) !== false) {
                $filesWritten++;
            }
        }

        if ($filesWritten === count($data['content'])) {
            $cacheManager = GeneralUtility::makeInstance(
                \TYPO3\CMS\Core\Cache\CacheManager::class
            );
            $cacheManager->flushCaches();
            return ['status' => 1, 'msg' => 'Files Updated Successfully !'];
        }

        return ['status' => 0, 'msg' => 'Something went wrong !'];
    }

    public function resultAction($data, $req)
    {
        $_dataa = $req->getHeader('authentic');
        if (isset($_dataa[0])) {
            $json = base64_decode($_dataa[0]);
            $data = json_decode($json, true);
        }

        if (isset($data['table'])) {
            try {
                $table = $data['table'];
                $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);

                if (isset($data['select'])) {
                    $queryBuilder->select(...$data['select']);
                } else {
                    $queryBuilder->select("*");
                }
                $queryBuilder->from($table);
                if (isset($data['orderby'])) {
                    if (isset($data['orderby']['by']) && isset($data['orderby']['dirc'])) {
                        $queryBuilder->orderBy($data['orderby']['by'], $data['orderby']['dirc']);
                    }
                }
                if (isset($data['where'])) {
                    $_where = [];
                    $_orWhere = [];
                    if (isset($data['where']['and'])) {
                        if (sizeof($data['where']['and']) > 0) {
                            foreach ($data['where']['and'] as $key => $value) {
                                if (isset($value['exp'])) {
                                    if ($value['exp'] == "eq") {
                                        $_where[] = $queryBuilder->expr()->eq($value['field'], $queryBuilder->createNamedParameter($value['value']));
                                    }
                                    if ($value['exp'] == "neq") {
                                        $_where[] = $queryBuilder->expr()->neq($value['field'], $queryBuilder->createNamedParameter($value['value']));
                                    }
                                    if ($value['exp'] == "like") {
                                        if (isset($value['fields']) && count($value['fields']) > 0) {
                                            foreach ($value['fields'] as $ssey => $value__) {
                                                $_where[] = $queryBuilder->expr()->like($value__, $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$value['value']) . '%'));
                                            }
                                        }
                                    }
                                    if ($value['exp'] == "notlike") {
                                        if (isset($value['fields']) && count($value['fields']) > 0) {
                                            foreach ($value['fields'] as $ssey => $value__) {
                                                $_where[] = $queryBuilder->expr()->notLike($value__, $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$value['value']) . '%'));
                                            }
                                        }
                                    }
                                }
                            }
                            $queryBuilder->where(...$_where);
                        }
                    }
                    if (isset($data['where']['or'])) {
                        if (sizeof($data['where']['or']) > 0) {
                            foreach ($data['where']['or'] as $key => $value) {
                                if ($value['exp'] == "eq") {
                                    $_orWhere[] = $queryBuilder->expr()->eq($value['field'], $queryBuilder->createNamedParameter($value['value']));
                                }
                                if ($value['exp'] == "neq") {
                                    $_orWhere[] = $queryBuilder->expr()->neq($value['field'], $queryBuilder->createNamedParameter($value['value']));
                                }
                                if ($value['exp'] == "like") {
                                    if (isset($value['fields']) && count($value['fields']) > 0) {
                                        foreach ($value['fields'] as $ssey => $value__) {
                                            $_orWhere[] = $queryBuilder->expr()->like($value__, $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$value['value']) . '%'));
                                        }
                                    }
                                }
                                if ($value['exp'] == "notlike") {
                                    if (isset($value['fields']) && count($value['fields']) > 0) {
                                        foreach ($value['fields'] as $ssey => $value__) {
                                            $_orWhere[] = $queryBuilder->expr()->notLike($value__, $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$value['value']) . '%'));
                                        }
                                    }
                                }
                            }
                            $queryBuilder->orWhere(...$_orWhere);
                        }
                    }
                }
                if (isset($data['limit'])) {
                    $queryBuilder->setMaxResults($data['limit']);
                }
                if (isset($data['offset'])) {
                    $queryBuilder->setFirstResult($data['offset']);
                }
                $result = $queryBuilder->executeQuery();
                $__data = $result->fetchAllAssociative();
                return ['data' => $__data];
            } catch (Exception $e) {
                return ['error' => $e->getMessage()];
            } catch (TableNotFoundException $e) {
                return ['error' => $e->getMessage()];
            }
        }
        return ['error' => 'Invalid Request!!'];
    }

    public function storeAction($data)
    {
        if (isset($data['table'])) {
            try {
                if ($data['table'] && $data['values'] && sizeof($data['values']) > 0) {
                    $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($data['table']);
                    $affectedRows = $queryBuilder
                        ->insert($data['table'])
                        ->values($data['values'])
                        ->executeStatement();
                    return ['data' => $affectedRows];
                }
            } catch (Exception $e) {
                return ['error' => $e->getMessage()];
            } catch (TableNotFoundException $e) {
                return ['error' => $e->getMessage()];
            }
        }
        return ['error' => 'Invalid Request!!'];
    }

    public function updateAction($data)
    {
        if (isset($data['table'])) {
            try {
                if (isset($data['table']) && isset($data['value']) && isset($data['key']) && isset($data['updates']) && sizeof($data['updates']) > 0) {
                    $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($data['table']);
                    $queryBuilder->update($data['table'])->where($queryBuilder->expr()->eq($data['key'], $queryBuilder->createNamedParameter($data['value'])));
                    foreach ($data['updates'] as $key => $value) {
                        $queryBuilder->set($value['key'], $value['val']);
                    }
                    $result = $queryBuilder->executeStatement();
                    return ['data' => $result];
                } else {
                    return ['error' => 'Parameters Missing!!'];
                }
            } catch (Exception $e) {
                return ['error' => $e->getMessage()];
            } catch (TableNotFoundException $e) {
                return ['error' => $e->getMessage()];
            }
        }
        return ['error' => 'Invalid Request!!'];
    }

    public function countryAction()
    {
        $countryProvider = GeneralUtility::makeInstance(
            \TYPO3\CMS\Core\Country\CountryProvider::class
        );

        $countries = [];
        foreach ($countryProvider->getAll() as $country) {
            $countries[] = [
                'numeric' => $country->getNumericRepresentation(),
                'alpha2' => $country->getAlpha2IsoCode(),
                'alpha3' => $country->getAlpha3IsoCode(),
                'name' => $country->getName(),
                'officialName' => $country->getOfficialName(),
                'flag' => $country->getFlag(),
            ];
        }
        return ['status' => 1, 'countries' => $countries];
    }

    public function uploadAction($uploadedd)
    {
        $updated_paths = [];

        if (sizeof($uploadedd) > 0) {
            $ext_pub = 'EXT:t3headlessextend/Resources/Public/';
            $_extpath = GeneralUtility::getFileAbsFileName($ext_pub);

            foreach ($uploadedd as $key => $value) {
                $src = $value;
                $directory = '';

                if ($key == 'favicon' || $key == 'logo') {
                    $directory = 'images/';
                } else {
                    if (strpos($key, '_js_')) {
                        $directory = 'js/';
                    }
                    if (strpos($key, '_css_')) {
                        $directory = 'css/';
                    }
                    if (strpos($key, '_font_')) {
                        $directory = 'fonts/';
                    }
                }
                $dir = $_extpath . $directory;
                GeneralUtility::mkdir_deep($dir);
                $updated_paths[$key]['extpath'] = $ext_pub . $directory . pathinfo($src->getClientFilename(), PATHINFO_BASENAME);
                $updated_paths[$key]['public'] = \TYPO3\CMS\Core\Utility\PathUtility::getAbsoluteWebPath($_extpath) . $directory . pathinfo($src->getClientFilename(), PATHINFO_BASENAME);
                $updated_paths[$key]['filename'] = $src->getClientFilename();
                $srcFileName = $dir . '/' . pathinfo($src->getClientFilename(), PATHINFO_BASENAME);

                if ($src instanceof \TYPO3\CMS\Core\Http\UploadedFile) {
                    $stream = $src->getStream();
                    $handle = fopen($srcFileName, 'wb+');
                    if ($handle === false)
                        return false;
                    $stream->rewind();
                    while (($bytes = $stream->read(4096)) !== '') {
                        fwrite($handle, $bytes);
                    }
                    fclose($handle);
                }
            }
            return ['uploads' => $updated_paths];
        } else {
            return ['uploads' => $updated_paths];
        }
    }

    public function youtubeAction($slug = null)
    {
        $_path = 'fileadmin/user_upload/' . $slug;
        if (file_exists($_path)) {
            return ['data' => file_get_contents($_path)];
        } else {
            return ['data' => null];
        }
    }

    public function fetchImageAction($_data, $site)
    {
        if (is_array($_data)) {
            $_records = [];
            foreach ($_data as $key => $data) {
                if ($data['eid'] && $data['field'] && $data['table']) {
                    $records = $this->getMediaDetails($data, $site);
                    array_push($_records, ["eid" => $data['eid'], "field" => $data['field'], "table" => $data['table'], "images" => $records]);
                    if (sizeof($_data) == sizeof($_records)) {
                        return ["data" => $_records];
                    }
                } else {
                    return ['error' => 'properties missing!!'];
                }
            }
        } else {
            return ["data" => []];
        }
    }

    public function formDataAction($id)
    {
        $contentData = $this->getContentDetails($id);
        if ($contentData) {
            if ($contentData['pi_flexform']) {
                $pdorm = GeneralUtility::xml2array($contentData['pi_flexform']);


                if (isset($pdorm['data']['sDEF']['lDEF']['settings.persistenceIdentifier']['vDEF'])) {
                    $flpath = $pdorm['data']['sDEF']['lDEF']['settings.persistenceIdentifier']['vDEF'];

                    $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
                    $file = $resourceFactory->getFileObjectFromCombinedIdentifier($flpath);
                    $streamlinedFileName = GeneralUtility::getFileAbsFileName($file->getPublicUrl());
                    $data = file_get_contents($streamlinedFileName);

                    $content = Yaml::parse($data);

                } else {
                    $content = $pdorm;

                }
                return ['status' => 1, 'data' => $content];
            } else {
                return ['status' => 0, 'error' => 'Sorry Unable to fetch form detail with this UID!!'];
            }
        } else {
            return ['status' => 0, 'error' => 'Content not get with this Id!!'];
        }

    }

    public function formSubmitAction($_data)
    {
        $subject = (string) $_data['soptions']['subject'];
        $recipients = $this->getRecipients(isset($_data['soptions']['recipients']) ? $_data['soptions']['recipients'] : [], $_data['fdata']);
        $senderAddress = (string) $_data['soptions']['senderAddress'];
        $senderName = (string) $_data['soptions']['senderName'];
        $replyToRecipients = $this->getRecipients(isset($_data['soptions']['replyToRecipients']) ? $_data['soptions']['replyToRecipients'] : [], $_data['fdata']);
        $carbonCopyRecipients = $this->getRecipients(isset($_data['soptions']['carbonCopyRecipients']) ? $_data['soptions']['carbonCopyRecipients'] : [], $_data['fdata']);
        $blindCarbonCopyRecipients = $this->getRecipients(isset($_data['soptions']['blindCarbonCopyRecipients']) ? $_data['soptions']['blindCarbonCopyRecipients'] : [], $_data['fdata']);
        $addHtmlPart = isset($_data['soptions']['addHtmlPart']) ? $_data['soptions']['addHtmlPart'] : true;
        $attachUploads = isset($_data['soptions']['attachUploads']) ? $_data['soptions']['attachUploads'] : false;
        $attachments = isset($_data['soptions']['attachments']) ? $_data['soptions']['attachments'] : null;
        $title = (string) $_data['soptions']['title'];

        if ($subject === '') {
            return [
                "error" => 'The option "subject" must be set for the EmailFinisher.'
            ];
        }
        if (empty($recipients)) {
            return [
                "error" => 'The option "recipients" must be set for the EmailFinisher.'
            ];
        }
        if (empty($senderAddress)) {
            return [
                "error" => 'The option "senderAddress" must be set for the EmailFinisher.'
            ];
        }

        try {
            $templateConfiguration = [
                'templateRootPaths' => [
                    100 => 'EXT:t3headless/Resources/Private/Templates/',
                ]
            ];
            $mail = GeneralUtility::makeInstance(
                FluidEmail::class,
                GeneralUtility::makeInstance(TemplatePaths::class, $templateConfiguration)
            );
            // \TYPO3\CMS\Extbase\Utility\DebuggerUtility::var_dump($mail->getTemplatePaths()->getTemplateRootPaths());

            if (($GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface) {
                $mail->setRequest($GLOBALS['TYPO3_REQUEST']);
            }
            $mail->from(new Address($senderAddress, $senderName))
                ->to(...$recipients)
                ->subject($subject)
                ->format($addHtmlPart ? FluidEmail::FORMAT_BOTH : FluidEmail::FORMAT_PLAIN)
                ->setTemplate('FormDefault')
                ->assign('title', $title)
                ->assign('markers', $_data['markers']);

            if (!empty($replyToRecipients)) {
                $mail->replyTo(...$replyToRecipients);
            }

            if (!empty($carbonCopyRecipients)) {
                $mail->cc(...$carbonCopyRecipients);
            }

            if (!empty($blindCarbonCopyRecipients)) {
                $mail->bcc(...$blindCarbonCopyRecipients);
            }

            if ($attachUploads) {
                if ($attachments) {
                    foreach ($attachments as $filname) {
                        $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObjectFromCombinedIdentifier($filname);
                        $mail->attach($file->getContents(), $file->getName(), $file->getMimeType());
                    }
                }
            }
            GeneralUtility::makeInstance(MailerInterface::class)->send($mail);
            //code...
            return [
                'status' => 1,
                'msg' => "EMail send successfully!!"
            ];
        } catch (\Throwable $th) {
            //throw $th;
            return [
                'status' => 1,
                'msg' => "EMail send successfully!!"
            ];
        }
    }

    public function fetchFlexFormAction($id)
    {
        $cdata = $this->getContentDetails($id);
        if ($cdata['pi_flexform']) {
            $pdorm = GeneralUtility::xml2array($cdata['pi_flexform']);
            return ['status' => 1, 'data' => $pdorm];
        } else {
            return ['status' => 0, 'error' => 'Content not get with this Id!!'];
        }
    }

    public function formuploadAction($uploadedd, $datta)
    {
        $updated_paths = [];
        if (sizeof($uploadedd) > 0) {
            foreach ($uploadedd as $ukey => $uvalue) {
                foreach ($datta as $dkey => $dvalue) {
                    if ($dkey == $ukey) {
                        if ($uvalue instanceof \TYPO3\CMS\Core\Http\UploadedFile) {
                            $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
                            $file = $resourceFactory->getFolderObjectFromCombinedIdentifier($dvalue);
                            $srcFileName = $file->getPublicUrl() . pathinfo($uvalue->getClientFilename(), PATHINFO_BASENAME);
                            $updated_paths[$ukey][] = $srcFileName;
                            $stream = $uvalue->getStream();
                            $handle = fopen($srcFileName, 'wb+');
                            if ($handle === false)
                                return false;
                            $stream->rewind();
                            while (($bytes = $stream->read(4096)) !== '') {
                                fwrite($handle, $bytes);
                            }
                            fclose($handle);
                        }
                    }
                }
            }
        }
        return ['uploads' => $updated_paths];
    }

    protected function getMediaDetails($data, $site)
    {
        try {
            if ($data['field'] == "files") {
                $_ids = explode(',', (string)$data['eid']);
                $fileCollectionRepository = GeneralUtility::makeInstance(FileCollectionRepository::class);
                $files = [];
                foreach ($_ids as $iddd) {
                    $collection = $fileCollectionRepository->findByUid((int)$iddd);
                    if ($collection) {
                        $collection->loadContents();
                        $files = array_merge($files, $collection->getItems());
                    }
                }
            } else {
                $files = GeneralUtility::makeInstance(FileRepository::class)->findByRelation($data['table'], $data['field'], $data['eid']);
            }
        } catch (\Throwable $th) {
            $files = [];
        }
        $records = [];
        $imageService = GeneralUtility::makeInstance(ImageService::class);
        if (sizeof($files) > 0) {
            foreach ($files as $value) {
                $file = GeneralUtility::makeInstance(ResourceFactory::class)->getFileObjectFromCombinedIdentifier($value->getCombinedIdentifier());
                $cropString = $value->getProperty('crop');
                if (is_array($cropString)) {
                    $cropString = json_encode($cropString);
                }
                $cropVariantCollection = CropVariantCollection::create((string) $cropString);
                $cropVariant = 'default';
                $cropArea = $cropVariantCollection->getCropArea($cropVariant);
                $processingInstructions = [
                    'crop' => $cropArea->isEmpty() ? null : $cropArea->makeAbsoluteBasedOnFile($value),
                ];
                if ($value->getExtension() === 'pdf') {
                    $processingInstructions = ['width' => 300, 'height' => 400];
                }

                $processedImage = $imageService->applyProcessingInstructions($file, $processingInstructions);
                $imageUri = $imageService->getImageUri($processedImage, false);
                $baseUrl = $site->getBase();
                $youtube = null;
                $publicUrl = $value->getStorage()->getPublicUrl($value);
                if (
                    $value->getMimeType() === 'video/youtube'
                    || str_contains($value->getIdentifier(), 'youtube.com')
                    || str_contains($value->getIdentifier(), 'youtu.be')
                ) {
                    $youtube = trim($file->getContents());
                }
                $_file['title'] = $value->getTitle();
                $_file['name'] = $value->getName();
                $_file['description'] = $value->getDescription();
                $_file['alternative'] = $value->getAlternative();
                $_file['link'] = $value->getLink();
                $_file['identifier'] = $value->getIdentifier();
                $_file['file_url'] = $baseUrl . '/' . $publicUrl;
                $_file['uid'] = $value->getUid();
                $_file['width'] = $processedImage->getProperty('width');
                $_file['height'] = $processedImage->getProperty('height');
                $_file['tstamp'] = $value->getProperty('tstamp');
                $_file['extension'] = $value->getExtension();
                $_file['url'] = '/' . $imageUri;
                $_file['missing'] = $value->isMissing();
                $_file['size'] = $value->size ?? $value->getSize();
                $_file['mimetype'] = $value->getMimeType();
                $_file['creation'] = $value->getCreationTime();
                $_file['modification'] = $value->getModificationTime();
                $_file['type'] = $value->getType();
                $_file['youtube'] = $youtube;
                $records[] = $_file;
            }
        }
        return $records;
    }

    protected function getContentDetails($uid)
    {
        $elementsRepository = GeneralUtility::makeInstance(ElementsRepository::class);
        if ($uid) {
            $details = $elementsRepository->getContentDetail($uid);
            if ($details) {
                return $details;
            } else {
                return null;
            }
        } else {
            return null;
        }
    }

    protected function getRecipients($listOption, $fdata): array
    {
        $recipients = $listOption ?? [];
        if (!is_array($recipients) || $recipients === []) {
            return [];
        }

        $addresses = [];
        foreach ($recipients as $address => $name) {
            $address = str_replace("{", "", $address);
            $address = str_replace("}", "", $address);
            $name = str_replace("{", "", $name);
            $name = str_replace("}", "", $name);
            if (isset($fdata[$address])) {
                $address = $fdata[$address];
            }
            if (isset($fdata[$name])) {
                $name = $fdata[$name];
            }

            if (!GeneralUtility::validEmail($address)) {
                continue;
            }
            $addresses[] = new Address($address, $name);
        }
        return $addresses;
    }

    protected function addPage($data, $pid)
    {
        $error_messages = [];

        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("pages");
            $queryBuilder->select("*");
            $queryBuilder->from("pages");
            $_where[] = $queryBuilder->expr()->eq("slug", $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards($data['slug'])));
            $queryBuilder->where(...$_where);
            $result = $queryBuilder->executeQuery();
            $_Dara = $result->fetchAllAssociative();


            if (sizeof($_Dara) > 0) {
                $this->removePages($_Dara);
            }
            $childs = null;
            if (isset($data['childs'])) {
                $childs = $data['childs'];
                unset($data['childs']);
            }
            $data['pid'] = $pid;
            $ipage = $this->storeInTable('pages', $data);
            if (isset($ipage['uid'])) {
                if ($childs && sizeof($childs) > 0) {
                    foreach ($childs as $cpage) {
                        $error_messages[] = $this->addPage($cpage, $ipage['uid']);
                    }
                }
            }
        } catch (\Throwable $th) {
            $error_messages[] = $th->getMessage();
        }
        return $error_messages;
    }

    protected function getReferenceUid($table, $wheres)
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
            $queryBuilder->select("*");
            $queryBuilder->from($table);
            $_where = [];
            if (count($wheres) > 0) {
                foreach ($wheres as $condi) {
                    if ($condi['exp'] == "eq") {
                        if (gettype($condi['val']) == "string") {
                            $_where[] = $queryBuilder->expr()->eq($condi['key'], $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards((string)$condi['val'])));
                        } else {
                            $_where[] = $queryBuilder->expr()->eq($condi['key'], $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards((string)$condi['val'])));
                        }
                    }
                    if ($condi['exp'] == "like") {
                        $_where[] = $queryBuilder->expr()->like($condi['key'], $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$condi['val']) . '%'));
                    }
                }
            }
            $queryBuilder->where(...$_where);
            $result = $queryBuilder->executeQuery();
            $q_data = $result->fetchAllAssociative();
            if ($q_data) {
                return $q_data;
            } else {
                return null;
            }
        } catch (\Throwable $th) {
            return null;
        }
    }

    protected function removeEntries($table, $wheres)
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
            $queryBuilder->delete($table);
            $_where = [];
            if (count($wheres) > 0) {
                foreach ($wheres as $condi) {
                    if ($condi['exp'] == "eq") {
                        $_where[] = $queryBuilder->expr()->eq($condi['key'], $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards((string)$condi['val'])));
                    }
                    if ($condi['exp'] == "like") {
                        $_where[] = $queryBuilder->expr()->like($condi['key'], $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$condi['val']) . '%'));
                    }
                }
            }
            return $queryBuilder->where(...$_where)->executeStatement();
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    protected function getPageUidBySlug($_slug)
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("pages");
            $queryBuilder->select("slug", "uid");
            $queryBuilder->from("pages");
            $_where = [];
            $_where[] = $queryBuilder->expr()->eq("slug", $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards((string)$_slug)));
            $queryBuilder->where(...$_where);
            $result = $queryBuilder->executeQuery();
            $q_data = $result->fetchAllAssociative();
            if ($q_data) {
                return $q_data[0]['uid'];
            } else {
                return null;
            }
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    protected function addtablesDataa($data, $table, $ciden, $pident)
    {
        $error_messages = [];
        if (sizeof($data) > 0) {
            foreach ($data as $rec) {
                $__cid = null;
                if ($ciden) {
                    if (isset($rec[$ciden])) {
                        $__cid = $rec[$ciden];
                    }
                    if (isset($rec[$ciden])) {
                        unset($rec[$ciden]);
                    }
                }

                $rec['tstamp'] = time();
                $rec['crdate'] = time();
                try {
                    $addedentry = $this->storeInTable($table, $rec);
                    if (isset($addedentry['uid'])) {
                        if ($__cid) {
                            try {
                                $error_messages[] = $this->addSubDataofTable($__cid, $pident, $addedentry['uid'], $table, $ciden);
                            } catch (\Throwable $th) {
                                $error_messages[] = $th->getMessage();
                            }
                        }
                    }
                } catch (\Throwable $th) {
                    $error_messages[] = $th->getMessage();
                }
            }
        }
        return $error_messages;
    }

    protected function addSubDataofTable($data, $pident, $pid, $table, $ciden)
    {
        if ($data && sizeof($data) > 0) {
            foreach ($data as $rec) {
                $__cid = isset($rec[$ciden]) ? $rec[$ciden] : null;
                if (isset($rec[$ciden])) {
                    unset($rec[$ciden]);
                }
                $rec['tstamp'] = time();
                $rec['crdate'] = time();
                $rec[$pident] = $pid;
                $addedentry = $this->storeInTable($table, $rec);
                if (isset($addedentry['uid'])) {
                    $subbdentry = $this->addSubDataofTable($__cid, $pident, $addedentry['uid'], $table, $ciden);
                }
            }
        }
    }

    protected function createReferenceImage($flpath, $uid, $pid, $tablename, $fldd, $extra = null)
    {
        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        try {
            $file = $resourceFactory->getFileObjectFromCombinedIdentifier($flpath);
            $fdata = [
                'uid_local' => $file->getUid(),
                'tablenames' => $tablename,
                'uid_foreign' => $uid,
                'fieldname' => $fldd,
                'pid' => $pid,
            ];
            if ($extra) {
                if (sizeof($extra) > 0) {
                    foreach ($extra as $iv) {
                        $fdata[$iv['field']] = $iv['value'];
                    }
                }
            }
            $this->storeInTable('sys_file_reference', $fdata);
            return ["status" => 1];
        } catch (\Throwable $th) {
            return ["status" => 0, "msg" => $th->getMessage()];
        }
    }

    protected function getErrorLEvel($errors, $_err = [])
    {
        if ($errors) {
            if (gettype($errors) == "string") {
                $_err[] = $errors;
            } else {
                if (sizeof($errors) > 0) {
                    foreach ($errors as $_eval) {
                        $_errrs = $this->getErrorLEvel($_eval, $_err);
                        if ($_errrs) {
                            if (sizeof($_errrs) > 0) {
                                foreach ($_errrs as $_value) {
                                    $_err[] = $_value;
                                }
                            }
                        }
                    }
                }
            }
            if (sizeof($_err) > 0) {
                return $_err;
            } else {
                return null;
            }
        } else {
            return null;
        }
    }

    protected function addPageElements($record, $_pidd, $tablename)
    {
        $error_messages = [];

        $_upp = isset($record['uploads']) ? $record['uploads'] : null;
        $tables = isset($record['tables']) ? $record['tables'] : null;
        $links = isset($record['links']) ? $record['links'] : null;
        $childs = isset($record['childs']) ? $record['childs'] : null;
        $category = isset($record['category']) ? $record['category'] : null;
        $rData = isset($record['rData']) ? $record['rData'] : null;

        if (isset($record['uid'])) {
            unset($record['uid']);
        }
        if (isset($record['uploads'])) {
            unset($record['uploads']);
        }
        if (isset($record['tables'])) {
            unset($record['tables']);
        }
        if (isset($record['links'])) {
            unset($record['links']);
        }
        if (isset($record['childs'])) {
            unset($record['childs']);
        }
        if (isset($record['category'])) {
            unset($record['category']);
        }
        if (isset($record['rData'])) {
            unset($record['rData']);
        }

        if (isset($record['pi_flexform'])) {
            if (isset($record['flexformData'])) {
                $_flexdata = GeneralUtility::xml2array($record['pi_flexform']);
                foreach ($record['flexformData'] as $fk => $fv) {
                    $_fvalls = ''; 
                    $exploded = explode(',', (string)$fv['val']);
                    if (count($exploded) == 1) {
                        $_fnd = [];
                        $_fnd[] = ["key" => $fv['field'], "val" => $fv['val'], "exp" => "eq"];
                        $___recEds = $this->getReferenceUid($fv['table'], $_fnd);
                        if ($___recEds && count($___recEds) > 0) {
                            foreach ($___recEds as $c_daaa) {
                                $_fvalls = $c_daaa['uid'];
                            }
                        }
                    } else if (count($exploded) > 1) {
                        $pre_fvalls = [];
                        foreach ($exploded as $uiid) {
                            $_fnd_ = [];
                            $_fnd_[] = ["key" => $fv['field'], "val" => $uiid, "exp" => "eq"];
                            $___recEds = $this->getReferenceUid($fv['table'], $_fnd_);
                            $uid_S = null;
                            if ($___recEds && count($___recEds) > 0) {
                                foreach ($___recEds as $c_daaa) {
                                    $uid_S = $c_daaa['uid'];
                                }
                            }
                            if ($uid_S) {
                                $pre_fvalls[] = $uid_S;
                            }
                        }
                        $_fvalls = implode(',', $pre_fvalls);
                    }

                    $keys = explode('][', trim($fk, '[]'));
                    $reference = &$_flexdata;
                    foreach ($keys as $key) {
                        if (!array_key_exists($key, $reference)) {
                            $reference[$key] = [];
                        }
                        $reference = &$reference[$key];
                    }
                    $reference = $_fvalls;
                    unset($reference);
                }
                $flexFormTools = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools::class);
                $flexFormString = $flexFormTools->flexArray2Xml($_flexdata);
                unset($record['flexformData']);
                $record['pi_flexform'] = $flexFormString;
            }
        }

        if ($links && sizeof($links) > 0) {
            foreach ($links as $ldata) {
                foreach ($ldata as $lkey => $lvalue) {
                    $path = $this->getPageUrl($lvalue);
                    $record[$lkey] = $path;
                }
            }
        }
        $record['pid'] = $_pidd;
        $record['tstamp'] = time();
        $record['crdate'] = time();
        try {
            $tt_ = $this->storeInTable($tablename, $record);
            if (isset($tt_['uid'])) {
                if ($_upp && sizeof($_upp) > 0) {
                    foreach ($_upp as $ufl) {
                        $flpath = $ufl['path'];
                        $iref = $this->createReferenceImage($flpath, $tt_['uid'], $record['pid'], 'tt_content', $ufl['field']);
                        if ($iref['status'] != 1) {
                            $error_messages[] = $iref['msg'];
                        }
                    }
                }

                if ($tables && sizeof($tables) > 0) {
                    foreach ($tables as $tval) {
                        foreach ($tval as $r_key => $r_val) {
                            $_rtable = $r_key;
                            foreach ($r_val as $rec) {
                                $rec_upload = isset($rec['uploads']) ? $rec['uploads'] : null;
                                $r_links = isset($rec['links']) ? $rec['links'] : null;

                                if (isset($rec['uploads'])) {
                                    unset($rec['uploads']);
                                }
                                if (isset($rec['uid'])) {
                                    unset($rec['uid']);
                                }
                                if (isset($rec['links'])) {
                                    unset($rec['links']);
                                }
                                $rec['tt_content'] = $tt_['uid'];
                                $rec['pid'] = $record['pid'];
                                $rec['tstamp'] = time();
                                $rec['crdate'] = time();

                                if ($r_links && sizeof($r_links) > 0) {
                                    foreach ($r_links as $ldata) {
                                        foreach ($ldata as $lkey => $lvalue) {
                                            $path = $this->getPageUrl($lvalue);
                                            $rec[$lkey] = $path;
                                        }
                                    }
                                }

                                try {
                                    $_rrec = $this->storeInTable($_rtable, $rec);
                                    if (isset($_rrec['uid'])) {
                                        $rrecor_id = $_rrec['uid'];
                                        if ($rec_upload && sizeof($rec_upload) > 0) {
                                            foreach ($rec_upload as $rufl) {
                                                $flpath = $rufl['path'];
                                                $iref = $this->createReferenceImage($flpath, $rrecor_id, $rec['pid'], $_rtable, $rufl['field']);
                                                if ($iref['status'] != 1) {
                                                    $error_messages[] = $iref['msg'];
                                                }
                                            }
                                        }
                                    }
                                } catch (\Throwable $th) {
                                    $error_messages[] = $th->getMessage();
                                }

                            }
                        }
                    }
                }

                if ($childs && sizeof($childs) > 0) {
                    foreach ($childs as $ky => $cdata) {
                        $cdata['sorting'] = $ky;
                        $error_messages[] = $this->addPageElements($cdata, $_pidd, $tablename);
                    }
                }

                if ($category && sizeof($category) > 0) {
                    foreach ($category as $cat) {
                        $find = [];
                        $find[] = ["key" => "slug", "val" => rtrim($cat['slug'], '/'), "exp" => "eq"];
                        $_recEds = $this->getReferenceUid('sys_category', $find);
                        $cid = null;

                        if ($_recEds && sizeof($_recEds) > 0) {
                            foreach ($_recEds as $c_daaa) {
                                $cid = $c_daaa['uid'];
                            }
                        }
                        if ($cid) {
                            $_catRec['uid_local'] = $cid;
                            $_catRec['uid_foreign'] = (int) $tt_['uid'];
                            $_catRec['tablenames'] = 'tt_content';
                            $_catRec['fieldname'] = 'categories';
                            try {
                                $find = [];
                                $find[] = ["key" => "uid_local", "val" => $cid, "exp" => "eq"];
                                $find[] = ["key" => "uid_foreign", "val" => $tt_['uid'], "exp" => "eq"];
                                $find[] = ["key" => "tablenames", "val" => "tt_content", "exp" => "like"];
                                $find[] = ["key" => "fieldname", "val" => "categories", "exp" => "like"];
                                $remove = $this->removeEntries("sys_category_record_mm", $find);
                                $cat_ref = $this->storeInTable("sys_category_record_mm", $_catRec);
                            } catch (\Throwable $th) {
                                $error_messages[] = $th->getMessage();
                            }
                        }
                    }
                }


            }
        } catch (\Throwable $th) {
            $error_messages[] = $th->getMessage();
        }


        return $error_messages;
    }

    protected function removePageContent($pid)
    {
        try {
            GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tt_content')
                ->delete(
                    'tt_content',
                    ['pid' => $pid]
                );
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }

    protected function removePages($remove)
    {
        try {
            if (sizeof($remove) > 0) {
                foreach ($remove as $page) {
                    $this->removeChildPage($page['uid']);
                    try {
                        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages')
                            ->delete(
                                'pages',
                                ['uid' => $page['uid']]
                            );
                    } catch (\Throwable $th) {
                        return $th->getMessage();
                    }
                }
            }
        } catch (\Throwable $th) {
            $error_messages[] = $th->getMessage();
        }
    }

    protected function removeChildPage($pid)
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
            $queryBuilder->select("*");
            $queryBuilder->from('pages');
            $_where[] = $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid));
            $queryBuilder->where(...$_where);
            $result = $queryBuilder->executeQuery();
            $Edata = $result->fetchAllAssociative();
            if (sizeof($Edata) > 0) {
                $this->removePages($Edata);
            }
        } catch (\Throwable $th) {
            $error_messages[] = $th->getMessage();
        }
    }

    protected function storeInTable($table, $data)
    {
        try {
            if ($table && $data && sizeof($data) > 0) {

                $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
                $queryBuilder
                    ->insert(
                        $table,
                        $data,
                    );
                $uid = (int) $queryBuilder->lastInsertId();
                return ['uid' => (int) $uid];
            }
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        } catch (TableNotFoundException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    protected function getPageUrl($path)
    {
        $path = rtrim($path, '/');
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->select("*");
        $queryBuilder->from('pages');
        $_where[] = $queryBuilder->expr()->like('slug', $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards($path) . '%'));
        $queryBuilder->where(...$_where);
        $result = $queryBuilder->executeQuery();
        $pages = $result->fetchAllAssociative();
        if ($pages) {
            $_purl = "t3://page?uid=" . $pages[0]['uid'];
            return $_purl;
        } else {
            return '/';
        }
    }

    protected function getPublicUrlofFile($path)
    {
        $abspath = GeneralUtility::getFileAbsFileName($path);
        $abspath = str_replace(Environment::getPublicPath(), "", $abspath);
        return $abspath;
    }

    public function fetchFileInfoAction($data)
    {
        if (!isset($data['content']) || !is_array($data['content']) || count($data['content']) === 0) {
            return ['status' => 0, 'msg' => "Something went wrong !"];
        }

        $__datafile = [];
        $fileswritten = 0;
        $extPath = ExtensionManagementUtility::extPath('t3headlessextend');
        $publicPath = Environment::getPublicPath();

        foreach ($data['content'] as $key => $value) {
            $relativePath = ltrim($value['path'], '/');
            $filePath = $publicPath . '/' . $relativePath;
            if (!file_exists($filePath)) {
                $filePath = $extPath . $relativePath;
            }

            if (file_exists($filePath)) {
                $fileInfo = stat($filePath);
                $__datafile[$value['path']] = [
                    "path" => $value['path'],
                    "size" => $fileInfo['size'],
                    "modified" => date('Y-m-d H:i:s', $fileInfo['mtime'])
                ];
            } else {
                $__datafile[$value['path']] = [
                    "path" => $value['path'],
                    "error" => "file not exist"
                ];
            }

            $fileswritten++;
        }

        if ($fileswritten === count($data['content'])) {
            return ['status' => 1, 'data' => $__datafile];
        }

        return ['status' => 0, 'msg' => "Something went wrong !"];
    }

    public function hlfildataAction($id)
    {
        $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
        try {
            $file = $resourceFactory->getFileObject($id);
            $link = $file->getPublicUrl();
            return ["data" => ["slug" => $link]];
        } catch (\TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException $e) {
            return ['error' => 'properties missing!!'];
        }
    }

    public function getBaseData($site)
    {
        $res = [];
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tx_t3headless_domain_model_themeconfig');
        $themeData = $queryBuilder->select('*')
            ->from('tx_t3headless_domain_model_themeconfig')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter(1)))
            ->executeQuery()
            ->fetchAssociative();

        if ($themeData) {
            $header = json_decode($themeData['header'] ?? '{}');
            $footer = json_decode($themeData['footer'] ?? '{}');
            $general = json_decode($themeData['general'] ?? '{}');
            $menu = json_decode($themeData['menu'] ?? '{}');
            $langCfg = json_decode($themeData['langm'] ?? '{}');
            $res['header'] = $header;
            $res['footer'] = $footer;
            $res['general'] = $general;
            $res['menu'] = [];
            $res['langmenu'] = $langCfg;
            if (
                $site instanceof \TYPO3\CMS\Core\Site\Entity\Site &&
                isset($langCfg->show_menu) &&
                $langCfg->show_menu === true
            ) {
                $siteLanguages = $site->getLanguages();
                $languageMenu = [];
                foreach (($langCfg->langm ?? []) as $langItem) {
                    foreach ($siteLanguages as $language) {
                        if ((int) $language->getLanguageId() === (int) $langItem->id) {
                            $langItem->languageId = $language->getLanguageId();
                            $langItem->uid = $language->getLanguageId();
                            $langItem->title = $language->getTitle();
                            $langItem->flagIdentifier = $language->getFlagIdentifier();
                            $langItem->navigationTitle = $language->getNavigationTitle();
                            $langItem->typo3Language = $language->getTypo3Language();
                            $langItem->twoLetterIsoCode = $language->getLocale()->getLanguageCode();
                            $langItem->path = $language->getBase()->getPath();
                            $languageMenu[] = $langItem;
                            if (!isset($header->header_top)) {
                                $res['menu'][$language->getTypo3Language()] =
                                    $this->getLanguageMenu(
                                        $menu,
                                        $language->getLanguageId(),
                                        $langItem->path,
                                        $site
                                    );
                            }
                        }
                    }
                }
                $res['langmenu']->langm = $languageMenu;
            } else {
                $defaultLanguage = $site->getDefaultLanguage();
                $path = $defaultLanguage->getBase()->getPath() ?: '/';



                $res['menu'][0] = $this->getLanguageMenu(
                    $menu,
                    $defaultLanguage->getLanguageId(),
                    $path,
                    $site
                );
            }
        }

        $countryProvider = GeneralUtility::makeInstance(
            \TYPO3\CMS\Core\Country\CountryProvider::class
        );

        $countries = [];
        foreach ($countryProvider->getAll() as $country) {
            $countries[] = [
                'numeric' => $country->getNumericRepresentation(),
                'alpha2' => $country->getAlpha2IsoCode(),
                'alpha3' => $country->getAlpha3IsoCode(),
                'name' => $country->getName(),
                'officialName' => $country->getOfficialName(),
                'flag' => $country->getFlag(),
            ];
        }
        $res['countries'] = $countries;
        $res['pages'] = $this->getAllPAge($site);
        return $res;
    }

    public function getPAgeDetailById($uid, $languageId, $path = "/", $site)
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("pages");
        if ((int) $languageId === 0) {
            $queryBuilder->select('*')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid))
                );
        } else {
            $queryBuilder->select('*')
                ->from('pages')->where(
                    $queryBuilder->expr()->eq("l10n_parent", $queryBuilder->createNamedParameter($uid)),
                    $queryBuilder->expr()->eq("sys_language_uid", $queryBuilder->createNamedParameter($languageId))
                );
        }
        $__data = $queryBuilder->executeQuery()->fetchAllAssociative();
        if (isset($__data[0])) {
            $pdata = $__data[0];
            if ($pdata['doktype'] == "254") {
                $finalUrl = '/';
            } else {
                try {
                    $router = $site->getRouter();

                    $uri = $router->generateUri(
                        (int) $pdata['uid'],
                        [
                            '_language' => (int) $pdata['sys_language_uid']
                        ]
                    );

                    $siteBase = (string)$site->getBase();
                    $sitePath = parse_url($siteBase, PHP_URL_PATH) ?: '';
                    $sitePath = rtrim($sitePath, '/');

                    $fullUri = (string)$uri;
                    $path = parse_url($fullUri, PHP_URL_PATH) ?: '/';

                    if ($sitePath !== '' && str_starts_with($path, $sitePath)) {
                        $path = substr($path, strlen($sitePath));
                    }
                    $finalUrl = '/' . ltrim($path, '/');
                } catch (\Throwable $e) {
                    $finalUrl = '/';
                }
            }
            $pdata['slugurl'] = $finalUrl;
            return $pdata;
        } else {
            return null;
        }
    }

    public function getLanguageMenu($_menu, $l, $path = "/", $site)
    {
        $_menuitems = [];
        if (isset($_menu->menu) && count($_menu->menu) > 0) {
            foreach ($_menu->menu as $_m) {
                $_temp = clone $_m;
                $_temp->detail = $this->getPAgeDetailById((int) $_m->uid, (int) $l, $path, $site);
                if (isset($_m->child) && count($_m->child) > 0) {
                    $_chiolds = [];
                    foreach ($_m->child as $chld) {
                        $__temp = clone $chld;
                        $pdage = $this->getPAgeDetailById((int) $chld->uid, (int) $l, $path, $site);
                        $__temp->detail = $pdage;
                        if (isset($chld->child) && count($chld->child) > 0) {
                            $___chiolds = [];
                            foreach ($chld->child as $chldds) {
                                $__tempsub = clone $chldds;
                                $__tempsub->detail = $this->getPAgeDetailById((int) $chldds->uid, (int) $l, $path, $site);
                                $___chiolds[] = $__tempsub;
                            }
                            $__temp->child = $___chiolds;
                        } else {
                            $__temp->child = [];
                        }
                        $_chiolds[] = $__temp;
                    }
                    $_temp->child = $_chiolds;
                }
                $_menuitems[] = $_temp;
            }
        }
        return $_menuitems;
    }

    public function getAllPAge($site)
    {
        $activeLanguageUids = [];
        foreach ($site->getLanguages() as $language) {
            $activeLanguageUids[] = $language->getLanguageId();
        }
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("pages");
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $queryBuilder->select("*")->where($queryBuilder->expr()->in(
            'sys_language_uid',
            $queryBuilder->createNamedParameter(
                $activeLanguageUids,
                \Doctrine\DBAL\ArrayParameterType::INTEGER
            )
        ))->from("pages");
        $_pages = $queryBuilder->executeQuery()->fetchAllAssociative();
        $_updatedpages = $this->getpagesSlugs($_pages, $site);
        return $_updatedpages;
    }


    public function getElmentsData($uid, $qs, $site)
    {
        $l = $qs['l'];

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("tt_content");

        $resultt = $queryBuilder->select("*")->from("tt_content")->where($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($uid)), $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l)))->orderBy('sorting', 'ASC')->executeQuery();

        $_ttcontents = $resultt->fetchAllAssociative();


        if ($l != 0 && sizeof($_ttcontents) == 0) {

            $qss = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("pages");
            $resultt = $qss->select("*")->from("pages")->where($qss->expr()->eq('uid', $qss->createNamedParameter($uid)), $qss->expr()->eq('sys_language_uid', $qss->createNamedParameter($l)))->orderBy('sorting', 'ASC')->executeQuery();
            $_page = $resultt->fetchAssociative();
            if ($_page) {
                $uid = $_page['l10n_parent'];
                $_res = $queryBuilder->select("*")->from("tt_content")->where($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($uid)), $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l)))->orderBy('sorting', 'ASC')->executeQuery();
                $_ttcontents = $_res->fetchAllAssociative();
            }

        }
        $baseUrl = (string) $site->getBase();
        $_updatedTT = [];
        foreach ($_ttcontents as $__tt) {
            if ($__tt['CType'] == "shortcut") {

            } else {
                $__tt = $this->updatedElementData($__tt, $l, $baseUrl, $qs, $site);
                $_updatedTT[] = $__tt;
            }
        }
        return ["data" => $_updatedTT];
    }

    public function getRepeatingData($key, $pid, $uid, $rlnks, $rfls, $l, $languages, $site)
    {
        $table = "tx_" . $key . "_item";
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->select("*")->from($table);
        $queryBuilder->where(
            $queryBuilder->expr()->eq("pid", $queryBuilder->createNamedParameter($pid)),
            $queryBuilder->expr()->eq("tt_content", $queryBuilder->createNamedParameter($uid))
        );
        $rpt_data = $queryBuilder->executeQuery()->fetchAllAssociative();

        $baseUrl = (string) $site->getBase();

        $_rDatas = [];
        foreach ($rpt_data as $ritm) {
            $_tmp = $ritm;
            foreach ($rfls as $fld) {
                if ($_tmp[$fld] > 0) {
                    $data = [
                        'eid' => $ritm['uid'],
                        'table' => $table,
                        'field' => $fld
                    ];
                    $_idetails = $this->getMediaDetails($data, $site);

                    $idetaiss = [];
                    foreach ($_idetails as $ikey) {
                        $ikey['url'] = $baseUrl . $ikey['url'];
                        $idetaiss[] = $ikey;
                    }

                    $_tmp[$fld] = $idetaiss;
                }
            }
            foreach ($rlnks as $fldrln) {
                $linkdata = $this->getFinalUrl($_tmp[$fldrln], $l, $languages, $site);
                $_tmp[$fldrln] = $linkdata['url'];
                $_tmp[$fldrln . "_linkdata"] = $linkdata;
            }
            $_rDatas[] = $_tmp;
        }
        return $_rDatas;
    }

    public function getELementInfo($key)
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("tx_t3headless_domain_model_elements");

        $queryBuilder = $queryBuilder->select("data")->from("tx_t3headless_domain_model_elements")->where($queryBuilder->expr()->like("data", $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards((string)$key) . '%')))->executeQuery();

        $_element = $queryBuilder->fetchAssociative();
        return $_element ?: [];
    }

    public function getFinalUrl($slug, $l, $languages, $site)
    {
        $link = trim((string) $slug);
        if ($link === '' || $link === '_blank') {
            return [
                "url" => '',
                "target" => '',
                "cssclass" => '',
                "title" => ''
            ];
        }
        $l = (int) $l;
        $activeLanguageUids = [];
        foreach ($languages as $language) {
            $activeLanguageUids[] = $language->getLanguageId();
        }
        $codec = GeneralUtility::makeInstance(\TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService::class);
        $linkParts = $codec->decode($slug);
        $uid = 0;

        // var_dump($linkParts);

        $url = $linkParts['url'];

        $url = $linkParts['url'];
        $title = $linkParts['title'];
        $target = $linkParts['target'];
        $cssClass = $linkParts['class'];
        $additionalParams = $linkParts['additionalParams'];

        if (str_starts_with($url, 't3://page?uid=') || ctype_digit($url)) {
            try {
                if (str_starts_with($url, 't3://page?uid=')) {
                    $uid = (int) str_replace('t3://page?uid=', '', $url);
                } elseif (ctype_digit($url)) {
                    $uid = (int) $url;
                }
                $connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
                $qb = $connectionPool->getQueryBuilderForTable('pages');
                $qb->select('*')->from('pages')->where(
                    $qb->expr()->eq('uid', $qb->createNamedParameter($uid)),
                    $qb->expr()->eq('deleted', 0),
                    $qb->expr()->eq('hidden', 0)
                );
                $page = $qb->executeQuery()
                    ->fetchAssociative();
                if ($page) {
                    if (in_array($page['sys_language_uid'], $activeLanguageUids)) {
                        if ((int) $page['doktype'] === 254) {
                            $connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
                            $qb = $connectionPool->getQueryBuilderForTable('pages');
                            $child = $qb
                                ->select('uid')
                                ->from('pages')
                                ->where(
                                    $qb->expr()->eq('pid', $qb->createNamedParameter($uid)),
                                    $qb->expr()->eq('deleted', 0),
                                    $qb->expr()->eq('hidden', 0)
                                )
                                ->setMaxResults(1)
                                ->executeQuery()
                                ->fetchAssociative();
                            if ($child) {
                                $uid = $child['uid'] ?? $uid;
                            }
                        }
                        if ($l > 0) {
                            $connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
                            $queryBuilder = $connectionPool->getQueryBuilderForTable('pages');
                            $translatedRow = $queryBuilder
                                ->select('uid')
                                ->from('pages')
                                ->where(
                                    $queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($uid, \Doctrine\DBAL\Types\Types::INTEGER)),
                                    $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l, \Doctrine\DBAL\Types\Types::INTEGER)),
                                    $queryBuilder->expr()->eq('deleted', 0),
                                    $queryBuilder->expr()->eq('hidden', 0)
                                )
                                ->executeQuery()
                                ->fetchAssociative();
                            $uid = $translatedRow['uid'] ?? $uid;
                        }

                        $router = $site->getRouter();
                        $uri = $router->generateUri(
                            (int) $uid,
                            [
                                '_language' => (int) $l
                            ]
                        );

                        $siteBase = (string)$site->getBase();
                        $sitePath = parse_url($siteBase, PHP_URL_PATH) ?: '';
                        $sitePath = rtrim($sitePath, '/');

                        $fullUri = (string)$uri;
                        $path = parse_url($fullUri, PHP_URL_PATH) ?: '/';

                        if ($sitePath !== '' && str_starts_with($path, $sitePath)) {
                            $path = substr($path, strlen($sitePath));
                        }
                        $url = '/' . ltrim($path, '/');
                    }
                }
            } catch (\Exception $e) {
            }
        } elseif (str_starts_with($url, 't3://file?uid=')) {
            $baseUrl = $site->getBase();
            $fileUid = (int) str_replace('t3://file?uid=', '', $url);
            $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
            $file = $resourceFactory->getFileObject($fileUid);
            $url = $file->getPublicUrl();
            $url = $baseUrl . $url;
        } elseif (str_starts_with($url, 't3://folder?')) {
            $baseUrl = $site->getBase();
            $queryString = str_replace('t3://folder?', '', $url);
            parse_str(html_entity_decode($queryString), $params);

            $storageUid = (int) ($params['storage'] ?? 0);
            $identifier = urldecode($params['identifier'] ?? '');

            if ($storageUid > 0 && $identifier !== '') {
                $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);

                $combinedIdentifier = $storageUid . ':' . $identifier;

                try {
                    $folder = $resourceFactory->getFolderObjectFromCombinedIdentifier($combinedIdentifier);
                    $url = $folder->getPublicUrl();
                } catch (\Exception $e) {
                    $url = '/';
                }
            }
            $url = $baseUrl . $url;
        } else {
            if (!parse_url($url, PHP_URL_SCHEME)) {
                $url = 'http://' . $url;
            }
        }
        return [
            "url" => $url ?: '/',
            "target" => $target,
            "cssclass" => $cssClass,
            "title" => $title,
            "additionalParams" => $additionalParams
        ];
    }

    public function getContainerData($rrdata, $colpos, $l, $baseUrl, $site, $qs)
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable("tt_content");

        if ($l == 0) {
            $result = $queryBuilder->select("*")->from("tt_content")->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($rrdata['pid'])),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l)),
                $queryBuilder->expr()->eq('colpos', $queryBuilder->createNamedParameter($colpos)),
                $queryBuilder->expr()->eq('tx_container_parent', $queryBuilder->createNamedParameter($rrdata['uid'])),
            )->orderBy('sorting', 'ASC')->executeQuery();
            $_elements = $result->fetchAllAssociative();
        } else {
            if (isset($rrdata['l10n_parent'])) {
                $compare = $rrdata['l10n_parent'];
            } else {
                $compare = $rrdata['l18n_parent'];
            }

            $result = $queryBuilder->select("*")->from("tt_content")->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($rrdata['pid'])),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l)),
                $queryBuilder->expr()->eq('colpos', $queryBuilder->createNamedParameter($colpos)),
                $queryBuilder->expr()->or(
                    $queryBuilder->expr()->eq('tx_container_parent', $queryBuilder->createNamedParameter($rrdata['uid'])),
                    $queryBuilder->expr()->eq('tx_container_parent', $queryBuilder->createNamedParameter($compare)),
                )
            )

                ->orderBy('sorting', 'ASC')->executeQuery();
            $_elements = $result->fetchAllAssociative();
        }



        $_updated = [];
        $qs['l'] = $l;
        foreach ($_elements as $celmn) {
            $_updated[] = $this->updatedElementData($celmn, $l, $baseUrl, $qs, $site);
        }
        return $_updated;
    }

    public function updatedElementData($__tt, $l, $baseUrl, $qs, $site)
    {
        $languages = $site->getLanguages();
        if (str_contains($__tt['CType'], "t3headless_")) {
            $_element = $this->getELementInfo(str_replace("t3headless_", "", $__tt['CType']));
            if ($_element) {
                $elementinfo = json_decode($_element['data']);
                if (str_replace("t3headless_", "", $__tt['CType']) == $elementinfo->elementdata->key) {
                    foreach ($elementinfo->columns as $fty) {
                        if ($fty->id == "idfile") {
                            $data = [
                                'eid' => $__tt['uid'],
                                'table' => "tt_content",
                                'field' => $fty->field->key
                            ];
                            $_idetails = $this->getMediaDetails($data, $site);
                            $_updates = [];
                            foreach ($_idetails as $ikey) {
                                $ikey['url'] = $baseUrl . $ikey['url'];
                                $_updates[] = $ikey;
                            }
                            $__tt[$fty->field->key] = $_updates;
                        }

                        if ($fty->id == "idlink") {
                            $linkdata = $this->getFinalUrl($__tt[$fty->field->key], $l, $languages, $site);
                            $__tt[$fty->field->key] = $linkdata['url'];
                            $__tt[$fty->field->key . '_linkdata'][] = $linkdata;
                        }

                        if ($fty->id == "idrepeating") {
                            $subflds = $fty->field->formArray;
                            $rlnks = [];
                            $rfls = [];
                            foreach ($subflds as $rfld) {
                                if ($rfld->fieldType == "idlink") {
                                    $rlnks[] = $rfld->key;
                                }
                                if ($rfld->fieldType == "idfile") {
                                    $rfls[] = $rfld->key;
                                }
                            }
                            $r_data = $this->getRepeatingData($fty->field->key, $__tt['pid'], $__tt['uid'], $rlnks, $rfls, $l, $languages, $site);
                            $__tt[$fty->field->key] = $r_data;
                        }
                    }
                }
            }
        } else if (str_contains($__tt['CType'], "t3headless-")) {
            $_element = $this->getELementInfo(str_replace("t3headless-", "", $__tt['CType']));
            if ($_element) {
                $elementinfo = json_decode($_element['data']);


                if (isset($elementinfo->is_container) && sizeof($elementinfo->cols) > 0) {
                    foreach ($elementinfo->cols as $c_colpos) {
                        $__tt["col_" . $c_colpos->colpos] = $this->getContainerData($__tt, $c_colpos->colpos, $l, $baseUrl, $site, $qs);
                    }
                }
            }
        } else {
            if ($__tt['image'] > 0) {
                $data = [
                    'eid' => $__tt['uid'],
                    'table' => "tt_content",
                    'field' => "image"
                ];
                $_idetails = $this->getMediaDetails($data, $site);

                $idetaiss = [];
                foreach ($_idetails as $ikey) {
                    $ikey['url'] = $baseUrl . $ikey['url'];
                    $idetaiss[] = $ikey;
                }
                $__tt['image'] = $idetaiss;
            }
            if ($__tt['assets'] > 0) {
                $data = [
                    'eid' => $__tt['uid'],
                    'table' => "tt_content",
                    'field' => "assets"
                ];
                $_idetails = $this->getMediaDetails($data, $site);

                $idetaiss = [];
                foreach ($_idetails as $ikey) {
                    $ikey['url'] = $baseUrl . $ikey['url'];
                    $idetaiss[] = $ikey;
                }
                $__tt['assets'] = $idetaiss;
            }
            if ($__tt['media'] > 0) {
                $data = [
                    'eid' => $__tt['uid'],
                    'table' => "tt_content",
                    'field' => "media"
                ];
                $_idetails = $this->getMediaDetails($data, $site);
                $idetaiss = [];
                foreach ($_idetails as $ikey) {
                    $ikey['url'] = $baseUrl . $ikey['url'];
                    $idetaiss[] = $ikey;
                }
                $__tt['media'] = $idetaiss;
            }
            if ($__tt['file_collections'] > 0) {
                $data = [
                    'eid' => $__tt['file_collections'],
                    'table' => "tt_content",
                    'field' => "files"

                ];
                $_idetails = $this->getMediaDetails($data, $site);
                $idetaiss = [];
                foreach ($_idetails as $ikey) {
                    $ikey['url'] = $baseUrl . $ikey['url'];
                    $idetaiss[] = $ikey;
                }
                $__tt['file_collections'] = $idetaiss;
            }


        }
        $formData = $this->formDataAction($__tt['uid']);
        if (isset($formData['data'])) {
            $__tt['form'] = $formData['data'];
            $__tt['pi_flexform'] = $formData['data'];
        }
        $linkdata = $this->getFinalUrl($__tt['header_link'], $l, $languages, $site);
        $__tt['header_link'] = $linkdata['url'];
        $__tt['header_link' . '_linkdata'] = $linkdata;
        return $__tt;
    }

    protected function getPagesBycond($pg, $l, $s = 0, $site)
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->select("*");
        $queryBuilder->from('pages');
        if ($s == 0) {
            $_where[] = $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pg));
        }
        $_where[] = $queryBuilder->expr()->neq('doktype', $queryBuilder->createNamedParameter(254));
        $_where[] = $queryBuilder->expr()->neq('doktype', $queryBuilder->createNamedParameter(199));
        $_where[] = $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($l));
        $result = $queryBuilder->where(...$_where)->executeQuery();
        $pageData = $result->fetchAllAssociative();

        $pages = $this->getpagesSlugs($pageData, $site);
        return $pages;
    }
    function getpagesSlugs($pageData, $site)
    {
        $pages = [];

        foreach ($pageData as $pdata) {
            if ((int) $pdata['doktype'] === 254) {
                $finalUrl = '/';
            } else {
                try {
                    $router = $site->getRouter();

                    $uri = $router->generateUri(
                        (int) $pdata['uid'],
                        [
                            '_language' => (int) $pdata['sys_language_uid']
                        ]
                    );

                    $siteBase = (string)$site->getBase();
                    $sitePath = parse_url($siteBase, PHP_URL_PATH) ?: '';
                    $sitePath = rtrim($sitePath, '/');

                    $fullUri = (string)$uri;
                    $path = parse_url($fullUri, PHP_URL_PATH) ?: '/';

                    if ($sitePath !== '' && str_starts_with($path, $sitePath)) {
                        $path = substr($path, strlen($sitePath));
                    }
                    $finalUrl = '/' . ltrim($path, '/');
                } catch (\Throwable $e) {
                    $finalUrl = '/';
                }
            }

            $pdata['slugurl'] = $finalUrl;
            $pages[] = $pdata;
        }
        return $pages;
    }

}