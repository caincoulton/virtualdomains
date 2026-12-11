<?php

/**
 * @version		$Id: email.php 12774 2009-09-18 04:47:09Z eddieajau $
 * @package		Joomla.Framework
 * @subpackage	Form
 * @copyright	Copyright (C) 2005 - 2009 Open Source Matters, Inc. All rights reserved.
 * @copyright	Copyright (C) 2008 - 2009 JXtended, LLC. All rights reserved.
 * @license		GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Janguo\Component\VirtualDomains\Administrator\Rule;

defined('JPATH_BASE') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Registry\Registry;
use SimpleXMLElement;

/**
 * Form Rule class for the Joomla Framework.
 *
 * @package		Joomla.Framework
 * @subpackage	Form
 * @since		1.6
 */
class HostRule extends FormRule
{
	/**
	 * The regular expression.
	 *
	 * @var		string
	 * @since	1.6
	 */
	protected $regex = '[\w\.\-]+\w+[\w\.\-]*?\.\w{1,4}';

	/**
	 * Method to test if an e-mail address is unique.
	 *
	 * @param	object		$field		A reference to the form field.
	 * @param	mixed		$value		The values to test for validity.
	 * @return	mixed		JException on invalid rule, true if the value is valid, false otherwise.
	 * @since	1.6
	 */
	
	public function test(SimpleXMLElement $field, $value, $group = null, Registry $input = null, Form $form = null)
	{
		// Must not contain scheme
		if (preg_match('#^https?://#i', $value))
		{
			return false;
		}

		// Test against valid URL pattern
		return (bool) filter_var(
			'http://' . $value,
			FILTER_VALIDATE_URL
		);
	}
}