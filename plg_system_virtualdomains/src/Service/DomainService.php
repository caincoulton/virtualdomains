<?php

namespace Joomla\Plugin\System\VirtualDomains\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

class DomainService
{
    public function findByHost(string $host): ?object
    {
        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__virtualdomains'))
            ->where(
                $db->quoteName('domain')
                . ' = '
                . $db->quote($host)
            );

        $db->setQuery($query);

        return $db->loadObject();
    }
}