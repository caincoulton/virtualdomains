<?php

namespace Janguo\Component\VirtualDomains\Administrator\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;

class VdrootField extends ListField
{
    protected $type = 'Vdroot';

    protected function getOptions(): array
    {
        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select([
                'm.id',
                'm.title',
                'm.menutype'
            ])
            ->from($db->quoteName('#__menu', 'm'))
            ->where('m.published >= 0')
            ->where('m.type = ' . $db->quote('component'))
            ->where('m.link LIKE ' . $db->quote('%view=vdroot%'))
            ->order('m.menutype ASC');

        $db->setQuery($query);

        $items = $db->loadObjectList();

        $options = parent::getOptions();

        // Only show placeholder when no value is currently selected
        if (empty($this->value)) {
            array_unshift(
                $options,
                HTMLHelper::_(
                    'select.option',
                    '',
                    '- Select Virtual Domain Root -'
                )
            );
        }

        foreach ($items as $item) {
            $options[] = HTMLHelper::_(
                'select.option',
                $item->id,
                $item->menutype . ' / ' . $item->title
            );
        }

        return $options;
    }
}