<?php

namespace Janguo\Component\VirtualDomains\Administrator\View\VirtualDomain;

defined('_JEXEC') or die;

use Exception;
use Janguo\Component\VirtualDomains\Administrator\Model\VirtualDomainModel;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;

use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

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
	 * The Form object
	 *
	 * @var    Form
	 * @since  1.5
	 */
	protected $form;

	/**
	 * The active item
	 *
	 * @var    object
	 * @since  1.5
	 */
	protected $item;

	/**
	 * The model state
	 *
	 * @var    object
	 * @since  1.5
	 */
	protected $state;
	
	/**
	 * Display the view
	 *
	 * @param   string  $tpl  The name of the template file to parse; automatically searches through the template paths.
	 *
	 * @return  void
	 *
	 * @since   1.5
	 *
	 * @throws  Exception
	 */
	public function display($tpl = null) 
	{
		/** @var VirtualDomainModel $model */
		$model       = $this->getModel();
		$this->form  = $model->getForm();
		$this->item  = $model->getItem();
		$this->state = $model->getState();
				
		// Check for errors.
        if (\count($errors = $model->getErrors())) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

		$this->addToolbar();

		parent::display($tpl);
	}

	/**
     * Add the page title and toolbar.
     *
     * @return  void
     *
     * @since   1.6
     * @throws  \Exception
     */
    protected function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user       = $this->getCurrentUser();
        $userId     = $user->id;
        $isNew      = ($this->item->id == 0);
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $userId);
        $document   = $this->getDocument();
        $toolbar    = method_exists($document, 'getToolbar') ? $document->getToolbar() : Toolbar::getInstance('toolbar');

        // Since we don't track these assets at the item level, use the category id.
        $canDo = ContentHelper::getActions('com_virtualdomains', 'category', $this->item->catid);

        ToolbarHelper::title($isNew ? Text::_('COM_VIRTUALDOMAINS_MANAGER_VIRTUALDOMAIN_NEW') : Text::_('COM_VIRTUALDOMAINS_MANAGER_VIRTUALDOMAIN_EDIT'), 'generic virtualdomains');

        // If not checked out, can save the item.
        if (!$checkedOut && ($canDo->get('core.edit') || \count($user->getAuthorisedCategories('com_virtualdomains', 'core.create')) > 0)) {
            $toolbar->apply('virtualdomain.apply');
        }

        $saveGroup = $toolbar->dropdownButton('save-group');

        $saveGroup->configure(
            function (Toolbar $childBar) use ($checkedOut, $canDo, $user, $isNew) {
                // If not checked out, can save the item.
                if (!$checkedOut && ($canDo->get('core.edit') || \count($user->getAuthorisedCategories('com_virtualdomains', 'core.create')) > 0)) {
                    $childBar->save('virtualdomain.save');

                    if ($canDo->get('core.create')) {
                        $childBar->save2new('virtualdomain.save2new');
                    }
                }

                // If an existing item, can save to a copy.
                if (!$isNew && $canDo->get('core.create')) {
                    $childBar->save2copy('virtualdomain.save2copy');
                }
            }
        );

        if (empty($this->item->id)) {
            $toolbar->cancel('virtualdomain.cancel', 'JTOOLBAR_CANCEL');
        } else {
            $toolbar->cancel('virtualdomain.cancel');

            if (ComponentHelper::isEnabled('com_contenthistory') && $this->state->get('params')->get('save_history', 0) && $canDo->get('core.edit')) {
                $toolbar->versions('com_virtualdomains.virtualdomain', $this->item->id);
            }
        }

        $toolbar->help('index', true);
    }
}
