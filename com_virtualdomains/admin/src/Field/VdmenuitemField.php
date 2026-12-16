<?php

namespace Janguo\Component\VirtualDomains\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;

class VdmenuitemField extends ListField
{
    protected $type = 'Vdmenuitem';

    protected function getOptions(): array
    {
        $options = parent::getOptions();

        $rootId = (int) $this->form->getValue('vdroot_menuid');

        if (!$rootId) {
            return $options;
        }

        $db = Factory::getDbo();

        // Get root menu item
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('id'),
                $db->quoteName('lft'),
                $db->quoteName('rgt'),
            ])
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('id') . ' = ' . $rootId);

        $db->setQuery($query);

        $root = $db->loadObject();

        if (!$root) {
            return $options;
        }

        // Get descendants
        $query = $db->getQuery(true)
            ->select([
                'm.id',
                'm.title',
                'm.level',
                'm.type',
                'm.link',
                'm.menutype',
            ])
            ->from($db->quoteName('#__menu', 'm'))
            ->where('m.lft > ' . (int) $root->lft)
            ->where('m.rgt < ' . (int) $root->rgt)
            ->where('m.published >= 0')
            ->order('m.lft');

        $db->setQuery($query);

        $items = $db->loadObjectList();

        foreach ($items as $item) {

            // Skip Virtual Domain Roots
            if (
                $item->type === 'component'
                && str_contains($item->link ?? '', 'view=vdroot')
            ) {
                continue;
            }

            // Skip Virtual Menu Containers
            if (
                $item->type === 'component'
                && str_contains($item->link ?? '', 'view=vdcontainer')
            ) {
                continue;
            }

            $prefix = str_repeat('— ', max(0, $item->level - 1));

            $options[] = HTMLHelper::_(
                'select.option',
                $item->id,
                $prefix . $item->title
            );
        }

        return $options;
    }
}