<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Help\Help;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Object\CMSObject;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Button\HelpButton;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Registry\Registry;
use Janguo\Component\VirtualDomains\Administrator\Service\DomainTransfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;

final class AdminFieldTest extends TestCase
{
    /**
     * Verify permissions and administrator transfer forms.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testDomainTransferAdministratorForms(): void
    {
        self::bootAdministrator();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        Factory::$language = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage('en-GB');
        Factory::getApplication()->loadLanguage(Factory::$language);
        $adminId = (int) $db->setQuery("SELECT id FROM #__users WHERE username = 'vdtest'")->loadResult();
        self::assertGreaterThan(0, $adminId);
        $admin = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($adminId);
        Factory::getApplication()->getSession()->set('user', $admin);
        Factory::getApplication()->loadIdentity($admin);
        $toolsView = new \Janguo\Component\VirtualDomains\Administrator\View\Tools\HtmlView([
            'name' => 'tools', 'base_path' => JPATH_BASE . '/components/com_virtualdomains',
        ]);
        $toolsView->setCurrentUser(new User());
        try {
            $toolsView->display();
            self::fail('Users without component administrator permission must not access the tools.');
        } catch (\RuntimeException $exception) {
            self::assertSame(403, $exception->getCode());
        }
        $username = 'vd-transfer-' . bin2hex(random_bytes(6));
        $password = bin2hex(random_bytes(16)) . 'aA1!';
        $user = new User();
        $details = [
            'name' => 'Transfer test', 'username' => $username,
            'password' => $password, 'password2' => $password,
            'email' => $username . '@example.invalid', 'groups' => [8], 'block' => 0,
        ];
        self::assertTrue($user->bind($details), (string) $user->getError());
        $curl = null;
        $file = false;
        try {
            self::assertTrue($user->save(), (string) $user->getError());
            $curl = curl_init();
            self::assertNotFalse($curl);
            $file = tempnam(sys_get_temp_dir(), 'vd-transfer-');
            self::assertNotFalse($file);
            $suffix = getenv('VD_TEST_SUFFIX');
            $host = 'vd-regression' . ($suffix !== false && $suffix !== '' ? '-' . $suffix : '') . '.ddev.site';
            $base = 'https://' . $host . '/administrator/index.php';
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 30,
                CURLOPT_USERAGENT => 'VirtualDomainsRegression/1.0',
            ]);
            /**
             * Request an administrator page and verify its response.
             *
             * @param string $url Administrator URL.
             * @param array|null $post Optional form data.
             * @return string Response body.
             */
            $request = static function (string $url, ?array $post = null) use ($curl): string {
                curl_setopt($curl, CURLOPT_URL, $url);
                if ($post === null) {
                    curl_setopt($curl, CURLOPT_HTTPGET, true);
                } else {
                    curl_setopt($curl, CURLOPT_POST, true);
                    curl_setopt($curl, CURLOPT_POSTFIELDS, $post);
                }
                $body = curl_exec($curl);
                self::assertNotFalse($body, curl_error($curl));
                self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE));
                return $body;
            };
            /**
             * Extract hidden inputs from a selected form.
             *
             * @param string $html Page HTML.
             * @param string $form XPath selecting the form.
             * @return array Hidden input values keyed by name.
             */
            $hidden = static function (string $html, string $form): array {
                $document = new \DOMDocument();
                self::assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
                $nodes = (new \DOMXPath($document))->query($form . '//input[@type="hidden"]');
                self::assertNotFalse($nodes);
                $values = [];
                foreach ($nodes as $node) {
                    $values[$node->getAttribute('name')] = $node->getAttribute('value');
                }
                return $values;
            };

            $login = $hidden($request($base), '//form[@id="form-login"]');
            self::assertArrayHasKey('task', $login);
            $login['username'] = $username;
            $login['passwd'] = $password;
            $request($base, $login);

            $rejected = $request($base . '?option=com_virtualdomains', ['task' => 'virtualdomains.export']);
            self::assertStringNotContainsString('"format": "virtualdomains"', $rejected);
            $list = $request($base . '?option=com_virtualdomains&view=virtualdomains');
            $document = new \DOMDocument();
            self::assertTrue($document->loadHTML($list, LIBXML_NOERROR | LIBXML_NOWARNING));
            $xpath = new \DOMXPath($document);
            self::assertSame(0, $xpath->query('//form[.//input[@name="task" and @value="virtualdomains.export"]]')->length);
            self::assertSame(0, $xpath->query('//form[.//input[@name="task" and @value="virtualdomains.import"]]')->length);
            $buttons = $xpath->query('//a | //button');
            $positions = [];
            foreach ($buttons as $position => $button) {
                $href = $button->getAttribute('href');
                if (str_contains($href, 'option=com_config') && str_contains($href, 'com_virtualdomains')) {
                    $positions['options'] = $position;
                } elseif (str_contains($href, 'view=tools')) {
                    $positions['tools'] = $position;
                } elseif (str_contains($button->getAttribute('class'), 'js-toolbar-help-btn')) {
                    $positions['help'] = $position;
                }
            }
            self::assertArrayHasKey('options', $positions);
            self::assertArrayHasKey('tools', $positions);
            self::assertArrayHasKey('help', $positions);
            self::assertLessThan($positions['tools'], $positions['options']);
            self::assertLessThan($positions['help'], $positions['tools']);

            $tools = $request($base . '?option=com_virtualdomains&view=tools');
            self::assertTrue($document->loadHTML($tools, LIBXML_NOERROR | LIBXML_NOWARNING));
            $xpath = new \DOMXPath($document);
            self::assertSame(1, $xpath->query('//fieldset[.//input[@name="task" and @value="virtualdomains.export"]]')->length);
            self::assertSame(1, $xpath->query('//fieldset[.//input[@name="task" and @value="virtualdomains.import"]]')->length);
            $exportForm = $hidden($tools, '//form[.//input[@name="task" and @value="virtualdomains.export"]]');
            self::assertSame('virtualdomains.export', $exportForm['task'] ?? null);
            $json = $request($base . '?option=com_virtualdomains', $exportForm);
            $export = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('virtualdomains', $export['format']);
            self::assertCount(3, $export['domains']);

            self::assertNotFalse(file_put_contents($file, $json));
            $importForm = $hidden($tools, '//form[.//input[@name="task" and @value="virtualdomains.import"]]');
            self::assertSame('virtualdomains.import', $importForm['task'] ?? null);
            $importForm['transfer_file'] = new \CURLFile($file, 'application/json', 'domains.json');
            $result = $request($base . '?option=com_virtualdomains', $importForm);
            self::assertStringContainsString('Domain already exists', $result);
            self::assertStringContainsString('name="transfer_file"', $result);
        } finally {
            if ($curl !== null && $curl !== false) {
                curl_close($curl);
            }
            if ($file !== false && is_file($file)) {
                unlink($file);
            }
            if ($user->id) {
                self::assertTrue($user->delete(), (string) $user->getError());
            }
        }
    }

    /**
     * Verify portable transfer references and conflict handling.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testDomainTransferRemapsReferencesAndRejectsConflicts(): void
    {
        self::bootAdministrator();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $domains = $db->quoteName('#__virtualdomains');
        $db->setQuery("CREATE TEMPORARY TABLE vd_transfer_domains LIKE $domains")->execute();
        $db->setQuery("CREATE TEMPORARY TABLE $domains LIKE vd_transfer_domains")->execute();
        $style = $db->setQuery('SELECT id, template FROM #__template_styles WHERE client_id = 0 ORDER BY id')->loadObject();
        self::assertNotNull($style);
        $source = (object) [
            'domain' => 'transfer.example',
            'template' => $style->template,
            'template_style_id' => $style->id,
            'params' => '{"sitename":"Transfer","empty":{},"plugins":{"custom":{"colour":"blue"}}}',
            'language_roots' => '{"root":{"vdroot_menuid":201,"home_menuid":202}}',
            'state' => 1,
        ];
        $db->insertObject('#__virtualdomains', $source);
        $transfer = new DomainTransfer($db);
        $export = $transfer->export();
        $db->setQuery("DELETE FROM $domains")->execute();

        foreach (['menu', 'template_styles'] as $name) {
            $table = $db->quoteName('#__' . $name);
            $copy = $db->quoteName('vd_transfer_' . $name);
            $db->setQuery("CREATE TEMPORARY TABLE $copy AS SELECT * FROM $table")->execute();
            $db->setQuery("CREATE TEMPORARY TABLE $table LIKE $copy")->execute();
            $db->setQuery("INSERT INTO $table SELECT * FROM $copy")->execute();
        }
        $db->setQuery('UPDATE #__menu SET id = 900001 WHERE id = 201')->execute();
        $db->setQuery('UPDATE #__menu SET id = 900002 WHERE id = 202')->execute();
        $db->setQuery('UPDATE #__menu SET parent_id = 900001 WHERE parent_id = 201')->execute();
        $db->setQuery('UPDATE #__template_styles SET id = 900003 WHERE id = ' . (int) $style->id)->execute();

        $invalid = json_decode($export, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('custom_config', $invalid['domains'][0]);
        self::assertArrayNotHasKey('legacy_home', $invalid['domains'][0]);
        $invalid['domains'][] = $invalid['domains'][0];
        $invalid['domains'][1]['domain'] = 'another.example';
        $invalid['domains'][1]['language_roots']['root']['home_menuid']['path'] = 'missing';
        try {
            $transfer->import(json_encode($invalid, JSON_THROW_ON_ERROR));
            self::fail('An unresolved menu item must fail the whole import.');
        } catch (\UnexpectedValueException $exception) {
            self::assertStringContainsString('Menu item', $exception->getMessage());
        }
        self::assertSame(0, (int) $db->setQuery("SELECT COUNT(*) FROM $domains")->loadResult());

        $db->setQuery("ALTER TABLE $domains ADD CONSTRAINT vd_transfer_reject CHECK (domain <> 'rollback.example')")->execute();
        $rollback = json_decode($export, true, 512, JSON_THROW_ON_ERROR);
        $rollback['domains'][0]['domain'] = 'first.example';
        $rollback['domains'][] = $rollback['domains'][0];
        $rollback['domains'][1]['domain'] = 'rollback.example';
        $failed = false;
        try {
            $transfer->import(json_encode($rollback, JSON_THROW_ON_ERROR));
        } catch (\Throwable $exception) {
            $failed = true;
        }
        self::assertTrue($failed, 'A database error must fail the import.');
        self::assertSame(0, (int) $db->setQuery("SELECT COUNT(*) FROM $domains")->loadResult());

        self::assertSame(1, $transfer->import($export));
        $row = $db->setQuery("SELECT * FROM $domains")->loadObject();
        self::assertSame('transfer.example', $row->domain);
        self::assertSame(1, (int) $row->state);
        self::assertSame(900003, (int) $row->template_style_id);
        self::assertSame($style->template, $row->template);
        self::assertObjectNotHasProperty('menuid', $row);
        self::assertEquals(json_decode('{"sitename":"Transfer","empty":{},"plugins":{"custom":{"colour":"blue"}}}'), json_decode($row->params));
        self::assertSame(['root' => ['vdroot_menuid' => 900001, 'home_menuid' => 900002]], json_decode($row->language_roots, true));

        try {
            $transfer->import($export);
            self::fail('Existing domains must not be overwritten.');
        } catch (\UnexpectedValueException $exception) {
            self::assertStringContainsString('Domain already exists', $exception->getMessage());
        }
        self::assertSame(1, (int) $db->setQuery("SELECT COUNT(*) FROM $domains")->loadResult());
    }

    /**
     * Verify home menu options are limited to the selected root.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testHomeOptionsComeFromTheSelectedRoot(): void
    {
        self::bootAdministrator();

        require JPATH_BASE . '/components/com_virtualdomains/src/Field/VdmenuitemField.php';
        FormHelper::addFieldPrefix('Janguo\\Component\\VirtualDomains\\Administrator\\Field');

        $form = Form::getInstance(
            'vd-home-options',
            '<form><field name="vdroot_menuid" type="hidden" />'
            . '<field name="home_menuid" type="vdmenuitem" /></form>'
        );
        $form->bind(['vdroot_menuid' => 201, 'home_menuid' => 202]);

        $field = $form->getField('home_menuid');
        self::assertNotFalse($field);
        $options = array_column($field->options, 'text', 'value');
        self::assertArrayHasKey(202, $options);
        self::assertArrayHasKey(204, $options);
        self::assertArrayNotHasKey(211, $options);
        self::assertArrayNotHasKey(203, $options);
    }

    /**
     * Verify the domain selector renders when no domains exist.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testDomainSelectorWorksWithNoDomains(): void
    {
        self::bootAdministrator();

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $table = $db->quoteName('#__virtualdomains');
        $db->setQuery(
            "CREATE TEMPORARY TABLE $table (id INT, domain VARCHAR(200), template VARCHAR(100), state INT)"
        )->execute();

        require JPATH_BASE . '/components/com_virtualdomains/src/Field/DomainsField.php';
        FormHelper::addFieldPrefix('Janguo\\Component\\VirtualDomains\\Administrator\\Field');
        $form = Form::getInstance(
            'vd-domain-options',
            '<form><field name="domain_choice" type="domains"><option value="">Select</option></field></form>'
        );

        $field = $form->getField('domain_choice');
        self::assertNotFalse($field);
        self::assertStringContainsString('Select', $field->input);
    }

    /**
     * Verify selecting the default style clears an existing override.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testSavingTheDefaultStyleRemovesThePreviousOverride(): void
    {
        self::bootAdministrator();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $table = $db->quoteName('#__virtualdomains');
        $db->setQuery(
            "CREATE TEMPORARY TABLE $table (id INT AUTO_INCREMENT PRIMARY KEY, domain VARCHAR(200) NOT NULL, "
            . 'template VARCHAR(100) NOT NULL, template_style_id INT NOT NULL, '
            . 'params TEXT NOT NULL, language_roots LONGTEXT, state TINYINT NOT NULL DEFAULT 0, '
            . 'checked_out INT, checked_out_time DATETIME)'
        )->execute();
        $db->setQuery(
            "INSERT INTO $table (id, domain, template, template_style_id, params, language_roots, state) "
            . "VALUES (99, 'vd-test.example', 'cassiopeia', 11, '{}', "
            . '\'{\"root\":{\"vdroot_menuid\":201,\"home_menuid\":202}}\', 1)'
        )->execute();

        $model = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
            ->createModel('Virtualdomain', 'Administrator', [
                'ignore_request' => true,
                'events_map' => ['save' => 'vd-regression-no-plugins'],
            ]);

        self::assertTrue($model->save(['id' => 99, 'template_style_id' => 0]), (string) $model->getError());
        $db->setQuery("SELECT template FROM $table WHERE id = 99");
        self::assertSame('', $db->loadResult());
    }

    /**
     * Verify a domain can be saved using the fresh schema.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testFreshSchemaCanSaveADomain(): void
    {
        self::bootAdministrator();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $sql = file_get_contents(dirname(__DIR__, 2) . '/com_virtualdomains/admin/sql/install.mysql.sql');
        self::assertIsString($sql);
        $sql = str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $sql, $replacements);
        self::assertSame(1, $replacements);
        $db->setQuery($sql)->execute();

        self::assertSame(0, (int) $db->setQuery('SELECT COUNT(*) FROM #__virtualdomains')->loadResult());
        $model = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
            ->createModel('Virtualdomain', 'Administrator', [
                'ignore_request' => true,
                'events_map' => ['save' => 'vd-regression-no-plugins'],
            ]);
        self::assertTrue($model->save([
            'domain' => 'fresh.example',
            'state' => 1,
            'template_style_id' => 0,
            'params' => ['sitename' => 'Fresh'],
            'language_roots' => [['vdroot_menuid' => 201, 'home_menuid' => 202]],
        ]), (string) $model->getError());

        $row = $db->setQuery('SELECT * FROM #__virtualdomains WHERE domain = ' . $db->quote('fresh.example'))->loadObject();
        self::assertNotNull($row);
        self::assertObjectNotHasProperty('menuid', $row);
        self::assertSame(201, (int) json_decode($row->language_roots)[0]->vdroot_menuid);
        self::assertSame(202, (int) json_decode($row->language_roots)[0]->home_menuid);
    }

    /**
     * Verify installation and upgrades from representative legacy schemas.
     *
     * @param string $version Existing schema version.
     * @param bool $hasRoot Whether the legacy schema has a root column.
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    #[DataProvider('legacySchemaVersions')]
    public function testInstallerCreatesFreshSchemaAndUpgradesLegacyData(string $version, bool $hasRoot): void
    {
        self::bootAdministrator();
        $config = Factory::getConfig();
        $prefix = 'vdi' . bin2hex(random_bytes(6)) . '_';
        $db = (new DatabaseFactory())->getDriver($config->get('dbtype'), [
            'host' => $config->get('host'),
            'user' => $config->get('user'),
            'password' => $config->get('password'),
            'database' => $config->get('db'),
            'prefix' => $prefix,
        ]);
        $names = ['schemas', 'virtualdomain', 'virtualdomains', 'virtualdomain_menu', 'virtualdomain_params'];
        $existing = $db->getTableList();
        foreach ($names as $name) {
            self::assertNotContains($prefix . $name, $existing);
        }

        try {
            $db->setQuery('CREATE TABLE #__schemas (extension_id INT NOT NULL PRIMARY KEY, version_id VARCHAR(32) NOT NULL)')->execute();
            $installer = new Installer();
            $installer->setDatabase($db);
            if (property_exists($installer, '_db')) {
                (new \ReflectionProperty($installer, '_db'))->setValue($installer, $db);
            }
            $installer->setPath('extension_root', dirname(__DIR__, 2) . '/com_virtualdomains/admin');
            $manifest = simplexml_load_file(dirname(__DIR__, 2) . '/com_virtualdomains/com_virtualdomains.xml');
            self::assertInstanceOf(\SimpleXMLElement::class, $manifest);
            self::assertFalse(isset($manifest->scriptfile));
            self::assertNotFalse($installer->parseSQLFiles($manifest->install->sql));
            $installer->setSchemaVersion($manifest->update->schemas, 1);
            self::assertSame('20261220', $db->setQuery('SELECT version_id FROM #__schemas WHERE extension_id = 1')->loadResult());
            self::assertSame(0, (int) $db->setQuery('SELECT COUNT(*) FROM #__virtualdomains')->loadResult());
            self::assertNotContains($prefix . 'virtualdomain', $db->getTableList());
            self::assertSame(0, $installer->parseSchemaUpdates($manifest->update->schemas, 1));

            $db->setQuery(
                "INSERT INTO #__virtualdomains (domain, template, template_style_id, params) "
                . "VALUES ('removed.example', '', 0, '{}')"
            )->execute();
            $db->setQuery('CREATE TABLE #__virtualdomain (id INT NOT NULL PRIMARY KEY)')->execute();
            self::assertNotFalse($installer->parseSQLFiles($manifest->uninstall->sql));
            self::assertNotContains($prefix . 'virtualdomains', $db->getTableList());
            self::assertNotContains($prefix . 'virtualdomain', $db->getTableList());
            self::assertNotFalse($installer->parseSQLFiles($manifest->install->sql));
            self::assertSame(0, (int) $db->setQuery('SELECT COUNT(*) FROM #__virtualdomains')->loadResult());

            $db->setQuery('DROP TABLE ' . $db->quoteName($prefix . 'virtualdomains'))->execute();
            $db->setQuery('DELETE FROM #__schemas WHERE extension_id = 1')->execute();
            $db->setQuery('INSERT INTO #__schemas VALUES (1, ' . $db->quote($version) . ')')->execute();
            $db->setQuery(
                'CREATE TABLE #__virtualdomain (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, domain VARCHAR(200) NOT NULL, '
                . 'home TINYINT NOT NULL, menuid INT NOT NULL, template VARCHAR(100) NOT NULL, '
                . 'template_style_id INT NOT NULL, viewlevel INT NOT NULL, params TEXT NOT NULL, '
                . 'published TINYINT NOT NULL, '
                . ($hasRoot ? 'checked_out INT NULL, checked_out_time DATETIME NULL, ' : 'checked_out INT NOT NULL, checked_out_time DATETIME NOT NULL, ')
                . 'ordering INT NOT NULL' . ($hasRoot ? ', vdroot_menuid INT NULL' : '') . ')'
            )->execute();
            $db->setQuery(
                "INSERT INTO #__virtualdomain VALUES (7, 'legacy.example', 1, 202, 'cassiopeia', 11, 1, "
                . '\'{"sitename":"Legacy"}\', 1, 0, \'2001-01-01 00:00:00\', 0'
                . ($hasRoot ? ', 201)' : ')')
            )->execute();

            $schemas = $manifest->update->schemas;
            self::assertNotFalse($installer->parseSchemaUpdates($schemas, 1));
            self::assertSame('20261220', $db->setQuery('SELECT version_id FROM #__schemas WHERE extension_id = 1')->loadResult());

            $row = $db->setQuery('SELECT * FROM #__virtualdomains WHERE id = 7')->loadObject();
            self::assertObjectNotHasProperty('custom_config', $row);
            self::assertObjectNotHasProperty('vdroot_menuid', $row);
            self::assertObjectNotHasProperty('menuid', $row);
            self::assertSame('legacy.example', $row->domain);
            self::assertSame('cassiopeia', $row->template);
            self::assertSame(11, (int) $row->template_style_id);
            self::assertSame('Legacy', json_decode($row->params)->sitename);
            self::assertObjectNotHasProperty('_legacy_menuid', json_decode($row->params));
            self::assertSame(1, (int) $row->state);
            $root = json_decode($row->language_roots)->language_roots0;
            self::assertSame($hasRoot ? 201 : null, $root->vdroot_menuid);
            self::assertSame(202, (int) $root->home_menuid);

            $db->setQuery(
                "INSERT INTO #__virtualdomains (domain, template, template_style_id, params) "
                . "VALUES ('new.example', '', 0, '{}')"
            )->execute();
            self::assertSame('{}', $db->setQuery("SELECT params FROM #__virtualdomains WHERE domain = 'new.example'")->loadResult());
            self::assertSame(0, $installer->parseSchemaUpdates($schemas, 1));

            $db->setQuery('ALTER TABLE #__virtualdomains ADD menuid INT NOT NULL DEFAULT 0')->execute();
            $db->setQuery("UPDATE #__schemas SET version_id = '20261219' WHERE extension_id = 1")->execute();
            $db->setQuery(
                "INSERT INTO #__virtualdomains (domain, template, template_style_id, params, language_roots, menuid) VALUES "
                . "('existing.example', '', 0, " . $db->quote('{"sitename":"Keep"}') . ', '
                . $db->quote('{"root":{"vdroot_menuid":201}}') . ", 202), "
                . "('unconfigured.example', '', 0, '', NULL, 211), "
                . "('multilingual.example', '', 0, '{}', "
                . $db->quote('[{"vdroot_menuid":201,"home_menuid":"202"},{"vdroot_menuid":210,"home_menuid":211}]') . ', 202), '
                . "('array.example', '', 0, '{}', " . $db->quote('[{"vdroot_menuid":201}]') . ', 202), '
                . "('dotted.example', '', 0, '{}', " . $db->quote('{"root.key":{"vdroot_menuid":201}}') . ', 202), '
                . "('null-home.example', '', 0, '{}', " . $db->quote('{"root":{"vdroot_menuid":201,"home_menuid":null}}') . ', 202), '
                . "('zero-home.example', '', 0, '{}', " . $db->quote('{"root":{"vdroot_menuid":201,"home_menuid":0}}') . ', 202)'
            )->execute();
            self::assertNotFalse($installer->parseSchemaUpdates($schemas, 1));
            $current = $db->setQuery("SELECT * FROM #__virtualdomains WHERE domain = 'existing.example'")->loadObject();
            self::assertObjectNotHasProperty('menuid', $current);
            self::assertSame('Keep', json_decode($current->params)->sitename);
            self::assertSame(202, json_decode($current->language_roots)->root->home_menuid);
            $unconfigured = $db->setQuery("SELECT * FROM #__virtualdomains WHERE domain = 'unconfigured.example'")->loadObject();
            self::assertSame(211, json_decode($unconfigured->language_roots)->language_roots0->home_menuid);
            self::assertNull(json_decode($unconfigured->language_roots)->language_roots0->vdroot_menuid);
            $multilingual = $db->setQuery("SELECT * FROM #__virtualdomains WHERE domain = 'multilingual.example'")->loadObject();
            self::assertSame('202', json_decode($multilingual->language_roots)[0]->home_menuid);
            self::assertSame(211, json_decode($multilingual->language_roots)[1]->home_menuid);
            $arrayRoot = $db->setQuery("SELECT language_roots FROM #__virtualdomains WHERE domain = 'array.example'")->loadResult();
            self::assertSame(202, json_decode($arrayRoot)[0]->home_menuid);
            $dottedRoot = $db->setQuery("SELECT language_roots FROM #__virtualdomains WHERE domain = 'dotted.example'")->loadResult();
            self::assertSame(202, json_decode($dottedRoot)->{'root.key'}->home_menuid);
            foreach (['null-home.example', 'zero-home.example'] as $domain) {
                $roots = $db->setQuery('SELECT language_roots FROM #__virtualdomains WHERE domain = ' . $db->quote($domain))->loadResult();
                self::assertSame(202, json_decode($roots)->root->home_menuid);
            }
            self::assertSame('{}', $db->setQuery("SELECT params FROM #__virtualdomains WHERE domain = 'new.example'")->loadResult());

            $db->setQuery('ALTER TABLE #__virtualdomains ADD menuid INT NOT NULL DEFAULT 0')->execute();
            $db->setQuery("UPDATE #__schemas SET version_id = '20261219' WHERE extension_id = 1")->execute();
            foreach ([
                '{',
                'null',
                '{"root":null}',
                '{"root":{"vdroot_menuid":201,"home_menuid":202}}',
                '[{"vdroot_menuid":201},{"vdroot_menuid":210}]',
            ] as $invalidRoots) {
                $db->setQuery(
                    'UPDATE #__virtualdomains SET menuid = 211, language_roots = ' . $db->quote($invalidRoots)
                    . " WHERE domain = 'unconfigured.example'"
                )->execute();
                self::assertFalse($installer->parseSchemaUpdates($schemas, 1));
                $unconfigured = $db->setQuery("SELECT * FROM #__virtualdomains WHERE domain = 'unconfigured.example'")->loadObject();
                self::assertSame(211, (int) $unconfigured->menuid);
                self::assertSame($invalidRoots, $unconfigured->language_roots);
                self::assertSame('20261219', $db->setQuery('SELECT version_id FROM #__schemas WHERE extension_id = 1')->loadResult());
            }
            $db->setQuery("UPDATE #__virtualdomains SET language_roots = '[]' WHERE domain = 'unconfigured.example'")->execute();
            self::assertNotFalse($installer->parseSchemaUpdates($schemas, 1));
            $unconfigured = $db->setQuery("SELECT * FROM #__virtualdomains WHERE domain = 'unconfigured.example'")->loadObject();
            self::assertObjectNotHasProperty('menuid', $unconfigured);
            self::assertSame(211, json_decode($unconfigured->language_roots)[0]->home_menuid);
        } finally {
            foreach ($names as $name) {
                $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($prefix . $name))->execute();
            }
        }
    }

    /**
     * Provide legacy schema versions and root-column availability.
     *
     * @return array Test cases keyed by schema description.
     */
    public static function legacySchemaVersions(): array
    {
        return [
            'original legacy schema' => ['0.0.0', false],
            'legacy schema with root' => ['20261209', true],
        ];
    }

    /**
     * Verify packaged help language selection and fallback.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testPackagedHelpUsesTheAdministratorLanguageAndFallsBackToEnglish(): void
    {
        self::bootAdministrator();

        foreach (['en-GB' => 'en-GB', 'de-DE' => 'de-DE', 'bg-BG' => 'bg-BG', 'fr-FR' => 'en-GB'] as $language => $expected) {
            $languageObject = $this->getMockBuilder(Language::class)
                ->setConstructorArgs(['en-GB'])
                ->onlyMethods(['getTag'])
                ->getMock();
            $languageObject->method('getTag')->willReturn($language);
            Factory::$language = $languageObject;
            Factory::getApplication()->loadLanguage($languageObject);

            $url = Help::createUrl('index', true, null, 'com_virtualdomains');
            self::assertSame("components/com_virtualdomains/help/$expected/index.html", $url);
            self::assertFileExists(JPATH_BASE . '/' . $url);

            $document = new \DOMDocument();
            self::assertTrue($document->loadHTMLFile(JPATH_BASE . '/' . $url, LIBXML_NOERROR | LIBXML_NOWARNING));
            self::assertSame($expected, $document->documentElement->getAttribute('lang'));
            $xpath = new \DOMXPath($document);
            foreach (['setup', 'menus', 'languages', 'manage', 'developers', 'migration', 'troubleshooting'] as $section) {
                self::assertSame(1, $xpath->query("//*[@id='$section']")->length);
                self::assertSame(1, $xpath->query("//a[@href='#$section']")->length);
            }
        }

        self::assertFileExists(JPATH_BASE . '/components/com_virtualdomains/help/guide.css');
    }

    /**
     * Verify administrator domain views provide component help.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testDomainViewsProvideJoomlaComponentHelp(): void
    {
        self::bootAdministrator();
        $app = Factory::getApplication();
        $app->getInput()->set('option', 'com_virtualdomains');
        define('JPATH_COMPONENT', JPATH_BASE . '/components/com_virtualdomains');
        $app->bootComponent('com_virtualdomains');
        $document = $app->getDocument();
        $toolbar = method_exists($document, 'getToolbar') ? $document->getToolbar() : Toolbar::getInstance('toolbar');

        foreach (['Virtualdomains', 'Virtualdomain'] as $name) {
            $toolbar->setItems([]);
            $class = "Janguo\\Component\\VirtualDomains\\Administrator\\View\\$name\\HtmlView";
            $view = new $class(['name' => strtolower($name)]);
            $view->setDocument($app->getDocument());
            $view->setCurrentUser(new User());

            $state = new CMSObject();
            $state->set('filter.state', '');
            $state->set('params', new Registry());
            (new \ReflectionProperty($view, 'state'))->setValue($view, $state);
            if ($name === 'Virtualdomain') {
                (new \ReflectionProperty($view, 'item'))->setValue($view, (object) [
                    'id' => 0, 'checked_out' => null, 'catid' => 0,
                ]);
            }

            (new \ReflectionMethod($view, 'addToolbar'))->invoke($view);
            $buttons = array_values(array_filter($toolbar->getItems(), static fn ($item) => $item instanceof HelpButton));
            self::assertCount(1, $buttons, $name);
            self::assertSame('index', $buttons[0]->getRef());
            self::assertTrue($buttons[0]->getUseComponent());
        }
    }

    /**
     * Bootstrap the isolated Joomla administrator application.
     *
     * @return void
     */
    private static function bootAdministrator(): void
    {
        define('_JEXEC', 1);
        define('JPATH_BASE', dirname(__DIR__) . '/.runtime/site/administrator');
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
    }
}
