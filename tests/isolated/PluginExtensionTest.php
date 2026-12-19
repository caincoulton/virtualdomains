<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Janguo\Component\VirtualDomains\Administrator\Service\PluginForms;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use VirtualDomains\Service\VirtualDomainsService;
use VirtualDomains\Tests\Fixture;

final class PluginExtensionTest extends TestCase
{
    /**
     * Verify first-install activation and preservation of later choices.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBundledOverridePluginInstallersPreserveDisabledStateOnUpdate(): void
    {
        define('_JEXEC', 1);
        $alternateSite = getenv('VD_PLUGIN_TEST_SITE');
        define('JPATH_BASE', ($alternateSite ?: dirname(__DIR__) . '/.runtime/site') . '/administrator');
        require JPATH_BASE . '/includes/defines.php';
        $testErrorHandler = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        require JPATH_BASE . '/includes/framework.php';
        if ($testErrorHandler !== null) {
            set_error_handler($testErrorHandler);
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery(
            'CREATE TEMPORARY TABLE #__extensions (extension_id INT PRIMARY KEY, type VARCHAR(32), folder VARCHAR(32), element VARCHAR(32), enabled INT)'
        )->execute();
        $db->setQuery(
            "INSERT INTO #__extensions VALUES (1, 'plugin', 'virtualdomains', 'mail', 0), "
            . "(2, 'plugin', 'virtualdomains', 'metadata', 0), (3, 'plugin', 'virtualdomains', 'custom', 0), "
            . "(4, 'plugin', 'system', 'mail', 0)"
        )->execute();
        $adapter = $this->createStub(InstallerAdapter::class);
        foreach (['mail' => 1, 'metadata' => 2] as $element => $id) {
            $installer = require dirname(__DIR__, 2) . '/plg_virtualdomains_' . $element . '/script.php';
            self::assertInstanceOf(InstallerScriptInterface::class, $installer);
            self::assertTrue($installer->install($adapter));
            self::assertSame(1, (int) $db->setQuery('SELECT enabled FROM #__extensions WHERE extension_id = ' . $id)->loadResult());
            $db->setQuery('UPDATE #__extensions SET enabled = 0 WHERE extension_id = ' . $id)->execute();
            self::assertTrue($installer->update($adapter));
            self::assertSame(0, (int) $db->setQuery('SELECT enabled FROM #__extensions WHERE extension_id = ' . $id)->loadResult());
        }
        self::assertSame(0, (int) $db->setQuery('SELECT SUM(enabled) FROM #__extensions')->loadResult());
    }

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
        $overridePlugins = $db->setQuery(
            "SELECT extension_id, enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element IN ('mail', 'metadata')"
        )->loadObjectList();
        self::assertCount(2, $overridePlugins);
        $installer = new Installer();
        $installer->setDatabase($db);
        $exampleId = 0;
        $alphaParams = null;
        $alphaAuthor = null;
        try {
            self::assertTrue($installer->install(dirname(__DIR__) . '/fixtures/example-plugin'));
            $exampleId = (int) $db->setQuery(
                "SELECT extension_id FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains' AND element = 'example'"
            )->loadResult();
            self::assertGreaterThan(0, $exampleId);
            $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id IN (' . $customId . ',' . $exampleId . ')')->execute();
            foreach ($overridePlugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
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
                $alphaAuthor = $db->setQuery('SELECT created_by_alias FROM #__content WHERE id = 201')->loadResult();
                self::assertIsString($alphaAuthor);
                $db->setQuery("UPDATE #__content SET created_by_alias = 'Metadata Test Author' WHERE id = 201")->execute();
                $runtimeParams = json_decode($alphaParams, true, 512, JSON_THROW_ON_ERROR);
                $runtimeParams['plugins']['example']['title'] = 'runtime-value';
                $runtimeParams['plugins']['mail'] = [
                    'fromname' => 'Alpha Sender', 'mailfrom' => 'alpha@example.test', 'mailer' => 'smtp',
                    'smtphost' => 'smtp.example.test', 'smtpport' => '2525', 'smtpauth' => '1',
                    'smtpsecure' => 'tls', 'smtpuser' => 'fixture-user', 'smtppass' => 'fixture-password',
                ];
                $runtimeParams['plugins']['metadata'] = [
                    'metadesc' => 'Alpha description', 'robots' => 'noindex, nofollow',
                    'metarights' => 'Alpha content rights', 'metaauthor' => '0', 'metaversion' => '1',
                ];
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
                self::assertStringContainsString('x-vd-test-mailer: smtp', strtolower($response));
                self::assertStringContainsString('x-vd-test-from: alpha@example.test', strtolower($response));
                self::assertStringContainsString('x-vd-test-from-name: alpha sender', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-host: smtp.example.test', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-port: 2525', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-auth: yes', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-user: fixture-user', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-password: matched', strtolower($response));
                self::assertStringContainsString('x-vd-test-smtp-security: tls', strtolower($response));
                self::assertStringContainsString('x-vd-test-meta-description: alpha description', strtolower($response));
                self::assertStringContainsString('x-vd-test-robots: noindex, nofollow', strtolower($response));
                self::assertStringContainsString('x-vd-test-meta-rights: alpha content rights', strtolower($response));
                self::assertStringContainsString('x-vd-test-meta-author: 0', strtolower($response));
                self::assertStringContainsString('x-vd-test-meta-version: 1', strtolower($response));
                self::assertStringContainsString('name="rights" content="Alpha content rights"', $response);
                self::assertStringContainsString('name="generator" content="Joomla! - Open Source Content Management - Version ', $response);
                self::assertStringNotContainsString('name="author" content="Metadata Test Author"', $response);
                curl_setopt($curl, CURLOPT_URL, 'https://' . Fixture::host('beta') . '/');
                $otherResponse = curl_exec($curl);
                self::assertNotFalse($otherResponse, curl_error($curl));
                self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $otherResponse);
                self::assertStringNotContainsString('x-vd-test-from: alpha@example.test', strtolower($otherResponse));
                self::assertStringNotContainsString('x-vd-test-meta-description: alpha description', strtolower($otherResponse));
                self::assertStringNotContainsString('x-vd-test-meta-rights: alpha content rights', strtolower($otherResponse));
                $runtimeParams['plugins']['mail']['smtpauth'] = '0';
                $runtimeParams['plugins']['metadata']['metaauthor'] = '1';
                $runtimeParams['plugins']['metadata']['metaversion'] = '0';
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote(json_encode($runtimeParams, JSON_THROW_ON_ERROR))
                    . ' WHERE domain = ' . $db->quote($alphaHost)
                )->execute();
                curl_setopt($curl, CURLOPT_URL, 'https://' . $alphaHost . '/');
                $withoutAuth = curl_exec($curl);
                self::assertNotFalse($withoutAuth, curl_error($curl));
                self::assertStringContainsString('x-vd-test-smtp-auth: no', strtolower($withoutAuth));
                self::assertStringContainsString('x-vd-test-meta-author: 1', strtolower($withoutAuth));
                self::assertStringContainsString('x-vd-test-meta-version: 0', strtolower($withoutAuth));
                self::assertStringContainsString('name="author" content="Metadata Test Author"', $withoutAuth);
                self::assertStringNotContainsString('name="generator" content="Joomla! - Open Source Content Management - Version ', $withoutAuth);
                $runtimeParams['plugins']['mail']['mailer'] = '';
                $runtimeParams['plugins']['mail']['smtphost'] = 'stale.example.test';
                $runtimeParams['plugins']['mail']['sendmail'] = '/stale/sendmail';
                $runtimeParams['plugins']['metadata']['metarights'] = '';
                $runtimeParams['plugins']['metadata']['metaauthor'] = '';
                $runtimeParams['plugins']['metadata']['metaversion'] = '';
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote(json_encode($runtimeParams, JSON_THROW_ON_ERROR))
                    . ' WHERE domain = ' . $db->quote($alphaHost)
                )->execute();
                $globalTransport = curl_exec($curl);
                self::assertNotFalse($globalTransport, curl_error($curl));
                self::assertStringContainsString('x-vd-test-stale-transport: no', strtolower($globalTransport));
                self::assertStringContainsString('x-vd-test-from: alpha@example.test', strtolower($globalTransport));
                foreach (['meta-author', 'meta-version'] as $name) {
                    self::assertSame(1, preg_match('/^x-vd-test-' . $name . ': ([01])\\r?$/mi', $otherResponse, $globalValue));
                    self::assertSame(1, preg_match('/^x-vd-test-' . $name . ': ([01])\\r?$/mi', $globalTransport, $domainValue));
                    self::assertSame($globalValue[1], $domainValue[1]);
                }
                self::assertStringNotContainsString('x-vd-test-meta-rights: alpha content rights', strtolower($globalTransport));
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
            self::assertSame('col-12 col-lg-8', $form->getFieldsets()['vdplugin_7_example_settings']->columns);
            self::assertSame('col-12 col-md-4 col-xl-3', $form->getFieldsets()['vdplugin_7_example_first']->columns);
            self::assertSame('col-12 col-md-8 col-xl-9', $form->getFieldsets()['vdplugin_7_example_second']->columns);
            self::assertObjectNotHasProperty('columns', $form->getFieldsets()['vdplugin_6_custom_custom']);
            self::assertArrayHasKey('vdplugin_4_mail_identity', $form->getFieldsets());
            self::assertArrayHasKey('vdplugin_4_mail_sending', $form->getFieldsets());
            self::assertSame('vdplugin_4_mail_mail', $form->getFieldsets()['vdplugin_4_mail_identity']->tab);
            self::assertSame('vdplugin_4_mail_mail', $form->getFieldsets()['vdplugin_4_mail_sending']->tab);
            $examplePath = JPATH_PLUGINS . '/virtualdomains/example/forms/domain.xml';
            $exampleXml = file_get_contents($examplePath);
            self::assertIsString($exampleXml);
            try {
                foreach ([
                    'col col-sm-auto col-md-12 col-lg col-xl-1 col-xxl-3' => true,
                    'col-0' => false,
                    'col-md-13' => false,
                    'col-md-4 other' => false,
                    'col-md-4" onclick="alert(1)' => false,
                    '' => false,
                ] as $columns => $valid) {
                    $modified = str_replace(
                        'col-12 col-md-4 col-xl-3',
                        htmlspecialchars($columns, ENT_QUOTES | ENT_XML1, 'UTF-8'),
                        $exampleXml
                    );
                    self::assertNotFalse(file_put_contents($examplePath, $modified));
                    try {
                        PluginForms::append(new Form('column-test'));
                        self::assertTrue($valid, 'Invalid columns were accepted: ' . $columns);
                    } catch (\UnexpectedValueException $exception) {
                        self::assertFalse($valid, $exception->getMessage());
                        self::assertStringContainsString('Invalid Virtual Domains plugin columns', $exception->getMessage());
                    }
                }
            } finally {
                self::assertNotFalse(file_put_contents($examplePath, $exampleXml));
            }
            foreach (['sendmail' => 'sendmail', 'smtphost' => 'smtp', 'smtpport' => 'smtp',
                'smtpsecure' => 'smtp', 'smtpauth' => 'smtp', 'smtpuser' => 'smtp', 'smtppass' => 'smtp'] as $field => $transport) {
                $showon = $form->getFieldAttribute($field, 'showon', '', 'params.plugins.mail');
                $condition = \Joomla\CMS\Form\FormHelper::parseShowOnConditions($showon, 'jform', 'params.plugins.mail');
                self::assertSame('jform[params][plugins][mail][mailer]', $condition[0]['field']);
                self::assertSame([$transport], $condition[0]['values']);
                if (in_array($field, ['smtpuser', 'smtppass'], true)) {
                    self::assertSame('jform[params][plugins][mail][smtpauth]', $condition[1]['field']);
                    self::assertSame(['1'], $condition[1]['values']);
                    self::assertSame('AND', $condition[1]['op']);
                }
            }
            self::assertArrayHasKey('vdplugin_8_metadata_metadata', $form->getFieldsets());
            foreach (['metarights', 'metaauthor', 'metaversion'] as $field) {
                self::assertNotNull($form->getField($field, 'params.plugins.metadata'));
            }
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
                    'mail' => ['fromname' => 'Domain sender', 'mailfrom' => 'domain@example.test',
                        'mailer' => 'mail', 'sendmail' => '/test/sendmail',
                        'smtpport' => '2525', 'smtpauth' => '0', 'smtppass' => 'fixture-password'],
                    'metadata' => ['metadesc' => 'Domain description', 'robots' => 'index, follow',
                        'metarights' => 'Domain rights', 'metaauthor' => '0', 'metaversion' => '1'],
                ]],
            ];
            $invalid = $data;
            $invalid['params']['plugins']['example']['title'] = '';
            self::assertFalse($model->validate($form, $invalid));
            $invalid = $data;
            $invalid['params']['plugins']['metadata']['metaauthor'] = 'invalid';
            self::assertFalse($model->validate($form, $invalid));
            $invalid = $data;
            $invalid['params']['plugins']['metadata']['metaversion'] = '2';
            self::assertFalse($model->validate($form, $invalid));
            $invalid = $data;
            $invalid['params']['plugins']['mail']['mailer'] = 'smtp';
            self::assertFalse($model->validate($form, $invalid));
            $invalid['params']['plugins']['mail'] = [
                'mailer' => 'smtp', 'smtphost' => 'smtp.example.test', 'smtpport' => '2525',
                'smtpsecure' => 'tls', 'smtpauth' => '1', 'smtpuser' => 'user', 'smtppass' => '',
            ];
            self::assertFalse($model->validate($form, $invalid));
            $invalid['params']['plugins']['mail']['smtppass'] = 'password';
            self::assertIsArray($model->validate($form, $invalid), implode('; ', array_map('strval', $form->getErrors())));
            $invalid['params']['plugins']['mail'] = ['mailer' => 'sendmail', 'sendmail' => ''];
            self::assertFalse($model->validate($form, $invalid));
            $invalid['params']['plugins']['mail']['sendmail'] = '/usr/sbin/sendmail';
            self::assertIsArray($model->validate($form, $invalid));
            $invalid['params']['plugins']['mail'] = ['mailer' => '', 'smtphost' => 'stale.example.test'];
            self::assertIsArray($model->validate($form, $invalid));
            $transport = \Joomla\Plugin\Virtualdomains\Mail\Service\MailTransport::overrides([
                'mailer' => 'smtp', 'smtphost' => 'smtp.example.test', 'smtpport' => '25',
                'smtpsecure' => 'none', 'smtpauth' => '0',
            ]);
            self::assertSame('', $transport['smtpuser']);
            self::assertSame('', $transport['smtppass']);
            self::assertSame([], \Joomla\Plugin\Virtualdomains\Mail\Service\MailTransport::overrides([
                'mailer' => '', 'sendmail' => '/stale/sendmail', 'smtphost' => 'stale.example.test',
            ]));
            self::assertSame(
                ['mailer' => 'sendmail', 'sendmail' => '/usr/sbin/sendmail'],
                \Joomla\Plugin\Virtualdomains\Mail\Service\MailTransport::overrides([
                    'mailer' => 'sendmail', 'sendmail' => '/usr/sbin/sendmail', 'smtphost' => 'stale.example.test',
                ])
            );
            try {
                \Joomla\Plugin\Virtualdomains\Mail\Service\MailTransport::overrides(['mailer' => 'smtp']);
                self::fail('Incomplete transport settings must not inherit global values.');
            } catch (\UnexpectedValueException $exception) {
                self::assertStringContainsString('smtphost', $exception->getMessage());
            }
            $valid = $model->validate($form, $data);
            self::assertIsArray($valid, implode('; ', array_map('strval', $model->getErrors())));
            self::assertTrue($model->save($valid), (string) $model->getError());
            $row = $db->setQuery("SELECT * FROM #__virtualdomains WHERE id = 1")->loadObject();
            $service = VirtualDomainsService::getInstance();
            self::assertSame('yes', $service->getExtensionConfig($row, 'other', 'keep'));
            self::assertSame('Example', $service->getExtensionConfig($row, 'example', 'title'));
            self::assertSame('1', (string) $service->getExtensionConfig($row, 'example', 'options.enabled'));
            self::assertSame('green', json_decode($row->params, true)['plugins']['custom']['colour']);
            self::assertSame('Domain sender', $service->getExtensionConfig($row, 'mail', 'fromname'));
            self::assertSame('/test/sendmail', $service->getExtensionConfig($row, 'mail', 'sendmail'));
            self::assertSame('2525', (string) $service->getExtensionConfig($row, 'mail', 'smtpport'));
            self::assertSame('0', (string) $service->getExtensionConfig($row, 'mail', 'smtpauth'));
            self::assertSame('fixture-password', $service->getExtensionConfig($row, 'mail', 'smtppass'));
            self::assertSame('Domain description', $service->getExtensionConfig($row, 'metadata', 'metadesc'));
            self::assertSame('index, follow', $service->getExtensionConfig($row, 'metadata', 'robots'));
            self::assertSame('Domain rights', $service->getExtensionConfig($row, 'metadata', 'metarights'));
            self::assertSame('0', (string) $service->getExtensionConfig($row, 'metadata', 'metaauthor'));
            self::assertSame('1', (string) $service->getExtensionConfig($row, 'metadata', 'metaversion'));
            self::assertObjectNotHasProperty('custom_config', $row);
            self::assertObjectNotHasProperty('vdroot_menuid', $row);

            $metadataPlugin = Factory::getApplication()->bootPlugin('metadata', 'virtualdomains');
            $config = Factory::getConfig();
            $originalDomain = $service->getCurrentDomain();
            $originalMetadata = [];
            foreach (['MetaRights', 'MetaAuthor', 'MetaVersion'] as $name) {
                $originalMetadata[$name] = $config->get($name);
            }
            try {
                $config->set('MetaRights', 'Global rights');
                $config->set('MetaAuthor', 1);
                $config->set('MetaVersion', 0);
                $service->setCurrentDomain((object) ['params' => json_encode(['plugins' => ['metadata' => [
                    'metarights' => '', 'metaauthor' => '', 'metaversion' => '',
                ]]], JSON_THROW_ON_ERROR)]);
                $metadataPlugin->applyConfiguration();
                self::assertSame('Global rights', $config->get('MetaRights'));
                self::assertSame(1, $config->get('MetaAuthor'));
                self::assertSame(0, $config->get('MetaVersion'));
                $service->setCurrentDomain((object) ['params' => json_encode(['plugins' => ['metadata' => [
                    'metarights' => 'Domain rights', 'metaauthor' => 0, 'metaversion' => true,
                ]]], JSON_THROW_ON_ERROR)]);
                $metadataPlugin->applyConfiguration();
                self::assertSame('Domain rights', $config->get('MetaRights'));
                self::assertSame(0, $config->get('MetaAuthor'));
                self::assertSame(1, $config->get('MetaVersion'));
                $service->setCurrentDomain((object) ['params' => '{"plugins":{"metadata":{"metaauthor":"invalid"}}}']);
                try {
                    $metadataPlugin->applyConfiguration();
                    self::fail('Invalid metadata choices must be rejected.');
                } catch (\UnexpectedValueException $exception) {
                    self::assertStringContainsString('metaauthor', $exception->getMessage());
                }
            } finally {
                $service->setCurrentDomain($originalDomain);
                foreach ($originalMetadata as $name => $value) {
                    $config->set($name, $value);
                }
            }

            $db->setQuery('UPDATE #__extensions SET enabled = 0 WHERE extension_id = ' . $customId)->execute();
            foreach ($overridePlugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = 0 WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
            Factory::getCache('com_plugins')->clean();
            (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
            $disabled = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
                ->createModel('Virtualdomain', 'Administrator', ['ignore_request' => true]);
            $disabled->setState('virtualdomain.id', 1);
            $disabledForm = $disabled->getForm();
            self::assertArrayNotHasKey('vdplugin_6_custom_custom', $disabledForm->getFieldsets());
            self::assertArrayNotHasKey('vdplugin_4_mail_identity', $disabledForm->getFieldsets());
            self::assertArrayNotHasKey('vdplugin_4_mail_sending', $disabledForm->getFieldsets());
            self::assertArrayNotHasKey('vdplugin_8_metadata_metadata', $disabledForm->getFieldsets());
            self::assertArrayHasKey('vdplugin_7_example_settings', $disabledForm->getFieldsets());
            self::assertTrue($disabled->save([
                'id' => 1,
                'params' => ['plugins' => ['example' => ['title' => 'Changed', 'options' => ['enabled' => '0']]]],
            ]), (string) $disabled->getError());
            $row = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 1')->loadObject();
            self::assertSame('green', $service->getExtensionConfig($row, 'custom', 'colour'));
            self::assertSame('Domain sender', $service->getExtensionConfig($row, 'mail', 'fromname'));
            self::assertSame('Domain description', $service->getExtensionConfig($row, 'metadata', 'metadesc'));
            self::assertSame('Domain rights', $service->getExtensionConfig($row, 'metadata', 'metarights'));
            self::assertSame('0', (string) $service->getExtensionConfig($row, 'metadata', 'metaauthor'));
            self::assertSame('1', (string) $service->getExtensionConfig($row, 'metadata', 'metaversion'));
            self::assertFalse($disabled->save([
                'id' => 1, 'params' => ['plugins' => ['custom' => ['rows' => []]]],
            ]));

            $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id = ' . $customId)->execute();
            foreach ($overridePlugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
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
            if ($alphaAuthor !== null) {
                $db->setQuery(
                    'UPDATE #__content SET created_by_alias = ' . $db->quote($alphaAuthor) . ' WHERE id = 201'
                )->execute();
            }
            if ($alphaParams !== null) {
                $db->setQuery(
                    'UPDATE #__virtualdomains SET params = ' . $db->quote($alphaParams)
                    . ' WHERE domain = ' . $db->quote(Fixture::host('alpha'))
                )->execute();
            }
            $db->setQuery('UPDATE #__extensions SET enabled = ' . $oldEnabled . ' WHERE extension_id = ' . $customId)->execute();
            foreach ($overridePlugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = ' . (int) $plugin->enabled
                    . ' WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
            if ($exampleId > 0) {
                self::assertNotFalse($installer->uninstall('plugin', $exampleId));
            }
            Factory::getCache('com_plugins')->clean();
        }
    }
}
