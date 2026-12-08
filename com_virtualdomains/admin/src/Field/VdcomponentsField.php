<?php

/**
 * @version		$Id$
 * @package		Joomla.Framework
 * @subpackage	Form
 * @copyright	Copyright (C) 2005 - 2011 Open Source Matters, Inc. All rights reserved.
 * @license		GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Janguo\Component\VirtualDomains\Administrator\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * Form Field class for the Joomla Framework.
 *
 * @package		Joomla.Framework
 * @subpackage	Form
 * @since		1.6
 */
class VdComponentsField extends ListField
{
	/**
	 * The form field type.
	 *
	 * @var		string
	 * @since	1.6
	 */
	public $type = 'vdcomponents';

	
	/**
	 * Method to get the field input markup.
	 *
	 * @return	string	The field input markup.
	 * @since	1.6
	 */
	protected function getInput()
	{
		// Initialize variables.
		$attr = '';
		
		// Initialize some field attributes.
		$attr .= $this->element['class'] ? ' class="'.(string) $this->element['class'].'"' : ' class="form-select"';
		$attr .= ((string) $this->element['disabled'] == 'true') ? ' disabled="disabled"' : '';
		$attr .= $this->element['size'] ? ' size="'.(int) $this->element['size'].'"' : '';
		$attr .= $this->multiple ? ' multiple="multiple"' : '';

		// Initialize JavaScript field attributes.
		$attr .= $this->element['onchange'] ? ' onchange="'.(string) $this->element['onchange'].'"' : '';
		
		$this->_exclude = ($this->element['selfexclude']  == 'true') ?  $this->form->getValue('id') : '';
		
		// Get the field options.
		$options = $this->getOptions();
		
		if(!is_array($options)) $options = array();
        array_unshift($options, HTMLHelper::_('select.option', '', Text::_('JOption_ItemAll')));
		//return HTMLHelper::_('access.level', $this->name, $this->value, $attr, $options, $this->id);
		return HTMLHelper::_('select.genericlist', $options, $this->name,
			array(
				'list.attr' => $attr,
				'list.select' => $this->value,
				'id' => $this->id
			));
	}
	
	/**
	 * Get field options
	 *
	 * @return array
	 */
	protected function getOptions(): array
	{
		$options = [];

		$db = $this->getDatabase();
		$query = $db->getQuery(true);

		$query
			->select($db->quoteName('element'))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote('component'))
			->where($db->quoteName('client_id') . ' = 1');

		$db->setQuery($query);

		$components = $db->loadObjectList();

		$folders = array_filter(
			scandir(JPATH_SITE . '/components'),
			static function ($item) {
				return $item !== '.'
					&& $item !== '..'
					&& is_dir(JPATH_SITE . '/components/' . $item);
			}
		);

		foreach ($components as $component) {
			if (in_array($component->element, $folders, true)) {
				$options[] = HTMLHelper::_(
					'select.option',
					$component->element,
					$component->element
				);
			}
		}

		return $options;
	}
	
}
