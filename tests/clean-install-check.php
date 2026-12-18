<?php

declare(strict_types=1);

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;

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
    'language_roots' => [['vdroot_menuid' => 201, 'home_menuid' => 202]],
]), 'Could not save a domain: ' . $model->getError());

$row = $db->setQuery(
    'SELECT menuid, language_roots FROM #__virtualdomains WHERE domain = ' . $db->quote('fresh.example')
)->loadObject();
requireCheck($row !== null, 'Saved domain was not found');
requireCheck((int) $row->menuid === 0, 'Saved domain has an unexpected legacy menu ID');
$roots = json_decode($row->language_roots, true, 512, JSON_THROW_ON_ERROR);
requireCheck(
    (int) ($roots[0]['vdroot_menuid'] ?? 0) === 201 && (int) ($roots[0]['home_menuid'] ?? 0) === 202,
    'Saved domain menu roots were not preserved'
);
