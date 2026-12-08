<?php

namespace Janguo\Component\VirtualDomains\Site\Library;

// no direct access
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;

/**
 *
 * Dummy JMenu Class
 * @author michel
 */
class VdMenuFilter extends AbstractMenu {

	public function load() {}
	
	/**
	 *
	 * Method to Filter Menu Items
	 * @param CMSObject $params - Virtual Domain config object
	 * @param string $default - Current domains home menu item
	 */
	function filterMenus($params, $default) {
		/** @var SiteApplication */
		$app = Factory::getApplication();

		// Menu filter settings for current domain
		$filter = $params->get( 'menumode' );
		$items = $params->get( 'menufilter' );
		$translatations = $params->get( 'translatemenu' );

		$lang =  $app->getLanguage()->getTag() ;

		// Get the instance
		$menu = $app->getMenu(); // parent::getInstance('site',array());
		$menuItems = $menu->getMenu();

		// Set all defaults on default
		// TODO: Allow language specific home items
		if($default) {
			$menu->setDefault($default, $lang);
			$menu->setDefault($default, '*');
			$menu->setDefault($default);
		}

		// Check each item
		foreach($menuItems  as $item) {
			// Translate if translation available
			if ($item->home) {
				if(isset($translatations->$lang) && ($menutranslation = trim($translatations->$lang))) {
					$item->title = $menutranslation;
				}
			}

			switch($filter) {
				case "hide":
					// Delete menu item, if the item id  is in the items list
					if(in_array($item->id, $items)) {
						// unset($menu->_items[$item->id]);
					}
					break;
				case "show":
					// Delete menu item, if the item id  is not in the items list
					if(!in_array($item->id, $items)) {
						// unset($menu->_items[$item->id]);
					}
			}
		}
	}
}