<?php

namespace Janguo\Component\VirtualDomains\Administrator\View\VirtualDomains;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Administrator\Model\VirtualDomainsModel;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Button\DropdownButton;

/**
 * HTML View class for the Virtual Domains component
 *
 * @static
 * @package		Joomla
 * @subpackage	Virtual Domains
 * @since 1.0
 */
class HtmlView extends BaseHtmlView
{

	/**
	 * An array of items
	 *
	 * @var  array
	 */
	protected $items;

	/**
	 * The pagination object
	 *
	 * @var  \Joomla\CMS\Pagination\Pagination
	 */
	protected $pagination;

	/**
	 * The model state
	 *
	 * @var   \Joomla\CMS\Object\CMSObject
	 */
	protected $state;

	/**
	 * Form object for search filters
	 *
	 * @var  \Joomla\CMS\Form\Form
	 */
	public $filterForm;

	/**
	 * The active search filters
	 *
	 * @var  array
	 */
	public $activeFilters;

	/**
	 *  Displays the list view
	 * @param string $tpl
	 */
	public function display($tpl = null)
	{
		/** @var VirtualDomainsModel $model */
        $model = $this->getModel();

		$this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->state         = $model->getState();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

		$this->params = ComponentHelper::getParams( 'com_virtualdomains' );

		$this->addToolbar();

		parent::display($tpl);
	}

	/**
	 * Add the page title and toolbar.
	 *
	 * @return  void
	 */
	protected function addToolbar()
	{
		$user = $this->getCurrentUser();

		/** @var HtmlDocument $document */
		$document = $this->getDocument();
		$toolbar = method_exists($document, 'getToolbar') ? $document->getToolbar() : Toolbar::getInstance('toolbar');
		
		ToolbarHelper::title( Text::_( 'Virtual Domains' ), 'generic.png' );

		if ($user->authorise('core.create', 'com_virtualdomains'))
		{
			$toolbar->addNew('virtualdomain.add');
		}

		if ($user->authorise('core.edit.state', 'com_virtualdomains'))
		{
            /** @var  DropdownButton $dropdown */
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('icon-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

			$childBar->publish('virtualdomains.publish')->listCheck(true);
			$childBar->unpublish('virtualdomains.unpublish')->listCheck(true);

			if ($this->state->get('filter.state') != -2) {
				$childBar->trash('virtualdomains.trash')->listCheck(true);
			}
        }

        if ($this->state->get('filter.state') == -2 && $user->authorise('core.delete', 'com_virtualdomains')) 
		{
            $toolbar->delete('virtualdomains.delete', 'JTOOLBAR_DELETE_FROM_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

		ToolBarHelper::preferences('com_virtualdomains', '550');
		if ($user->authorise('core.admin', 'com_virtualdomains'))
		{
			$toolbar->linkButton('tools', 'COM_VIRTUALDOMAINS_TOOLS')
				->icon('icon-wrench')
				->url(Route::_('index.php?option=com_virtualdomains&view=tools'));
		}
		$toolbar->help('index', true);
	}
}
