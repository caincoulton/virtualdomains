<?php

declare(strict_types=1);

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Updater\Updater;
use Joomla\Database\DatabaseInterface;

if ($argc !== 4) {
    throw new InvalidArgumentException('Usage: update-check.php SITE FEED PACKAGE');
}

define('_JEXEC', 1);
define('JPATH_BASE', $argv[1] . '/administrator');
$_SERVER['HTTP_HOST'] = 'vd-regression.ddev.site';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();
$container->alias('session.web', 'session.web.administrator')
    ->alias('session', 'session.web.administrator')
    ->alias(Session::class, 'session.web.administrator')
    ->alias(\Joomla\Session\Session::class, 'session.web.administrator')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.web.administrator');
Factory::$application = $container->get(AdministratorApplication::class);
Factory::$application->createExtensionNamespaceMap();
Factory::$application->loadDocument($container->get(DocumentFactoryInterface::class)->createDocument('html'));
$db = $container->get(DatabaseInterface::class);

function requireUpdateCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$package = $db->setQuery(
    "SELECT extension_id, client_id, manifest_cache FROM #__extensions WHERE type = 'package' AND element = 'pkg_virtualdomains'"
)->loadObject();
requireUpdateCheck($package !== null, 'Package registration missing');
$packageId = (int) $package->extension_id;
requireUpdateCheck((int) $package->client_id === 0, 'Unexpected package client ID');
$site = $db->setQuery(
    'SELECT s.update_site_id, s.location FROM #__update_sites AS s'
    . ' INNER JOIN #__update_sites_extensions AS e ON s.update_site_id = e.update_site_id'
    . ' WHERE e.extension_id = ' . $packageId
)->loadObject();
$expectedUrl = 'https://github.com/caincoulton/virtualdomains/releases/latest/download/vd-update.xml';
requireUpdateCheck($site !== null && $site->location === $expectedUrl, 'Package update site was not registered');

$manifest = json_decode($package->manifest_cache, true, 512, JSON_THROW_ON_ERROR);
$feed = simplexml_load_file($argv[2]);
requireUpdateCheck($feed !== false, 'Could not load generated update feed');
requireUpdateCheck((string) $feed->update->version === $manifest['version'], 'Feed version differs from installed package');

$id = bin2hex(random_bytes(8));
$webRoot = __DIR__ . '/.runtime/site/media';
$feedPath = $webRoot . '/vd-update-' . $id . '.xml';
$packagePath = $webRoot . '/vd-update-' . $id . '.zip';
$base = 'http://127.0.0.1/media/vd-update-' . $id;

try {
    requireUpdateCheck(copy($argv[3], $packagePath), 'Could not copy update package');
    $feed->update->downloads->downloadurl = $base . '.zip';
    requireUpdateCheck($feed->asXML($feedPath), 'Could not write test update feed');
    $response = \Joomla\CMS\Http\HttpFactory::getHttp()->get($base . '.xml');
    requireUpdateCheck($response->getStatusCode() === 200, 'Test update feed returned HTTP ' . $response->getStatusCode());

    $manifest['version'] = '0.0.1';
    $db->setQuery(
        'UPDATE #__extensions SET manifest_cache = ' . $db->quote(json_encode($manifest, JSON_THROW_ON_ERROR))
        . ' WHERE extension_id = ' . $packageId
    )->execute();
    $db->setQuery(
        'UPDATE #__update_sites SET location = ' . $db->quote($base . '.xml')
        . ', last_check_timestamp = 0 WHERE update_site_id = ' . (int) $site->update_site_id
    )->execute();
    $db->setQuery(
        "UPDATE #__extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = 'mail'"
    )->execute();

    Updater::getInstance()->findUpdates($packageId, 0);
    $update = $db->setQuery(
        'SELECT update_id, extension_id, version FROM #__updates WHERE extension_id = ' . $packageId
    )->loadObject();
    requireUpdateCheck(
        $update !== null,
        'Joomla did not discover the package update: ' . json_encode(Factory::getApplication()->getMessageQueue(), JSON_THROW_ON_ERROR)
    );
    requireUpdateCheck((string) $update->version === (string) $feed->update->version, 'Joomla discovered the wrong version');

    $model = Factory::getApplication()->bootComponent('com_installer')->getMVCFactory()
        ->createModel('Update', 'Administrator', ['ignore_request' => true]);
    requireUpdateCheck($model !== null, 'Could not create Joomla update model');
    $model->update([(int) $update->update_id]);
    requireUpdateCheck((bool) $model->getState('result'), 'Joomla could not install the package update');
    $updated = $db->setQuery(
        'SELECT manifest_cache FROM #__extensions WHERE extension_id = ' . $packageId
    )->loadResult();
    $updatedManifest = json_decode($updated, true, 512, JSON_THROW_ON_ERROR);
    requireUpdateCheck($updatedManifest['version'] === (string) $feed->update->version, 'Package version was not updated');
    requireUpdateCheck(
        (int) $db->setQuery("SELECT COUNT(*) FROM #__virtualdomains WHERE domain = 'fresh.example'")->loadResult() === 1,
        'Domain configuration was lost during update'
    );
    $pluginStates = $db->setQuery(
        "SELECT element, enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element IN ('mail', 'metadata')"
    )->loadAssocList('element');
    requireUpdateCheck(isset($pluginStates['mail'], $pluginStates['metadata']), 'Domain override plugins were lost during update');
    requireUpdateCheck((int) $pluginStates['mail']['enabled'] === 0, 'Update re-enabled a disabled Mail plugin');
    requireUpdateCheck((int) $pluginStates['metadata']['enabled'] === 1, 'Update disabled the Metadata plugin');
    $currentSites = (int) $db->setQuery(
        'SELECT COUNT(*) FROM #__update_sites AS s'
        . ' INNER JOIN #__update_sites_extensions AS e ON s.update_site_id = e.update_site_id'
        . ' WHERE e.extension_id = ' . $packageId . ' AND s.location = ' . $db->quote($expectedUrl)
    )->loadResult();
    requireUpdateCheck($currentSites === 1, 'Current package update site was not registered');
} finally {
    if (is_file($feedPath) && !unlink($feedPath)) {
        throw new RuntimeException('Could not remove test update feed: ' . $feedPath);
    }
    if (is_file($packagePath) && !unlink($packagePath)) {
        throw new RuntimeException('Could not remove test update package: ' . $packagePath);
    }
}

echo "Joomla discovered and installed the package update.\n";
