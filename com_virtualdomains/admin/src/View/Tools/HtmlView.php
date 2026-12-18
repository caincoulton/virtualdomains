<?php

namespace Janguo\Component\VirtualDomains\Administrator\View\Tools;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;

class HtmlView extends BaseHtmlView
{
    public function display($tpl = null)
    {
        if (!$this->getCurrentUser()->authorise('core.admin', 'com_virtualdomains')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $document = $this->getDocument();
        $toolbar = method_exists($document, 'getToolbar') ? $document->getToolbar() : Toolbar::getInstance('toolbar');
        ToolbarHelper::title(Text::_('COM_VIRTUALDOMAINS_TOOLS'), 'wrench');
        $toolbar->linkButton('back', 'JTOOLBAR_BACK')
            ->icon('icon-arrow-' . ($this->getLanguage()->isRtl() ? 'right' : 'left'))
            ->url(Route::_('index.php?option=com_virtualdomains&view=virtualdomains'));
        $toolbar->help('index', true);

        parent::display($tpl);
    }
}
