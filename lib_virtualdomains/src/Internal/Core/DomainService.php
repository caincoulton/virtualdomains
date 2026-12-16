<?php

namespace VirtualDomains\Internal\Core;

use Joomla\CMS\Factory;

defined('_JEXEC') or die;

final class DomainService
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
            )
            ->where($db->quoteName('state') . ' > 0');

        $db->setQuery($query);

        return $db->loadObject();
    }
}