<?php
 return [
	'frontend' => [
		't3headless/cachehashfix' => [
			'target' => \Crayon\T3headless\Middleware\CacheHashFixer::class,
			'before' => [
				'typo3/cms-frontend/page-resolver',
			],
			'after' => [
				'typo3/cms-frontend/site',
			],
		],
		't3headless/resolver' => [
			'target' => \Crayon\T3headless\Middleware\PageResolver::class, 
			'after' => [
				 'typo3/cms-frontend/typoscript',
			],
		]
	]
];