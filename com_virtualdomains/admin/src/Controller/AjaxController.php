<?php

namespace Janguo\Component\VirtualDomains\Administrator\Controller;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;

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
