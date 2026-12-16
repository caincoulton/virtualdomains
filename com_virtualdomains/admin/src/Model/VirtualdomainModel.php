<?php

namespace Janguo\Component\VirtualDomains\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\Table\Table;

class VirtualDomainModel extends AdminModel { 
	/**
	 * The URL option for the component.
	 *
	 * @var    string
	 * @since  1.6
	 */
	protected $option = 'com_virtualdomains';

	/**
	 * Method to get the record form.
	 *
	 * @param   array    $data      Data for the form.
	 * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
	 *
	 * @return  mixed    A JForm object on success, false on failure
	 *
	 * @since   0.0.1
	 */
	public function getForm($data = array(), $loadData = true)
	{
		FormHelper::addRulePath(JPATH_COMPONENT_ADMINISTRATOR.'/src/Rule');

		// Get the form.
		$form = $this->loadForm(
			'com_virtualdomains.virtualdomain',
			'virtualdomain',
			array(
				'control' => 'jform',
				'load_data' => $loadData
			)
		);

		if (empty($form))
		{
			return false;
		}

		return $form;
	}

	/**
	 * Method to get the data that should be injected in the form.
	 *
	 * @return  mixed  The data for the form.
	 */
	protected function loadFormData()
	{
		// Check the session for previously entered form data.

		/** @var SiteApplication */
		$app  = Factory::getApplication();
		$data = $app->getUserState('com_virtualdomains.edit.virtualdomain.data', array());

		if (empty($data))
		{
			$data = $this->getItem();
		}		

		return $data;
	}

	/**
	 * Prepare and sanitise the table data prior to saving.
	 *
	 * @param   Table  $table  A reference to a Table object.
	 *
	 * @return  void
	 *
	 * @since   1.6
	 */
	protected function prepareTable($table)
	{
		// Encode custom config
		if(is_array($table->custom_config)){
			$table->custom_config = json_encode($table->custom_config);
		}

		if(is_array($table->language_roots)){
			$table->language_roots = json_encode($table->language_roots);
		}

		// Get template name based on given template style id
		if (!empty($table->template_style_id))
		{
			$db = $this->getDatabase();

			$query = $db->getQuery(true)
				->select($db->quoteName('template'))
				->from($db->quoteName('#__template_styles'))
				->where($db->quoteName('id') . ' = ' . (int) $table->template_style_id);

			$db->setQuery($query);

			$table->template = $db->loadResult();
		}
		else
		{
			$table->template = '';
		}

		parent::prepareTable($table);
	}
}
