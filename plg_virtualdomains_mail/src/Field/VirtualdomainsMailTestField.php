<?php

namespace Joomla\Plugin\Virtualdomains\Mail\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

final class VirtualdomainsMailTestField extends FormField
{
    protected function getLabel()
    {
        return '';
    }

    protected function getInput()
    {
        $app = Factory::getApplication();
        if (!$app->getIdentity()->authorise('core.admin')) {
            return '';
        }

        $app->getDocument()->getWebAssetManager()->registerAndUseScript(
            'plg_virtualdomains_mail.testmail',
            'media/plg_virtualdomains_mail/js/testmail.js',
            [],
            ['defer' => true]
        );
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $url = Route::_('index.php?option=com_ajax&plugin=virtualdomainsmail&group=virtualdomains&format=json');

        return '<button type="button" class="btn btn-primary" id="vd-mail-test"'
            . ' data-url="' . $escape($url) . '" data-token="' . $escape(Session::getFormToken()) . '"'
            . ' data-error="' . $escape(Text::_('PLG_VIRTUALDOMAINS_MAIL_TEST_ERROR')) . '">'
            . $escape(Text::_('PLG_VIRTUALDOMAINS_MAIL_TEST_ACTION')) . '</button>'
            . '<div id="vd-mail-test-result" role="status" aria-live="polite"></div>';
    }
}
