<?php

declare (strict_types=1);
/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use OCP\App\IAppManager;
use OCP\Server;

define('PHPUNIT_RUN', 1);

$serverRoot = getenv('NEXTCLOUD_SERVER_ROOT') ?: dirname(__DIR__, 3);
if (getenv('FULLTEXTSEARCH_UNIT_ONLY') === '1') {
	require_once $serverRoot . '/3rdparty/autoload.php';
	$loader = require dirname(__DIR__) . '/vendor/autoload.php';
	$loader->setClassMapAuthoritative(false);
	$loader->addPsr4('OCP\\', $serverRoot . '/lib/public');
	$loader->addPsr4('OC\\', $serverRoot . '/lib/private');
	return;
}

require_once $serverRoot . '/lib/base.php';

\OC::$composerAutoloader->addPsr4('Test\\', OC::$SERVERROOT . '/tests/lib/', true);
\OC::$composerAutoloader->addPsr4('Tests\\', OC::$SERVERROOT . '/tests/', true);

Server::get(IAppManager::class)->loadApps(['fulltextsearch']);

OC_Hook::clear();
