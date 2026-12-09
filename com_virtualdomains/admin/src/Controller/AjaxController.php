<?php

/**
 * @version		$Id:controller.php 1 2014-02-26Z mliebler $
 * @author	   	Michael Liebler
 * @package    Virtualdomains
 * @subpackage Controllers
 * @copyright  	Copyright (C) 2014, Michael Liebler. All rights reserved.
 * @license http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 */

namespace Janguo\Component\VirtualDomains\Administrator\Controller;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;

/**
 * Virtualdomains Standard Controller
 *
 * @package Virtualdomains   
 * @subpackage Controllers
 */
class AjaxController extends BaseController
{
	public function menuitems()
    {
        $app = Factory::getApplication();

        $rootId = $app->input->getInt('root_id');

        $items = VirtualDomainsHelper::getDescendants($rootId);

        $result = [];

        foreach ($items as $item) {
            $result[] = [
                'value' => $item->id,
                'text'  => str_repeat('- ', $item->level) . $item->title,
            ];
        }

        echo json_encode($result);

        $app->close();
    }
}
