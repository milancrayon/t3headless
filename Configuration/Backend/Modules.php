<?php
use Crayon\T3headless\Controller\ElementsController;

return [
    't3headless' => [
        'parent' => 'web',
        'position' => ['after' => 'web_info'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/t3headless',
        'labels' => 'LLL:EXT:t3headless/Resources/Private/Language/locallang_t3headless.xlf',
        'iconIdentifier' => 't3headless-be',
        'extensionName' => 'T3Headless',
        'controllerActions' => [
            ElementsController::class => [
                'index',
            ],
        ],
    ],
];
