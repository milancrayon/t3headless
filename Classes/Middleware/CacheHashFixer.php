<?php
namespace Crayon\T3headless\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class CacheHashFixer implements MiddlewareInterface
{
    /**
     * 
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site'); 
        $basePath = "/api";
        if ($site) {
            $path = $request->getUri()->getPath() ?: '/'; 
            if (strpos($path, $basePath . '/') === 0) {
                $GLOBALS['TYPO3_CONF_VARS']['FE']['pageNotFoundOnCHashError'] = false;
                $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['enforceValidation'] = false;
            }
        } 
        return $handler->handle($request);
    }

}