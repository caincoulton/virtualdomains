<?php

declare(strict_types=1);

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Janguo\Component\VirtualDomains\Administrator\Service\DomainTransfer;

if ($argc !== 3 || !in_array($argv[2], ['installed', 'removed', 'reinstalled'], true)) {
    throw new InvalidArgumentException('Usage: clean-install-check.php SITE installed|removed|reinstalled');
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
$removed = $argv[2] === 'removed';

/**
 * Fail the clean-install check when an expected condition is not met.
 *
 * @param bool $condition Condition to verify.
 * @param string $message Failure message.
 * @return void
 */
function requireCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach ([
    ['package', 'pkg_virtualdomains', ''],
    ['component', 'com_virtualdomains', ''],
    ['library', 'virtualdomains', ''],
    ['plugin', 'virtualdomains', 'system'],
    ['plugin', 'custom', 'virtualdomains'],
    ['plugin', 'mail', 'virtualdomains'],
    ['plugin', 'metadata', 'virtualdomains'],
    ['plugin', 'favicons', 'virtualdomains'],
    ['plugin', 'opengraph', 'virtualdomains'],
    ['plugin', 'analytics', 'virtualdomains'],
] as [$type, $element, $folder]) {
    $query = $db->getQuery(true)
        ->select('COUNT(*)')
        ->from($db->quoteName('#__extensions'))
        ->where($db->quoteName('type') . ' = ' . $db->quote($type))
        ->where($db->quoteName('element') . ' = ' . $db->quote($element))
        ->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
    $count = (int) $db->setQuery($query)->loadResult();
    requireCheck($count === ($removed ? 0 : 1), "Unexpected $type registration count: $count");
}

if (!$removed) {
    foreach (['mail', 'metadata'] as $element) {
        $enabled = $db->setQuery(
            "SELECT enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = " . $db->quote($element)
        )->loadResult();
        requireCheck((int) $enabled === 1, "The $element plugin was not enabled on installation");
    }
    if ($argv[2] === 'installed') {
        foreach (['favicons', 'opengraph', 'analytics'] as $element) {
            $enabled = $db->setQuery(
                "SELECT enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = " . $db->quote($element)
            )->loadResult();
            requireCheck((int) $enabled === 0, "The $element plugin must be disabled on installation");
        }
    }
}

$tables = $db->getTableList();
$prefix = $db->getPrefix();
requireCheck(!in_array($prefix . 'virtualdomain', $tables, true), 'Legacy domain table exists');
requireCheck(
    in_array($prefix . 'virtualdomains', $tables, true) !== $removed,
    'Unexpected current domain table after package operation'
);

if ($removed) {
    exit(0);
}
$columns = $db->getTableColumns('#__virtualdomains');
requireCheck(
    !isset($columns['custom_config']) && !isset($columns['vdroot_menuid']) && !isset($columns['menuid']),
    'Obsolete domain columns still exist'
);

$componentId = (int) $db->setQuery(
    'SELECT extension_id FROM #__extensions WHERE type = ' . $db->quote('component')
    . ' AND element = ' . $db->quote('com_virtualdomains')
)->loadResult();
$schemaVersion = $db->setQuery(
    'SELECT version_id FROM #__schemas WHERE extension_id = ' . $componentId
)->loadResult();
$updates = glob(JPATH_BASE . '/components/com_virtualdomains/sql/updates/*.sql');
requireCheck($updates !== false && $updates !== [], 'No installed component schema updates found');
$versions = array_map(static fn (string $file): string => basename($file, '.sql'), $updates);
usort($versions, 'version_compare');
$latestUpdate = end($versions);
requireCheck($schemaVersion === $latestUpdate, 'Incorrect component schema version');
requireCheck((int) $db->setQuery('SELECT COUNT(*) FROM #__virtualdomains')->loadResult() === 0, 'Domain table is not empty');

$app = Factory::getApplication();
$app->bootComponent('com_virtualdomains');
$transfer = new DomainTransfer($db);
$exportPath = $argv[1] . '/tmp/vd-transfer-test.json';
if ($argv[2] === 'reinstalled') {
    $export = file_get_contents($exportPath);
    requireCheck($export !== false, 'Could not read the exported configuration');
    requireCheck($transfer->import($export) === 1, 'Could not restore the exported domain');
    $row = $db->setQuery('SELECT * FROM #__virtualdomains WHERE domain = ' . $db->quote('fresh.example'))->loadObject();
    requireCheck($row !== null, 'The exported domain was not restored');
    requireCheck(json_decode($row->params)->sitename === 'Fresh', 'Domain settings were not restored');
    requireCheck(json_decode($row->params)->plugins->custom->colour === 'blue', 'Custom values were not restored');
    $roots = \VirtualDomains\Service\VirtualDomainsService::getInstance()->getLanguageRoots($row);
    requireCheck(count($roots) === 1, 'Domain menu roots were not restored');
    exit(0);
}

/**
 * Create a published site menu item for the transfer fixture.
 *
 * @param int $parent Parent menu item ID.
 * @param string $title Menu item title.
 * @param string $alias Menu item alias.
 * @param string $link Menu item URL.
 * @param int $componentId Component extension ID.
 * @return int Created menu item ID.
 */
$createMenu = static function (int $parent, string $title, string $alias, string $link, int $componentId): int {
    $menu = Table::getInstance('Menu');
    $menu->setLocation($parent, 'last-child');
    requireCheck($menu->bind([
        'menutype' => 'mainmenu', 'title' => $title, 'alias' => $alias,
        'link' => $link, 'type' => 'component', 'published' => 1,
        'component_id' => $componentId, 'access' => 1, 'language' => '*',
        'client_id' => 0, 'params' => '{}',
    ]), 'Could not bind the test menu item');
    requireCheck($menu->check(), 'Invalid test menu item: ' . $menu->getError());
    requireCheck($menu->store(), 'Could not save the test menu item: ' . $menu->getError());
    requireCheck($menu->rebuildPath((int) $menu->id), 'Could not rebuild the test menu path');
    return (int) $menu->id;
};
$rootId = $createMenu(1, 'Transfer root', 'vd-transfer-root', 'index.php?option=com_virtualdomains&view=vdroot', $componentId);
$contentId = (int) $db->setQuery(
    'SELECT extension_id FROM #__extensions WHERE type = ' . $db->quote('component')
    . ' AND element = ' . $db->quote('com_content')
)->loadResult();
$homeId = $createMenu($rootId, 'Transfer home', 'vd-transfer-home', 'index.php?option=com_content&view=article&id=1', $contentId);

$model = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
    ->createModel('Virtualdomain', 'Administrator', [
        'ignore_request' => true,
        'events_map' => ['save' => 'vd-regression-no-plugins'],
    ]);
requireCheck($model !== null, 'Could not create the domain model');
requireCheck($model->save([
    'domain' => 'fresh.example',
    'state' => 1,
    'template_style_id' => 0,
    'params' => ['sitename' => 'Fresh'],
    'language_roots' => [['vdroot_menuid' => $rootId, 'home_menuid' => $homeId]],
]), 'Could not save a domain: ' . $model->getError());
$db->setQuery(
    'UPDATE #__virtualdomains SET params = '
    . $db->quote('{"sitename":"Fresh","plugins":{"custom":{"colour":"blue"}}}')
    . ' WHERE domain = ' . $db->quote('fresh.example')
)->execute();

$row = $db->setQuery(
    'SELECT language_roots FROM #__virtualdomains WHERE domain = ' . $db->quote('fresh.example')
)->loadObject();
requireCheck($row !== null, 'Saved domain was not found');
$roots = json_decode($row->language_roots, true, 512, JSON_THROW_ON_ERROR);
requireCheck(
    (int) ($roots[0]['vdroot_menuid'] ?? 0) === $rootId && (int) ($roots[0]['home_menuid'] ?? 0) === $homeId,
    'Saved domain menu roots were not preserved'
);
requireCheck(file_put_contents($exportPath, $transfer->export()) !== false, 'Could not export the domain configuration');
