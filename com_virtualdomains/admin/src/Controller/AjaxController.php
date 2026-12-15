<?php

namespace Janguo\Component\VirtualDomains\Administrator\Controller;

defined('_JEXEC') or die;

use VirtualDomains\Internal\Menu\MenuRepository;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use VirtualDomains\Internal\Menu\MenuClassifier;

class AjaxController extends BaseController
{
	public function menuitems()
    {
        $app = Factory::getApplication();

        $rootId = $app->input->getInt('root_id');

        $items = MenuRepository::getDescendants($rootId);

        $result = [];

        foreach ($items as $item) {
            if (MenuClassifier::isInfrastructureNode($item)) {
                continue;
            }

            $result[] = [
                'value' => $item->id,
                'text'  => str_repeat('- ', $item->level) . $item->title,
            ];
        }

        echo json_encode($result);

        $app->close();
    }
}
