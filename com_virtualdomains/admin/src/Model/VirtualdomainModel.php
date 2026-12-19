<?php

namespace Janguo\Component\VirtualDomains\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Plugin\PluginHelper;
use Janguo\Component\VirtualDomains\Administrator\Service\PluginForms;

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

		if ($data !== false) {
			$this->preprocessData('com_virtualdomains.virtualdomain', $data, 'virtualdomains');
		}

		return $data;
	}

	/**
	 * Add plugin fieldsets before Joomla preprocesses the domain form.
	 *
	 * @param Form $form Domain editing form.
	 * @param mixed $data Form data.
	 * @param string $group Joomla plugin group.
	 * @return void
	 */
	protected function preprocessForm(Form $form, $data, $group = 'content')
	{
		PluginHelper::importPlugin('virtualdomains', null, true, $this->getDispatcher());
		PluginForms::append($form);
		parent::preprocessForm($form, $data, $group);
	}

	/**
	 * Save a domain while preserving other plugin namespaces.
	 *
	 * @param array $data Domain data.
	 * @return bool Whether the domain was saved.
	 */
	public function save($data)
	{
		PluginHelper::importPlugin('virtualdomains', null, true, $this->getDispatcher());
		if (isset($data['params']) && is_array($data['params'])) {
			$id = (int) ($data['id'] ?? $this->getState($this->getName() . '.id'));
			$existing = [];
			if ($id > 0) {
				$table = $this->getTable();
				if (!$table->load($id)) {
					$this->setError($table->getError() ?: 'Virtual Domain not found.');
					return false;
				}
				try {
					$existing = json_decode($table->params ?: '{}', true, 512, JSON_THROW_ON_ERROR);
				} catch (\JsonException $exception) {
					$this->setError('Invalid Virtual Domain parameters JSON: ' . $exception->getMessage());
					return false;
				}
				if (!is_array($existing)) {
					$this->setError('Virtual Domain parameters must be an object.');
					return false;
				}
			}
			$submitted = $data['params']['plugins'] ?? [];
			$stored = $existing['plugins'] ?? [];
			if (!is_array($submitted) || !is_array($stored)) {
				$this->setError('Invalid Virtual Domain plugin configuration.');
				return false;
			}
			$enabled = PluginForms::enabledNames();
			foreach ($submitted as $name => $values) {
				if (!in_array($name, $enabled, true) || !is_array($values)) {
					$this->setError('Invalid or disabled Virtual Domains plugin namespace: ' . $name);
					return false;
				}
				$stored[$name] = $values;
			}
			$data['params'] = array_replace($existing, $data['params']);
			$data['params']['plugins'] = $stored;
		}

		return parent::save($data);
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
