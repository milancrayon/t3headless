<?php

namespace Crayon\T3headless\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Psr\Http\Message\ResponseFactoryInterface;
use Crayon\T3headless\Service\BaseService;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use Exception;

class PageResolver implements MiddlewareInterface
{

    protected int $limit = 100;
    protected int $window = 4000;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            $responseFactory = GeneralUtility::makeInstance(ResponseFactoryInterface::class);
            return $responseFactory->createResponse(204)
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS')
                ->withHeader('Access-Control-Allow-Headers', 'Origin, X-Requested-With, Content-Type, Accept, Authorization, Cache-Control')
                ->withHeader('Access-Control-Allow-Credentials', 'true')
                ->withHeader('Access-Control-Max-Age', '86400');
        }

        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? 'unknown';
        $cache = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Cache\CacheManager::class)
            ->getCache('cratelimit');

        $slug = $request->getUri()->getPath();
        $cacheKey = 'ratelimit_' . md5($ip . '_' . $slug);


        $data = $cache->get($cacheKey) ?? ['count' => 0, 'timestamp' => time()];

        if ($data) {
            if (isset($data['timestamp']) && $data['timestamp']) {
                if (time() - $data['timestamp'] > $this->window) {
                    $data = ['count' => 0, 'timestamp' => time()];
                }
            }
            $data['count']++;
            if ($data['count'] > $this->limit) {
                return new JsonResponse([
                    'error' => 'Rate limit exceeded',
                    'retry_after' => $this->window - (time() - $data['timestamp'])
                ], 429);

            }
            $cache->set($cacheKey, $data, [], $this->window);
        }



        try {
            if ($request->getAttribute('site')) {
                $site = $request->getAttribute('site');
            } else {
                $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
                $allSites = $siteFinder->getAllSites();
                $targetHost = $request->getUri()->getHost();
                $site = null;
                foreach ($allSites as $s) {
                    if ($s->getBase()->getHost() === $targetHost) {
                        $site = $s;
                        break;
                    }
                }
                if ($site === null) {
                    throw new SiteNotFoundException('Site not found for host ' . $targetHost);
                }
            }
        } catch (SiteNotFoundException $e) {
            $site = null;
        }


        $queryString = $request->getQueryParams();
        $method = strtolower($request->getMethod());
        if (isset($queryString['params'])) {
            $slug = $queryString['params'];
        } else {
            $slug = "";
        }
        if (isset($_SERVER["CONTENT_LENGTH"])) {
            $expectedLength = intval($_SERVER["CONTENT_LENGTH"]);
        } else {
            $expectedLength = 0;
        }
        $rawInput = file_get_contents('php://input', false, stream_context_get_default(), 0, $expectedLength);
        $bodyData = json_decode($rawInput, true);
        $bsController = GeneralUtility::makeInstance(BaseService::class);
        $responseFactory = GeneralUtility::makeInstance(ResponseFactoryInterface::class);
        $response = $responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Access-Control-Allow-Origin', '*')
            ->withHeader('Access-Control-Max-Age', '86400')
            ->withHeader('Cache-Control', 'public, max-age=86400,no-store, no-cache, must-revalidate, post-check=0, pre-check=0, false')
            ->withHeader('Vary', 'origin')
            ->withHeader(
                'Access-Control-Allow-Headers',
                $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? 'Origin, X-Requested-With, Content-Type, Authorization, Cache-Control',
            )
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withHeader('Allow', 'GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS')
            ->withHeader('Pragma', 'no-cache')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS');

        $uploadedData = $request->getUploadedFiles();
        // $site = $request->getAttribute('site');
        $parsedBody = $request->getParsedBody();



        if ($method === "get" && ($slug === "version" || $slug === "version/")) {
            $responSControl = $bsController->versionAction();

            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);

        } else if ($method === "get" && ($slug === "countries" || $slug === "countries/")) {
            $responSControl = $bsController->countryAction();
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "get" && ($slug === "languages" || $slug === "languages/")) {
            if (!$site) {
                return new JsonResponse(['error' => 'Site not found'], 404);
            }
            $responSControl = $bsController->languagesAction($site);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "get" && ($slug === "config" || $slug === "config/")) {
            if (!$site) {
                return new JsonResponse(['error' => 'Site not found'], 404);
            }
            $responSControl = $bsController->getBaseData($site);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "get" && ($slug === "formdata" || $slug === "formdata/")) {
            if (isset($queryString['uid'])) {
                $responSControl = $bsController->formDataAction($queryString['uid']);
                $response->getBody()->write(json_encode($responSControl));
            } else {
                $response->getBody()->write(json_encode(['error' => "slug Missing!!"]));
            }
            return $response;
        } else if ($method === "get" && ($slug === "flexform" || $slug === "flexform/")) {
            if (isset($queryString['uid'])) {
                $responSControl = $bsController->fetchFlexFormAction($queryString['uid']);
                $response->getBody()->write(json_encode($responSControl));
            } else {
                $response->getBody()->write(json_encode(['error' => "slug Missing!!"]));
            }
            return $response;
        } else if ($method === "post" && ($slug === "dbelements" || $slug === "dbelements/")) {
            $responSControl = $bsController->elementDatabaseAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "filedata" || $slug === "filedata/")) {
            $responSControl = $bsController->fetchFileDataAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "fileinfo" || $slug === "fileinfo/")) {
            $responSControl = $bsController->fetchFileInfoAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "removefile" || $slug === "removefile/")) {
            $responSControl = $bsController->removeFileAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "updatefile" || $slug === "updatefile/")) {
            $responSControl = $bsController->fileUpdationAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if (($method === "post" || $method === "get") && ($slug === "getdata" || $slug === "getdata/")) {
            $responSControl = $bsController->resultAction($bodyData, $request);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "storedata" || $slug === "storedata/")) {
            $responSControl = $bsController->storeAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "updatedata" || $slug === "updatedata/")) {
            $responSControl = $bsController->updateAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "upload" || $slug === "upload/")) {
            $responSControl = $bsController->uploadAction($uploadedData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "getimages" || $slug === "getimages/")) {
            if (!$site) {
                return new JsonResponse(['error' => 'Site not found'], 404);
            }
            $responSControl = $bsController->fetchImageAction($bodyData, $site);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "formsubmit" || $slug === "formsubmit/")) {
            $responSControl = $bsController->formSubmitAction($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "post" && ($slug === "formupload" || $slug === "formupload/")) {
            $responSControl = $bsController->formuploadAction($uploadedData, $parsedBody);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else if ($method === "get" && ($slug === "hlfildata" || $slug === "hlfildata/")) {
            if (isset($queryString['uid'])) {
                $responSControl = $bsController->hlfildataAction($queryString['uid']);
                $response->getBody()->write(json_encode($responSControl));
            } else {
                $response->getBody()->write(json_encode(['error' => "slug Missing!!"]));
            }
            return $response;
        } else if ($method === "get" && ($slug === "edata" || $slug === "edata/")) {
            if (isset($queryString['uid']) && isset($queryString['l'])) {
                if (!$site) {
                    return new JsonResponse(['error' => 'Site not found'], 404);
                }
                $responSControl = $bsController->getElmentsData($queryString['uid'], $queryString, $site);
                array_walk_recursive($responSControl, function (&$value) {
                    if (is_string($value)) {
                        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                    }
                });
                return new JsonResponse($responSControl);
            } else {
                $response->getBody()->write(json_encode(['error' => "slug Missing!!"]));
            }
            return $response;
        } else if ($method === "post" && ($slug === "filesdata" || $slug === "filesdata/")) {
            $responSControl = $bsController->getFileDatas($bodyData);
            array_walk_recursive($responSControl, function (&$value) {
                if (is_string($value)) {
                    $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            });
            return new JsonResponse($responSControl);
        } else {
            return $handler->handle($request);
        }


    }


}