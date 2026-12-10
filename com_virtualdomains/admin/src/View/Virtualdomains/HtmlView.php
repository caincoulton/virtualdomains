<?php

/**
 * @version		$Id:view.html.php 1 2014-02-26 11:56:55Z mliebler $
 * @package		Virtualdomains
 * @subpackage 	Views
 * @copyright	Copyright (C) 2014, Michael Liebler. All rights reserved.
 * @license #http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 */

namespace Janguo\Component\VirtualDomains\Administrator\View\VirtualDomains;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Component\Content\Administrator\Helper\ContentHelper;
use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;

use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;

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
		HTMLHelper::_('jquery.framework');

		$doc = Factory::getDocument();
		$doc->addScript('/media/com_virtualdomains/js/hostcheck.min.js');

		$this->items		= $this->get('Items');
		$this->pagination	= $this->get('Pagination');
		$this->state		= $this->get('State');
		$this->filterForm    	= $this->get('FilterForm');
		$this->activeFilters 	= $this->get('ActiveFilters');

		$this->params = ComponentHelper::getParams( 'com_virtualdomains' );
		
		// Check for errors.
		if (\count($errors = $this->get('Errors')))
		{
			throw new GenericDataException(implode("\n", $errors), 500);
		}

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
		$canDo = VirtualDomainsHelper::getActions();
		$toolbar = Toolbar::getInstance('toolbar');
		// $toolbar = $this->getDocument()->getToolbar(); // Joomla 5+ 
		
		ToolbarHelper::title( Text::_( 'Virtual Domains' ), 'generic.png' );

		if ($canDo->get('core.create')) 
		{
			$toolbar->addNew('virtualdomain.add');
		}

		if ($canDo->get('core.edit.state')) {
            /** @var  DropdownButton $dropdown */
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('icon-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canDo->get('core.edit.state')) {
                $childBar->publish('virtualdomains.publish')->listCheck(true);

                $childBar->unpublish('virtualdomains.unpublish')->listCheck(true);

                if ($this->state->get('filter.state') != -2) {
                    $childBar->trash('virtualdomains.trash')->listCheck(true);
                }
            }
        }

        if ($this->state->get('filter.state') == -2 && $canDo->get('core.delete')) {
            $toolbar->delete('virtualdomains.delete', 'JTOOLBAR_DELETE_FROM_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

		ToolbarHelper::help('index', true);
		ToolBarHelper::preferences('com_virtualdomains', '550');  	
	}
}
