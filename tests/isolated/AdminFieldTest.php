<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Help\Help;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Object\CMSObject;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Button\HelpButton;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;

final class AdminFieldTest extends TestCase
{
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
            . 'menuid INT NOT NULL, template VARCHAR(100) NOT NULL, template_style_id INT NOT NULL, '
            . 'params TEXT NOT NULL, language_roots LONGTEXT, state TINYINT NOT NULL DEFAULT 0, '
            . 'checked_out INT, checked_out_time DATETIME, vdroot_menuid INT, custom_config TEXT)'
        )->execute();
        $db->setQuery(
            "INSERT INTO $table (id, domain, menuid, template, template_style_id, params, language_roots, state) "
            . "VALUES (99, 'vd-test.example', 202, 'cassiopeia', 11, '{}', "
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
        $toolbar = $app->getDocument()->getToolbar();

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
