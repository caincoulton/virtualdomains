<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use VirtualDomains\Service\VirtualDomainsService;
use VirtualDomains\Tests\Fixture;

final class PluginExtensionTest extends TestCase
{
    /**
     * Verify plugin discovery, isolated settings and runtime access.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testEnabledPluginsProvideValidatedIsolatedConfiguration(): void
    {
        define('_JEXEC', 1);
        $alternateSite = getenv('VD_PLUGIN_TEST_SITE');
        define('JPATH_BASE', ($alternateSite ?: dirname(__DIR__) . '/.runtime/site') . '/administrator');
        $_SERVER['HTTP_HOST'] = 'vd-regression.ddev.site';
        require JPATH_BASE . '/includes/defines.php';
        // Joomla's bootstrap replaces the active handler, so restore PHPUnit's afterwards.
        $testErrorHandler = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        require JPATH_BASE . '/includes/framework.php';
        if ($testErrorHandler !== null) {
            set_error_handler($testErrorHandler);
        }
        $container = Factory::getContainer();
        $container->alias('session.web', 'session.web.administrator')
            ->alias('session', 'session.web.administrator')
            ->alias(Session::class, 'session.web.administrator')
            ->alias(\Joomla\Session\Session::class, 'session.web.administrator')
            ->alias(\Joomla\Session\SessionInterface::class, 'session.web.administrator');
        Factory::$application = $container->get(AdministratorApplication::class);
        Factory::$application->createExtensionNamespaceMap();
        Factory::$application->loadDocument($container->get(DocumentFactoryInterface::class)->createDocument('html'));
        Factory::$language = $container->get(LanguageFactoryInterface::class)->createLanguage('en-GB');
        Factory::getApplication()->loadLanguage(Factory::$language);
        define('JPATH_COMPONENT', JPATH_BASE . '/components/com_virtualdomains');
        define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_COMPONENT);

        $db = $container->get(DatabaseInterface::class);
        $customId = (int) $db->setQuery(
            "SELECT extension_id FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = 'custom'"
        )->loadResult();
        self::assertGreaterThan(0, $customId);
        $oldEnabled = (int) $db->setQuery('SELECT enabled FROM #__extensions WHERE extension_id = ' . $customId)->loadResult();
        $installer = new Installer();
        $installer->setDatabase($db);
        $exampleId = 0;
        $alphaParams = null;
        try {
            self::assertTrue($installer->install(dirname(__DIR__) . '/fixtures/example-plugin'));
            $exampleId = (int) $db->setQuery(
                "SELECT extension_id FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = 'example'"
            )->loadResult();
            self::assertGreaterThan(0, $exampleId);
            $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id IN (' . $customId . ',' . $exampleId . ')')->execute();
            Factory::getCache('com_plugins')->clean();
            (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
            Factory::getApplication()->createExtensionNamespaceMap();

            if (!$alternateSite) {
                // Allow the DDEV PHP-FPM namespace-map cache to revalidate after installation.
                sleep(3);
                $alphaHost = Fixture::host('alpha');
                $alphaParams = $db->setQuery(
                    'SELECT params FROM #__virtualdomains WHERE domain = ' . $db->quote($alphaHost)
                )->loadResult();
                self::assertIsString($alphaParams);
                $runtimeParams = json_decode($alphaParams, true, 512, JSON_THROW_ON_ERROR);
                $runtimeParams['plugins']['example']['title'] = 'runtime-value';
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote(json_encode($runtimeParams, JSON_THROW_ON_ERROR))
                    . ' WHERE domain = ' . $db->quote($alphaHost)
                )->execute();

                $curl = curl_init('https://' . $alphaHost . '/');
                self::assertNotFalse($curl);
                curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
                    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_TIMEOUT => 30,
                ]);
                $response = curl_exec($curl);
                self::assertNotFalse($response, curl_error($curl));
                self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $response);
                self::assertStringContainsString('x-vd-test-domain: ' . $alphaHost, strtolower($response));
                self::assertStringContainsString('x-vd-test-config: runtime-value', strtolower($response));
                curl_close($curl);
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote($alphaParams)
                    . ' WHERE domain = ' . $db->quote($alphaHost)
                )->execute();
                $alphaParams = null;
            }

            $sql = file_get_contents(dirname(__DIR__, 2) . '/com_virtualdomains/admin/sql/install.mysql.sql');
            self::assertIsString($sql);
            $db->setQuery(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $sql))->execute();
            $db->setQuery(
                "INSERT INTO #__virtualdomains (id, domain, template, template_style_id, params) "
                . "VALUES (1, 'one.example', '', 0, "
                . $db->quote('{"plugins":{"other":{"keep":"yes"},"custom":{"colour":"blue"}}}') . ')'
            )->execute();

            $model = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
                ->createModel('Virtualdomain', 'Administrator', ['ignore_request' => true]);
            $model->setState('virtualdomain.id', 1);
            $form = $model->getForm();
            self::assertNotFalse($form);
            self::assertArrayHasKey('vdplugin_6_custom_custom', $form->getFieldsets());
            self::assertArrayHasKey('vdplugin_7_example_settings', $form->getFieldsets());
            self::assertNotNull($form->getField('rows', 'params.plugins.custom'));
            self::assertNotNull($form->getField('title', 'params.plugins.example'));
            $rows = $form->getValue('rows', 'params.plugins.custom');
            self::assertSame('blue', reset($rows)['value']);

            $rootId = $alternateSite ? (int) $db->setQuery("SELECT id FROM #__menu WHERE alias = 'vd-transfer-root'")->loadResult() : 201;
            $homeId = $alternateSite ? (int) $db->setQuery("SELECT id FROM #__menu WHERE alias = 'vd-transfer-home'")->loadResult() : 202;
            self::assertGreaterThan(0, $rootId);
            self::assertGreaterThan(0, $homeId);
            $data = [
                'id' => 1, 'domain' => 'one.example', 'state' => 1, 'template_style_id' => 0,
                'language_roots' => [['vdroot_menuid' => $rootId, 'home_menuid' => $homeId]],
                'params' => ['plugins' => [
                    'custom' => ['present' => 1, 'rows' => ['row' => ['key' => 'colour', 'value' => 'green']]],
                    'example' => ['title' => 'Example', 'options' => ['enabled' => '1']],
                ]],
            ];
            $invalid = $data;
            $invalid['params']['plugins']['example']['title'] = '';
            self::assertFalse($model->validate($form, $invalid));
            $valid = $model->validate($form, $data);
            self::assertIsArray($valid, implode('; ', array_map('strval', $model->getErrors())));
            self::assertTrue($model->save($valid), (string) $model->getError());
            $row = $db->setQuery("SELECT * FROM #__virtualdomains WHERE id = 1")->loadObject();
            $service = VirtualDomainsService::getInstance();
            self::assertSame('yes', $service->getExtensionConfig($row, 'other', 'keep'));
            self::assertSame('Example', $service->getExtensionConfig($row, 'example', 'title'));
            self::assertSame('1', (string) $service->getExtensionConfig($row, 'example', 'options.enabled'));
            self::assertSame('green', json_decode($row->params, true)['plugins']['custom']['colour']);
            self::assertObjectNotHasProperty('custom_config', $row);
            self::assertObjectNotHasProperty('vdroot_menuid', $row);

            $db->setQuery('UPDATE #__extensions SET enabled = 0 WHERE extension_id = ' . $customId)->execute();
            Factory::getCache('com_plugins')->clean();
            (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
            $disabled = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
                ->createModel('Virtualdomain', 'Administrator', ['ignore_request' => true]);
            $disabled->setState('virtualdomain.id', 1);
            $disabledForm = $disabled->getForm();
            self::assertArrayNotHasKey('vdplugin_6_custom_custom', $disabledForm->getFieldsets());
            self::assertArrayHasKey('vdplugin_7_example_settings', $disabledForm->getFieldsets());
            self::assertTrue($disabled->save([
                'id' => 1,
                'params' => ['plugins' => ['example' => ['title' => 'Changed', 'options' => ['enabled' => '0']]]],
            ]), (string) $disabled->getError());
            $row = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame('green', $service->getExtensionConfig($row, 'custom', 'colour'));
            self::assertFalse($disabled->save([
                'id' => 1, 'params' => ['plugins' => ['custom' => ['rows' => []]]],
            ]));

            $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id = ' . $customId)->execute();
            Factory::getCache('com_plugins')->clean();
            (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
            $reenabled = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
                ->createModel('Virtualdomain', 'Administrator', ['ignore_request' => true]);
            $reenabled->setState('virtualdomain.id', 1);
            $reenabledForm = $reenabled->getForm();
            self::assertArrayHasKey('vdplugin_6_custom_custom', $reenabledForm->getFieldsets());
            $rows = $reenabledForm->getValue('rows', 'params.plugins.custom');
            self::assertSame('green', reset($rows)['value']);

            $data['params']['plugins']['custom']['rows'] = [
                ['key' => 'present', 'value' => 'one'],
                ['key' => 'rows', 'value' => 'two'],
                ['key' => 'dotted.key', 'value' => 'three'],
            ];
            $valid = $reenabled->validate($reenabledForm, $data);
            self::assertIsArray($valid);
            self::assertTrue($reenabled->save($valid), (string) $reenabled->getError());
            $edited = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame(
                ['present' => 'one', 'rows' => 'two', 'dotted.key' => 'three'],
                $service->getExtensionConfig($edited, 'custom')
            );
            $data['params']['plugins']['custom']['rows'] = [];
            $valid = $reenabled->validate($reenabledForm, $data);
            self::assertIsArray($valid);
            self::assertArrayHasKey('rows', $valid['params']['plugins']['custom']);
            self::assertTrue($reenabled->save($valid), (string) $reenabled->getError());
            $edited = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame([], $service->getExtensionConfig($edited, 'custom'));
            self::assertInstanceOf(\stdClass::class, json_decode($edited->params)->plugins->custom);
            self::assertTrue($reenabled->save([
                'id' => 1,
                'params' => ['plugins' => ['custom' => ['present' => 'one', 'rows' => 'two']]],
            ]), (string) $reenabled->getError());
            $edited = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame(['present' => 'one', 'rows' => 'two'], $service->getExtensionConfig($edited, 'custom'));
            $data['params']['plugins']['custom']['rows'] = [
                ['key' => 'same', 'value' => 'first'],
                ['key' => 'same', 'value' => 'second'],
            ];
            $valid = $reenabled->validate($reenabledForm, $data);
            self::assertIsArray($valid);
            self::assertFalse($reenabled->save($valid));
            self::assertStringContainsString('duplicate', (string) $reenabled->getError());
            $edited = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame(['present' => 'one', 'rows' => 'two'], $service->getExtensionConfig($edited, 'custom'));

            $db->setQuery(
                "INSERT INTO #__virtualdomains (id, domain, template, template_style_id, params) "
                . "VALUES (2, 'two.example', '', 0, " . $db->quote('{"plugins":{"example":{"title":"Separate"}}}') . ')'
            )->execute();
            $otherRow = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 2')->loadObject();
            self::assertSame('Separate', $service->getExtensionConfig($otherRow, 'example', 'title'));
            self::assertSame('Changed', $service->getExtensionConfig($row, 'example', 'title'));
        } finally {
            if ($alphaParams !== null) {
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote($alphaParams)
                    . ' WHERE domain = ' . $db->quote(Fixture::host('alpha'))
                )->execute();
            }
            $db->setQuery('UPDATE #__extensions SET enabled = ' . $oldEnabled . ' WHERE extension_id = ' . $customId)->execute();
            if ($exampleId > 0) {
                self::assertNotFalse($installer->uninstall('plugin', $exampleId));
            }
            Factory::getCache('com_plugins')->clean();
        }
    }
}
